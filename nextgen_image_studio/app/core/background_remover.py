"""Offline AI background removal (rembg) with OpenCV edge-preserving fallback."""

from __future__ import annotations

import logging
from pathlib import Path
from typing import Any

import cv2
import numpy as np
from PIL import Image

from app.config.settings import configure_local_model_env

logger = logging.getLogger(__name__)

_SESSION_CACHE: dict[str, Any] = {}


def is_model_cached(model_name: str, models_dir: Path | None = None) -> bool:
    """Check whether the ONNX model is already cached locally."""
    cache_dir = configure_local_model_env(models_dir)
    return (cache_dir / f"{model_name}.onnx").is_file()


def preload_rembg_model(model_name: str = "u2net", models_dir: Path | None = None) -> Path:
    """Download/load the rembg ONNX session once and cache it locally."""
    cache_dir = configure_local_model_env(models_dir)
    from rembg import new_session  # Lazy import so GUI starts instantly

    if model_name not in _SESSION_CACHE:
        _SESSION_CACHE[model_name] = new_session(model_name)
    return cache_dir / f"{model_name}.onnx"


def remove_background(
    image: Image.Image,
    model_name: str = "u2net",
    models_dir: Path | None = None,
    alpha_matting: bool = False,
    allow_cv_fallback: bool = True,
) -> tuple[Image.Image, str]:
    """
    Remove background from a PIL image returning (RGBA_cutout, engine_used).
    Preserves product edges and details without altering colors.
    """
    configure_local_model_env(models_dir)
    try:
        from rembg import new_session, remove

        if model_name not in _SESSION_CACHE:
            _SESSION_CACHE[model_name] = new_session(model_name)

        kwargs: dict[str, Any] = {"session": _SESSION_CACHE[model_name]}
        if alpha_matting:
            kwargs.update(
                {
                    "alpha_matting": True,
                    "alpha_matting_foreground_threshold": 240,
                    "alpha_matting_background_threshold": 10,
                    "alpha_matting_erode_size": 8,
                }
            )
        result = remove(image, **kwargs)
        rgba = result.convert("RGBA") if result.mode != "RGBA" else result
        return _clean_alpha_halo(rgba), f"rembg:{model_name}"
    except Exception as exc:
        logger.warning("rembg failed (%s); checking fallback", exc)
        if not allow_cv_fallback:
            raise RuntimeError(f"AI background removal failed: {exc}") from exc
        return _opencv_grabcut_fallback(image), "opencv-grabcut-fallback"


def _clean_alpha_halo(rgba: Image.Image) -> Image.Image:
    """Apply gentle morphological smoothing on the alpha mask to keep clean edges."""
    arr = np.array(rgba)
    alpha = arr[:, :, 3]
    kernel = np.ones((3, 3), np.uint8)
    alpha_clean = cv2.morphologyEx(alpha, cv2.MORPH_OPEN, kernel, iterations=1)
    alpha_blur = cv2.GaussianBlur(alpha_clean, (3, 3), 0)
    # Preserve solid interior while smoothing outer boundary
    arr[:, :, 3] = np.where(alpha > 235, alpha, alpha_blur)
    return Image.fromarray(arr, mode="RGBA")


def _opencv_grabcut_fallback(image: Image.Image) -> Image.Image:
    """Offline fallback using OpenCV GrabCut when AI model isn't cached yet."""
    rgb = np.array(image.convert("RGB"))
    h, w = rgb.shape[:2]
    mask = np.zeros((h, w), np.uint8)
    bgd_model = np.zeros((1, 65), np.float64)
    fgd_model = np.zeros((1, 65), np.float64)

    margin_x = max(2, int(w * 0.05))
    margin_y = max(2, int(h * 0.05))
    rect = (margin_x, margin_y, max(4, w - 2 * margin_x), max(4, h - 2 * margin_y))

    cv2.grabCut(rgb, mask, rect, bgd_model, fgd_model, 4, cv2.GC_INIT_WITH_RECT)
    fg_mask = np.where((mask == cv2.GC_FGD) | (mask == cv2.GC_PR_FGD), 255, 0).astype(np.uint8)
    fg_mask = cv2.GaussianBlur(fg_mask, (5, 5), 0)

    rgba = np.dstack((rgb, fg_mask))
    return Image.fromarray(rgba, mode="RGBA")


def composite_on_white(rgba: Image.Image) -> Image.Image:
    """Composite transparent cutout cleanly onto pure #FFFFFF white background."""
    rgba_img = rgba.convert("RGBA")
    bg = Image.new("RGBA", rgba_img.size, (255, 255, 255, 255))
    composed = Image.alpha_composite(bg, rgba_img)
    return composed.convert("RGB")
