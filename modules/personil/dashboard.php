<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['personil']);
$user = current_user();
$userId = (int) $user['id'];
$pdo = db();

// Statistik aktivitas relawan (agregat ringan)
$stmtStat = $pdo->prepare("
    SELECT
        COUNT(*) AS total_tugas,
        SUM(CASE WHEN p.status_st = 'TERBIT' THEN 1 ELSE 0 END) AS aktif_count,
        SUM(CASE WHEN p.status_st = 'SELESAI' THEN 1 ELSE 0 END) AS selesai_count,
        SUM(CASE WHEN pr.waktu_checkin IS NOT NULL THEN 1 ELSE 0 END) AS presensi_count,
        SUM(CASE WHEN lp.id IS NOT NULL THEN 1 ELSE 0 END) AS laporan_count
    FROM penugasan_personil pp
    INNER JOIN penugasan p ON p.id = pp.penugasan_id
    LEFT JOIN presensi_tugas pr ON pr.penugasan_personil_id = pp.id
    LEFT JOIN laporan_tugas lp ON lp.penugasan_personil_id = pp.id
    WHERE pp.user_id = :uid AND p.status_st IN ('TERBIT', 'SELESAI')
");
$stmtStat->execute([':uid' => $userId]);
$stat = $stmtStat->fetch() ?: [];

$totalTasks    = (int) ($stat['total_tugas'] ?? 0);
$activeCount   = (int) ($stat['aktif_count'] ?? 0);
$doneCount     = (int) ($stat['selesai_count'] ?? 0);
$presensiCount = (int) ($stat['presensi_count'] ?? 0);
$laporanCount  = (int) ($stat['laporan_count'] ?? 0);

$diklatCount = 0;
try {
    $stmtDik = $pdo->prepare("SELECT COUNT(*) FROM riwayat_diklat WHERE user_id = :uid");
    $stmtDik->execute([':uid' => $userId]);
    $diklatCount = (int) $stmtDik->fetchColumn();
} catch (Throwable $e) {
    $diklatCount = 0;
}

$pengumumanCount = 0;
try {
    $stmtPeng = $pdo->prepare("
        SELECT COUNT(*)
        FROM pengumuman pg
        WHERE pg.is_active = 1
          AND pg.tanggal_mulai <= CURDATE()
          AND (pg.tanggal_selesai IS NULL OR pg.tanggal_selesai >= CURDATE())
          AND (pg.tingkat = 'PROVINSI' OR pg.kabkota_id = :kab)
    ");
    $stmtPeng->execute([':kab' => (int) ($user['kabkota_id'] ?? 0)]);
    $pengumumanCount = (int) $stmtPeng->fetchColumn();
} catch (Throwable $e) {
    $pengumumanCount = 0;
}

$agendaCount = 0;
try {
    $stmtAg = $pdo->prepare("
        SELECT COUNT(*)
        FROM agenda_kegiatan a
        WHERE a.is_active = 1
          AND COALESCE(a.tanggal_selesai, a.tanggal_mulai) >= CURDATE()
          AND (a.tingkat = 'PROVINSI' OR a.kabkota_id = :kab)
    ");
    $stmtAg->execute([':kab' => (int) ($user['kabkota_id'] ?? 0)]);
    $agendaCount = (int) $stmtAg->fetchColumn();
} catch (Throwable $e) {
    $agendaCount = 0;
}

$pageTitle = 'Beranda Personil';
require BASE_PATH . '/templates/header_mobile.php';
?>
<!-- 1. Profile Card (2-column, Portrait on Right matching Template) -->
<div class="bg-white rounded-2xl border border-slate-200/80 border-t-[3px] border-t-[#EE2436] shadow-md p-4 flex items-stretch justify-between gap-3">
  <div class="flex-1 min-w-0 flex flex-col justify-between">
    <div>
      <div class="flex items-start justify-between gap-1">
        <h1 class="text-sm font-extrabold text-[#011E41] leading-tight truncate"><?= e($user['nama_lengkap']) ?></h1>
        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-50 text-emerald-700 shrink-0"><?= e($user['status_keanggotaan']) ?></span>
      </div>
      <div class="text-[11px] font-medium text-slate-600 mt-0.5 truncate">
        <?= e(unsur_label($user['unsur_sdm'])) ?> &bull; <?= e($user['nama_kabkota'] ?? 'PMI Jateng') ?>
      </div>
      <div class="border-t border-slate-200 my-2.5"></div>
      <div class="space-y-0.5 text-[11px] text-slate-700">
        <div class="truncate"><span class="text-slate-400">MIS:</span> <span class="font-mono font-semibold"><?= e($user['nomor_mis'] ?: 'Belum Terbit') ?></span></div>
        <div class="truncate"><span class="text-slate-400">NIA:</span> <span class="font-mono"><?= e($user['nia'] ?: '-') ?></span></div>
        <div class="truncate"><span class="text-slate-400">Unit:</span> <?= e($user['nama_unit'] ?: '-') ?></div>
      </div>
    </div>
    <a href="<?= e(route_url('personil/kta')) ?>" class="mt-3 inline-flex items-center gap-1 text-[11px] font-bold text-[#011E41] hover:text-[#EE2436] transition">
      Lihat Detail KTA &raquo;
    </a>
  </div>

  <div class="w-24 shrink-0 flex items-center justify-center">
    <?php if (!empty($user['foto_profil'])): ?>
      <img src="<?= e(url($user['foto_profil'])) ?>" alt="Foto Profil"
           class="w-24 h-28 object-cover rounded-xl border border-slate-200 shadow-xs">
    <?php else: ?>
      <div class="w-24 h-28 rounded-xl bg-rose-50 border border-rose-200/80 flex flex-col items-center justify-center text-[#C8102E]">
        <span class="text-2xl font-extrabold"><?= e(strtoupper(substr((string) ($user['nama_lengkap'] ?? 'P'), 0, 1))) ?></span>
        <span class="text-[9px] font-bold text-[#011E41] mt-1">PERSONIL PMI</span>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Menu Layanan Cepat (4x2 Grid) -->
<div>
  <h2 class="text-xs font-extrabold uppercase tracking-wider text-[#011E41] mb-2">MENU LAYANAN</h2>
  <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-3.5 grid grid-cols-4 gap-2.5 text-center">
    <a href="<?= e(route_url('personil/penugasan')) ?>" class="flex flex-col items-center gap-1.5 py-1 group relative">
      <?php if ($activeCount > 0): ?>
        <span class="absolute top-0 right-2 px-1.5 py-0.2 rounded-full bg-[#EE2436] text-white text-[9px] font-extrabold leading-tight"><?= $activeCount ?></span>
      <?php endif; ?>
      <div class="w-11 h-11 rounded-2xl bg-rose-50 text-[#EE2436] flex items-center justify-center group-active:scale-95 transition">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
      </div>
      <span class="text-[10px] font-bold text-[#011E41]">Tugas</span>
    </a>

    <a href="<?= e(route_url('personil/agenda')) ?>" class="flex flex-col items-center gap-1.5 py-1 group relative">
      <?php if ($agendaCount > 0): ?>
        <span class="absolute top-0 right-2 px-1.5 py-0.2 rounded-full bg-[#011E41] text-white text-[9px] font-extrabold leading-tight"><?= $agendaCount ?></span>
      <?php endif; ?>
      <div class="w-11 h-11 rounded-2xl bg-[#EEF3F8] text-[#011E41] flex items-center justify-center group-active:scale-95 transition">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
      </div>
      <span class="text-[10px] font-bold text-[#011E41]">Agenda</span>
    </a>

    <a href="<?= e(route_url('personil/berita')) ?>" class="flex flex-col items-center gap-1.5 py-1 group">
      <div class="w-11 h-11 rounded-2xl bg-amber-50 text-amber-700 flex items-center justify-center group-active:scale-95 transition">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
      </div>
      <span class="text-[10px] font-bold text-[#011E41]">Berita</span>
    </a>

    <a href="<?= e(route_url('personil/literasi')) ?>" class="flex flex-col items-center gap-1.5 py-1 group">
      <div class="w-11 h-11 rounded-2xl bg-emerald-50 text-emerald-700 flex items-center justify-center group-active:scale-95 transition">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
      </div>
      <span class="text-[10px] font-bold text-[#011E41]">Literasi</span>
    </a>

    <a href="<?= e(route_url('personil/pengumuman')) ?>" class="flex flex-col items-center gap-1.5 py-1 group relative">
      <?php if ($pengumumanCount > 0): ?>
        <span class="absolute top-0 right-2 px-1.5 py-0.2 rounded-full bg-[#EE2436] text-white text-[9px] font-extrabold leading-tight"><?= $pengumumanCount ?></span>
      <?php endif; ?>
      <div class="w-11 h-11 rounded-2xl bg-rose-50 text-[#C8102E] flex items-center justify-center group-active:scale-95 transition">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/></svg>
      </div>
      <span class="text-[10px] font-bold text-[#011E41]">Pengumuman</span>
    </a>

    <a href="<?= e(route_url('personil/kta')) ?>" class="flex flex-col items-center gap-1.5 py-1 group">
      <div class="w-11 h-11 rounded-2xl bg-[#EEF3F8] text-[#011E41] flex items-center justify-center group-active:scale-95 transition">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/></svg>
      </div>
      <span class="text-[10px] font-bold text-[#011E41]">KTA Digital</span>
    </a>

    <a href="<?= e(route_url('personil/mutasi')) ?>" class="flex flex-col items-center gap-1.5 py-1 group">
      <div class="w-11 h-11 rounded-2xl bg-sky-50 text-sky-700 flex items-center justify-center group-active:scale-95 transition">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
      </div>
      <span class="text-[10px] font-bold text-[#011E41]">Mutasi</span>
    </a>

    <a href="<?= e(route_url('feedback/index')) ?>" class="flex flex-col items-center gap-1.5 py-1 group">
      <div class="w-11 h-11 rounded-2xl bg-slate-100 text-slate-700 flex items-center justify-center group-active:scale-95 transition">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"/></svg>
      </div>
      <span class="text-[10px] font-bold text-[#011E41]">Kendala</span>
    </a>
  </div>
</div>

<!-- 2. Aktivitas Relawan (4-Circle KPI Card matching Template) -->
<div>
  <h2 class="text-xs font-extrabold uppercase tracking-wider text-[#011E41] mb-2">AKTIVITAS RELAWAN</h2>
  <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-4 space-y-4">
    <div class="flex items-end justify-between">
      <div>
        <div class="text-xs font-bold text-slate-700">Total Penugasan</div>
        <div class="text-2xl font-extrabold text-[#011E41] leading-tight tabular-nums mt-0.5"><?= $totalTasks ?></div>
      </div>
      <div class="text-right">
        <div class="text-xs font-bold text-slate-700">Presensi &ndash; Laporan</div>
        <div class="text-2xl font-extrabold text-[#011E41] leading-tight tabular-nums mt-0.5"><?= $presensiCount ?> / <?= $laporanCount ?></div>
      </div>
    </div>

    <div class="grid grid-cols-4 gap-2 text-center">
      <!-- Aktif (PMI Red) -->
      <a href="<?= e(route_url('personil/penugasan')) ?>" class="flex flex-col items-center group">
        <div class="w-15 h-15 rounded-full bg-[#EE2436] text-white flex flex-col items-center justify-center shadow-xs group-active:scale-95 transition" style="width:60px;height:60px;">
          <svg class="w-4 h-4 mb-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
          <span class="text-sm font-extrabold leading-none tabular-nums"><?= $activeCount ?></span>
        </div>
        <span class="text-[11px] font-semibold text-slate-700 mt-1.5">Aktif</span>
      </a>

      <!-- Selesai (Medical Emerald) -->
      <a href="<?= e(route_url('personil/penugasan')) ?>" class="flex flex-col items-center group">
        <div class="w-15 h-15 rounded-full bg-[#15803D] text-white flex flex-col items-center justify-center shadow-xs group-active:scale-95 transition" style="width:60px;height:60px;">
          <svg class="w-4 h-4 mb-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
          <span class="text-sm font-extrabold leading-none tabular-nums"><?= $doneCount ?></span>
        </div>
        <span class="text-[11px] font-semibold text-slate-700 mt-1.5">Selesai</span>
      </a>

      <!-- Laporan (IFRC Navy) -->
      <a href="<?= e(route_url('personil/penugasan')) ?>" class="flex flex-col items-center group">
        <div class="w-15 h-15 rounded-full bg-[#011E41] text-white flex flex-col items-center justify-center shadow-xs group-active:scale-95 transition" style="width:60px;height:60px;">
          <svg class="w-4 h-4 mb-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
          <span class="text-sm font-extrabold leading-none tabular-nums"><?= $laporanCount ?></span>
        </div>
        <span class="text-[11px] font-semibold text-slate-700 mt-1.5">Laporan</span>
      </a>

      <!-- Diklat (Deep Crimson) -->
      <a href="<?= e(route_url('personil/profil')) ?>" class="flex flex-col items-center group">
        <div class="w-15 h-15 rounded-full bg-[#991B1B] text-white flex flex-col items-center justify-center shadow-xs group-active:scale-95 transition" style="width:60px;height:60px;">
          <svg class="w-4 h-4 mb-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/></svg>
          <span class="text-sm font-extrabold leading-none tabular-nums"><?= $diklatCount ?></span>
        </div>
        <span class="text-[11px] font-semibold text-slate-700 mt-1.5">Diklat</span>
      </a>
    </div>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_mobile.php'; ?>
