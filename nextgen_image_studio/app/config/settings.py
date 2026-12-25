"""Persistent offline settings, paths, and model cache configuration."""

from __future__ import annotations

import json
import os
from dataclasses import asdict, dataclass, field
from pathlib import Path
from typing import Any

SUPPORTED_EXTENSIONS = {".jpg", ".jpeg", ".png", ".webp"}

RESOLUTION_PRESETS: dict[str, tuple[int, int]] = {
    "1000x1000 (E-Commerce Standard)": (1000, 1000),
    "1500x1500 (TRUNK High-Res)": (1500, 1500),
    "2048x2048 (2K Square)": (2048, 2048),
    "3840x3840 (4K Square)": (3840, 3840),
    "1200x1500 (Portrait 4:5)": (1200, 1500),
}

REMBG_MODELS = [
    "u2net",
    "isnet-general-use",
    "u2netp",
]


def app_data_dir() -> Path:
    """Return local writable directory for settings, model cache, and logs."""
    override = os.environ.get("NEXTGEN_STUDIO_HOME", "").strip()
    if override:
        root = Path(override).expanduser()
        root.mkdir(parents=True, exist_ok=True)
        return root
    root = Path.home() / ".nextgen_image_studio"
    try:
        root.mkdir(parents=True, exist_ok=True)
        return root
    except OSError:
        fallback = Path(__file__).resolve().parents[2] / ".studio_data"
        fallback.mkdir(parents=True, exist_ok=True)
        return fallback


def configure_local_model_env(models_dir: Path | None = None) -> Path:
    """Point rembg/U2NET cache to a persistent local folder so models are downloaded once."""
    target = models_dir or (app_data_dir() / "models")
    target.mkdir(parents=True, exist_ok=True)
    os.environ["U2NET_HOME"] = str(target)
    return target


@dataclass
class StudioSettings:
    output_dir: str = field(default_factory=lambda: str(Path.home() / "Pictures" / "NextGen_Image_Studio_Output"))
    models_dir: str = field(default_factory=lambda: str(app_data_dir() / "models"))
    export_format: str = "JPG"
    resolution_preset: str = "1500x1500 (TRUNK High-Res)"
    custom_width: int = 1500
    custom_height: int = 1500
    quality: int = 90
    padding_percent: int = 8
    bg_mode: str = "white"  # "white", "transparent", "both"
    rembg_model: str = "u2net"
    alpha_matting: bool = False
    sharpness_factor: float = 1.08
    contrast_factor: float = 1.03
    brightness_factor: float = 1.0
    create_product_folders: bool = True
    use_ai_bg_removal: bool = True

    def target_size(self) -> tuple[int, int]:
        if self.resolution_preset in RESOLUTION_PRESETS:
            return RESOLUTION_PRESETS[self.resolution_preset]
        return (max(100, int(self.custom_width)), max(100, int(self.custom_height)))


def settings_file_path() -> Path:
    return app_data_dir() / "settings.json"


def history_file_path() -> Path:
    return app_data_dir() / "export_history.json"


def logs_dir_path() -> Path:
    p = app_data_dir() / "logs"
    p.mkdir(parents=True, exist_ok=True)
    return p


def load_settings() -> StudioSettings:
    path = settings_file_path()
    if path.is_file():
        try:
            raw = json.loads(path.read_text(encoding="utf-8"))
            defaults = asdict(StudioSettings())
            defaults.update({k: v for k, v in raw.items() if k in defaults})
            s = StudioSettings(**defaults)
            configure_local_model_env(Path(s.models_dir))
            return s
        except Exception:
            pass
    s = StudioSettings()
    configure_local_model_env(Path(s.models_dir))
    return s


def save_settings(settings: StudioSettings) -> None:
    configure_local_model_env(Path(settings.models_dir))
    settings_file_path().write_text(json.dumps(asdict(settings), indent=2), encoding="utf-8")


def load_export_history() -> list[dict[str, Any]]:
    path = history_file_path()
    if not path.is_file():
        return []
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
        return data if isinstance(data, list) else []
    except Exception:
        return []


def append_export_history(entry: dict[str, Any]) -> None:
    items = load_export_history()
    items.insert(0, entry)
    history_file_path().write_text(json.dumps(items[:200], indent=2), encoding="utf-8")
