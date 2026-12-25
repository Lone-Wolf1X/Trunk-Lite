# Next Gen Product Image Studio (Offline MVP)

Free, offline-first Python desktop application for bulk e-commerce product image processing — no paid APIs, no cloud accounts, and no processing limits.

## Modular Architecture

```text
nextgen_image_studio/
├── app/
│   ├── main.py                    # PySide6 application entry point
│   ├── config/settings.py         # Persistent JSON settings & local U2NET model cache
│   ├── core/
│   │   ├── image_importer.py      # Recursive JPG/PNG/WEBP import, EXIF safety, product grouping
│   │   ├── background_remover.py  # Offline AI background removal (rembg) + OpenCV GrabCut fallback
│   │   ├── resizer_exporter.py    # Padding resize (1K/2K/4K), enhancement, per-product export
│   │   └── batch_worker.py        # QThread batch queue (Pause/Resume/Cancel, skip errors, logs)
│   └── ui/main_window.py          # 8-view desktop GUI (Dashboard -> Settings)
├── tests/test_pipeline.py         # Automated MVP pipeline tests
└── requirements.txt
```

## Installation (macOS / Windows / Linux)

1. Ensure **Python 3.10–3.13** is installed.
2. Create and activate a virtual environment:
   ```bash
   cd nextgen_image_studio
   python3 -m venv .venv
   source .venv/bin/activate        # macOS / Linux
   # .venv\Scripts\activate         # Windows
   ```
3. Install dependencies (on macOS Intel/Python 3.13, prefer prebuilt binary wheels to avoid building OpenCV/LLVM from source):
   ```bash
   pip install --only-binary=:all: -r requirements.txt
   ```
   *(If `rembg` requests a newer `numpy` constraint on Python 3.13 x86_64 than `numba` allows, install core wheels with `--only-binary=:all:` and `pip install --no-deps rembg`, as already configured in `.venv`.)*
4. Launch the desktop app:
   ```bash
   python app/main.py
   ```

## First-Time Offline AI Model Setup

- Open **Settings** inside the app and click **"Download Selected AI Model Once (for Offline Use)"** (downloads `u2net` or `isnet-general-use` into `~/.nextgen_image_studio/models/`).
- After that one-time download, background removal runs **100% offline** forever. If a model hasn't been downloaded yet, the app automatically falls back to OpenCV GrabCut so it never crashes offline.

## Running Automated Tests

```bash
pytest -v
```
