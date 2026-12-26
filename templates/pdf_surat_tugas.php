<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}
/** @var array $st */
/** @var array $personilList */
/** @var string $qrBase64 */

require_once BASE_PATH . '/helpers/st_settings.php';

$isProv     = ($st['tingkat'] === 'PROVINSI');
$isSatuan   = (($st['tipe_st'] ?? 'KELOMPOK') === 'SATUAN') && count($personilList) === 1;
$useLampiran = !$isSatuan && count($personilList) > 5;
$stCfg    = get_st_template_settings($isProv ? 0 : (int) ($st['kabkota_id'] ?? 0), $st);
$kopTitle = $stCfg['header_judul'];
$kopSub   = $stCfg['header_subjudul'];
$kopAddr  = $stCfg['header_alamat'];
$kopKontak= $stCfg['header_kontak'];
$kotaTtd  = $stCfg['kota_ttd'];
$footerTxt= $stCfg['footer_text'];
$pmiLogo  = pmi_emblem_svg_data_uri();
$wilayahUnitLabel = $isProv
    ? 'Provinsi Jawa Tengah'
    : trim(str_replace('PMI ', '', (string) ($st['nama_kabkota'] ?? 'Kabupaten/Kota')));
$stempelBase64 = pmi_stempel_svg_data_uri($wilayahUnitLabel);
$namaSekretaris = trim((string) ($st['nama_sekretaris'] ?? ''));
if ($namaSekretaris === '' || preg_match('/^sekretaris\s+pmi\b/i', $namaSekretaris)) {
    $pdoLookup = db();
    $sqlSek = "
        SELECT p.nama_lengkap
        FROM users u
        INNER JOIN profil_detail p ON p.user_id = u.id
        WHERE u.status_keanggotaan = 'AKTIF'
          AND u.unsur_sdm = 'PENGURUS'
          AND " . ($isProv ? "u.kabkota_id IS NULL" : "u.kabkota_id = :kab") . "
          AND LOWER(p.jabatan_struktural) LIKE '%sekretaris%'
          AND (p.masa_bakti_selesai IS NULL OR p.masa_bakti_selesai >= CURDATE())
        ORDER BY CASE WHEN LOWER(TRIM(p.jabatan_struktural)) = 'sekretaris' THEN 0 ELSE 1 END, p.nama_lengkap ASC
        LIMIT 1
    ";
    $stSek = $pdoLookup->prepare($sqlSek);
    $stSek->execute($isProv ? [] : [':kab' => (int) ($st['kabkota_id'] ?? 0)]);
    $foundSek = trim((string) ($stSek->fetchColumn() ?: ''));
    $namaSekretaris = $foundSek !== '' ? $foundSek : '....................................';
}

