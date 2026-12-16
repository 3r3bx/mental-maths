<?php
declare(strict_types=1);
defined('WV') or exit;

const WV_IMAGE_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/gif'  => 'gif',
    'image/avif' => 'avif',
];

/** Turn PHP's $_FILES['x'] (single or multiple) into a list of files. */
function uploaded_files(string $key): array
{
    if (empty($_FILES[$key])) {
        return [];
    }
    $f = $_FILES[$key];
    if (!is_array($f['name'])) {
        return [$f];
    }
    $out = [];
    foreach ($f['name'] as $i => $name) {
        $out[] = [
            'name'     => $name,
            'type'     => $f['type'][$i],
            'tmp_name' => $f['tmp_name'][$i],
            'error'    => $f['error'][$i],
            'size'     => $f['size'][$i],
        ];
    }
    return $out;
}

/**
 * Save the uploaded photos to the database for one watch.
 * Returns a list of problems, one per file that could not be saved.
 */
function save_uploaded_images(int $watchId, array $files, string $caption = ''): array
{
    $errors = [];
    $max = (int)config()['max_image_mb'] * 1024 * 1024;
    foreach ($files as $f) {
        if ($f['error'] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $name = basename((string)$f['name']);
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
            $errors[] = "$name is bigger than the server allows (" . ini_get('upload_max_filesize') . ').';
            continue;
        }
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            $errors[] = "$name did not upload completely. Try again.";
            continue;
        }
        if ($f['size'] > $max) {
            $errors[] = "$name is over " . config()['max_image_mb'] . ' MB.';
            continue;
        }
        $err = store_image($watchId, (string)file_get_contents($f['tmp_name']), $name, $caption, $f['tmp_name']);
        if ($err !== null) {
            $errors[] = $err;
        }
    }
    return $errors;
}

/**
 * Store one image (raw bytes) for a watch, with a display copy and a thumbnail.
 * Returns null on success or a message on failure.
 */
function store_image(int $watchId, string $bytes, string $filename, string $caption = '', ?string $path = null, ?array $meta = null): ?string
{
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: '';
    if (!isset(WV_IMAGE_TYPES[$mime])) {
        $hint = in_array($mime, ['image/heic', 'image/heif'], true)
            ? ' iPhone HEIC photos: set Camera → Formats → Most Compatible, or share the photo as JPEG.'
            : '';
        return "$filename is not a photo this app can store (JPEG, PNG, WebP, GIF or AVIF).$hint";
    }
    $size = @getimagesizefromstring($bytes);
    $w = $size ? (int)$size[0] : null;
    $h = $size ? (int)$size[1] : null;
    if ($size && exif_orientation($bytes, $mime, $path) >= 5) {
        [$w, $h] = [$h, $w]; // stored sideways; record the size as it is seen
    }

    [$medium, $thumb] = make_derivatives($bytes, $mime, $path);

    $hasPrimary = (int)val('SELECT COUNT(*) FROM watch_images WHERE watch_id = ? AND is_primary = 1', [$watchId]);
    $primary = $meta !== null ? (int)!empty($meta['is_primary']) : ($hasPrimary ? 0 : 1);
    if ($primary && $hasPrimary) {
        $primary = 0;
    }
    $sort = $meta['sort'] ?? ((int)val('SELECT COALESCE(MAX(sort), 0) FROM watch_images WHERE watch_id = ?', [$watchId]) + 1);

    $st = db()->prepare('INSERT INTO watch_images
        (watch_id, caption, filename, mime, width, height, bytes, is_primary, sort, created_at, data, medium, thumb)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $st->bindValue(1, $watchId, PDO::PARAM_INT);
    $st->bindValue(2, $caption !== '' ? mb_substr($caption, 0, 255) : null);
    $st->bindValue(3, mb_substr($filename, 0, 255));
    $st->bindValue(4, $mime);
    $st->bindValue(5, $w, $w === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $st->bindValue(6, $h, $h === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $st->bindValue(7, strlen($bytes), PDO::PARAM_INT);
    $st->bindValue(8, $primary, PDO::PARAM_INT);
    $st->bindValue(9, (int)$sort, PDO::PARAM_INT);
    $st->bindValue(10, $meta['created_at'] ?? now());
    $st->bindValue(11, $bytes, PDO::PARAM_LOB);
    $st->bindValue(12, $medium, $medium === null ? PDO::PARAM_NULL : PDO::PARAM_LOB);
    $st->bindValue(13, $thumb, $thumb === null ? PDO::PARAM_NULL : PDO::PARAM_LOB);
    try {
        $st->execute();
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'max_allowed_packet')) {
            return "$filename is bigger than the MySQL server accepts (its max_allowed_packet setting).";
        }
        throw $e;
    }
    touch_watch($watchId);
    return null;
}

/**
 * Make a display copy and a thumbnail as JPEGs, turned upright.
 * Returns [medium, thumb]; either is null when the original is small enough
 * or when the server can't process the image (the original is used instead).
 */
function make_derivatives(string $bytes, string $mime, ?string $path): array
{
    if (!function_exists('imagecreatefromstring') || $mime === 'image/gif') {
        return [null, null];
    }
    $size = @getimagesizefromstring($bytes);
    if (!$size) {
        return [null, null];
    }
    // A decoded image takes about 5 bytes a pixel. Don't try what memory can't hold.
    $need = (int)($size[0] * $size[1] * 5) + 32 * 1024 * 1024;
    $limit = ini_bytes('memory_limit');
    if ($limit > 0 && $limit < $need + memory_get_usage()) {
        @ini_set('memory_limit', (string)max($need + memory_get_usage(), 256 * 1024 * 1024));
        $limit = ini_bytes('memory_limit');
        if ($limit > 0 && $limit < $need + memory_get_usage()) {
            return [null, null];
        }
    }
    $src = @imagecreatefromstring($bytes);
    if (!$src) {
        return [null, null];
    }
    $turned = exif_orientation($bytes, $mime, $path) > 1;
    $src = upright($src, $bytes, $mime, $path);
    $c = config();
    $longest = max($size[0], $size[1]);
    // An original that is already small and upright serves as its own display copy.
    $medium = ($longest > (int)$c['medium_px'] || $turned) ? resize_jpeg($src, (int)$c['medium_px'], 84) : null;
    $thumb = ($longest > (int)$c['thumb_px'] || $turned) ? resize_jpeg($src, (int)$c['thumb_px'], 80) : null;
    imagedestroy($src);
    return [$medium, $thumb];
}

/** The EXIF orientation of a JPEG (1 = upright; 6 and 8 = on its side). */
function exif_orientation(string $bytes, string $mime, ?string $path): int
{
    if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
        return 1;
    }
    $exif = @exif_read_data($path ?? ('data://image/jpeg;base64,' . base64_encode($bytes)));
    return (int)($exif['Orientation'] ?? 1);
}

