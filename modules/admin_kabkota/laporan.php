<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['admin_kabkota']);
$kabkotaId = current_kabkota_id();
$adminId   = (int) current_user()['id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $laporanId = (int) ($_POST['laporan_id'] ?? 0);
    $catatan   = trim((string) ($_POST['catatan_admin'] ?? ''));

    $upd = $pdo->prepare("
        UPDATE laporan_tugas l
        INNER JOIN penugasan_personil pp ON pp.id = l.penugasan_personil_id
        INNER JOIN users u ON u.id = pp.user_id
        SET l.status_laporan = 'DISETUJUI', l.catatan_admin = :cat, l.verified_by = :by
        WHERE l.id = :lid AND u.kabkota_id = :kab
    ");
    $upd->execute([':cat' => $catatan ?: 'Laporan diterima.', ':by' => $adminId, ':lid' => $laporanId, ':kab' => $kabkotaId]);
    flash_set('success', 'Laporan tugas telah diverifikasi dan disetujui.');
    redirect(route_url('admin_kabkota/laporan'));
}

$stmt = $pdo->prepare("
    SELECT l.*, p.nomor_surat, p.judul_kegiatan, pr.nama_lengkap, u.nomor_mis
    FROM laporan_tugas l
    INNER JOIN penugasan_personil pp ON pp.id = l.penugasan_personil_id
    INNER JOIN penugasan p ON p.id = pp.penugasan_id
    INNER JOIN users u ON u.id = pp.user_id
    LEFT JOIN profil_detail pr ON pr.user_id = u.id
    WHERE u.kabkota_id = :kab
    ORDER BY l.created_at DESC
");
$stmt->execute([':kab' => $kabkotaId]);
$laporans = $stmt->fetchAll();

$pageTitle = 'Verifikasi Laporan Tugas Personil';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="space-y-4">
  <?php if (!$laporans): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center text-slate-400 text-sm">Belum ada laporan tugas masuk.</div>
  <?php endif; ?>
  <?php foreach ($laporans as $l):
      $dokStmt = $pdo->prepare("SELECT file_foto, keterangan FROM laporan_dokumentasi WHERE laporan_id = :lid");
      $dokStmt->execute([':lid' => (int) $l['id']]);
      $fotos = $dokStmt->fetchAll();
  ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
      <div class="flex flex-wrap items-start justify-between gap-2 mb-3">
        <div>
          <div class="text-xs font-mono text-slate-500"><?= e($l['nomor_surat']) ?></div>
          <h3 class="text-base font-bold text-slate-900"><?= e($l['judul_kegiatan']) ?></h3>
          <div class="text-xs text-slate-600">Pelapor: <strong><?= e($l['nama_lengkap']) ?></strong> (MIS: <?= e($l['nomor_mis'] ?: '-') ?>) &bull; Layanan: <?= (int) $l['jumlah_layanan'] ?></div>
        </div>
        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold border <?= status_badge_class($l['status_laporan']) ?>"><?= e($l['status_laporan']) ?></span>
      </div>
      <p class="text-sm text-slate-700 bg-slate-50 rounded-xl p-3 mb-3"><?= nl2br(e($l['ringkasan_kegiatan'])) ?></p>
      <?php if ($fotos): ?>
        <div class="flex flex-wrap gap-2 mb-3">
          <?php foreach ($fotos as $ft): ?>
            <a href="<?= e(url($ft['file_foto'])) ?>" target="_blank">
              <img src="<?= e(url($ft['file_foto'])) ?>" alt="Dokumentasi" class="w-20 h-20 object-cover rounded-xl border border-slate-200">
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if ($l['status_laporan'] !== 'DISETUJUI'): ?>
        <form method="POST" action="<?= e(route_url('admin_kabkota/laporan')) ?>" class="flex flex-wrap gap-2 items-center pt-2 border-t border-slate-100">
          <?= csrf_field() ?>
          <input type="hidden" name="laporan_id" value="<?= (int) $l['id'] ?>">
          <input type="text" name="catatan_admin" placeholder="Catatan verifikasi (opsional)..." class="flex-1 min-w-[200px] px-3 py-2 rounded-xl border border-slate-300 text-xs">
          <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">Setujui Laporan</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
