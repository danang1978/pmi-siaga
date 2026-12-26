<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin', 'admin_prov', 'pimpinan']);
$canEdit = in_array(current_role(), ['superadmin', 'admin_prov'], true);
$adminId = (int) current_user()['id'];
$pdo     = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    require_csrf();
    $act     = (string) ($_POST['action'] ?? '');
    $bid     = (int) ($_POST['berita_id'] ?? 0);
    $catatan = trim((string) ($_POST['catatan_admin'] ?? ''));

    $chk = $pdo->prepare("SELECT id, judul FROM berita_kegiatan WHERE id = :id LIMIT 1");
    $chk->execute([':id' => $bid]);
    $row = $chk->fetch();

    if (!$row) {
        flash_set('error', 'Berita tidak ditemukan.');
        redirect(route_url('admin_prov/berita'));
    }

    if (in_array($act, ['TERBIT', 'REVISI', 'DITOLAK'], true)) {
        $pdo->prepare("
            UPDATE berita_kegiatan
            SET status_berita = :st, catatan_admin = :cat, verified_by = :by, verified_at = NOW()
            WHERE id = :id
        ")->execute([
            ':st'  => $act,
            ':cat' => $catatan !== '' ? $catatan : null,
            ':by'  => $adminId,
            ':id'  => $bid,
        ]);
        audit_log('PROV_BERITA_' . $act, 'berita_kegiatan', (string) $bid, "Verifikasi berita '{$row['judul']}' -> {$act}");
        flash_set('success', "Berita '{$row['judul']}' diperbarui ke status {$act}.");
    } elseif ($act === 'HAPUS') {
        $pdo->prepare("DELETE FROM berita_kegiatan WHERE id = :id")->execute([':id' => $bid]);
        audit_log('PROV_BERITA_DELETED', 'berita_kegiatan', (string) $bid, "Hapus berita '{$row['judul']}'");
        flash_set('success', 'Berita berhasil dihapus.');
    }
    redirect(route_url('admin_prov/berita'));
}

$kabFilter    = (int) ($_GET['kabkota_id'] ?? 0);
$statusFilter = trim((string) ($_GET['status'] ?? 'MENUNGGU_VERIFIKASI'));
$where  = ['1=1'];
$params = [];
if ($kabFilter > 0) {
    $where[] = 'b.kabkota_id = :kab';
    $params[':kab'] = $kabFilter;
}
if ($statusFilter !== '' && in_array($statusFilter, ['MENUNGGU_VERIFIKASI', 'TERBIT', 'REVISI', 'DITOLAK'], true)) {
    $where[] = 'b.status_berita = :st';
    $params[':st'] = $statusFilter;
}