$namaKamarkas = trim((string) ($st['nama_kepala_markas'] ?? ''));
if ($namaKamarkas === '' || preg_match('/^kepala\s+markas\s+pmi\b/i', $namaKamarkas)) {
    $pdoLookup = $pdoLookup ?? db();
    $sqlKm = "
        SELECT p.nama_lengkap
        FROM users u
        INNER JOIN profil_detail p ON p.user_id = u.id
        WHERE u.status_keanggotaan = 'AKTIF'
          AND " . ($isProv ? "u.kabkota_id IS NULL" : "u.kabkota_id = :kab") . "
          AND (LOWER(p.jabatan_struktural) LIKE '%kepala markas%' OR u.role = 'kepala_markas')
        ORDER BY CASE WHEN LOWER(TRIM(p.jabatan_struktural)) = 'kepala markas' THEN 0 ELSE 1 END, p.nama_lengkap ASC
        LIMIT 1
    ";
    $stKm = $pdoLookup->prepare($sqlKm);
    $stKm->execute($isProv ? [] : [':kab' => (int) ($st['kabkota_id'] ?? 0)]);
    $foundKm = trim((string) ($stKm->fetchColumn() ?: ''));
    $namaKamarkas = $foundKm !== '' ? $foundKm : ($isProv ? 'Kepala Markas PMI Provinsi Jawa Tengah' : 'Kepala Markas ' . ($st['nama_kabkota'] ?? 'PMI Kab/Kota'));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  @font-face {
    font-family: 'Trebuchet MS';
    font-style: normal;
    font-weight: 400;
    src: url('file://<?= e(BASE_PATH . '/public/assets/fonts/trebuchet.ttf') ?>') format('truetype');
  }
  @font-face {
    font-family: 'Trebuchet MS';
    font-style: normal;
    font-weight: 700;
    src: url('file://<?= e(BASE_PATH . '/public/assets/fonts/trebuchet-bold.ttf') ?>') format('truetype');
  }
  @font-face {
    font-family: 'Trebuchet MS';
    font-style: italic;
    font-weight: 400;
    src: url('file://<?= e(BASE_PATH . '/public/assets/fonts/trebuchet-italic.ttf') ?>') format('truetype');
  }
  @font-face {
    font-family: 'Trebuchet MS';
    font-style: italic;
    font-weight: 700;
    src: url('file://<?= e(BASE_PATH . '/public/assets/fonts/trebuchet-bold-italic.ttf') ?>') format('truetype');
  }
  @page {
    size: A4 portrait;
    margin: 22mm 20mm 24mm 20mm;
  }
  body {
    font-family: 'Trebuchet MS', 'DejaVu Sans', sans-serif;
    font-size: 12pt;
    color: #111827;
    line-height: 1.25;
    margin: 0;
  }
  p { margin: 5px 0 8px; }
  /* Kop Resmi PMI: Bar Segmented Merah-Pink Full-Bleed + Logo 5 Kelopak */
  .pmi-header {
    position: fixed;
    top: -22mm;
    left: -20mm;
    right: -20mm;
    height: 20mm;
  }
  .pmi-header-tbl {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
  }
  .pmi-bar-tbl {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
  }
  .pmi-bar-tbl td {
    height: 16mm;
    padding: 0;
  }
  .pmi-logo-cell {
    width: 26%;
    vertical-align: middle;
    padding: 3mm 6mm 0 4mm;
  }
  .pmi-logo-inner {
    border-collapse: collapse;
  }
  .pmi-logo-text {
    font-size: 9.5px;
    font-weight: bold;
    line-height: 1.12;
    color: #111111;
    padding-left: 5px;
  }
  /* Footer Resmi PMI */
  .pmi-footer {
    position: fixed;
    bottom: -18mm;
    left: 0;
    right: 0;
    text-align: left;
    font-size: 8px;
    line-height: 1.38;
    color: #111827;
  }
  .pmi-footer .org-red {
    color: #C81E1E;
    font-weight: bold;
  }
  .pmi-footer .extra-note {
    font-size: 7px;
    color: #64748B;
    margin-top: 2px;
  }
  .title { text-align: center; margin: 0 0 8px; }
  .title h2 { margin: 0; font-size: 16pt; text-decoration: underline; letter-spacing: 1px; color: #011E41; }
  .title .nomor { font-size: 12pt; margin-top: 1px; font-weight: bold; }
  table.meta { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
  table.meta td { padding: 1.5px 4px; vertical-align: top; }
  table.satuan { width: 100%; border-collapse: collapse; margin: 6px 0 10px; background: #F8FAFC; border: 1px solid #CBD5E1; }
  table.satuan td { padding: 3px 6px; font-size: 11.5pt; border-bottom: 1px solid #E2E8F0; }
  table.personil { width: 100%; border-collapse: collapse; margin: 6px 0 10px; }
  table.personil thead { display: table-header-group; }
  table.personil tr { page-break-inside: avoid; }
  table.personil th, table.personil td { border: 1px solid #94A3B8; padding: 3.5px 5px; font-size: 10.5pt; }
  table.personil th { background-color: #EEF3F8; color: #011E41; text-align: left; font-weight: bold; }
  .footer-grid { width: 100%; margin-top: 12px; border-collapse: collapse; page-break-inside: avoid; }
  .lampiran-page { page-break-before: always; }
  .lampiran-note { background: #F8FAFC; border: 1px solid #CBD5E1; padding: 6px 10px; margin: 6px 0 10px; font-size: 11.5pt; }
  .lampiran-meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10.5pt; }
  .lampiran-meta td { padding: 1.5px 4px; vertical-align: top; }
  .footer-grid td { vertical-align: top; }
  .approval-box { font-size: 8.5px; color: #334155; background: #F8FAFC; border: 1px solid #CBD5E1; padding: 6px 8px; width: 245px; line-height: 1.3; }
  .ttd-box { text-align: left; width: 245px; padding-left: 20px; line-height: 1.25; }
  .ttd-qr { margin: 4px 0; }
  .ttd-qr img { width: 78px; height: 78px; border: none; padding: 0; background: #FFFFFF; }
  .qr-note { font-size: 7.5px; color: #64748B; margin-top: 2px; }
</style>
</head>
<body>
  <!-- Header Resmi PMI -->
  <div class="pmi-header">
    <table class="pmi-header-tbl">
      <tr>
        <td style="width:74%; vertical-align:top; padding:0;">
          <table class="pmi-bar-tbl">
            <tr>
              <td style="background:#DE2018;"></td>
              <td style="background:#E33E33;"></td>
              <td style="background:#E8635A;"></td>
              <td style="background:#ED827B;"></td>
              <td style="background:#F3A29C;"></td>
              <td style="background:#F8C4C0;"></td>
            </tr>
          </table>
        </td>
        <td class="pmi-logo-cell">
          <table class="pmi-logo-inner">
            <tr>
              <td style="vertical-align:middle;"><img src="<?= e($pmiLogo) ?>" alt="PMI" style="width:36px; height:36px;"></td>
              <td class="pmi-logo-text">Palang<br>Merah<br>Indonesia</td>
            </tr>
          </table>
        </td>
      </tr>
    </table>
  </div>

  <!-- Footer Resmi PMI -->
  <div class="pmi-footer">
    <div><span class="org-red"><?= e($kopTitle) ?></span> <?= e($kopAddr) ?></div>
    <?php if ($kopKontak !== ''): ?><div><?= e($kopKontak) ?></div><?php endif; ?>
    <?php if ($footerTxt !== ''): ?><div class="extra-note"><?= e($footerTxt) ?></div><?php endif; ?>
  </div>

  <div class="title">
    <h2>SURAT TUGAS</h2>
    <div class="nomor">Nomor: <?= e($st['nomor_surat']) ?></div>
  </div>

  <p>Pengurus / Markas <?= e($isProv ? 'PMI Provinsi Jawa Tengah' : ($st['nama_kabkota'] ?? 'PMI Kab/Kota')) ?> menugaskan kepada <?= $isSatuan ? 'personil' : 'tim personil' ?> berikut untuk melaksanakan tugas kemanusiaan:</p>

  <table class="meta">
    <tr><td style="width:130px;"><strong>Nama Kegiatan</strong></td><td style="width:10px;">:</td><td><?= e($st['judul_kegiatan']) ?></td></tr>
    <tr><td><strong>Jenis Penugasan</strong></td><td>:</td><td><?= e($st['jenis_tugas']) ?></td></tr>
    <tr><td><strong>Tanggal Pelaksanaan</strong></td><td>:</td><td><?= e(format_tanggal_id($st['tanggal_mulai'])) ?> s/d <?= e(format_tanggal_id($st['tanggal_selesai'])) ?></td></tr>
    <tr><td><strong>Lokasi Tugas</strong></td><td>:</td><td><?= e($st['lokasi_nama']) ?></td></tr>
    <?php if (!empty($st['deskripsi'])): ?>
    <tr><td><strong>Uraian Tugas</strong></td><td>:</td><td><?= e($st['deskripsi']) ?></td></tr>
    <?php endif; ?>
  </table>

  <?php if ($isSatuan): $p = $personilList[0]; ?>
    <table class="satuan">
      <tr><td style="width:140px;"><strong>Nama Lengkap</strong></td><td style="width:10px;">:</td><td><strong><?= e($p['nama_lengkap']) ?></strong></td></tr>
      <tr><td><strong>Nomor MIS</strong></td><td>:</td><td><?= e($p['nomor_mis'] ?: '-') ?></td></tr>
      <tr><td><strong>Unsur / Unit</strong></td><td>:</td><td><?= e(unsur_label($p['unsur_sdm'])) ?><?= !empty($p['nama_unit']) ? ' - ' . e($p['nama_unit']) : '' ?></td></tr>
      <tr><td><strong>Peran Tugas</strong></td><td>:</td><td><?= e($p['peran_dalam_tugas']) ?></td></tr>
    </table>
  <?php elseif ($useLampiran): ?>
    <div class="lampiran-note">
      <strong>Daftar Personil yang Ditugaskan:</strong> Sebanyak <strong><?= count($personilList) ?> orang</strong> personil <strong>sebagaimana terlampir</strong> pada Lampiran Surat Tugas ini.
    </div>
  <?php else: ?>
    <table class="personil">
      <thead>
        <tr>
          <th style="width:24px;">No</th>
          <th>Nama Lengkap</th>
          <th>Nomor MIS</th>
          <th>Unsur / Unit</th>
          <th>Peran Tugas</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($personilList as $idx => $p): ?>
          <tr>
            <td style="text-align:center;"><?= $idx + 1 ?></td>
            <td><strong><?= e($p['nama_lengkap']) ?></strong></td>
            <td><?= e($p['nomor_mis'] ?: '-') ?></td>
            <td><?= e(unsur_label($p['unsur_sdm'])) ?><?= !empty($p['nama_unit']) ? ' - ' . e($p['nama_unit']) : '' ?></td>
            <td><?= e($p['peran_dalam_tugas']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <p>Demikian Surat Tugas ini diterbitkan untuk dilaksanakan dengan penuh rasa tanggung jawab sesuai Prinsip-Prinsip Dasar Gerakan Palang Merah dan Bulan Sabit Merah Internasional.</p>

  <table class="footer-grid">
    <tr>
      <td>
        <div class="approval-box">
          <strong>Status Persetujuan (Approval):</strong><br>
          <?php if (!empty($st['approved_kamarkas_at'])): ?>
            Disetujui oleh: <strong><?= e($namaKamarkas) ?></strong><br>
            Waktu Approval: <?= e($st['approved_kamarkas_at']) ?><br>
          <?php else: ?>
            Status Dokumen: <strong><?= e($st['status_st']) ?></strong><br>
            Penyetuju: <?= e($namaKamarkas) ?><br>
          <?php endif; ?>
          Token Verifikasi: <span style="font-family:monospace;"><?= e($st['qr_token']) ?></span>
        </div>
      </td>
      <td class="ttd-box">
        <div><?= e($kotaTtd) ?>, <?= e(format_tanggal_id(substr((string) ($st['created_at'] ?? date('Y-m-d')), 0, 10))) ?></div>
        <div style="margin-top:6px;">Pengurus</div>
        <div><strong>PALANG MERAH INDONESIA</strong></div>
        <div><?= e($wilayahUnitLabel) ?></div>
        <div>Sekretaris,</div>
        <div class="ttd-qr" style="position:relative; height:84px; margin:4px 0;">
          <img src="<?= e($qrBase64) ?>" alt="QR TTD Sekretaris" style="position:absolute; left:0; top:3px; width:78px; height:78px; border:none; padding:0;">
          <img src="<?= e($stempelBase64) ?>" alt="Stempel PMI" style="position:absolute; left:64px; top:1px; width:82px; height:82px; border:none; padding:0; background:transparent; opacity:0.82;">
        </div>
        <div class="qr-note">Ditandatangani secara elektronik (QR Validasi)</div>
        <div style="text-decoration:underline; font-weight:bold;"><?= e($namaSekretaris) ?></div>
      </td>
    </tr>
  </table>

  <?php if ($useLampiran): ?>
    <div class="lampiran-page">
      <div class="title" style="text-align:left; margin-bottom:8px;">
        <h2 style="font-size:13pt; letter-spacing:0.6px;">LAMPIRAN SURAT TUGAS</h2>
      </div>
      <table class="lampiran-meta">
        <tr><td style="width:130px;"><strong>Nomor Surat</strong></td><td style="width:10px;">:</td><td><?= e($st['nomor_surat']) ?></td></tr>
        <tr><td><strong>Tanggal</strong></td><td>:</td><td><?= e(format_tanggal_id($st['tanggal_mulai'])) ?> s/d <?= e(format_tanggal_id($st['tanggal_selesai'])) ?></td></tr>
        <tr><td><strong>Kegiatan</strong></td><td>:</td><td><?= e($st['judul_kegiatan']) ?></td></tr>
        <tr><td><strong>Jumlah Personil</strong></td><td>:</td><td><?= count($personilList) ?> orang</td></tr>
      </table>

      <table class="personil">
        <thead>
          <tr>
            <th style="width:26px;">No</th>
            <th>Nama Lengkap</th>
            <th>Nomor MIS</th>
            <th>Unsur / Unit</th>
            <th>Peran Tugas</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($personilList as $idx => $p): ?>
            <tr>
              <td style="text-align:center;"><?= $idx + 1 ?></td>
              <td><strong><?= e($p['nama_lengkap']) ?></strong></td>
              <td><?= e($p['nomor_mis'] ?: '-') ?></td>
              <td><?= e(unsur_label($p['unsur_sdm'])) ?><?= !empty($p['nama_unit']) ? ' - ' . e($p['nama_unit']) : '' ?></td>
              <td><?= e($p['peran_dalam_tugas']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <table class="footer-grid">
        <tr>
          <td></td>
          <td class="ttd-box">
            <div><?= e($kotaTtd) ?>, <?= e(format_tanggal_id(substr((string) ($st['created_at'] ?? date('Y-m-d')), 0, 10))) ?></div>
            <div style="margin-top:4px;">Pengurus <strong>PALANG MERAH INDONESIA</strong></div>
            <div><?= e($wilayahUnitLabel) ?></div>
            <div>Sekretaris,</div>
            <div class="ttd-qr" style="position:relative; height:74px; margin:4px 0;">
              <img src="<?= e($qrBase64) ?>" alt="QR TTD Sekretaris" style="position:absolute; left:0; top:3px; width:68px; height:68px; border:none; padding:0;">
              <img src="<?= e($stempelBase64) ?>" alt="Stempel PMI" style="position:absolute; left:56px; top:1px; width:72px; height:72px; border:none; padding:0; background:transparent; opacity:0.82;">
            </div>
            <div style="text-decoration:underline; font-weight:bold;"><?= e($namaSekretaris) ?></div>
          </td>
        </tr>
      </table>
    </div>
  <?php endif; ?>
</body>
</html>
