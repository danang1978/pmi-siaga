<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

/**
 * Ambil konfigurasi Header (Kop) & Footer Surat Tugas berdasarkan wilayah (0 = Provinsi, >0 = Kab/Kota).
 *
 * @param int   $kabkotaId
 * @param array $stContext Opsional: data row ST ($st) untuk fallback nama/alamat kabkota
 * @return array<string, string>
 */
function get_st_template_settings(int $kabkotaId = 0, array $stContext = []): array
{
    $scope = $kabkotaId > 0 ? 'kab_' . $kabkotaId : 'prov';
    $keys = [
        'header_judul'    => "st_header_judul_{$scope}",
        'header_subjudul' => "st_header_subjudul_{$scope}",
        'header_alamat'   => "st_header_alamat_{$scope}",
        'header_kontak'   => "st_header_kontak_{$scope}",
        'kota_ttd'        => "st_kota_ttd_{$scope}",
        'footer_text'     => "st_footer_text_{$scope}",
    ];

    $namaWilayah = (string) ($stContext['nama_kabkota'] ?? '');
    $alamatDb    = (string) ($stContext['alamat_markas'] ?? '');

    if ($kabkotaId > 0) {
        if ($namaWilayah === '' || $alamatDb === '') {
            $stmtW = db()->prepare("SELECT nama_kabkota, alamat_markas FROM wilayah_kabkota WHERE id = :id LIMIT 1");
            $stmtW->execute([':id' => $kabkotaId]);
            $wRow = $stmtW->fetch();
            if ($wRow) {
                $namaWilayah = $namaWilayah !== '' ? $namaWilayah : (string) $wRow['nama_kabkota'];
                $alamatDb    = $alamatDb !== '' ? $alamatDb : (string) ($wRow['alamat_markas'] ?? '');
            }
        }
        $defaults = [
            'header_judul'    => 'Palang Merah Indonesia ' . trim(str_replace('PMI ', '', $namaWilayah ?: 'Kabupaten/Kota')),
            'header_subjudul' => '',
            'header_alamat'   => $alamatDb !== '' ? $alamatDb : 'Markas PMI Kabupaten/Kota, Jawa Tengah',
            'header_kontak'   => 'Dokumen Resmi Penugasan Relawan & Personil PMI',
            'kota_ttd'        => trim(str_replace(['PMI Kota ', 'PMI Kabupaten '], '', $namaWilayah)) ?: 'Jawa Tengah',
            'footer_text'     => '',
        ];
    } else {
        $defaults = [
            'header_judul'    => 'Palang Merah Indonesia Provinsi Jawa Tengah',
            'header_subjudul' => '',
            'header_alamat'   => 'Jl. Arum Sari RT. 11 RW. 02, Sambiroto, Semarang 50276 – Jawa Tengah',
            'header_kontak'   => 'Telepon/Fax : +62 24 76746733, +62 24 7641 1890, Email : jawa_tengah@pmi.or.id, Website : http://pmi-jateng.or.id',
            'kota_ttd'        => 'Semarang',
            'footer_text'     => '',
        ];
    }

    $pdo = db();
    $placeholders = implode(',', array_fill(0, count($keys), '?'));
    $stmt = $pdo->prepare("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ({$placeholders})");
    $stmt->execute(array_values($keys));
    $dbVals = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

    $result = [];
    foreach ($keys as $field => $dbKey) {
        $val = isset($dbVals[$dbKey]) ? trim((string) $dbVals[$dbKey]) : '';
        if ($val !== '') {
            $result[$field] = $val;
        } elseif ($field === 'footer_text' || $field === 'header_subjudul') {
            $result[$field] = $defaults[$field];
        } else {
            $result[$field] = $defaults[$field];
        }
    }
    return $result;
}

/**
 * Logo resmi Palang Merah Indonesia (5 kelopak + palang merah) sebagai Base64 SVG data URI untuk DomPDF.
 */
function pmi_emblem_svg_data_uri(): string
{
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120">'
        . '<g fill="#FFFFFF" stroke="#B0B4B9" stroke-width="2.5">'
        . '<circle cx="60" cy="30" r="22"/>'
        . '<circle cx="88.5" cy="50.7" r="22"/>'
        . '<circle cx="77.6" cy="84.3" r="22"/>'
        . '<circle cx="42.4" cy="84.3" r="22"/>'
        . '<circle cx="31.5" cy="50.7" r="22"/>'
        . '</g>'
        . '<circle cx="60" cy="60" r="32" fill="#FFFFFF"/>'
        . '<path d="M51 34H69V51H86V69H69V86H51V69H34V51H51V34Z" fill="#DE2018"/>'
        . '</svg>';
    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

/**
 * Simpan konfigurasi Header & Footer Surat Tugas ke system_settings.
 */
function save_st_template_settings(int $kabkotaId, array $input, int $updatedBy): void
{
    $scope = $kabkotaId > 0 ? 'kab_' . $kabkotaId : 'prov';
    $map = [
        'header_judul'    => ["st_header_judul_{$scope}", 'Kop Surat Tugas - Judul Utama'],
        'header_subjudul' => ["st_header_subjudul_{$scope}", 'Kop Surat Tugas - Subjudul'],
        'header_alamat'   => ["st_header_alamat_{$scope}", 'Kop Surat Tugas - Alamat Markas'],
        'header_kontak'   => ["st_header_kontak_{$scope}", 'Kop Surat Tugas - Kontak'],
        'kota_ttd'        => ["st_kota_ttd_{$scope}", 'Surat Tugas - Kota Penetapan TTD'],
        'footer_text'     => ["st_footer_text_{$scope}", 'Surat Tugas - Teks Footer'],
    ];

    $stmt = db()->prepare("
        INSERT INTO system_settings (setting_key, setting_value, label, updated_by)
        VALUES (:k, :val, :lbl, :by)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), label = VALUES(label), updated_by = VALUES(updated_by)
    ");

    foreach ($map as $field => [$dbKey, $label]) {
        $stmt->execute([
            ':k'   => $dbKey,
            ':val' => trim((string) ($input[$field] ?? '')),
            ':lbl' => $label . ' (' . $scope . ')',
            ':by'  => $updatedBy,
        ]);
    }
}
