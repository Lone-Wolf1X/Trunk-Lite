"""Automated tests for Next Gen Product Image Studio MVP pipeline."""

from __future__ import annotations

import hashlib
from pathlib import Path

from PIL import Image, ImageDraw

from app.config.settings import StudioSettings
from app.core.background_remover import composite_on_white, remove_background
from app.core.image_importer import scan_paths
from app.core.resizer_exporter import process_single_product_image, resize_with_padding


def _make_sample_product_image(path: Path, size: tuple[int, int] = (400, 300)) -> bytes:
    img = Image.new("RGB", size, (235, 238, 240))
    draw = ImageDraw.Draw(img)
    draw.rectangle([110, 60, 290, 240], fill=(46, 139, 87))
    img.save(path, format="JPEG", quality=92)
    return path.read_bytes()


def test_scan_paths_imports_and_groups_safely(tmp_path: Path) -> None:
    folder = tmp_path / "inputs" / "rose_mist"
    folder.mkdir(parents=True)
    p1 = folder / "rose_mist_1.jpg"
    p2 = folder / "rose_mist_2.png"
    corrupt = folder / "broken.webp"

    _make_sample_product_image(p1)
    Image.new("RGBA", (200, 200), (20, 120, 90, 255)).save(p2)
    corrupt.write_bytes(b"not-an-image")

    items = scan_paths([tmp_path / "inputs"])
    assert len(items) == 3
    by_name = {it.filename: it for it in items}
    assert by_name["rose_mist_1.jpg"].status == "Queued"
    assert by_name["rose_mist_1.jpg"].width == 400
    assert by_name["broken.webp"].status == "Invalid"


def test_background_removal_fallback_and_white_composite(tmp_path: Path) -> None:
    src_path = tmp_path / "item.jpg"
    _make_sample_product_image(src_path)
    src = Image.open(src_path)

    cutout, engine = remove_background(
        src,
        model_name="nonexistent-offline-model",
        models_dir=tmp_path / "empty_models",
        allow_cv_fallback=True,
    )
    assert cutout.mode == "RGBA"
    assert engine == "opencv-grabcut-fallback"

    white = composite_on_white(cutout)
    assert white.mode == "RGB"
    assert white.getpixel((2, 2)) == (255, 255, 255)


def test_resize_with_padding_and_export_preserves_original(tmp_path: Path) -> None:
    src_dir = tmp_path / "originals"
    src_dir.mkdir()
    src_path = src_dir / "watch_1.jpg"
    orig_bytes = _make_sample_product_image(src_path, (500, 250))
    orig_sha = hashlib.sha256(orig_bytes).hexdigest()

    out_dir = tmp_path / "exports"
    settings = StudioSettings(
        output_dir=str(out_dir),
        models_dir=str(tmp_path / "models"),
        export_format="WEBP",
        resolution_preset="1000x1000 (E-Commerce Standard)",
        bg_mode="both",
        use_ai_bg_removal=False,
        create_product_folders=True,
    )

    saved, _ = process_single_product_image(src_path, "watch", settings)
    assert len(saved) == 2
    assert (out_dir / "watch" / "watch_1_white.webp").is_file()
    assert (out_dir / "watch" / "watch_1_transparent.webp").is_file()

    with Image.open(out_dir / "watch" / "watch_1_white.webp") as out_img:
        assert out_img.size == (1000, 1000)

    # Original file must stay completely untouched
    assert hashlib.sha256(src_path.read_bytes()).hexdigest() == orig_sha


def test_resize_with_padding_preserves_aspect_ratio() -> None:
    rgba = Image.new("RGBA", (400, 200), (20, 90, 60, 255))
    out = resize_with_padding(rgba, (1000, 1000), padding_percent=10, transparent_canvas=True)
    assert out.size == (1000, 1000)
    assert out.mode == "RGBA"
    # Corner pixel should remain transparent padding
    assert out.getpixel((5, 5))[3] == 0
