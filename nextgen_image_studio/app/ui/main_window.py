"""Modern PySide6 desktop GUI for Next Gen Product Image Studio."""

from __future__ import annotations

import os
import subprocess
import sys
from pathlib import Path

from PIL.ImageQt import ImageQt
from PySide6.QtCore import QSize, Qt, QThread, Signal
from PySide6.QtGui import QDragEnterEvent, QDropEvent, QIcon, QPixmap
from PySide6.QtWidgets import (
    QAbstractItemView,
    QCheckBox,
    QComboBox,
    QDoubleSpinBox,
    QFileDialog,
    QFormLayout,
    QFrame,
    QGridLayout,
    QGroupBox,
    QHBoxLayout,
    QHeaderView,
    QLabel,
    QLineEdit,
    QListWidget,
    QListWidgetItem,
    QMainWindow,
    QMessageBox,
    QPlainTextEdit,
    QProgressBar,
    QPushButton,
    QSlider,
    QSpinBox,
    QStackedWidget,
    QTableWidget,
    QTableWidgetItem,
    QVBoxLayout,
    QWidget,
)

from app.config.settings import (
    REMBG_MODELS,
    RESOLUTION_PRESETS,
    StudioSettings,
    load_export_history,
    load_settings,
    save_settings,
)
from app.core.background_remover import composite_on_white, is_model_cached, preload_rembg_model, remove_background
from app.core.batch_worker import BatchProcessingWorker
from app.core.image_importer import ImportedImageItem, load_oriented_rgb_or_rgba, scan_paths
from app.core.resizer_exporter import enhance_without_color_shift, resize_with_padding


class _ModelDownloadThread(QThread):
    finished_ok = Signal(str)
    failed = Signal(str)

    def __init__(self, model_name: str, models_dir: Path) -> None:
        super().__init__()
        self.model_name = model_name
        self.models_dir = models_dir

    def run(self) -> None:
        try:
            path = preload_rembg_model(self.model_name, self.models_dir)
            self.finished_ok.emit(str(path))
        except Exception as exc:
            self.failed.emit(str(exc))


class _PreviewWorker(QThread):
    ready = Signal(object, object, str)  # orig_pil, processed_pil, engine
    failed = Signal(str)

    def __init__(self, source_path: Path, settings: StudioSettings) -> None:
        super().__init__()
        self.source_path = source_path
        self.settings = settings

    def run(self) -> None:
        try:
            src = load_oriented_rgb_or_rgba(self.source_path)
            engine = "direct"
            if self.settings.use_ai_bg_removal:
                cutout, engine = remove_background(
                    src,
                    model_name=self.settings.rembg_model,
                    models_dir=Path(self.settings.models_dir),
                    alpha_matting=self.settings.alpha_matting,
                )
            else:
                cutout = src
            enhanced = enhance_without_color_shift(
                cutout,
                sharpness=self.settings.sharpness_factor,
                contrast=self.settings.contrast_factor,
                brightness=self.settings.brightness_factor,
            )
            if self.settings.bg_mode in ("white", "both"):
                out = resize_with_padding(enhanced, self.settings.target_size(), self.settings.padding_percent, False)
            else:
                out = resize_with_padding(enhanced.convert("RGBA"), self.settings.target_size(), self.settings.padding_percent, True)
                out = composite_on_white(out) if out.mode == "RGBA" else out
            self.ready.emit(src, out, engine)
        except Exception as exc:
            self.failed.emit(str(exc))


class DropZoneWidget(QFrame):
    """Drag-and-drop widget for files and folders."""

    paths_dropped = Signal(list)

    def __init__(self, parent: QWidget | None = None) -> None:
        super().__init__(parent)
        self.setAcceptDrops(True)
        self.setObjectName("DropZone")
        layout = QVBoxLayout(self)
        layout.setAlignment(Qt.AlignmentFlag.AlignCenter)
        title = QLabel("Drag & Drop Product Images or Folders Here")
        title.setStyleSheet("font-size: 15px; font-weight: 700; color: #1F5B43;")
        sub = QLabel("Supports JPG, JPEG, PNG, WEBP — Original files are never modified")
        sub.setStyleSheet("font-size: 12px; color: #52665B;")
        layout.addWidget(title, alignment=Qt.AlignmentFlag.AlignCenter)
        layout.addWidget(sub, alignment=Qt.AlignmentFlag.AlignCenter)

    def dragEnterEvent(self, event: QDragEnterEvent) -> None:
        if event.mimeData().hasUrls():
            event.acceptProposedAction()
        else:
            super().dragEnterEvent(event)

    def dropEvent(self, event: QDropEvent) -> None:
        paths = [Path(u.toLocalFile()) for u in event.mimeData().urls() if u.isLocalFile()]
        if paths:
            self.paths_dropped.emit(paths)
        event.acceptProposedAction()


