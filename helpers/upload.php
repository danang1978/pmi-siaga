<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

/**
 * Upload file aman dengan validasi finfo MIME type, nama file acak,
 * dan kompresi GD opsional untuk foto presensi / laporan.
 */
function upload_file(
    array $file,
    string $subDir,
    array $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'],
    int $maxBytes = 5242880,
    bool $compressImage = false,
    int $maxWidth = 1280,
    int $quality = 75
): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'error' => 'Gagal mengunggah file (kode error: ' . ($file['error'] ?? -1) . ').'];
    }

    if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > $maxBytes) {
        $mb = round($maxBytes / 1048576, 1);
        return ['ok' => false, 'path' => null, 'error' => "Ukuran file melebihi batas maksimal {$mb} MB."];
    }

    $tmpPath = $file['tmp_name'] ?? '';
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'path' => null, 'error' => 'Sumber file upload tidak valid.'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $tmpPath) : false;
    if ($finfo) {
        finfo_close($finfo);
    }

    if (!$mime || !in_array($mime, $allowedMimes, true)) {
        return ['ok' => false, 'path' => null, 'error' => 'Tipe file tidak diizinkan (' . ($mime ?: 'unknown') . ').'];
    }

    $subDir = trim($subDir, '/');
    $targetDir = BASE_PATH . '/public/uploads/' . $subDir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
        return ['ok' => false, 'path' => null, 'error' => 'Gagal membuat direktori penyimpanan.'];
    }

    $extMap = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
        'application/pdf' => 'pdf',
    ];
    $ext = $extMap[$mime] ?? 'bin';
    $randomName = bin2hex(random_bytes(16));

    // Kompresi GD untuk gambar jika diminta dan bukan PDF
    if ($compressImage && str_starts_with($mime, 'image/') && extension_loaded('gd')) {
        $srcImg = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmpPath),
            'image/png'  => @imagecreatefrompng($tmpPath),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpPath) : false,
            default      => false,
        };

        if ($srcImg !== false) {
            $origW = imagesx($srcImg);
            $origH = imagesy($srcImg);
            $newW = $origW;
            $newH = $origH;

            if ($origW > $maxWidth && $origW > 0) {
                $newW = $maxWidth;
                $newH = (int) round(($origH / $origW) * $maxWidth);
            }

            $dstImg = imagecreatetruecolor($newW, $newH);
            $white = imagecolorallocate($dstImg, 255, 255, 255);
            imagefill($dstImg, 0, 0, $white);
            imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $newW, $newH, $origW, $origH);

            $fileName = $randomName . '.jpg';
            $destPath = $targetDir . '/' . $fileName;
            $saved = imagejpeg($dstImg, $destPath, $quality);
            imagedestroy($srcImg);
            imagedestroy($dstImg);

            if ($saved) {
                return ['ok' => true, 'path' => 'uploads/' . $subDir . '/' . $fileName, 'error' => null];
            }
        }
    }

    $fileName = $randomName . '.' . $ext;
    $destPath = $targetDir . '/' . $fileName;
    if (!move_uploaded_file($tmpPath, $destPath)) {
        return ['ok' => false, 'path' => null, 'error' => 'Gagal memindahkan file ke penyimpanan.'];
    }

    return ['ok' => true, 'path' => 'uploads/' . $subDir . '/' . $fileName, 'error' => null];
}