$wilayahList = $pdo->query("SELECT id, nama_kabkota FROM wilayah_kabkota ORDER BY nama_kabkota ASC")->fetchAll();
$rows = [];
try {
    $stmt = $pdo->prepare("
        SELECT b.*, p.nama_lengkap AS penulis, u.nik, u.unsur_sdm, w.nama_kabkota
        FROM berita_kegiatan b
        INNER JOIN users u ON u.id = b.user_id
        LEFT JOIN profil_detail p ON p.user_id = u.id
        LEFT JOIN wilayah_kabkota w ON w.id = b.kabkota_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY b.created_at DESC
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} catch (Throwable $e) {
    flash_set('warning', 'Tabel berita_kegiatan belum tersedia. Jalankan sync_all_migrations.sql.');
}

$pageTitle = 'Verifikasi Berita Kegiatan (Provinsi)';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="space-y-5">
  <div class="bg-white rounded-xl border border-slate-200/90 p-4 flex flex-wrap items-center justify-between gap-3">
    <div>
      <h2 class="text-sm font-bold text-[#011E41]">Verifikasi Berita Kegiatan Se-Jawa Tengah (<?= count($rows) ?>)</h2>
      <p class="text-xs text-slate-500">Moderasi dan penerbitan berita kegiatan dari seluruh Kab/Kota.</p>
    </div>
    <form method="GET" action="<?= e(url('index.php')) ?>" class="flex flex-wrap items-center gap-2">
      <input type="hidden" name="r" value="admin_prov/berita">
      <select name="kabkota_id" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
        <option value="0">Semua Wilayah</option>
        <?php foreach ($wilayahList as $w): ?>
          <option value="<?= (int) $w['id'] ?>" <?= $kabFilter === (int) $w['id'] ? 'selected' : '' ?>><?= e($w['nama_kabkota']) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="status" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
        <option value="">Semua Status</option>
        <?php foreach (['MENUNGGU_VERIFIKASI', 'TERBIT', 'REVISI', 'DITOLAK'] as $stOpt): ?>
          <option value="<?= $stOpt ?>" <?= $statusFilter === $stOpt ? 'selected' : '' ?>><?= e($stOpt) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="px-3.5 py-2 rounded-xl bg-[#011E41] text-white text-xs font-semibold">Filter</button>
    </form>
  </div>

  <?php if (!$rows): ?>
    <div class="bg-white rounded-xl border border-slate-200 p-10 text-center text-sm text-slate-400">
      Tidak ada berita pada filter ini.
    </div>
  <?php endif; ?>

  <div class="space-y-4">
    <?php foreach ($rows as $r):
        $st = (string) $r['status_berita'];
        $badge = match ($st) {
            'TERBIT'  => 'bg-emerald-100 text-emerald-800',
            'REVISI'  => 'bg-amber-100 text-amber-800',
            'DITOLAK' => 'bg-rose-100 text-rose-800',
            default   => 'bg-sky-100 text-sky-800',
        };
    ?>
      <div class="bg-white rounded-2xl border border-slate-200/90 p-5 shadow-xs space-y-4">
        <div class="flex flex-col md:flex-row gap-4">
          <?php if (!empty($r['foto_utama'])): ?>
            <img src="<?= e(url($r['foto_utama'])) ?>" alt="Foto Berita" class="w-full md:w-52 h-36 object-cover rounded-xl border border-slate-200 shrink-0">
          <?php endif; ?>
          <div class="flex-1 space-y-1.5">
            <div class="flex flex-wrap items-center gap-2">
              <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold <?= $badge ?>"><?= e($st) ?></span>
              <span class="px-2 py-0.5 rounded bg-rose-50 text-[#EE2436] text-[10px] font-bold"><?= e($r['kategori']) ?></span>
              <span class="text-xs font-semibold text-[#011E41]"><?= e($r['nama_kabkota'] ?? 'PMI Provinsi') ?></span>
              <span class="text-xs text-slate-500">&bull; <?= e(format_tanggal_id($r['tanggal_kegiatan'])) ?> &bull; <?= e($r['lokasi'] ?: '-') ?></span>
            </div>
            <h3 class="text-base font-extrabold text-[#011E41]"><?= e($r['judul']) ?></h3>
            <p class="text-xs text-slate-600 leading-relaxed"><?= nl2br(e($r['isi_berita'])) ?></p>
            <div class="text-[11px] text-slate-400 pt-1">
              Pengirim: <strong class="text-[#011E41]"><?= e($r['penulis'] ?: $r['nik']) ?></strong> (<?= e(unsur_label((string) $r['unsur_sdm'])) ?>)
            </div>
          </div>
        </div>

        <?php if ($canEdit): ?>
        <form method="POST" action="<?= e(route_url('admin_prov/berita')) ?>" class="pt-3 border-t border-slate-100 flex flex-wrap items-end gap-2.5">
          <?= csrf_field() ?>
          <input type="hidden" name="berita_id" value="<?= (int) $r['id'] ?>">
          <div class="flex-1 min-w-[220px]">
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Catatan Admin (Opsional / Alasan Revisi)</label>
            <input type="text" name="catatan_admin" value="<?= e($r['catatan_admin'] ?? '') ?>" placeholder="Catatan untuk penulis..." class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
          </div>
          <button type="submit" name="action" value="TERBIT" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">Terbitkan</button>
          <button type="submit" name="action" value="REVISI" class="px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold">Revisi</button>
          <button type="submit" name="action" value="DITOLAK" class="px-3.5 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold" data-confirm="Tolak berita ini?">Tolak</button>
          <button type="submit" name="action" value="HAPUS" class="px-3.5 py-2 rounded-xl border border-slate-300 text-slate-600 hover:bg-slate-100 text-xs font-semibold" data-confirm="Hapus permanen berita ini?">Hapus</button>
        </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
