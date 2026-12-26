<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['admin_kabkota']);
$kabkotaId = current_kabkota_id();
$pdo = db();

$stmtKpi = $pdo->prepare("
    SELECT
      SUM(CASE WHEN role = 'personil' AND status_keanggotaan = 'AKTIF' THEN 1 ELSE 0 END) AS sdm_aktif,
      SUM(CASE WHEN role = 'personil' AND status_keanggotaan IN ('MENUNGGU_VERIFIKASI','REVISI') THEN 1 ELSE 0 END) AS antrean_verif,
      SUM(CASE WHEN role = 'personil' AND nomor_mis IS NOT NULL AND nomor_mis <> '' THEN 1 ELSE 0 END) AS punya_mis,
      SUM(CASE WHEN role = 'personil' AND (nomor_mis IS NULL OR nomor_mis = '') THEN 1 ELSE 0 END) AS belum_mis
    FROM users
    WHERE kabkota_id = :kab
");
$stmtKpi->execute([':kab' => $kabkotaId]);
$kpi = $stmtKpi->fetch();

$stmtMut = $pdo->prepare("
    SELECT
      SUM(CASE WHEN kabkota_asal_id = :kab1 AND status_mutasi = 'PENGAJUAN' THEN 1 ELSE 0 END) AS mutasi_keluar,
      SUM(CASE WHEN kabkota_tujuan_id = :kab2 AND status_mutasi = 'DILEPAS_ASAL' THEN 1 ELSE 0 END) AS mutasi_masuk
    FROM riwayat_mutasi
");
$stmtMut->execute([':kab1' => $kabkotaId, ':kab2' => $kabkotaId]);
$mut = $stmtMut->fetch();

// Tembusan ST Provinsi yang menugaskan personil dari Kab/Kota ini
$stmtTembusan = $pdo->prepare("
    SELECT DISTINCT p.id, p.nomor_surat, p.judul_kegiatan, p.tanggal_mulai, p.tanggal_selesai, p.lokasi_nama, p.status_st
    FROM penugasan p
    INNER JOIN penugasan_personil pp ON pp.penugasan_id = p.id
    INNER JOIN users u ON u.id = pp.user_id
    WHERE p.tingkat = 'PROVINSI' AND p.status_st IN ('TERBIT','SELESAI') AND u.kabkota_id = :kab
    ORDER BY p.tanggal_mulai DESC
    LIMIT 10
");
$stmtTembusan->execute([':kab' => $kabkotaId]);
$tembusanProv = $stmtTembusan->fetchAll();

$pengumumanProv = [];
try {
    $pengumumanProv = $pdo->query("
        SELECT * FROM pengumuman
        WHERE tingkat = 'PROVINSI' AND is_active = 1
          AND tanggal_mulai <= CURDATE()
          AND (tanggal_selesai IS NULL OR tanggal_selesai >= CURDATE())
        ORDER BY FIELD(prioritas, 'DARURAT', 'PENTING', 'INFO'), created_at DESC
        LIMIT 3
    ")->fetchAll();
} catch (Throwable $e) {
    $pengumumanProv = [];
}

$pageTitle = 'Ringkasan PMI Kab/Kota';
require BASE_PATH . '/templates/header_admin.php';
?>
<?php if (!empty($pengumumanProv)): ?>
<div class="mb-6 bg-[#EEF3F8] border border-[#011E41]/20 rounded-xl p-4 space-y-2">
  <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#011E41]">Pengumuman Resmi PMI Provinsi Jawa Tengah</div>
  <?php foreach ($pengumumanProv as $pp): ?>
    <div class="bg-white rounded-lg border border-slate-200 px-3.5 py-2.5 text-xs">
      <span class="px-2 py-0.5 rounded-full text-[10px] font-bold mr-1.5 <?= $pp['prioritas'] === 'DARURAT' ? 'bg-rose-100 text-[#EE2436]' : ($pp['prioritas'] === 'PENTING' ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800') ?>"><?= e($pp['prioritas']) ?></span>
      <strong class="text-[#011E41]"><?= e($pp['judul']) ?>:</strong>
      <span class="text-slate-600"><?= e($pp['isi']) ?></span>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php
$scopeKabkotaId = (int) $kabkotaId;
$sdmRoute = 'admin_kabkota/sdm';
require BASE_PATH . '/templates/partials/sdm_unsur_summary.php';
?>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
  <div class="bg-white rounded-xl border border-slate-200/90 p-5">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Personil Aktif</span>
      <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
    </div>
    <div class="mt-2.5 text-3xl font-extrabold text-slate-900 tabular-nums"><?= (int) ($kpi['sdm_aktif'] ?? 0) ?></div>
    <div class="mt-1 text-xs text-slate-500">Siap masuk Surat Tugas</div>
  </div>

  <a href="<?= e(route_url('admin_kabkota/verifikasi')) ?>" class="bg-white rounded-xl border border-slate-200/90 p-5 hover:border-amber-300 transition">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Antrean Verifikasi</span>
      <span class="w-2 h-2 rounded-full bg-amber-500"></span>
    </div>
    <div class="mt-2.5 text-3xl font-extrabold text-slate-900 tabular-nums"><?= (int) ($kpi['antrean_verif'] ?? 0) ?></div>
    <div class="mt-1 text-xs text-amber-700 font-medium">Buka antrean &rarr;</div>
  </a>

  <a href="<?= e(route_url('admin_kabkota/sdm', ['mis_filter' => 'no_mis'])) ?>" class="bg-white rounded-xl border border-slate-200/90 p-5 hover:border-slate-300 transition">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Status Nomor MIS</span>
      <span class="w-2 h-2 rounded-full bg-sky-500"></span>
    </div>
    <div class="mt-2.5 text-2xl font-extrabold text-slate-900 tabular-nums">
      <span class="text-emerald-700"><?= (int) ($kpi['punya_mis'] ?? 0) ?></span>
      <span class="text-slate-300 font-normal mx-1">/</span>
      <span class="text-rose-600"><?= (int) ($kpi['belum_mis'] ?? 0) ?></span>
    </div>
    <div class="mt-1 text-xs text-slate-500">Sudah MIS / Belum MIS</div>
  </a>

  <a href="<?= e(route_url('admin_kabkota/mutasi')) ?>" class="bg-white rounded-xl border border-slate-200/90 p-5 hover:border-slate-300 transition">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Mutasi Dual-Approval</span>
      <span class="w-2 h-2 rounded-full bg-[#EE2436]"></span>
    </div>
    <div class="mt-2.5 text-xl font-extrabold text-[#011E41] tabular-nums">
      <?= (int) ($mut['mutasi_keluar'] ?? 0) ?> Keluar <span class="text-slate-300 font-normal">&bull;</span> <?= (int) ($mut['mutasi_masuk'] ?? 0) ?> Masuk
    </div>
    <div class="mt-1 text-xs text-slate-600 font-medium">Kelola mutasi &rarr;</div>
  </a>
</div>

<div class="bg-white rounded-xl border border-slate-200/90 overflow-hidden">
  <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
    <div>
      <h2 class="text-sm font-bold text-[#011E41]">Tembusan Surat Tugas Provinsi Jawa Tengah</h2>
      <p class="text-xs text-slate-500">Penugasan tingkat provinsi yang melibatkan personil dari wilayah Anda</p>
    </div>
    <a href="<?= e(route_url('admin_kabkota/penugasan')) ?>" class="px-3.5 py-2 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-semibold transition">Kelola ST Kab/Kota</a>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-sm text-left">
      <thead class="bg-[#EEF3F8] text-[11px] font-semibold uppercase tracking-wider text-[#011E41] border-b border-slate-200">
        <tr>
          <th class="px-5 py-3">Nomor Surat</th>
          <th class="px-5 py-3">Judul Kegiatan</th>
          <th class="px-5 py-3">Tanggal</th>
          <th class="px-5 py-3">Lokasi</th>
          <th class="px-5 py-3">Status</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php if (!$tembusanProv): ?>
          <tr><td colspan="5" class="px-5 py-8 text-center text-slate-400 text-xs">Belum ada tembusan ST Provinsi.</td></tr>
        <?php endif; ?>
        <?php foreach ($tembusanProv as $st): ?>
          <tr class="hover:bg-slate-50/70 transition-colors">
            <td class="px-5 py-3 font-mono text-xs font-semibold text-slate-800"><?= e($st['nomor_surat']) ?></td>
            <td class="px-5 py-3 font-semibold text-slate-800"><?= e($st['judul_kegiatan']) ?></td>
            <td class="px-5 py-3 text-xs text-slate-600"><?= e(format_tanggal_id($st['tanggal_mulai'])) ?> s/d <?= e(format_tanggal_id($st['tanggal_selesai'])) ?></td>
            <td class="px-5 py-3 text-xs text-slate-600"><?= e($st['lokasi_nama']) ?></td>
            <td class="px-5 py-3">
              <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold <?= status_badge_class($st['status_st']) ?>"><?= e($st['status_st']) ?></span>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
