<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin', 'admin_prov', 'pimpinan']);
require_once BASE_PATH . '/helpers/upload.php';
$pdo = db();
$canEdit = in_array(current_role(), ['superadmin', 'admin_prov'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    require_csrf();
    $act = (string) ($_POST['action'] ?? '');

    if ($act === 'save') {
        $id      = (int) ($_POST['id'] ?? 0);
        $kode    = trim((string) ($_POST['kode_wilayah'] ?? ''));
        $nama    = trim((string) ($_POST['nama_kabkota'] ?? ''));
        $alamat  = trim((string) ($_POST['alamat_markas'] ?? ''));

        if ($kode === '' || $nama === '') {
            flash_set('error', 'Kode wilayah dan nama Kab/Kota wajib diisi.');
            redirect(route_url('admin_prov/wilayah'));
        }

        $logoUrl = null;
        if (!empty($_FILES['logo_file']['name'])) {
            $up = upload_file($_FILES['logo_file'], 'kop', ['image/jpeg', 'image/png', 'image/webp'], 2097152, false);
            if ($up['ok']) {
                $logoUrl = $up['path'];
            }
        }

        if ($id > 0) {
            if ($logoUrl !== null) {
                $stmt = $pdo->prepare("UPDATE wilayah_kabkota SET kode_wilayah = :kode, nama_kabkota = :nama, alamat_markas = :alamat, logo_url = :logo WHERE id = :id");
                $stmt->execute([':kode' => $kode, ':nama' => $nama, ':alamat' => $alamat, ':logo' => $logoUrl, ':id' => $id]);
            } else {
                $stmt = $pdo->prepare("UPDATE wilayah_kabkota SET kode_wilayah = :kode, nama_kabkota = :nama, alamat_markas = :alamat WHERE id = :id");
                $stmt->execute([':kode' => $kode, ':nama' => $nama, ':alamat' => $alamat, ':id' => $id]);
            }
            flash_set('success', 'Data wilayah berhasil diperbarui.');
        } else {
            $stmt = $pdo->prepare("INSERT INTO wilayah_kabkota (kode_wilayah, nama_kabkota, alamat_markas, logo_url) VALUES (:kode, :nama, :alamat, :logo)");
            $stmt->execute([':kode' => $kode, ':nama' => $nama, ':alamat' => $alamat, ':logo' => $logoUrl]);
            flash_set('success', 'Wilayah Kab/Kota baru berhasil ditambahkan.');
        }
        redirect(route_url('admin_prov/wilayah'));
    }

    if ($act === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $stmt = $pdo->prepare("DELETE FROM wilayah_kabkota WHERE id = :id");
            $stmt->execute([':id' => $id]);
            flash_set('success', 'Wilayah berhasil dihapus.');
        } catch (Throwable $e) {
            flash_set('error', 'Wilayah tidak dapat dihapus karena masih memiliki data SDM atau penugasan terkait.');
        }
        redirect(route_url('admin_prov/wilayah'));
    }
}

$editRow = null;
if (isset($_GET['edit'])) {
    $s = $pdo->prepare("SELECT * FROM wilayah_kabkota WHERE id = :id");
    $s->execute([':id' => (int) $_GET['edit']]);
    $editRow = $s->fetch();
}

$rows = $pdo->query("SELECT * FROM wilayah_kabkota ORDER BY kode_wilayah ASC")->fetchAll();
$pageTitle = 'Kelola Wilayah PMI Kab/Kota';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <?php if ($canEdit): ?>
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm h-fit">
    <h2 class="text-sm font-bold text-slate-900 mb-4"><?= $editRow ? 'Edit Wilayah Kab/Kota' : 'Tambah Wilayah Kab/Kota' ?></h2>
    <form method="POST" action="<?= e(route_url('admin_prov/wilayah')) ?>" enctype="multipart/form-data" class="space-y-3.5">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int) ($editRow['id'] ?? 0) ?>">
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Kode Wilayah (Kemendagri)</label>
        <input type="text" name="kode_wilayah" required value="<?= e($editRow['kode_wilayah'] ?? '') ?>" placeholder="3374"
               class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Nama PMI Kab/Kota</label>
        <input type="text" name="nama_kabkota" required value="<?= e($editRow['nama_kabkota'] ?? '') ?>" placeholder="PMI Kota Semarang"
               class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Alamat Markas (untuk Kop Surat)</label>
        <textarea name="alamat_markas" rows="3" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"><?= e($editRow['alamat_markas'] ?? '') ?></textarea>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Logo Kab/Kota (Opsional)</label>
        <input type="file" name="logo_file" accept=".jpg,.jpeg,.png,.webp" class="w-full text-xs text-slate-600">
      </div>
      <div class="flex gap-2 pt-2">
        <button type="submit" class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-semibold">Simpan</button>
        <?php if ($editRow): ?>
          <a href="<?= e(route_url('admin_prov/wilayah')) ?>" class="px-4 py-2 rounded-xl border border-slate-300 text-xs font-semibold text-slate-600">Batal</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
  <?php endif; ?>

  <div class="<?= $canEdit ? 'lg:col-span-2' : 'lg:col-span-3' ?> bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200">
      <h2 class="text-sm font-bold text-slate-900">Daftar Wilayah Terdaftar (<?= count($rows) ?>)</h2>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 text-xs uppercase text-slate-600 border-b border-slate-200">
          <tr>
            <th class="px-4 py-3">Kode</th>
            <th class="px-4 py-3">Nama Kab/Kota</th>
            <th class="px-4 py-3">Alamat Markas</th>
            <?php if ($canEdit): ?><th class="px-4 py-3 text-right">Aksi</th><?php endif; ?>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($rows as $r): ?>
            <tr class="hover:bg-slate-50">
              <td class="px-4 py-3 font-mono text-xs"><?= e($r['kode_wilayah']) ?></td>
              <td class="px-4 py-3 font-semibold text-slate-800"><?= e($r['nama_kabkota']) ?></td>
              <td class="px-4 py-3 text-xs text-slate-600"><?= e($r['alamat_markas'] ?? '-') ?></td>
              <?php if ($canEdit): ?>
              <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                <a href="<?= e(route_url('admin_prov/wilayah', ['edit' => $r['id']])) ?>" class="text-xs font-semibold text-sky-600 hover:underline">Edit</a>
                <form method="POST" action="<?= e(route_url('admin_prov/wilayah')) ?>" class="inline" data-confirm="Hapus wilayah ini?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                  <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline">Hapus</button>
                </form>
              </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