function upright(GdImage $img, string $bytes, string $mime, ?string $path): GdImage
{
    $o = exif_orientation($bytes, $mime, $path);
    $rotate = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
    if ($rotate) {
        $r = imagerotate($img, $rotate, 0);
        if ($r) {
            imagedestroy($img);
            $img = $r;
        }
    }
    return $img;
}

function resize_jpeg(GdImage $src, int $max, int $quality): ?string
{
    $w = imagesx($src);
    $h = imagesy($src);
    $scale = min(1, $max / max($w, $h));
    $nw = max(1, (int)round($w * $scale));
    $nh = max(1, (int)round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // flatten transparency onto white
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    ob_start();
    imageinterlace($dst, true);
    imagejpeg($dst, null, $quality);
    imagedestroy($dst);
    return ob_get_clean() ?: null;
}

/** Send an image straight from the database. $size: thumb, medium or full. */
function serve_image(): void
{
    $id = (int)($_GET['id'] ?? 0);
    $size = (string)($_GET['s'] ?? 'medium');
    $meta = one('SELECT id, mime, filename, bytes, created_at FROM watch_images WHERE id = ?', [$id]);
    if (!$meta) {
        http_response_code(404);
        exit;
    }
    $order = ['thumb' => ['thumb', 'medium', 'data'], 'medium' => ['medium', 'data'], 'full' => ['data']][$size] ?? ['data'];
    $data = null;
    $col = 'data';
    foreach ($order as $col) {
        $data = val("SELECT $col FROM watch_images WHERE id = ?", [$id]);
        if ($data !== null) {
            break;
        }
    }
    if (is_resource($data)) {
        $data = stream_get_contents($data);
    }
    $etag = '"wv' . $id . '-' . $col . '-' . $meta['bytes'] . '"';
    header('Cache-Control: private, max-age=31536000, immutable');
    header('ETag: ' . $etag);
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
        http_response_code(304);
        exit;
    }
    header('Content-Type: ' . ($col === 'data' ? $meta['mime'] : 'image/jpeg'));
    header('Content-Length: ' . strlen((string)$data));
    header('X-Content-Type-Options: nosniff');
    if ($col === 'data') {
        $disp = !empty($_GET['dl']) ? 'attachment' : 'inline';
        $fname = $meta['filename'] ?: ('watch-photo-' . $id . '.' . WV_IMAGE_TYPES[$meta['mime']]);
        header("Content-Disposition: $disp; filename=\"" . str_replace(['"', "\r", "\n"], '', $fname) . '"');
    }
    echo $data;
}
