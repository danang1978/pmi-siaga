<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

function generate_qr_base64(string $text, int $size = 180): string
{
    if (!class_exists(\Endroid\QrCode\QrCode::class)) {
        // Fallback SVG placeholder jika composer install belum dijalankan
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '"><rect width="100%" height="100%" fill="#f8fafc" stroke="#cbd5e1"/><text x="50%" y="48%" text-anchor="middle" font-size="11" fill="#475569">QR Code</text><text x="50%" y="62%" text-anchor="middle" font-size="9" fill="#94a3b8">Install Composer</text></svg>';
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    $qr = new \Endroid\QrCode\QrCode(
        data: $text,
        errorCorrectionLevel: \Endroid\QrCode\ErrorCorrectionLevel::High,
        size: $size,
        margin: 6
    );
    $writer = new \Endroid\QrCode\Writer\PngWriter();
    return $writer->write($qr)->getDataUri();
}

function render_pdf_from_html(string $html, string $filename, bool $download = false, string $orientation = 'portrait'): void
{
    if (!class_exists(\Dompdf\Dompdf::class)) {
        http_response_code(500);
        exit('Library DomPDF belum terpasang. Jalankan "composer install" terlebih dahulu.');
    }

    $fontCache = BASE_PATH . '/storage/dompdf_fonts';
    if (!is_dir($fontCache)) {
        @mkdir($fontCache, 0775, true);
    }

    $options = new \Dompdf\Options();
    $options->set('isRemoteEnabled', true);
    $options->set('isHtml5ParserEnabled', true);
    $options->set('chroot', [BASE_PATH]);
    $options->set('fontCache', $fontCache);
    $options->set('defaultFont', 'Trebuchet MS');

    $dompdf = new \Dompdf\Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', $orientation === 'landscape' ? 'landscape' : 'portrait');
    $dompdf->render();
    $dompdf->stream($filename, ['Attachment' => $download]);
    exit;
}
