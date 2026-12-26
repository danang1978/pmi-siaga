<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['admin_kabkota']);
require_once BASE_PATH . '/helpers/upload.php';

$kabkotaId = (int) current_kabkota_id();
$adminId   = (int) current_user()['id'];
$pdo       = db();

$kategoriMap = [
    'PEDOMAN_PMI'     => 'Pedoman PMI',
    'MODUL_DIKLAT'    => 'Modul Diklat',
    'KEBENCANAAN'     => 'Kebencanaan',
    'KESEHATAN_PP'    => 'Kesehatan & PP',
    'KEPALANGMERAHAN' => 'Kepalangmerahan',
    'LAINNYA'         => 'Lainnya',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = (string) ($_POST['action'] ?? '');

    if ($act === 'create') {
        $judul    = trim((string) ($_POST['judul'] ?? ''));
        $kategori = trim((string) ($_POST['kategori'] ?? 'PEDOMAN_PMI'));
        $penulis  = null_if_empty((string) ($_POST['penulis'] ?? ''));
        $tahunRaw = trim((string) ($_POST['tahun_terbit'] ?? ''));
        $tahun    = ($tahunRaw !== '' && is_numeric($tahunRaw)) ? (int) $tahunRaw : null;
        $desk     = null_if_empty((string) ($_POST['deskripsi'] ?? ''));

        if (!array_key_exists($kategori, $kategoriMap)) {
            $kategori = 'PEDOMAN_PMI';
        }

        if ($judul === '') {
            flash_set('error', 'Judul bacaan wajib diisi.');
            redirect(route_url('admin_kabkota/literasi'));
        }

        if (empty($_FILES['file_pdf']) || ($_FILES['file_pdf']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            flash_set('error', 'File PDF bacaan wajib diunggah.');
            redirect(route_url('admin_kabkota/literasi'));
        }

        $upPdf = upload_file($_FILES['file_pdf'], 'literasi', ['application/pdf'], 20 * 1024 * 1024, false);
        if (!$upPdf['ok']) {
            flash_set('error', 'Upload PDF gagal: ' . $upPdf['error']);
            redirect(route_url('admin_kabkota/literasi'));
        }

        $coverPath = null;
        if (!empty($_FILES['cover_image']) && ($_FILES['cover_image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $upCov = upload_file($_FILES['cover_image'], 'literasi/covers', ['image/jpeg', 'image/png', 'image/webp'], 3 * 1024 * 1024, true, 720, 82);
            if ($upCov['ok']) {
                $coverPath = $upCov['path'];
            }
        }

        $pdo->prepare("
            INSERT INTO literasi_bacaan
                (tingkat, kabkota_id, judul, kategori, penulis, tahun_terbit, deskripsi, cover_image, file_pdf, ukuran_file, is_active, created_by)
            VALUES
                ('KABKOTA', :kab, :jdl, :kat, :pen, :thn, :desk, :cov, :pdf, :sz, 1, :by)
        ")->execute([
            ':kab'  => $kabkotaId,
            ':jdl'  => mb_substr($judul, 0, 200),
            ':kat'  => $kategori,
            ':pen'  => $penulis !== null ? mb_substr($penulis, 0, 120) : null,
            ':thn'  => $tahun,
            ':desk' => $desk,
            ':cov'  => $coverPath,
            ':pdf'  => $upPdf['path'],
            ':sz'   => (int) ($_FILES['file_pdf']['size'] ?? 0),
            ':by'   => $adminId,
        ]);

        audit_log('KABKOTA_LITERASI_CREATED', 'literasi_bacaan', (string) $pdo->lastInsertId(), "Upload bacaan wilayah: {$judul}");
        flash_set('success', 'Bacaan literasi wilayah berhasil diterbitkan.');
        redirect(route_url('admin_kabkota/literasi'));
    }

    if ($act === 'toggle') {
        $lid = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE literasi_bacaan SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id AND tingkat = 'KABKOTA' AND kabkota_id = :kab")
            ->execute([':id' => $lid, ':kab' => $kabkotaId]);
        flash_set('success', 'Status bacaan diperbarui.');
        redirect(route_url('admin_kabkota/literasi'));
    }

    if ($act === 'delete') {
        $lid = (int) ($_POST['id'] ?? 0);
        $st  = $pdo->prepare("SELECT file_pdf, cover_image FROM literasi_bacaan WHERE id = :id AND tingkat = 'KABKOTA' AND kabkota_id = :kab LIMIT 1");
        $st->execute([':id' => $lid, ':kab' => $kabkotaId]);
        $old = $st->fetch();

        if ($old) {
            $pdo->prepare("DELETE FROM literasi_bacaan WHERE id = :id AND tingkat = 'KABKOTA' AND kabkota_id = :kab")
                ->execute([':id' => $lid, ':kab' => $kabkotaId]);
            foreach (['file_pdf', 'cover_image'] as $col) {
                if (!empty($old[$col])) {
                    $fp = realpath(BASE_PATH . '/public/' . ltrim((string) $old[$col], '/'));
                    $uploadsRoot = realpath(BASE_PATH . '/public/uploads');
                    if ($fp && $uploadsRoot && str_starts_with($fp, $uploadsRoot) && is_file($fp)) {
                        @unlink($fp);
                    }
                }
            }
            audit_log('KABKOTA_LITERASI_DELETED', 'literasi_bacaan', (string) $lid, "Hapus bacaan #{$lid}");
            flash_set('success', 'Bacaan literasi dihapus.');
        }
        redirect(route_url('admin_kabkota/literasi'));
    }
}

$provRows = [];
$rows     = [];
try {
    $provRows = $pdo->query("
        SELECT * FROM literasi_bacaan
        WHERE tingkat = 'PROVINSI' AND is_active = 1
        ORDER BY id DESC LIMIT 6
    ")->fetchAll();

    $stmt = $pdo->prepare("
        SELECT l.*, pr.nama_lengkap AS pembuat
        FROM literasi_bacaan l
        LEFT JOIN profil_detail pr ON pr.user_id = l.created_by
        WHERE l.tingkat = 'KABKOTA' AND l.kabkota_id = :kab
        ORDER BY l.is_active DESC, l.id DESC
    ");
    $stmt->execute([':kab' => $kabkotaId]);
    $rows = $stmt->fetchAll();
} catch (Throwable $e) {
    flash_set('warning', 'Tabel literasi_bacaan belum tersedia. Jalankan sync_all_migrations.sql.');
}

$pageTitle = 'Literasi & Bacaan Digital Wilayah';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="space-y-6">
  <?php if (!empty($provRows)): ?>
  <div class="bg-[#EEF3F8] border border-[#011E41]/20 rounded-2xl p-5 space-y-3">
    <div class="text-xs font-extrabold uppercase tracking-wider text-[#011E41]">Koleksi Literasi PMI Provinsi Jawa Tengah</div>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
      <?php foreach ($provRows as $pr): ?>
        <div class="bg-white rounded-xl border border-slate-200 p-3 text-xs flex flex-col justify-between gap-2">
          <div>
            <span class="text-[10px] font-bold text-[#EE2436]"><?= e($kategoriMap[$pr['kategori']] ?? $pr['kategori']) ?></span>
            <div class="font-bold text-[#011E41] mt-0.5 line-clamp-2"><?= e($pr['judul']) ?></div>
          </div>
          <div class="flex gap-1.5">
            <a href="<?= e(route_url('literasi/baca', ['id' => $pr['id']])) ?>" target="_blank" class="px-2.5 py-1 rounded-lg bg-[#011E41] text-white text-[10px] font-bold">Baca Flipbook</a>
            <a href="<?= e(route_url('literasi/download', ['id' => $pr['id']])) ?>" class="px-2.5 py-1 rounded-lg border border-slate-300 text-[#011E41] text-[10px] font-bold">Download</a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="bg-white rounded-2xl border border-slate-200/90 p-6 h-fit space-y-4">
      <div>
        <h2 class="text-sm font-bold text-[#011E41]">Unggah Bacaan Wilayah</h2>
        <p class="text-xs text-slate-500 mt-0.5">Tersedia untuk seluruh relawan di Kab/Kota Anda dalam format Flipbook &amp; Unduhan PDF.</p>
      </div>
      <form method="POST" action="<?= e(route_url('admin_kabkota/literasi')) ?>" enctype="multipart/form-data" class="space-y-3 text-xs">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <div>
          <label class="block font-semibold text-[#011E41] mb-1">Judul Bacaan *</label>
          <input type="text" name="judul" required placeholder="Contoh: Panduan Siaga Bencana Wilayah" class="w-full px-3 py-2 rounded-xl border border-slate-300">
        </div>
        <div>
          <label class="block font-semibold text-[#011E41] mb-1">Kategori *</label>
          <select name="kategori" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white">
            <?php foreach ($kategoriMap as $k => $lbl): ?>
              <option value="<?= $k ?>"><?= e($lbl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div>
            <label class="block font-semibold text-[#011E41] mb-1">Penulis / Penyusun</label>
            <input type="text" name="penulis" placeholder="PMI Kab/Kota" class="w-full px-3 py-2 rounded-xl border border-slate-300">
          </div>
          <div>
            <label class="block font-semibold text-[#011E41] mb-1">Tahun Terbit</label>
            <input type="number" name="tahun_terbit" min="1990" max="2099" value="<?= e(date('Y')) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300">
          </div>
        </div>
        <div>
          <label class="block font-semibold text-[#011E41] mb-1">File PDF * <span class="font-normal text-slate-400">(Maks. 20 MB)</span></label>
          <input type="file" name="file_pdf" accept="application/pdf,.pdf" required class="w-full text-xs file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-[#011E41] file:text-white file:font-semibold">
        </div>
        <div>
          <label class="block font-semibold text-[#011E41] mb-1">Sampul / Cover <span class="font-normal text-slate-400">(Opsional, JPG/PNG)</span></label>
          <input type="file" name="cover_image" accept="image/jpeg,image/png,image/webp" class="w-full text-xs file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-slate-100 file:text-[#011E41] file:font-semibold">
        </div>
        <div>
          <label class="block font-semibold text-[#011E41] mb-1">Ringkasan / Deskripsi</label>
          <textarea name="deskripsi" rows="3" placeholder="Deskripsi singkat isi modul atau buku..." class="w-full px-3 py-2 rounded-xl border border-slate-300"></textarea>
        </div>
        <button type="submit" class="w-full py-2.5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white font-bold transition">
          Terbitkan Bacaan Wilayah
        </button>
      </form>
    </div>

    <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200/90 p-5 space-y-4">
      <h2 class="text-sm font-bold text-[#011E41]">Koleksi Literasi Wilayah Anda (<?= count($rows) ?>)</h2>
      <?php if (!$rows): ?>
        <div class="py-10 text-center text-xs text-slate-400">Belum ada koleksi bacaan wilayah.</div>
      <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <?php foreach ($rows as $r):
              $sizeMb = $r['ukuran_file'] ? number_format(((int) $r['ukuran_file']) / 1048576, 2) . ' MB' : '-';
          ?>
            <div class="rounded-2xl border border-slate-200 p-4 flex gap-3.5 <?= $r['is_active'] ? 'bg-white' : 'bg-slate-50 opacity-70' ?>">
              <div class="w-20 h-28 rounded-xl overflow-hidden shrink-0 border border-slate-200 bg-gradient-to-br from-[#011E41] to-[#10325A] flex items-center justify-center text-white text-center p-2">
                <?php if (!empty($r['cover_image'])): ?>
                  <img src="<?= e(url($r['cover_image'])) ?>" alt="Cover" class="w-full h-full object-cover">
                <?php else: ?>
                  <span class="text-[10px] font-bold leading-tight"><?= e($kategoriMap[$r['kategori']] ?? $r['kategori']) ?></span>
                <?php endif; ?>
              </div>
              <div class="flex-1 min-w-0 flex flex-col justify-between space-y-2">
                <div>
                  <div class="flex items-center justify-between gap-2 text-[10px]">
                    <span class="px-2 py-0.5 rounded-full bg-rose-50 text-[#EE2436] font-bold"><?= e($kategoriMap[$r['kategori']] ?? $r['kategori']) ?></span>
                    <span class="px-2 py-0.5 rounded-full font-bold <?= $r['is_active'] ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' ?>">
                      <?= $r['is_active'] ? 'AKTIF' : 'NONAKTIF' ?>
                    </span>
                  </div>
                  <h3 class="text-xs font-extrabold text-[#011E41] mt-1.5 line-clamp-2"><?= e($r['judul']) ?></h3>
                  <div class="text-[11px] text-slate-500 mt-0.5 truncate">
                    <?= e($r['penulis'] ?: 'PMI') ?><?= !empty($r['tahun_terbit']) ? ' (' . (int) $r['tahun_terbit'] . ')' : '' ?> &bull; <?= e($sizeMb) ?>
                  </div>
                  <div class="text-[10px] text-slate-400 mt-0.5">
                    Dibaca <?= (int) $r['total_dibaca'] ?>x &bull; Diunduh <?= (int) $r['total_diunduh'] ?>x
                  </div>
                </div>

                <div class="flex flex-wrap items-center gap-1.5 pt-1">
                  <a href="<?= e(route_url('literasi/baca', ['id' => $r['id']])) ?>" target="_blank"
                     class="px-2.5 py-1 rounded-lg bg-[#011E41] hover:bg-[#022b5c] text-white text-[10px] font-bold">
                    Baca Flipbook
                  </a>
                  <a href="<?= e(route_url('literasi/download', ['id' => $r['id']])) ?>"
                     class="px-2.5 py-1 rounded-lg border border-slate-300 hover:bg-slate-50 text-[#011E41] text-[10px] font-bold">
                    Download
                  </a>
                  <form method="POST" action="<?= e(route_url('admin_kabkota/literasi')) ?>" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <button type="submit" class="px-2 py-1 rounded-lg border border-slate-200 text-[10px] font-semibold text-slate-600 hover:bg-slate-100">
                      <?= $r['is_active'] ? 'Nonaktif' : 'Aktifkan' ?>
                    </button>
                  </form>
                  <form method="POST" action="<?= e(route_url('admin_kabkota/literasi')) ?>" class="inline" data-confirm="Hapus bacaan ini?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <button type="submit" class="px-2 py-1 rounded-lg bg-rose-50 text-[#EE2436] hover:bg-[#EE2436] hover:text-white text-[10px] font-semibold">Hapus</button>
                  </form>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
