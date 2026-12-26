<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['admin_kabkota']);
$kabkotaId = (int) current_kabkota_id();
$adminId   = (int) current_user()['id'];
$pdo       = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
                VALUES ('KABKOTA', :kab, :jdl, :isi, :prio, :mulai, :selesai, 1, :by)
            ")->execute([
                ':kab'     => $kabkotaId,
                ':jdl'     => mb_substr($judul, 0, 200),
                ':isi'     => $isi,
                ':prio'    => $prio,
                ':mulai'   => $mulai,
                ':selesai' => $selesai,
                ':by'      => $adminId,
            ]);
            audit_log('KABKOTA_PENGUMUMAN_CREATED', 'pengumuman', (string) $pdo->lastInsertId(), "Buat pengumuman wilayah: {$judul}");
            flash_set('success', 'Pengumuman wilayah berhasil diterbitkan ke seluruh personil daerah Anda.');
        }
        redirect(route_url('admin_kabkota/pengumuman'));
    }

    if ($act === 'toggle') {
        $pid = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE pengumuman SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id AND tingkat = 'KABKOTA' AND kabkota_id = :kab")
            ->execute([':id' => $pid, ':kab' => $kabkotaId]);
        flash_set('success', 'Status aktif pengumuman diperbarui.');
        redirect(route_url('admin_kabkota/pengumuman'));
    }

    if ($act === 'delete') {
        $pid = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM pengumuman WHERE id = :id AND tingkat = 'KABKOTA' AND kabkota_id = :kab")
            ->execute([':id' => $pid, ':kab' => $kabkotaId]);
        audit_log('KABKOTA_PENGUMUMAN_DELETED', 'pengumuman', (string) $pid, "Hapus pengumuman #{$pid}");
        flash_set('success', 'Pengumuman dihapus.');
        redirect(route_url('admin_kabkota/pengumuman'));
    }
}

$provRows = [];
$rows     = [];
try {
    $provRows = $pdo->query("
        SELECT * FROM pengumuman
        WHERE tingkat = 'PROVINSI' AND is_active = 1
          AND tanggal_mulai <= CURDATE()
          AND (tanggal_selesai IS NULL OR tanggal_selesai >= CURDATE())
        ORDER BY FIELD(prioritas, 'DARURAT', 'PENTING', 'INFO'), created_at DESC
    ")->fetchAll();

    $stmt = $pdo->prepare("
        SELECT pg.*, pr.nama_lengkap AS pembuat
        FROM pengumuman pg
        LEFT JOIN profil_detail pr ON pr.user_id = pg.created_by
        WHERE pg.tingkat = 'KABKOTA' AND pg.kabkota_id = :kab
        ORDER BY pg.is_active DESC, pg.created_at DESC
    ");
    $stmt->execute([':kab' => $kabkotaId]);
    $rows = $stmt->fetchAll();
} catch (Throwable $e) {
    flash_set('warning', 'Tabel pengumuman belum tersedia. Jalankan sync_all_migrations.sql.');
}

$pageTitle = 'Pengumuman Wilayah';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="space-y-6">
  <?php if (!empty($provRows)): ?>
    <div class="bg-[#EEF3F8] border border-[#011E41]/20 rounded-2xl p-5 space-y-2.5">
      <div class="text-xs font-extrabold uppercase tracking-wider text-[#011E41]">Pengumuman Resmi PMI Provinsi Jawa Tengah</div>
      <?php foreach ($provRows as $pr): ?>
        <div class="bg-white rounded-xl border border-slate-200 p-3.5 text-xs">
          <div class="flex items-center gap-2">
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $pr['prioritas'] === 'DARURAT' ? 'bg-rose-100 text-[#EE2436]' : ($pr['prioritas'] === 'PENTING' ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800') ?>"><?= e($pr['prioritas']) ?></span>
            <strong class="text-[#011E41]"><?= e($pr['judul']) ?></strong>
          </div>
          <p class="text-slate-600 mt-1"><?= nl2br(e($pr['isi'])) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="bg-white rounded-2xl border border-slate-200/90 p-6 h-fit space-y-4">
      <div>
        <h2 class="text-sm font-bold text-[#011E41]">Buat Pengumuman Kab/Kota</h2>
        <p class="text-xs text-slate-500 mt-0.5">Tampil ke seluruh personil di wilayah Kab/Kota Anda.</p>
      </div>
      <form method="POST" action="<?= e(route_url('admin_kabkota/pengumuman')) ?>" class="space-y-3 text-xs">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <div>
          <label class="block font-semibold text-[#011E41] mb-1">Judul Pengumuman *</label>
          <input type="text" name="judul" required placeholder="Contoh: Jadwal Apel Relawan..." class="w-full px-3 py-2 rounded-xl border border-slate-300">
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
          Terbitkan ke Wilayah
        </button>
      </form>
    </div>

    <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200/90 p-5 space-y-3">
      <h2 class="text-sm font-bold text-[#011E41]">Daftar Pengumuman Wilayah Anda (<?= count($rows) ?>)</h2>
      <?php if (!$rows): ?>
        <div class="py-8 text-center text-xs text-slate-400">Belum ada pengumuman wilayah yang dibuat.</div>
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
              <div class="flex items-center gap-1.5">
                <form method="POST" action="<?= e(route_url('admin_kabkota/pengumuman')) ?>" class="inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                  <button type="submit" class="px-2.5 py-1 rounded-lg border border-slate-300 text-[11px] font-semibold text-[#011E41] hover:bg-slate-100">
                    <?= $r['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                  </button>
                </form>
                <form method="POST" action="<?= e(route_url('admin_kabkota/pengumuman')) ?>" class="inline" data-confirm="Hapus pengumuman ini?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                  <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-50 text-[#EE2436] hover:bg-[#EE2436] hover:text-white text-[11px] font-semibold">Hapus</button>
                </form>
              </div>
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
