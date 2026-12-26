<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';

$token = trim((string) ($_GET['token'] ?? ''));
$st = null;
$personilList = [];

if ($token !== '') {
    $stmt = db()->prepare("
        SELECT p.*, w.nama_kabkota
        FROM penugasan p
        LEFT JOIN wilayah_kabkota w ON w.id = p.kabkota_id
        WHERE p.qr_token = :tok AND p.status_st IN ('TERBIT', 'SELESAI')
        LIMIT 1
    ");
    $stmt->execute([':tok' => $token]);
    $st = $stmt->fetch();

    if ($st) {
        $stmtP = db()->prepare("
            SELECT pp.peran_dalam_tugas, u.nomor_mis, u.nia, u.unsur_sdm, pr.nama_lengkap, w.nama_kabkota, un.nama_unit
            FROM penugasan_personil pp
            INNER JOIN users u ON u.id = pp.user_id
            LEFT JOIN profil_detail pr ON pr.user_id = u.id
            LEFT JOIN wilayah_kabkota w ON w.id = u.kabkota_id
            LEFT JOIN units un ON un.id = u.unit_id
            WHERE pp.penugasan_id = :pid
            ORDER BY pr.nama_lengkap ASC
        ");
        $stmtP->execute([':pid' => (int) $st['id']]);
        $personilList = $stmtP->fetchAll();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Validasi QR Surat Tugas — PMI Jawa Tengah</title>
  <link rel="icon" type="image/jpeg" href="<?= e(url('assets/img/logo-siaga-jateng.jpg')) ?>">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="<?= e(url('assets/css/app.css?v=2')) ?>">
</head>
<body class="bg-[#F4F6F9] min-h-screen border-t-[3px] border-t-[#EE2436] py-8 px-4">
  <div class="max-w-3xl mx-auto bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
    <div class="px-6 py-5 border-b border-slate-200 flex items-center justify-between gap-4">
      <div class="flex items-center gap-3">
        <img src="<?= e(url('assets/img/logo-siaga-jateng.jpg')) ?>" alt="SIAGA JATENG" width="40" height="40" class="w-10 h-10 rounded-xl border border-slate-200 object-cover bg-white">
        <div>
          <h1 class="text-base font-bold text-[#011E41]">Verifikasi Keaslian Surat Tugas</h1>
          <p class="text-xs text-slate-500">Palang Merah Indonesia Provinsi Jawa Tengah</p>
        </div>
      </div>
      <span class="hidden sm:inline-block px-2.5 py-1 rounded-lg bg-[#EEF3F8] font-mono text-[11px] font-semibold text-[#011E41]">E-VERIFIKASI</span>
    </div>

    <div class="p-6 sm:p-8">
      <?php if (!$st): ?>
        <div class="p-6 rounded-2xl bg-rose-50 border border-rose-200 text-center">
          <div class="text-rose-800 font-bold text-sm mb-1">Surat Tugas Tidak Valid / Tidak Ditemukan</div>
          <p class="text-xs text-rose-600">Token QR Code tidak terdaftar atau surat tugas belum diterbitkan secara resmi.</p>
        </div>
      <?php else: ?>
        <div class="p-4 rounded-xl bg-emerald-50/80 border border-emerald-200 border-l-4 border-l-emerald-600 flex items-center gap-3 mb-6">
          <div class="w-9 h-9 rounded-full bg-emerald-600 text-white flex items-center justify-center font-bold text-sm shrink-0">&#10003;</div>
          <div>
            <div class="text-sm font-bold text-emerald-950">DOKUMEN RESMI TERVERIFIKASI</div>
            <div class="text-xs text-emerald-800">Diterbitkan oleh <?= e($st['tingkat'] === 'PROVINSI' ? 'PMI Provinsi Jawa Tengah' : ($st['nama_kabkota'] ?? 'PMI Kab/Kota')) ?></div>
          </div>
        </div>

        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm mb-6 bg-slate-50 p-4 rounded-xl border border-slate-200">
          <div>
            <dt class="text-[11px] uppercase tracking-wider text-slate-500 font-semibold">Nomor Surat &amp; Tipe</dt>
            <dd class="font-mono font-bold text-[#011E41] mt-0.5">
              <?= e($st['nomor_surat']) ?>
              <span class="ml-1.5 px-2 py-0.5 rounded bg-[#EEF3F8] font-sans text-[10px] font-bold text-[#011E41]"><?= e($st['tipe_st'] ?? 'KELOMPOK') ?></span>
            </dd>
          </div>
          <div>
            <dt class="text-[11px] uppercase tracking-wider text-slate-500 font-semibold">Status Dokumen</dt>
            <dd class="mt-0.5"><span class="px-2.5 py-0.5 rounded-full text-xs font-semibold <?= status_badge_class($st['status_st']) ?>"><?= e($st['status_st']) ?></span></dd>
          </div>
          <div>
            <dt class="text-[11px] uppercase tracking-wider text-slate-500 font-semibold">Judul Kegiatan</dt>
            <dd class="font-semibold text-[#011E41] mt-0.5"><?= e($st['judul_kegiatan']) ?></dd>
          </div>
          <div>
            <dt class="text-[11px] uppercase tracking-wider text-slate-500 font-semibold">Tanggal Pelaksanaan</dt>
            <dd class="text-slate-800 mt-0.5"><?= e(format_tanggal_id($st['tanggal_mulai'])) ?> s/d <?= e(format_tanggal_id($st['tanggal_selesai'])) ?></dd>
          </div>
          <div>
            <dt class="text-[11px] uppercase tracking-wider text-slate-500 font-semibold">Disetujui (Approval Kepala Markas)</dt>
            <dd class="text-slate-800 mt-0.5 font-medium">
              <?= e(($st['nama_kepala_markas'] ?? '') ?: 'Kepala Markas') ?>
              <?php if (!empty($st['approved_kamarkas_at'])): ?>
                <span class="block text-[11px] font-mono text-emerald-700">Disetujui: <?= e($st['approved_kamarkas_at']) ?></span>
              <?php endif; ?>
            </dd>
          </div>
          <div>
            <dt class="text-[11px] uppercase tracking-wider text-slate-500 font-semibold">Penandatangan (TTD QR Sekretaris)</dt>
            <dd class="text-slate-800 mt-0.5 font-medium"><?= e(($st['nama_sekretaris'] ?? '') ?: 'Sekretaris PMI') ?></dd>
          </div>
          <div class="sm:col-span-2">
            <dt class="text-[11px] uppercase tracking-wider text-slate-500 font-semibold">Lokasi Penugasan</dt>
            <dd class="text-slate-800 mt-0.5"><?= e($st['lokasi_nama']) ?></dd>
          </div>
        </dl>

        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2.5">Personil yang Ditugaskan (<?= count($personilList) ?>)</h2>
        <div class="overflow-x-auto border border-slate-200 rounded-xl">
          <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase border-b border-slate-200">
              <tr>
                <th class="px-3.5 py-2.5">Nama Lengkap</th>
                <th class="px-3.5 py-2.5">Nomor MIS</th>
                <th class="px-3.5 py-2.5">Unsur / Wilayah</th>
                <th class="px-3.5 py-2.5">Peran</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php foreach ($personilList as $p): ?>
                <tr>
                  <td class="px-3.5 py-2.5 font-semibold text-slate-800"><?= e($p['nama_lengkap']) ?></td>
                  <td class="px-3.5 py-2.5 font-mono text-emerald-700 font-semibold"><?= e($p['nomor_mis'] ?: '-') ?></td>
                  <td class="px-3.5 py-2.5 text-slate-600"><?= e(unsur_label($p['unsur_sdm'])) ?> &bull; <?= e($p['nama_kabkota'] ?? '-') ?></td>
                  <td class="px-3.5 py-2.5 text-slate-700"><?= e($p['peran_dalam_tugas']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</body>
</html>
