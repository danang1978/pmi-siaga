<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['personil']);
$userId = (int) current_user()['id'];

$stmt = db()->prepare("
    SELECT p.*, pp.id AS pp_id, pp.peran_dalam_tugas,
           pr.waktu_checkin, pr.waktu_checkout, pr.validasi_jarak,
           lp.status_laporan
    FROM penugasan_personil pp
    INNER JOIN penugasan p ON p.id = pp.penugasan_id
    LEFT JOIN presensi_tugas pr ON pr.penugasan_personil_id = pp.id
    LEFT JOIN laporan_tugas lp ON lp.penugasan_personil_id = pp.id
    WHERE pp.user_id = :uid AND p.status_st IN ('TERBIT', 'SELESAI')
    ORDER BY p.tanggal_mulai DESC
");
$stmt->execute([':uid' => $userId]);
$list = $stmt->fetchAll();

$pageTitle = 'Daftar Surat Tugas';
require BASE_PATH . '/templates/header_mobile.php';
?>
<div class="space-y-3">
  <?php if (!$list): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-400">
      Anda belum memiliki Surat Tugas yang diterbitkan.
    </div>
  <?php endif; ?>

  <?php foreach ($list as $t): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-2.5">
      <div class="flex items-center justify-between gap-2">
        <span class="font-mono text-[11px] font-bold text-slate-600"><?= e($t['nomor_surat']) ?></span>
        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold border <?= status_badge_class($t['status_st']) ?>"><?= e($t['status_st']) ?></span>
      </div>
      <div>
        <div class="text-sm font-bold text-slate-900"><?= e($t['judul_kegiatan']) ?></div>
        <div class="text-xs text-slate-500 mt-0.5">Peran: <strong><?= e($t['peran_dalam_tugas']) ?></strong></div>
        <div class="text-xs text-slate-500"><?= e(format_tanggal_id($t['tanggal_mulai'])) ?> s/d <?= e(format_tanggal_id($t['tanggal_selesai'])) ?></div>
        <div class="text-xs text-slate-500"><?= e($t['lokasi_nama']) ?></div>
      </div>

      <div class="flex flex-wrap gap-2 pt-2 border-t border-slate-100">
        <a href="<?= e(route_url('personil/penugasan_pdf', ['id' => $t['id']])) ?>" target="_blank"
           class="px-3 py-2 rounded-xl bg-slate-800 text-white text-xs font-semibold">PDF ST</a>
        <a href="<?= e(route_url('personil/presensi', ['pp_id' => $t['pp_id']])) ?>"
           class="flex-1 py-2 px-3 rounded-xl bg-red-600 text-white text-center text-xs font-semibold">
          <?= empty($t['waktu_checkin']) ? 'Check-In' : (empty($t['waktu_checkout']) ? 'Check-Out' : 'Presensi ✓') ?>
        </a>
        <a href="<?= e(route_url('personil/laporan', ['pp_id' => $t['pp_id']])) ?>"
           class="px-3 py-2 rounded-xl border border-slate-300 text-slate-700 text-xs font-semibold">
          <?= !empty($t['status_laporan']) ? 'Laporan (' . e($t['status_laporan']) . ')' : 'Buat Laporan' ?>
        </a>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php require BASE_PATH . '/templates/footer_mobile.php'; ?>
