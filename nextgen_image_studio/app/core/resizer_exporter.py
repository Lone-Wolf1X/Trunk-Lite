"""Product-safe enhancement, resizing with padding, and multi-format export."""

from __future__ import annotations

from pathlib import Path

from PIL import Image, ImageEnhance

from app.config.settings import StudioSettings
from app.core.background_remover import composite_on_white, remove_background
from app.core.image_importer import load_oriented_rgb_or_rgba


def enhance_without_color_shift(
    image: Image.Image,
    sharpness: float = 1.0,
    contrast: float = 1.0,
    brightness: float = 1.0,
) -> Image.Image:
    """
    Apply conservative clarity/contrast/brightness tweaks without shifting true product hues.
    Preserves alpha channel if input is RGBA.
    """
    has_alpha = image.mode == "RGBA"
    alpha = image.split()[3] if has_alpha else None
    work = image.convert("RGB")

    if abs(brightness - 1.0) > 0.005:
        work = ImageEnhance.Brightness(work).enhance(max(0.5, min(1.5, brightness)))
    if abs(contrast - 1.0) > 0.005:
        work = ImageEnhance.Contrast(work).enhance(max(0.5, min(1.5, contrast)))
    if abs(sharpness - 1.0) > 0.005:
        work = ImageEnhance.Sharpness(work).enhance(max(0.5, min(2.0, sharpness)))

    if has_alpha and alpha is not None:
        out = work.convert("RGBA")
        out.putalpha(alpha)
        return out
    return work


def trim_transparent_bounds(rgba: Image.Image, threshold: int = 8) -> Image.Image:
    """Crop excess empty transparent margin while keeping all product pixels intact."""
    alpha = rgba.split()[3]
    mask = alpha.point(lambda p: 255 if p > threshold else 0)
    bbox = mask.getbbox()
    if bbox:
        return rgba.crop(bbox)
    return rgba


def resize_with_padding(
    image: Image.Image,
    target_size: tuple[int, int],
    padding_percent: int = 8,
    transparent_canvas: bool = False,
) -> Image.Image:
    """
    Resize product image proportionally to fit inside target_size with even padding,
    never cropping edges or distorting aspect ratio.
    """
    tw, th = target_size
    pad_frac = max(0, min(30, padding_percent)) / 100.0
    avail_w = max(16, int(tw * (1.0 - 2 * pad_frac)))
    avail_h = max(16, int(th * (1.0 - 2 * pad_frac)))

    work = trim_transparent_bounds(image) if image.mode == "RGBA" else image
    src_w, src_h = work.size
    if src_w <= 0 or src_h <= 0:
        raise ValueError("Invalid image dimensions")

    scale = min(avail_w / src_w, avail_h / src_h)
    new_w = max(1, int(round(src_w * scale)))
    new_h = max(1, int(round(src_h * scale)))
    resized = work.resize((new_w, new_h), Image.Resampling.LANCZOS)

    offset_x = (tw - new_w) // 2
    offset_y = (th - new_h) // 2

    if transparent_canvas:
        canvas = Image.new("RGBA", (tw, th), (255, 255, 255, 0))
        rgba_resized = resized.convert("RGBA")
        canvas.paste(rgba_resized, (offset_x, offset_y), rgba_resized)
        return canvas

    canvas = Image.new("RGB", (tw, th), (255, 255, 255))
    if resized.mode == "RGBA":
        canvas.paste(resized, (offset_x, offset_y), resized)
    else:
        canvas.paste(resized.convert("RGB"), (offset_x, offset_y))
    return canvas


def save_image_file(image: Image.Image, dest_path: Path, fmt: str, quality: int) -> Path:
    """Save image safely in JPG, PNG, or WEBP without touching originals."""
    dest_path.parent.mkdir(parents=True, exist_ok=True)
    fmt_up = fmt.upper()
    q = max(50, min(100, int(quality)))

    if fmt_up in ("JPG", "JPEG"):
        rgb = composite_on_white(image) if image.mode == "RGBA" else image.convert("RGB")
        rgb.save(dest_path, format="JPEG", quality=q, optimize=True)
    elif fmt_up == "PNG":
        image.save(dest_path, format="PNG", optimize=True)
    elif fmt_up == "WEBP":
        image.save(dest_path, format="WEBP", quality=q, method=4)
    else:
        raise ValueError(f"Unsupported export format: {fmt}")
    return dest_path


def process_single_product_image(
    source_path: Path,
    product_name: str,
    settings: StudioSettings,
) -> tuple[list[Path], str]:
    """
    Full MVP pipeline for one image:
      1. Read-only EXIF-oriented load
      2. AI background removal (if enabled)
      3. Conservative enhancement (without hue shift)
      4. Resize with padding
      5. Export white / transparent / both into product subfolder
    """
    src = load_oriented_rgb_or_rgba(source_path)
    engine = "direct"

    if settings.use_ai_bg_removal:
        cutout, engine = remove_background(
            src,
            model_name=settings.rembg_model,
            models_dir=Path(settings.models_dir),
            alpha_matting=settings.alpha_matting,
        )
    else:
        cutout = src

    enhanced = enhance_without_color_shift(
        cutout,
        sharpness=settings.sharpness_factor,
        contrast=settings.contrast_factor,
        brightness=settings.brightness_factor,
    )

    out_root = Path(settings.output_dir)
    dest_dir = (out_root / product_name) if settings.create_product_folders else out_root
    dest_dir.mkdir(parents=True, exist_ok=True)

    stem = source_path.stem
    target_size = settings.target_size()
    fmt = settings.export_format.upper()
    ext = "jpg" if fmt in ("JPG", "JPEG") else fmt.lower()
    saved_paths: list[Path] = []

    if settings.bg_mode in ("white", "both"):
        white_img = resize_with_padding(
            enhanced,
            target_size=target_size,
            padding_percent=settings.padding_percent,
            transparent_canvas=False,
        )
        suffix = "_white" if settings.bg_mode == "both" else ""
        out_file = _unique_output_path(dest_dir / f"{stem}{suffix}.{ext}", source_path)
        saved_paths.append(save_image_file(white_img, out_file, fmt, settings.quality))

    if settings.bg_mode in ("transparent", "both"):
        trans_fmt = "PNG" if fmt in ("JPG", "JPEG") else fmt
        trans_ext = "png" if trans_fmt == "PNG" else ext
        trans_img = resize_with_padding(
            enhanced.convert("RGBA"),
            target_size=target_size,
            padding_percent=settings.padding_percent,
            transparent_canvas=True,
        )
        out_file = _unique_output_path(dest_dir / f"{stem}_transparent.{trans_ext}", source_path)
        saved_paths.append(save_image_file(trans_img, out_file, trans_fmt, settings.quality))

    return saved_paths, engine


def _unique_output_path(candidate: Path, source_path: Path) -> Path:
    """Guarantee original photograph is never overwritten even if output_dir == source_dir."""
    if candidate.resolve() == source_path.resolve():
        return candidate.with_name(f"{candidate.stem}_studio{candidate.suffix}")
    return candidate
