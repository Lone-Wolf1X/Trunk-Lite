"""Background batch queue worker with Pause, Resume, Cancel, skip-on-error, and logging."""

from __future__ import annotations

import logging
import threading
from datetime import datetime
from pathlib import Path

from PySide6.QtCore import QThread, Signal

from app.config.settings import StudioSettings, append_export_history, logs_dir_path
from app.core.image_importer import ImportedImageItem
from app.core.resizer_exporter import process_single_product_image


class BatchProcessingWorker(QThread):
    """Processes hundreds or thousands of product images sequentially without blocking UI."""

    item_started = Signal(int, str)
    item_finished = Signal(int, str, str, list)  # index, status, message, output_paths
    progress_changed = Signal(int, int, int)  # percent, completed, total
    log_message = Signal(str)
    batch_finished = Signal(dict)

    def __init__(self, items: list[ImportedImageItem], settings: StudioSettings) -> None:
        super().__init__()
        self.items = items
        self.settings = settings
        self._pause_event = threading.Event()
        self._pause_event.set()  # Not paused initially
        self._cancel_requested = False

    def pause(self) -> None:
        self._pause_event.clear()
        self.log_message.emit("Batch paused by user.")

    def resume(self) -> None:
        self._pause_event.set()
        self.log_message.emit("Batch resumed.")

    def cancel(self) -> None:
        self._cancel_requested = True
        self._pause_event.set()
        self.log_message.emit("Cancelling batch after current item...")

    def run(self) -> None:
        total = len(self.items)
        succeeded = 0
        failed = 0
        skipped = 0
        started_at = datetime.now().strftime("%Y-%m-%d %H:%M:%S")
        log_file = logs_dir_path() / f"batch_{datetime.now().strftime('%Y%m%d_%H%M%S')}.log"

        logger = logging.getLogger(f"batch_{id(self)}")
        logger.setLevel(logging.INFO)
        fh = logging.FileHandler(log_file, encoding="utf-8")
        fh.setFormatter(logging.Formatter("%(asctime)s [%(levelname)s] %(message)s"))
        logger.addHandler(fh)

        self.log_message.emit(f"Starting batch of {total} image(s) -> {self.settings.output_dir}")
        logger.info("Batch started: total=%d output=%s", total, self.settings.output_dir)

        try:
            for idx, item in enumerate(self.items):
                self._pause_event.wait()
                if self._cancel_requested:
                    self.log_message.emit("Batch cancelled.")
                    logger.warning("Batch cancelled at item %d/%d", idx + 1, total)
                    break

                if item.status == "Invalid":
                    skipped += 1
                    msg = item.error or "Skipped invalid image"
                    self.item_finished.emit(idx, "Skipped", msg, [])
                    self.log_message.emit(f"[SKIP] {item.filename}: {msg}")
                    logger.warning("SKIP %s: %s", item.source_path, msg)
                    pct = int(((idx + 1) / max(1, total)) * 100)
                    self.progress_changed.emit(pct, idx + 1, total)
                    continue

                self.item_started.emit(idx, item.filename)
                try:
                    saved_paths, engine = process_single_product_image(
                        item.source_path,
                        item.product_name,
                        self.settings,
                    )
                    out_strs = [str(p) for p in saved_paths]
                    succeeded += 1
                    msg = f"Done ({engine})"
                    self.item_finished.emit(idx, "Done", msg, out_strs)
                    self.log_message.emit(f"[OK] {item.filename} -> {item.product_name}/ ({engine})")
                    logger.info("OK %s -> %s (%s)", item.source_path, out_strs, engine)
                except Exception as exc:
                    failed += 1
                    err_msg = str(exc)
                    self.item_finished.emit(idx, "Failed", err_msg, [])
                    self.log_message.emit(f"[FAIL] {item.filename}: {err_msg}")
                    logger.error("FAIL %s: %s", item.source_path, err_msg)

                pct = int(((idx + 1) / max(1, total)) * 100)
                self.progress_changed.emit(pct, idx + 1, total)
        finally:
            logger.removeHandler(fh)
            fh.close()

        summary = {
            "started_at": started_at,
            "finished_at": datetime.now().strftime("%Y-%m-%d %H:%M:%S"),
            "total": total,
            "succeeded": succeeded,
            "failed": failed,
            "skipped": skipped,
            "cancelled": self._cancel_requested,
            "output_dir": self.settings.output_dir,
            "format": self.settings.export_format,
            "resolution": self.settings.resolution_preset,
            "log_file": str(log_file),
        }
        append_export_history(summary)
        self.batch_finished.emit(summary)
