<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin', 'admin_prov', 'pimpinan']);
$pdo = db();

$kpi = $pdo->query("
    SELECT
      SUM(CASE WHEN role = 'personil' AND status_keanggotaan = 'AKTIF' THEN 1 ELSE 0 END) AS total_aktif,
      SUM(CASE WHEN role = 'personil' AND status_keanggotaan = 'MENUNGGU_VERIFIKASI' THEN 1 ELSE 0 END) AS menunggu_verifikasi,
      SUM(CASE WHEN role = 'personil' AND nomor_mis IS NOT NULL AND nomor_mis <> '' THEN 1 ELSE 0 END) AS sudah_mis,
      SUM(CASE WHEN role = 'personil' AND (nomor_mis IS NULL OR nomor_mis = '') THEN 1 ELSE 0 END) AS belum_mis
    FROM users
")->fetch();

$stAktif = (int) $pdo->query("SELECT COUNT(*) FROM penugasan WHERE status_st = 'TERBIT'")->fetchColumn();
$mutasiJalan = (int) $pdo->query("SELECT COUNT(*) FROM riwayat_mutasi WHERE status_mutasi IN ('PENGAJUAN', 'DILEPAS_ASAL')")->fetchColumn();

$rekapWilayah = $pdo->query("
    SELECT w.id, w.kode_wilayah, w.nama_kabkota,
      COUNT(CASE WHEN u.role = 'personil' AND u.status_keanggotaan = 'AKTIF' THEN 1 END) AS sdm_aktif,
      COUNT(CASE WHEN u.role = 'personil' AND u.status_keanggotaan = 'MENUNGGU_VERIFIKASI' THEN 1 END) AS pending_verif,
      COUNT(CASE WHEN u.role = 'personil' AND u.nomor_mis IS NOT NULL AND u.nomor_mis <> '' THEN 1 END) AS punya_mis,
      COUNT(CASE WHEN u.role = 'personil' AND (u.nomor_mis IS NULL OR u.nomor_mis = '') THEN 1 END) AS belum_mis
    FROM wilayah_kabkota w
    LEFT JOIN users u ON u.kabkota_id = w.id
    GROUP BY w.id, w.kode_wilayah, w.nama_kabkota
    ORDER BY w.nama_kabkota ASC
")->fetchAll();

$pageTitle = 'Ringkasan Provinsi Jawa Tengah';
require BASE_PATH . '/templates/header_admin.php';
?>
<?php
$scopeKabkotaId = null;
$sdmRoute = 'admin_prov/sdm';
require BASE_PATH . '/templates/partials/sdm_unsur_summary.php';
?>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
  <div class="bg-white rounded-xl border border-slate-200/90 p-5">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Personil Aktif</span>
      <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
    </div>
    <div class="mt-2.5 text-3xl font-extrabold text-slate-900 tabular-nums"><?= (int) ($kpi['total_aktif'] ?? 0) ?></div>
    <div class="mt-1 text-xs text-slate-500">Siap ditugaskan lintas daerah</div>
  </div>

  <div class="bg-white rounded-xl border border-slate-200/90 p-5">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Menunggu Verifikasi</span>
      <span class="w-2 h-2 rounded-full bg-amber-500"></span>
    </div>
    <div class="mt-2.5 text-3xl font-extrabold text-slate-900 tabular-nums"><?= (int) ($kpi['menunggu_verifikasi'] ?? 0) ?></div>
    <div class="mt-1 text-xs text-slate-500">Antrean di PMI Kab/Kota</div>
  </div>

  <div class="bg-white rounded-xl border border-slate-200/90 p-5">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Sinkronisasi MIS</span>
      <span class="w-2 h-2 rounded-full bg-sky-500"></span>
    </div>
    <div class="mt-2.5 text-2xl font-extrabold text-slate-900 tabular-nums">
      <span class="text-emerald-700"><?= (int) ($kpi['sudah_mis'] ?? 0) ?></span>
      <span class="text-slate-300 font-normal mx-1">/</span>
      <span class="text-rose-600"><?= (int) ($kpi['belum_mis'] ?? 0) ?></span>
    </div>
    <div class="mt-1 text-xs text-slate-500">Sudah MIS / Belum MIS</div>
  </div>

  <div class="bg-white rounded-xl border border-slate-200/90 p-5">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">ST Terbit &amp; Mutasi</span>
      <span class="w-2 h-2 rounded-full bg-[#EE2436]"></span>
    </div>
    <div class="mt-2.5 text-3xl font-extrabold text-[#011E41] tabular-nums"><?= $stAktif ?> <span class="text-xs font-semibold text-slate-500">ST Aktif</span></div>
    <div class="mt-1 text-xs text-slate-500"><?= $mutasiJalan ?> mutasi sedang diproses</div>
  </div>
</div>

<div class="bg-white rounded-xl border border-slate-200/90 overflow-hidden">
  <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
    <div>
      <h2 class="text-sm font-bold text-[#011E41]">Rekapitulasi SDM &amp; Nomor MIS per PMI Kab/Kota</h2>
      <p class="text-xs text-slate-500">Agregat data relawan, pegawai, dan pengurus seluruh wilayah Jawa Tengah</p>
    </div>
    <a href="<?= e(route_url('admin_prov/sdm')) ?>" class="px-3.5 py-2 rounded-xl bg-[#011E41] hover:bg-[#10325A] text-white text-xs font-semibold transition">
      Direktori SDM &rarr;
    </a>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-sm text-left">
      <thead class="bg-[#EEF3F8] text-[#011E41] text-[11px] font-semibold uppercase tracking-wider border-b border-slate-200">
        <tr>
          <th class="px-5 py-3">Kode</th>
          <th class="px-5 py-3">PMI Kab/Kota</th>
          <th class="px-5 py-3 text-right">SDM Aktif</th>
          <th class="px-5 py-3 text-right">Menunggu Verif</th>
          <th class="px-5 py-3 text-right">Sudah MIS</th>
          <th class="px-5 py-3 text-right">Belum MIS</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100 tabular-nums">
        <?php foreach ($rekapWilayah as $row): ?>
          <tr class="hover:bg-slate-50/70 transition-colors">
            <td class="px-5 py-3 font-mono text-xs text-slate-500"><?= e($row['kode_wilayah']) ?></td>
            <td class="px-5 py-3 font-semibold text-slate-800"><?= e($row['nama_kabkota']) ?></td>
            <td class="px-5 py-3 text-right font-semibold text-emerald-700"><?= (int) $row['sdm_aktif'] ?></td>
            <td class="px-5 py-3 text-right text-amber-600 font-medium"><?= (int) $row['pending_verif'] ?></td>
            <td class="px-5 py-3 text-right text-slate-700"><?= (int) $row['punya_mis'] ?></td>
            <td class="px-5 py-3 text-right text-rose-600 font-medium"><?= (int) $row['belum_mis'] ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
