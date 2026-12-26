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
    $act = (string) ($_POST['action'] ?? '');

    if ($act === 'create') {
        $judul   = trim((string) ($_POST['judul'] ?? ''));
        $isi     = trim((string) ($_POST['isi'] ?? ''));
        $prio    = trim((string) ($_POST['prioritas'] ?? 'INFO'));
        $mulai   = trim((string) ($_POST['tanggal_mulai'] ?? date('Y-m-d')));
        $selesai = null_if_empty((string) ($_POST['tanggal_selesai'] ?? ''));

        if ($judul === '' || $isi === '' || $mulai === '') {
            flash_set('error', 'Judul, isi pengumuman, dan tanggal mulai wajib diisi.');
        } else {
            if (!in_array($prio, ['INFO', 'PENTING', 'DARURAT'], true)) $prio = 'INFO';
            $pdo->prepare("
                INSERT INTO pengumuman (tingkat, kabkota_id, judul, isi, prioritas, tanggal_mulai, tanggal_selesai, is_active, created_by)
                VALUES ('PROVINSI', NULL, :jdl, :isi, :prio, :mulai, :selesai, 1, :by)
            ")->execute([
                ':jdl'     => mb_substr($judul, 0, 200),
                ':isi'     => $isi,
                ':prio'    => $prio,
                ':mulai'   => $mulai,
                ':selesai' => $selesai,
                ':by'      => $adminId,
            ]);
            audit_log('PROV_PENGUMUMAN_CREATED', 'pengumuman', (string) $pdo->lastInsertId(), "Buat pengumuman Se-Jateng: {$judul}");
            flash_set('success', 'Pengumuman Provinsi untuk seluruh wilayah se-Jawa Tengah berhasil diterbitkan.');
        }
        redirect(route_url('admin_prov/pengumuman'));
    }

    if ($act === 'toggle') {
        $pid = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE pengumuman SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id AND tingkat = 'PROVINSI'")
            ->execute([':id' => $pid]);
        flash_set('success', 'Status aktif pengumuman diperbarui.');
        redirect(route_url('admin_prov/pengumuman'));
    }

    if ($act === 'delete') {
        $pid = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM pengumuman WHERE id = :id AND tingkat = 'PROVINSI'")
            ->execute([':id' => $pid]);
        audit_log('PROV_PENGUMUMAN_DELETED', 'pengumuman', (string) $pid, "Hapus pengumuman #{$pid}");
        flash_set('success', 'Pengumuman dihapus.');
        redirect(route_url('admin_prov/pengumuman'));
    }
}

$rows = [];
try {
    $rows = $pdo->query("
        SELECT pg.*, pr.nama_lengkap AS pembuat
        FROM pengumuman pg
        LEFT JOIN profil_detail pr ON pr.user_id = pg.created_by
        WHERE pg.tingkat = 'PROVINSI'
        ORDER BY pg.is_active DESC, pg.created_at DESC
    ")->fetchAll();
} catch (Throwable $e) {
    flash_set('warning', 'Tabel pengumuman belum tersedia. Jalankan sync_all_migrations.sql.');
}

$pageTitle = 'Pengumuman Resmi Se-Jawa Tengah';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <?php if ($canEdit): ?>
  <div class="bg-white rounded-2xl border border-slate-200/90 p-6 h-fit space-y-4">
    <div>
      <h2 class="text-sm font-bold text-[#011E41]">Buat Pengumuman Provinsi</h2>
      <p class="text-xs text-slate-500 mt-0.5">Tampil ke seluruh personil dan Admin 35 Kab/Kota se-Jawa Tengah.</p>
    </div>
    <form method="POST" action="<?= e(route_url('admin_prov/pengumuman')) ?>" class="space-y-3 text-xs">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Judul Pengumuman *</label>
        <input type="text" name="judul" required placeholder="Contoh: Siaga Bencana Hidrometeorologi..." class="w-full px-3 py-2 rounded-xl border border-slate-300">
      </div>
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Prioritas</label>
        <select name="prioritas" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white">
          <option value="INFO">INFO (Informasi Umum)</option>
          <option value="PENTING">PENTING (Perhatian Khusus)</option>
          <option value="DARURAT">DARURAT (Siaga / Segera)</option>
        </select>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="block font-semibold text-[#011E41] mb-1">Mulai Tampil *</label>
          <input type="date" name="tanggal_mulai" required value="<?= e(date('Y-m-d')) ?>" class="w-full px-2.5 py-2 rounded-xl border border-slate-300">
        </div>
        <div>
          <label class="block font-semibold text-[#011E41] mb-1">Berakhir (Opsional)</label>
          <input type="date" name="tanggal_selesai" class="w-full px-2.5 py-2 rounded-xl border border-slate-300">
        </div>
      </div>
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Isi Pengumuman *</label>
        <textarea name="isi" rows="4" required placeholder="Tulis isi pengumuman..." class="w-full px-3 py-2 rounded-xl border border-slate-300"></textarea>
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white font-bold transition">
        Terbitkan Se-Jawa Tengah
      </button>
    </form>
  </div>
  <?php endif; ?>

  <div class="<?= $canEdit ? 'lg:col-span-2' : 'lg:col-span-3' ?> space-y-4">
    <div class="bg-white rounded-2xl border border-slate-200/90 p-5 space-y-3">
      <h2 class="text-sm font-bold text-[#011E41]">Daftar Pengumuman Provinsi (<?= count($rows) ?>)</h2>
      <?php if (!$rows): ?>
        <div class="py-8 text-center text-xs text-slate-400">Belum ada pengumuman tingkat Provinsi.</div>
      <?php endif; ?>
      <div class="space-y-3">
        <?php foreach ($rows as $r):
            $prioCls = match ($r['prioritas']) {
                'DARURAT' => 'bg-rose-100 text-[#EE2436]',
                'PENTING' => 'bg-amber-100 text-amber-800',
                default   => 'bg-sky-100 text-sky-800',
            };
        ?>
          <div class="p-4 rounded-xl border border-slate-200 <?= $r['is_active'] ? 'bg-white' : 'bg-slate-50 opacity-70' ?> space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $prioCls ?>"><?= e($r['prioritas']) ?></span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $r['is_active'] ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' ?>">
                  <?= $r['is_active'] ? 'AKTIF' : 'NONAKTIF' ?>
                </span>
                <span class="text-[11px] text-slate-400"><?= e(format_tanggal_id($r['tanggal_mulai'])) ?><?= !empty($r['tanggal_selesai']) ? ' s.d. ' . e(format_tanggal_id($r['tanggal_selesai'])) : '' ?></span>
              </div>
              <?php if ($canEdit): ?>
              <div class="flex items-center gap-1.5">
                <form method="POST" action="<?= e(route_url('admin_prov/pengumuman')) ?>" class="inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                  <button type="submit" class="px-2.5 py-1 rounded-lg border border-slate-300 text-[11px] font-semibold text-[#011E41] hover:bg-slate-100">
                    <?= $r['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                  </button>
                </form>
                <form method="POST" action="<?= e(route_url('admin_prov/pengumuman')) ?>" class="inline" data-confirm="Hapus pengumuman ini?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                  <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-50 text-[#EE2436] hover:bg-[#EE2436] hover:text-white text-[11px] font-semibold">Hapus</button>
                </form>
              </div>
              <?php endif; ?>
            </div>
            <h3 class="text-sm font-bold text-[#011E41]"><?= e($r['judul']) ?></h3>
            <p class="text-xs text-slate-600 leading-relaxed"><?= nl2br(e($r['isi'])) ?></p>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