class MainWindow(QMainWindow):
    NAV_ITEMS = [
        "Dashboard",
        "Import Images",
        "Background Removal",
        "Image Enhancement",
        "AI Studio",
        "Batch Processing",
        "Export History",
        "Settings",
    ]

    def __init__(self) -> None:
        super().__init__()
        self.setWindowTitle("Next Gen Product Image Studio (Offline MVP)")
        self.resize(1240, 800)
        self.settings: StudioSettings = load_settings()
        self.items: list[ImportedImageItem] = []
        self.worker: BatchProcessingWorker | None = None
        self.preview_worker: _PreviewWorker | None = None
        self.dl_worker: _ModelDownloadThread | None = None

        self._apply_styles()
        self._build_ui()
        self._refresh_dashboard()
        self._refresh_history()

    def _apply_styles(self) -> None:
        self.setStyleSheet(
            """
            QMainWindow { background-color: #F6FBF7; color: #1F2D26; }
            QListWidget#Sidebar {
                background-color: #FFFFFF;
                border-right: 1px solid #D4E8DA;
                padding: 12px 8px;
                font-size: 13px;
                font-weight: 600;
                outline: 0;
            }
            QListWidget#Sidebar::item {
                padding: 11px 14px;
                border-radius: 10px;
                margin-bottom: 4px;
                color: #1F2D26;
            }
            QListWidget#Sidebar::item:selected {
                background-color: #2E8B57;
                color: #FFFFFF;
            }
            QListWidget#Sidebar::item:hover:!selected {
                background-color: #EDF7F0;
            }
            QFrame#Card, QGroupBox {
                background-color: #FFFFFF;
                border: 1px solid #D4E8DA;
                border-radius: 14px;
            }
            QGroupBox {
                margin-top: 10px;
                padding-top: 16px;
                font-weight: 700;
                color: #1F5B43;
            }
            QGroupBox::title {
                subcontrol-origin: margin;
                left: 14px;
                padding: 0 6px;
            }
            QFrame#DropZone {
                background-color: #EDF7F0;
                border: 2px dashed #2E8B57;
                border-radius: 14px;
                min-height: 110px;
            }
            QPushButton {
                background-color: #FFFFFF;
                border: 1px solid #C8DFD0;
                border-radius: 9px;
                padding: 8px 14px;
                font-weight: 600;
                color: #1F2D26;
            }
            QPushButton:hover { background-color: #EDF7F0; }
            QPushButton#PrimaryBtn {
                background-color: #2E8B57;
                color: #FFFFFF;
                border: none;
            }
            QPushButton#PrimaryBtn:hover { background-color: #246F45; }
            QPushButton#DangerBtn {
                background-color: #DC2626;
                color: #FFFFFF;
                border: none;
            }
            QTableWidget {
                background-color: #FFFFFF;
                border: 1px solid #D4E8DA;
                border-radius: 10px;
                gridline-color: #EDF7F0;
            }
            QHeaderView::section {
                background-color: #F6FBF7;
                border: none;
                border-bottom: 1px solid #D4E8DA;
                padding: 8px;
                font-weight: 700;
                color: #1F5B43;
            }
            """
        )

    def _build_ui(self) -> None:
        root = QWidget()
        self.setCentralWidget(root)
        main_layout = QHBoxLayout(root)
        main_layout.setContentsMargins(0, 0, 0, 0)
        main_layout.setSpacing(0)

        # Sidebar
        left_panel = QWidget()
        left_panel.setFixedWidth(230)
        left_layout = QVBoxLayout(left_panel)
        left_layout.setContentsMargins(0, 0, 0, 0)
        left_layout.setSpacing(0)

        brand = QLabel("Next Gen\nProduct Image Studio")
        brand.setStyleSheet(
            "background:#FFFFFF; border-right:1px solid #D4E8DA; border-bottom:1px solid #D4E8DA;"
            "padding:18px 16px; font-size:15px; font-weight:800; color:#2E8B57;"
        )
        left_layout.addWidget(brand)

        self.sidebar = QListWidget()
        self.sidebar.setObjectName("Sidebar")
        for name in self.NAV_ITEMS:
            self.sidebar.addItem(QListWidgetItem(name))
        self.sidebar.setCurrentRow(0)
        left_layout.addWidget(self.sidebar)

        main_layout.addWidget(left_panel)

        # Stacked Pages
        self.pages = QStackedWidget()
        self.pages.addWidget(self._build_dashboard_page())
        self.pages.addWidget(self._build_import_page())
        self.pages.addWidget(self._build_bg_page())
        self.pages.addWidget(self._build_enhance_page())
        self.pages.addWidget(self._build_ai_studio_page())
        self.pages.addWidget(self._build_batch_page())
        self.pages.addWidget(self._build_history_page())
        self.pages.addWidget(self._build_settings_page())
        self.sidebar.currentRowChanged.connect(self.pages.setCurrentIndex)

        main_layout.addWidget(self.pages, stretch=1)

    # ------------------------------------------------------------------
    # 1. Dashboard
    # ------------------------------------------------------------------
    def _build_dashboard_page(self) -> QWidget:
        w = QWidget()
        lay = QVBoxLayout(w)
        lay.setContentsMargins(24, 24, 24, 24)
        lay.setSpacing(16)

        hdr = QLabel("Offline Product Image Studio — Dashboard")
        hdr.setStyleSheet("font-size:22px; font-weight:800;")
        lay.addWidget(hdr)

        grid = QGridLayout()
        grid.setSpacing(12)
        self.kpi_total = self._make_kpi_card("Queued Images", "0")
        self.kpi_done = self._make_kpi_card("Completed", "0")
        self.kpi_failed = self._make_kpi_card("Failed / Skipped", "0")
        self.kpi_model = self._make_kpi_card("Offline AI Model", "Checking...")
        grid.addWidget(self.kpi_total, 0, 0)
        grid.addWidget(self.kpi_done, 0, 1)
        grid.addWidget(self.kpi_failed, 0, 2)
        grid.addWidget(self.kpi_model, 0, 3)
        lay.addLayout(grid)

        drop = DropZoneWidget()
        drop.paths_dropped.connect(self._import_paths)
        lay.addWidget(drop)

        btn_row = QHBoxLayout()
        b_imp = QPushButton("Import Images / Folder")
        b_imp.setObjectName("PrimaryBtn")
        b_imp.clicked.connect(lambda: self.sidebar.setCurrentRow(1))
        b_run = QPushButton("Go to Batch Processing")
        b_run.clicked.connect(lambda: self.sidebar.setCurrentRow(5))
        b_out = QPushButton("Open Export Folder")
        b_out.clicked.connect(lambda: self._open_folder(Path(self.settings.output_dir)))
        btn_row.addWidget(b_imp)
        btn_row.addWidget(b_run)
        btn_row.addWidget(b_out)
        btn_row.addStretch()
        lay.addLayout(btn_row)
        lay.addStretch()
        return w

    def _make_kpi_card(self, title: str, value: str) -> QFrame:
        card = QFrame()
        card.setObjectName("Card")
        v = QVBoxLayout(card)
        v.setContentsMargins(16, 14, 16, 14)
        t = QLabel(title)
        t.setStyleSheet("font-size:12px; color:#52665B;")
        val = QLabel(value)
        val.setObjectName("KpiVal")
        val.setStyleSheet("font-size:22px; font-weight:800; color:#2E8B57;")
        v.addWidget(t)
        v.addWidget(val)
        return card

    # ------------------------------------------------------------------
    # 2. Import Images
    # ------------------------------------------------------------------
    def _build_import_page(self) -> QWidget:
        w = QWidget()
        lay = QVBoxLayout(w)
        lay.setContentsMargins(24, 24, 24, 24)
        lay.setSpacing(12)

        hdr = QLabel("Import Product Images")
        hdr.setStyleSheet("font-size:20px; font-weight:800;")
        lay.addWidget(hdr)

        drop = DropZoneWidget()
        drop.paths_dropped.connect(self._import_paths)
        lay.addWidget(drop)

        btns = QHBoxLayout()
        b_files = QPushButton("+ Add Image Files")
        b_files.setObjectName("PrimaryBtn")
        b_files.clicked.connect(self._pick_files)
        b_dir = QPushButton("+ Add Folder (Recursive)")
        b_dir.clicked.connect(self._pick_folder)
        b_clear = QPushButton("Clear Queue")
        b_clear.clicked.connect(self._clear_items)
        b_next = QPushButton("Proceed to Batch Processing ->")
        b_next.clicked.connect(lambda: self.sidebar.setCurrentRow(5))
        btns.addWidget(b_files)
        btns.addWidget(b_dir)
        btns.addWidget(b_clear)
        btns.addStretch()
        btns.addWidget(b_next)
        lay.addLayout(btns)

        self.import_table = QTableWidget(0, 5)
        self.import_table.setHorizontalHeaderLabels(["Preview", "File Name", "Product Folder", "Dimensions", "Status"])
        self.import_table.setIconSize(QSize(52, 52))
        self.import_table.verticalHeader().setDefaultSectionSize(60)
        self.import_table.horizontalHeader().setSectionResizeMode(1, QHeaderView.ResizeMode.Stretch)
        self.import_table.horizontalHeader().setSectionResizeMode(2, QHeaderView.ResizeMode.ResizeToContents)
        self.import_table.setSelectionBehavior(QAbstractItemView.SelectionBehavior.SelectRows)
        self.import_table.cellChanged.connect(self._on_import_cell_edited)
        lay.addWidget(self.import_table, stretch=1)
        return w

    # ------------------------------------------------------------------
    # 3. Background Removal + Live Before/After Test
    # ------------------------------------------------------------------
    def _build_bg_page(self) -> QWidget:
        w = QWidget()
        lay = QVBoxLayout(w)
        lay.setContentsMargins(24, 24, 24, 24)
        lay.setSpacing(14)

        hdr = QLabel("Background Removal & White Studio Canvas")
        hdr.setStyleSheet("font-size:20px; font-weight:800;")
        lay.addWidget(hdr)

        ctrl_box = QGroupBox("Background Options")
        form = QFormLayout(ctrl_box)
        self.chk_ai_bg = QCheckBox("Enable AI Background Removal (rembg)")
        self.chk_ai_bg.setChecked(self.settings.use_ai_bg_removal)
        self.cmb_bg_mode = QComboBox()
        self.cmb_bg_mode.addItems(["white", "transparent", "both"])
        self.cmb_bg_mode.setCurrentText(self.settings.bg_mode)
        self.chk_alpha_matting = QCheckBox("Enable Alpha Matting (finer edges, slower)")
        self.chk_alpha_matting.setChecked(self.settings.alpha_matting)
        form.addRow(self.chk_ai_bg)
        form.addRow("Output Background Mode:", self.cmb_bg_mode)
        form.addRow(self.chk_alpha_matting)

        preview_btn = QPushButton("Test Preview on Selected / First Image")
        preview_btn.setObjectName("PrimaryBtn")
        preview_btn.clicked.connect(self._run_live_preview)
        form.addRow(preview_btn)
        lay.addWidget(ctrl_box)

        prev_row = QHBoxLayout()
        self.lbl_prev_before = QLabel("Original Preview")
        self.lbl_prev_before.setAlignment(Qt.AlignmentFlag.AlignCenter)
        self.lbl_prev_before.setMinimumHeight(280)
        self.lbl_prev_before.setStyleSheet("background:#FFFFFF; border:1px solid #D4E8DA; border-radius:12px;")
        self.lbl_prev_after = QLabel("Processed Preview")
        self.lbl_prev_after.setAlignment(Qt.AlignmentFlag.AlignCenter)
        self.lbl_prev_after.setMinimumHeight(280)
        self.lbl_prev_after.setStyleSheet("background:#FFFFFF; border:1px solid #D4E8DA; border-radius:12px;")
        prev_row.addWidget(self.lbl_prev_before, 1)
        prev_row.addWidget(self.lbl_prev_after, 1)
        lay.addLayout(prev_row, stretch=1)
        self.lbl_prev_status = QLabel("")
        self.lbl_prev_status.setStyleSheet("color:#52665B; font-size:12px;")
        lay.addWidget(self.lbl_prev_status)
        return w

    # ------------------------------------------------------------------
    # 4. Image Enhancement & Resizing
    # ------------------------------------------------------------------
    def _build_enhance_page(self) -> QWidget:
        w = QWidget()
        lay = QVBoxLayout(w)
        lay.setContentsMargins(24, 24, 24, 24)
        lay.setSpacing(14)

        hdr = QLabel("Image Enhancement, Resizing & Export Quality")
        hdr.setStyleSheet("font-size:20px; font-weight:800;")
        lay.addWidget(hdr)

        box = QGroupBox("Resize & Color-Safe Clarity Settings")
        form = QFormLayout(box)

        self.cmb_resolution = QComboBox()
        self.cmb_resolution.addItems(list(RESOLUTION_PRESETS.keys()))
        if self.settings.resolution_preset in RESOLUTION_PRESETS:
            self.cmb_resolution.setCurrentText(self.settings.resolution_preset)

        self.spin_padding = QSpinBox()
        self.spin_padding.setRange(0, 30)
        self.spin_padding.setSuffix(" %")
        self.spin_padding.setValue(self.settings.padding_percent)

        self.spin_quality = QSpinBox()
        self.spin_quality.setRange(50, 100)
        self.spin_quality.setValue(self.settings.quality)

        self.spin_sharpness = QDoubleSpinBox()
        self.spin_sharpness.setRange(0.7, 1.8)
        self.spin_sharpness.setSingleStep(0.05)
        self.spin_sharpness.setValue(self.settings.sharpness_factor)

        self.spin_contrast = QDoubleSpinBox()
        self.spin_contrast.setRange(0.8, 1.4)
        self.spin_contrast.setSingleStep(0.02)
        self.spin_contrast.setValue(self.settings.contrast_factor)

        self.spin_brightness = QDoubleSpinBox()
        self.spin_brightness.setRange(0.8, 1.4)
        self.spin_brightness.setSingleStep(0.02)
        self.spin_brightness.setValue(self.settings.brightness_factor)

        form.addRow("Target Resolution:", self.cmb_resolution)
        form.addRow("Canvas Margin Padding:", self.spin_padding)
        form.addRow("Compression Quality:", self.spin_quality)
        form.addRow("Sharpness (1.0 = original):", self.spin_sharpness)
        form.addRow("Contrast (1.0 = original):", self.spin_contrast)
        form.addRow("Brightness (1.0 = original):", self.spin_brightness)
        lay.addWidget(box)

        note = QLabel(
            "Phase 2 Upscaling Note: Real-ESRGAN 2K/4K local super-resolution weights can be plugged into "
            "app/core/resizer_exporter.py after MVP verification. MVP uses high-precision Lanczos resampling."
        )
        note.setWordWrap(True)
        note.setStyleSheet("color:#52665B; font-size:12px; padding:8px;")
        lay.addWidget(note)

        save_btn = QPushButton("Apply & Save Enhancement Settings")
        save_btn.setObjectName("PrimaryBtn")
        save_btn.clicked.connect(self._sync_and_save_settings)
        lay.addWidget(save_btn, alignment=Qt.AlignmentFlag.AlignLeft)
        lay.addStretch()
        return w

    # ------------------------------------------------------------------
    # 5. AI Studio (Phase 2 Blueprint)
    # ------------------------------------------------------------------
    def _build_ai_studio_page(self) -> QWidget:
        w = QWidget()
        lay = QVBoxLayout(w)
        lay.setContentsMargins(24, 24, 24, 24)
        lay.setSpacing(12)

        hdr = QLabel("AI Studio — E-Commerce 5-Image Pack (Phase 2)")
        hdr.setStyleSheet("font-size:20px; font-weight:800;")
        lay.addWidget(hdr)

        card = QFrame()
        card.setObjectName("Card")
        c_lay = QVBoxLayout(card)
        c_lay.setContentsMargins(20, 18, 20, 18)
        info = QLabel(
            "Planned Phase 2 Local Modules (No Paid APIs):\n\n"
            "1. Main pure white background (#FFFFFF) hero shot (Active in MVP)\n"
            "2. Clean studio shadow & lighting pass\n"
            "3. True source-crop close-up detail shot (never invents unseen textures/logos)\n"
            "4. Optional local ComfyUI lifestyle background compositing\n"
            "5. Improved-lighting original photograph\n\n"
            "Strict Accuracy Guardrail: Unseen product angles, labels, or logos are NEVER hallucinated."
        )
        info.setWordWrap(True)
        info.setStyleSheet("font-size:13px; line-height:1.5;")
        c_lay.addWidget(info)
        lay.addWidget(card)
        lay.addStretch()
        return w

    # ------------------------------------------------------------------
    # 6. Batch Processing
    # ------------------------------------------------------------------
    def _build_batch_page(self) -> QWidget:
        w = QWidget()
        lay = QVBoxLayout(w)
        lay.setContentsMargins(24, 24, 24, 24)
        lay.setSpacing(12)

        hdr = QLabel("Batch Processing Queue")
        hdr.setStyleSheet("font-size:20px; font-weight:800;")
        lay.addWidget(hdr)

        ctrl = QHBoxLayout()
        self.btn_start_batch = QPushButton("Start Batch Export")
        self.btn_start_batch.setObjectName("PrimaryBtn")
        self.btn_start_batch.clicked.connect(self._start_batch)

        self.btn_pause_batch = QPushButton("Pause")
        self.btn_pause_batch.setEnabled(False)
        self.btn_pause_batch.clicked.connect(self._toggle_pause_batch)

        self.btn_cancel_batch = QPushButton("Cancel")
        self.btn_cancel_batch.setObjectName("DangerBtn")
        self.btn_cancel_batch.setEnabled(False)
        self.btn_cancel_batch.clicked.connect(self._cancel_batch)

        ctrl.addWidget(self.btn_start_batch)
        ctrl.addWidget(self.btn_pause_batch)
        ctrl.addWidget(self.btn_cancel_batch)
        ctrl.addStretch()
        lay.addLayout(ctrl)

        self.progress_bar = QProgressBar()
        self.progress_bar.setRange(0, 100)
        self.progress_bar.setValue(0)
        self.lbl_progress = QLabel("Ready — 0 / 0 processed")
        lay.addWidget(self.progress_bar)
        lay.addWidget(self.lbl_progress)

        self.batch_table = QTableWidget(0, 4)
        self.batch_table.setHorizontalHeaderLabels(["File", "Product Folder", "Status", "Details / Output"])
        self.batch_table.horizontalHeader().setSectionResizeMode(0, QHeaderView.ResizeMode.Stretch)
        self.batch_table.horizontalHeader().setSectionResizeMode(3, QHeaderView.ResizeMode.Stretch)
        lay.addWidget(self.batch_table, stretch=2)

        self.log_console = QPlainTextEdit()
        self.log_console.setReadOnly(True)
        self.log_console.setMaximumHeight(160)
        self.log_console.setPlaceholderText("Processing logs appear here...")
        lay.addWidget(self.log_console, stretch=1)
        return w

    # ------------------------------------------------------------------
    # 7. Export History
    # ------------------------------------------------------------------
    def _build_history_page(self) -> QWidget:
        w = QWidget()
        lay = QVBoxLayout(w)
        lay.setContentsMargins(24, 24, 24, 24)
        lay.setSpacing(12)

        top = QHBoxLayout()
        hdr = QLabel("Export History & Logs")
        hdr.setStyleSheet("font-size:20px; font-weight:800;")
        btn_ref = QPushButton("Refresh")
        btn_ref.clicked.connect(self._refresh_history)
        top.addWidget(hdr)
        top.addStretch()
        top.addWidget(btn_ref)
        lay.addLayout(top)

        self.history_table = QTableWidget(0, 6)
        self.history_table.setHorizontalHeaderLabels(["Finished At", "Total", "Succeeded", "Failed/Skipped", "Format / Res", "Output Folder"])
        self.history_table.horizontalHeader().setSectionResizeMode(5, QHeaderView.ResizeMode.Stretch)
        lay.addWidget(self.history_table, stretch=1)
        return w

    # ------------------------------------------------------------------
    # 8. Settings
    # ------------------------------------------------------------------
    def _build_settings_page(self) -> QWidget:
        w = QWidget()
        lay = QVBoxLayout(w)
        lay.setContentsMargins(24, 24, 24, 24)
        lay.setSpacing(14)

        hdr = QLabel("Settings & Offline Model Cache")
        hdr.setStyleSheet("font-size:20px; font-weight:800;")
        lay.addWidget(hdr)

        box = QGroupBox("Export & Storage")
        form = QFormLayout(box)

        out_row = QHBoxLayout()
        self.txt_output_dir = QLineEdit(self.settings.output_dir)
        btn_browse_out = QPushButton("Browse")
        btn_browse_out.clicked.connect(self._browse_output_dir)
        out_row.addWidget(self.txt_output_dir)
        out_row.addWidget(btn_browse_out)

        self.cmb_export_fmt = QComboBox()
        self.cmb_export_fmt.addItems(["JPG", "PNG", "WEBP"])
        self.cmb_export_fmt.setCurrentText(self.settings.export_format)

        self.chk_product_folders = QCheckBox("Create separate subfolder per product")
        self.chk_product_folders.setChecked(self.settings.create_product_folders)

        self.cmb_rembg_model = QComboBox()
        self.cmb_rembg_model.addItems(REMBG_MODELS)
        self.cmb_rembg_model.setCurrentText(self.settings.rembg_model)

        self.txt_models_dir = QLineEdit(self.settings.models_dir)
        self.btn_dl_model = QPushButton("Download Selected AI Model Once (for Offline Use)")
        self.btn_dl_model.clicked.connect(self._download_selected_model)

        form.addRow("Output Directory:", out_row)
        form.addRow("Export Format:", self.cmb_export_fmt)
        form.addRow(self.chk_product_folders)
        form.addRow("AI Removal Model:", self.cmb_rembg_model)
        form.addRow("Local Model Cache:", self.txt_models_dir)
        form.addRow(self.btn_dl_model)
        lay.addWidget(box)

        btn_save = QPushButton("Save All Settings")
        btn_save.setObjectName("PrimaryBtn")
        btn_save.clicked.connect(self._sync_and_save_settings)
        lay.addWidget(btn_save, alignment=Qt.AlignmentFlag.AlignLeft)
        lay.addStretch()
        return w

    # ------------------------------------------------------------------
    # Actions & Handlers
    # ------------------------------------------------------------------
    def _pick_files(self) -> None:
        files, _ = QFileDialog.getOpenFileNames(
            self,
            "Select Product Images",
            str(Path.home()),
            "Images (*.jpg *.jpeg *.png *.webp)",
        )
        if files:
            self._import_paths([Path(f) for f in files])

    def _pick_folder(self) -> None:
        folder = QFileDialog.getExistingDirectory(self, "Select Product Images Folder", str(Path.home()))
        if folder:
            self._import_paths([Path(folder)])

    def _import_paths(self, paths: list[Path]) -> None:
        discovered = scan_paths(paths)
        existing = {it.source_path for it in self.items}
        added = 0
        for it in discovered:
            if it.source_path not in existing:
                self.items.append(it)
                existing.add(it.source_path)
                added += 1
        self._rebuild_import_and_batch_tables()
        self._refresh_dashboard()
        if added > 0 and self.sidebar.currentRow() == 0:
            self.sidebar.setCurrentRow(1)

    def _clear_items(self) -> None:
        if self.worker and self.worker.isRunning():
            QMessageBox.warning(self, "Busy", "Cannot clear queue while batch is running.")
            return
        self.items.clear()
        self._rebuild_import_and_batch_tables()
        self._refresh_dashboard()

    def _rebuild_import_and_batch_tables(self) -> None:
        self.import_table.blockSignals(True)
        self.import_table.setRowCount(len(self.items))
        self.batch_table.setRowCount(len(self.items))

        for row, it in enumerate(self.items):
            # Thumbnail
            thumb_item = QTableWidgetItem()
            if it.status != "Invalid":
                pix = QPixmap(str(it.source_path))
                if not pix.isNull():
                    thumb_item.setIcon(QIcon(pix.scaled(52, 52, Qt.AspectRatioMode.KeepAspectRatio, Qt.TransformationMode.SmoothTransformation)))
            self.import_table.setItem(row, 0, thumb_item)
            self.import_table.setItem(row, 1, self._ro_item(it.filename))
            self.import_table.setItem(row, 2, QTableWidgetItem(it.product_name))
            dims = f"{it.width}x{it.height}" if it.width > 0 else "-"
            self.import_table.setItem(row, 3, self._ro_item(dims))
            self.import_table.setItem(row, 4, self._ro_item(it.status))

            self.batch_table.setItem(row, 0, self._ro_item(it.filename))
            self.batch_table.setItem(row, 1, self._ro_item(it.product_name))
            self.batch_table.setItem(row, 2, self._ro_item(it.status))
            self.batch_table.setItem(row, 3, self._ro_item(it.error or ""))

        self.import_table.blockSignals(False)

    def _ro_item(self, text: str) -> QTableWidgetItem:
        item = QTableWidgetItem(text)
        item.setFlags(item.flags() & ~Qt.ItemFlag.ItemIsEditable)
        return item

    def _on_import_cell_edited(self, row: int, col: int) -> None:
        if col == 2 and 0 <= row < len(self.items):
            val = self.import_table.item(row, col).text().strip()
            if val:
                self.items[row].product_name = val
                self.batch_table.setItem(row, 1, self._ro_item(val))

    def _sync_and_save_settings(self) -> StudioSettings:
        self.settings.output_dir = self.txt_output_dir.text().strip() or self.settings.output_dir
        self.settings.models_dir = self.txt_models_dir.text().strip() or self.settings.models_dir
        self.settings.export_format = self.cmb_export_fmt.currentText()
        self.settings.create_product_folders = self.chk_product_folders.isChecked()
        self.settings.rembg_model = self.cmb_rembg_model.currentText()
        self.settings.use_ai_bg_removal = self.chk_ai_bg.isChecked()
        self.settings.bg_mode = self.cmb_bg_mode.currentText()
        self.settings.alpha_matting = self.chk_alpha_matting.isChecked()
        self.settings.resolution_preset = self.cmb_resolution.currentText()
        self.settings.padding_percent = self.spin_padding.value()
        self.settings.quality = self.spin_quality.value()
        self.settings.sharpness_factor = self.spin_sharpness.value()
        self.settings.contrast_factor = self.spin_contrast.value()
        self.settings.brightness_factor = self.spin_brightness.value()
        save_settings(self.settings)
        self._refresh_dashboard()
        QMessageBox.information(self, "Saved", "Settings saved locally for offline use.")
        return self.settings

    def _sync_settings_silent(self) -> StudioSettings:
        self.settings.output_dir = self.txt_output_dir.text().strip() or self.settings.output_dir
        self.settings.models_dir = self.txt_models_dir.text().strip() or self.settings.models_dir
        self.settings.export_format = self.cmb_export_fmt.currentText()
        self.settings.create_product_folders = self.chk_product_folders.isChecked()
        self.settings.rembg_model = self.cmb_rembg_model.currentText()
        self.settings.use_ai_bg_removal = self.chk_ai_bg.isChecked()
        self.settings.bg_mode = self.cmb_bg_mode.currentText()
        self.settings.alpha_matting = self.chk_alpha_matting.isChecked()
        self.settings.resolution_preset = self.cmb_resolution.currentText()
        self.settings.padding_percent = self.spin_padding.value()
        self.settings.quality = self.spin_quality.value()
        self.settings.sharpness_factor = self.spin_sharpness.value()
        self.settings.contrast_factor = self.spin_contrast.value()
        self.settings.brightness_factor = self.spin_brightness.value()
        save_settings(self.settings)
        return self.settings

    def _run_live_preview(self) -> None:
        if not self.items:
            QMessageBox.information(self, "No Images", "Import at least one image first.")
            return
        row = max(0, self.import_table.currentRow())
        target = self.items[row]
        if target.status == "Invalid":
            QMessageBox.warning(self, "Invalid", "Selected image is unreadable.")
            return
        cfg = self._sync_settings_silent()
        self.lbl_prev_status.setText(f"Processing preview for {target.filename}...")
        self.preview_worker = _PreviewWorker(target.source_path, cfg)
        self.preview_worker.ready.connect(self._on_preview_ready)
        self.preview_worker.failed.connect(lambda err: self.lbl_prev_status.setText(f"Preview error: {err}"))
        self.preview_worker.start()

    def _on_preview_ready(self, orig_pil: object, out_pil: object, engine: str) -> None:
        q_orig = QPixmap.fromImage(ImageQt(orig_pil.convert("RGBA")))
        q_out = QPixmap.fromImage(ImageQt(out_pil.convert("RGBA")))
        self.lbl_prev_before.setPixmap(q_orig.scaled(360, 270, Qt.AspectRatioMode.KeepAspectRatio, Qt.TransformationMode.SmoothTransformation))
        self.lbl_prev_after.setPixmap(q_out.scaled(360, 270, Qt.AspectRatioMode.KeepAspectRatio, Qt.TransformationMode.SmoothTransformation))
        self.lbl_prev_status.setText(f"Preview ready via {engine}")

    def _start_batch(self) -> None:
        if not self.items:
            QMessageBox.information(self, "Queue Empty", "Import images or folders first.")
            return
        if self.worker and self.worker.isRunning():
            return
        cfg = self._sync_settings_silent()
        self.log_console.clear()
        self.progress_bar.setValue(0)
        self.btn_start_batch.setEnabled(False)
        self.btn_pause_batch.setEnabled(True)
        self.btn_pause_batch.setText("Pause")
        self.btn_cancel_batch.setEnabled(True)

        self.worker = BatchProcessingWorker(self.items, cfg)
        self.worker.item_started.connect(self._on_batch_item_started)
        self.worker.item_finished.connect(self._on_batch_item_finished)
        self.worker.progress_changed.connect(self._on_batch_progress)
        self.worker.log_message.connect(self.log_console.appendPlainText)
        self.worker.batch_finished.connect(self._on_batch_finished)
        self.worker.start()

    def _toggle_pause_batch(self) -> None:
        if not self.worker:
            return
        if self.btn_pause_batch.text() == "Pause":
            self.worker.pause()
            self.btn_pause_batch.setText("Resume")
        else:
            self.worker.resume()
            self.btn_pause_batch.setText("Pause")

    def _cancel_batch(self) -> None:
        if self.worker:
            self.worker.cancel()

    def _on_batch_item_started(self, idx: int, _name: str) -> None:
        self.items[idx].status = "Processing"
        self.batch_table.setItem(idx, 2, self._ro_item("Processing"))
        self.import_table.setItem(idx, 4, self._ro_item("Processing"))

    def _on_batch_item_finished(self, idx: int, status: str, msg: str, outputs: list) -> None:
        self.items[idx].status = status
        self.items[idx].output_paths = outputs
        self.batch_table.setItem(idx, 2, self._ro_item(status))
        self.batch_table.setItem(idx, 3, self._ro_item(", ".join(outputs) if outputs else msg))
        self.import_table.setItem(idx, 4, self._ro_item(status))
        self._refresh_dashboard()

    def _on_batch_progress(self, pct: int, done: int, total: int) -> None:
        self.progress_bar.setValue(pct)
        self.lbl_progress.setText(f"Processing: {done} / {total} ({pct}%)")

    def _on_batch_finished(self, summary: dict) -> None:
        self.btn_start_batch.setEnabled(True)
        self.btn_pause_batch.setEnabled(False)
        self.btn_pause_batch.setText("Pause")
        self.btn_cancel_batch.setEnabled(False)
        self._refresh_dashboard()
        self._refresh_history()
        QMessageBox.information(
            self,
            "Batch Complete",
            f"Succeeded: {summary['succeeded']}\nFailed: {summary['failed']}\nSkipped: {summary['skipped']}\nOutput: {summary['output_dir']}",
        )

    def _browse_output_dir(self) -> None:
        folder = QFileDialog.getExistingDirectory(self, "Choose Output Directory", self.txt_output_dir.text())
        if folder:
            self.txt_output_dir.setText(folder)

    def _download_selected_model(self) -> None:
        model = self.cmb_rembg_model.currentText()
        m_dir = Path(self.txt_models_dir.text().strip() or self.settings.models_dir)
        self.btn_dl_model.setEnabled(False)
        self.btn_dl_model.setText(f"Downloading {model}...")
        self.dl_worker = _ModelDownloadThread(model, m_dir)
        self.dl_worker.finished_ok.connect(self._on_model_dl_ok)
        self.dl_worker.failed.connect(self._on_model_dl_err)
        self.dl_worker.start()

    def _on_model_dl_ok(self, path: str) -> None:
        self.btn_dl_model.setEnabled(True)
        self.btn_dl_model.setText("Download Selected AI Model Once (for Offline Use)")
        self._refresh_dashboard()
        QMessageBox.information(self, "Model Ready", f"Model cached locally for 100% offline use:\n{path}")

    def _on_model_dl_err(self, err: str) -> None:
        self.btn_dl_model.setEnabled(True)
        self.btn_dl_model.setText("Download Selected AI Model Once (for Offline Use)")
        QMessageBox.warning(self, "Download Failed", err)

    def _refresh_dashboard(self) -> None:
        total = len(self.items)
        done = sum(1 for i in self.items if i.status == "Done")
        bad = sum(1 for i in self.items if i.status in ("Failed", "Skipped", "Invalid"))
        cached = is_model_cached(self.settings.rembg_model, Path(self.settings.models_dir))

        self.kpi_total.findChild(QLabel, "KpiVal").setText(str(total))
        self.kpi_done.findChild(QLabel, "KpiVal").setText(str(done))
        self.kpi_failed.findChild(QLabel, "KpiVal").setText(str(bad))
        self.kpi_model.findChild(QLabel, "KpiVal").setText("Cached" if cached else "Fallback / Download")

    def _refresh_history(self) -> None:
        rows = load_export_history()
        self.history_table.setRowCount(len(rows))
        for r_idx, row in enumerate(rows):
            self.history_table.setItem(r_idx, 0, self._ro_item(str(row.get("finished_at", "-"))))
            self.history_table.setItem(r_idx, 1, self._ro_item(str(row.get("total", 0))))
            self.history_table.setItem(r_idx, 2, self._ro_item(str(row.get("succeeded", 0))))
            fail_skip = int(row.get("failed", 0)) + int(row.get("skipped", 0))
            self.history_table.setItem(r_idx, 3, self._ro_item(str(fail_skip)))
            self.history_table.setItem(r_idx, 4, self._ro_item(f"{row.get('format', '-')} / {row.get('resolution', '-')}"))
            self.history_table.setItem(r_idx, 5, self._ro_item(str(row.get("output_dir", "-"))))

    def _open_folder(self, folder: Path) -> None:
        folder.mkdir(parents=True, exist_ok=True)
        if sys.platform == "darwin":
            subprocess.Popen(["open", str(folder)])
        elif os.name == "nt":
            os.startfile(str(folder))  # type: ignore[attr-defined]
        else:
            subprocess.Popen(["xdg-open", str(folder)])
