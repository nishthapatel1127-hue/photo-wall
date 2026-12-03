<?php
declare(strict_types=1);

const ALLOWED_TYPES = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp'];
const MAX_PIXELS = 25_000_000;
const MAX_EDGE = 1920;

/**
 * Validate an image by content (never by filename) and return it re-encoded as JPEG.
 * Re-encoding drops metadata (including GPS) and any data appended to the file.
 */
function process_image(string $path, int $maxBytes): string
{
    $size = is_file($path) ? filesize($path) : 0;
    if ($size === 0) {
        throw new InvalidArgumentException('The file is empty.');
    }
    if ($size > $maxBytes) {
        throw new InvalidArgumentException('The file is too large.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if (!isset(ALLOWED_TYPES[$mime])) {
        throw new InvalidArgumentException('Only JPEG, PNG and WebP photos are accepted.');
    }
    // Check dimensions before decoding: a tiny file can expand to enormous memory use.
    $info = @getimagesize($path);
    if ($info === false || $info[0] < 1 || $info[1] < 1) {
        throw new InvalidArgumentException('The image is damaged.');
    }
    if ($info[0] * $info[1] > MAX_PIXELS) {
        throw new InvalidArgumentException('The image dimensions are too large (25 megapixels maximum).');
    }
    $source = @(ALLOWED_TYPES[$mime])($path);
    if ($source === false) {
        throw new InvalidArgumentException('The image is damaged.');
    }

    $scale = min(1, MAX_EDGE / max($info[0], $info[1]));
    $width = max(1, (int) round($info[0] * $scale));
    $height = max(1, (int) round($info[1] * $scale));
    $target = imagecreatetruecolor($width, $height);
    imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255)); // flatten transparency
    imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
    unset($source);

    // Phones store rotation in EXIF, which re-encoding removes, so apply it first.
    if ($mime === 'image/jpeg') {
        $angle = [3 => 180, 6 => -90, 8 => 90][jpeg_orientation($path)] ?? 0;
        if ($angle !== 0) {
            $target = imagerotate($target, $angle, 0);
        }
    }

    ob_start();
    imagejpeg($target, null, 85);
    return (string) ob_get_clean();
}

/** Read the EXIF orientation tag without depending on the optional exif extension. */
function jpeg_orientation(string $path): int
{
    $data = (string) file_get_contents($path, false, null, 0, 131072);
    $start = strpos($data, "Exif\0\0");
    if ($start === false) {
        return 1;
    }
    $tiff = substr($data, $start + 6);
    if (strlen($tiff) < 8) {
        return 1;
    }
    $little = str_starts_with($tiff, 'II');
    $u16 = fn (int $o): int => $o + 2 <= strlen($tiff) ? unpack($little ? 'v' : 'n', $tiff, $o)[1] : 0;
    $u32 = fn (int $o): int => $o + 4 <= strlen($tiff) ? unpack($little ? 'V' : 'N', $tiff, $o)[1] : 0;
    $ifd = $u32(4);
    $entries = $u16($ifd);
    for ($i = 0; $i < $entries; $i++) {
        $entry = $ifd + 2 + $i * 12;
        if ($u16($entry) === 0x0112) {
            return $u16($entry + 8);
        }
    }
    return 1;
}
