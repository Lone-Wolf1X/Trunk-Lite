"""Entry point for Next Gen Product Image Studio."""

from __future__ import annotations

import sys
from pathlib import Path

# Allow running directly as `python app/main.py` or `python -m app.main`
ROOT = Path(__file__).resolve().parent.parent
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

from PySide6.QtWidgets import QApplication

from app.config.settings import load_settings
from app.ui.main_window import MainWindow


def main() -> int:
    load_settings()
    app = QApplication(sys.argv)
    app.setApplicationName("Next Gen Product Image Studio")
    win = MainWindow()
    win.show()
    return app.exec()


if __name__ == "__main__":
    raise SystemExit(main())
