"""Bulk image import, folder discovery, product grouping, and safe preview loading."""

from __future__ import annotations

import re
from dataclasses import dataclass
from pathlib import Path

from PIL import Image, ImageOps

from app.config.settings import SUPPORTED_EXTENSIONS


@dataclass
class ImportedImageItem:
    source_path: Path
    product_name: str
    filename: str
    file_size_bytes: int
    width: int = 0
    height: int = 0
    status: str = "Queued"
    error: str = ""
    output_paths: list[str] | None = None


def infer_product_name(path: Path, root_folder: Path | None = None) -> str:
    """Derive clean per-product folder name without modifying originals."""
    if root_folder is not None:
        try:
            rel = path.relative_to(root_folder)
            if len(rel.parts) > 1:
                return _sanitize_folder_name(rel.parts[0])
        except ValueError:
            pass
    stem = path.stem
    # Strip trailing shot numbers like _1, -02, (1) so multi-angle shots group together
    grouped = re.sub(r"[\s_-]*(\(\d+\)|\d{1,2})$", "", stem).strip()
    return _sanitize_folder_name(grouped or stem)


def _sanitize_folder_name(name: str) -> str:
    cleaned = re.sub(r'[<>:"/\\|?*]+', "_", name).strip(" .")
    return cleaned or "product"


def scan_paths(paths: list[Path]) -> list[ImportedImageItem]:
    """Collect valid image files from individual files and/or folders recursively."""
    items: list[ImportedImageItem] = []
    seen: set[Path] = set()

    for raw in paths:
        p = raw.resolve()
        if not p.exists():
            continue
        if p.is_file():
            if p.suffix.lower() in SUPPORTED_EXTENSIONS and p not in seen:
                seen.add(p)
                items.append(_inspect_file(p, None))
        elif p.is_dir():
            for child in sorted(p.rglob("*")):
                if child.is_file() and child.suffix.lower() in SUPPORTED_EXTENSIONS:
                    rc = child.resolve()
                    if rc not in seen:
                        seen.add(rc)
                        items.append(_inspect_file(rc, p))
    return items


def _inspect_file(path: Path, root_folder: Path | None) -> ImportedImageItem:
    size_bytes = path.stat().st_size if path.exists() else 0
    item = ImportedImageItem(
        source_path=path,
        product_name=infer_product_name(path, root_folder),
        filename=path.name,
        file_size_bytes=size_bytes,
    )
    try:
        with Image.open(path) as img:
            transposed = ImageOps.exif_transpose(img)
            item.width, item.height = transposed.size
    except Exception as exc:
        item.status = "Invalid"
        item.error = f"Unreadable image: {exc}"
    return item


def load_oriented_rgb_or_rgba(path: Path) -> Image.Image:
    """Open an image read-only and apply EXIF orientation without modifying the source."""
    with Image.open(path) as img:
        oriented = ImageOps.exif_transpose(img)
        if oriented.mode in ("RGBA", "LA") or (oriented.mode == "P" and "transparency" in oriented.info):
            return oriented.convert("RGBA")
        return oriented.convert("RGB")
