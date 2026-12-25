<?php
declare(strict_types=1);

/**
 * Upload, resize, convert to WebP, and create a square 300x300 thumbnail.
 * Returns ['path' => 'assets/uploads/.../file.webp', 'thumb' => 'assets/uploads/.../file-thumb.webp'].
 */
function upload_and_optimize_image(
    array $file,
    string $subdir = 'products',
    int $maxWidth = 1200,
    int $thumbWidth = 300,
    int $quality = 80
): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload error code: ' . ($file['error'] ?? 'unknown'));
    }
    if (($file['size'] ?? 0) <= 0 || $file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('Image too large (max 5MB).');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime]) || @getimagesize($file['tmp_name']) === false) {
        throw new RuntimeException('Only valid JPG, PNG, or WebP images are allowed.');
    }

    $uploadDir = dirname(__DIR__) . '/assets/uploads/' . $subdir;
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $unique = date('Ymd_His') . '_' . bin2hex(random_bytes(5));

    switch ($mime) {
        case 'image/jpeg':
            $img = @imagecreatefromjpeg($file['tmp_name']);
            if ($img && function_exists('exif_read_data')) {
                $exif = @exif_read_data($file['tmp_name']);
                $ori = (int) ($exif['Orientation'] ?? 1);
                if ($ori === 3) {
                    $img = imagerotate($img, 180, 0);
                } elseif ($ori === 6) {
                    $img = imagerotate($img, -90, 0);
                } elseif ($ori === 8) {
                    $img = imagerotate($img, 90, 0);
                }
            }
            break;
        case 'image/png':
            $img = @imagecreatefrompng($file['tmp_name']);
            break;
        case 'image/webp':
            $img = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file['tmp_name']) : false;
            break;
        default:
            $img = false;
            break;
    }
    if (!$img) {
        throw new RuntimeException('Could not decode image.');
    }

    $w = imagesx($img);
    $h = imagesy($img);
    if ($w > $maxWidth) {
        $newH = max(1, (int) ($h * $maxWidth / $w));
        $resized = imagecreatetruecolor($maxWidth, $newH);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        $trans = imagecolorallocatealpha($resized, 255, 255, 255, 127);
        imagefill($resized, 0, 0, $trans);
        imagecopyresampled($resized, $img, 0, 0, 0, 0, $maxWidth, $newH, $w, $h);
        imagedestroy($img);
        $img = $resized;
    }

    $ext = function_exists('imagewebp') ? 'webp' : 'jpg';
    $mainDest = $uploadDir . '/' . $unique . '.' . $ext;
    if ($ext === 'webp') {
        imagepalettetotruecolor($img);
        imagealphablending($img, true);
        imagesavealpha($img, true);
        imagewebp($img, $mainDest, $quality);
    } else {
        imagejpeg($img, $mainDest, $quality);
    }

    // Square thumbnail
    $tw = imagesx($img);
    $th = imagesy($img);
    $size = min($tw, $th);
    $thumb = imagecreatetruecolor($thumbWidth, $thumbWidth);
    imagealphablending($thumb, false);
    imagesavealpha($thumb, true);
    $tTrans = imagecolorallocatealpha($thumb, 255, 255, 255, 127);
    imagefill($thumb, 0, 0, $tTrans);
    imagecopyresampled(
        $thumb,
        $img,
        0,
        0,
        (int) (($tw - $size) / 2),
        (int) (($th - $size) / 2),
        $thumbWidth,
        $thumbWidth,
        $size,
        $size
    );
    $thumbDest = $uploadDir . '/' . $unique . '-thumb.' . $ext;
    if ($ext === 'webp') {
        imagewebp($thumb, $thumbDest, 75);
    } else {
        imagejpeg($thumb, $thumbDest, 75);
    }

    imagedestroy($img);
    imagedestroy($thumb);

    return [
        'path' => 'assets/uploads/' . $subdir . '/' . $unique . '.' . $ext,
        'thumb' => 'assets/uploads/' . $subdir . '/' . $unique . '-thumb.' . $ext,
    ];
}

function safe_upload_video(array $file, string $subdir = 'campaigns/videos', int $maxBytes = 52428800): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
        return null;
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = ['video/mp4' => 'mp4', 'video/webm' => 'webm'];
    if (!isset($allowed[$mime])) {
        return null;
    }
    $dir = dirname(__DIR__) . '/assets/uploads/' . $subdir;
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
        return null;
    }
    return 'assets/uploads/' . $subdir . '/' . $filename;
}
