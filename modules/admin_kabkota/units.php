<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['admin_kabkota']);
$kabkotaId = current_kabkota_id();
$pdo = db();
$allowedUnsur = ['PMR_MULA','PMR_MADYA','PMR_WIRA','KSR_PT','KSR_MARKAS','TSR','PEGAWAI','PENGURUS'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = (string) ($_POST['action'] ?? '');

    if ($act === 'save') {
        $id    = (int) ($_POST['id'] ?? 0);
        $niu   = null_if_empty(trim((string) ($_POST['nomor_induk_unit'] ?? '')));
        if ($niu !== null) {
            $niu = mb_substr($niu, 0, 50);
        }
        $nama  = trim((string) ($_POST['nama_unit'] ?? ''));
        $unsur = trim((string) ($_POST['jenis_unsur'] ?? ''));

        if ($nama === '' || !in_array($unsur, $allowedUnsur, true)) {
            flash_set('error', 'Nama unit dan jenis unsur wajib diisi.');
            redirect(route_url('admin_kabkota/units'));
        }

        if ($id > 0) {
            $stmt = $pdo->prepare("UPDATE units SET nomor_induk_unit = :niu, nama_unit = :nama, jenis_unsur = :unsur WHERE id = :id AND kabkota_id = :kab");
            $stmt->execute([':niu' => $niu, ':nama' => $nama, ':unsur' => $unsur, ':id' => $id, ':kab' => $kabkotaId]);
            flash_set('success', 'Unit berhasil diperbarui.');
        } else {
            $stmt = $pdo->prepare("INSERT INTO units (kabkota_id, nomor_induk_unit, nama_unit, jenis_unsur) VALUES (:kab, :niu, :nama, :unsur)");
            $stmt->execute([':kab' => $kabkotaId, ':niu' => $niu, ':nama' => $nama, ':unsur' => $unsur]);
            flash_set('success', 'Unit baru berhasil ditambahkan.');
        }
        redirect(route_url('admin_kabkota/units'));
    }

    if ($act === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM units WHERE id = :id AND kabkota_id = :kab");
        $stmt->execute([':id' => $id, ':kab' => $kabkotaId]);
        flash_set('success', 'Unit dihapus.');
        redirect(route_url('admin_kabkota/units'));
    }
}

$editRow = null;
if (isset($_GET['edit'])) {
    $s = $pdo->prepare("SELECT * FROM units WHERE id = :id AND kabkota_id = :kab");
    $s->execute([':id' => (int) $_GET['edit'], ':kab' => $kabkotaId]);
    $editRow = $s->fetch();
}

$stmtList = $pdo->prepare("SELECT * FROM units WHERE kabkota_id = :kab ORDER BY jenis_unsur ASC, nama_unit ASC");
$stmtList->execute([':kab' => $kabkotaId]);
$units = $stmtList->fetchAll();

$pageTitle = 'Kelola Unit & Markas';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm h-fit">
    <h2 class="text-sm font-bold text-slate-900 mb-4"><?= $editRow ? 'Edit Unit' : 'Tambah Unit Baru' ?></h2>
    <form method="POST" action="<?= e(route_url('admin_kabkota/units')) ?>" class="space-y-3">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int) ($editRow['id'] ?? 0) ?>">
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Nomor Induk Unit</label>
        <input type="text" name="nomor_induk_unit" maxlength="50" value="<?= e($editRow['nomor_induk_unit'] ?? '') ?>" placeholder="Contoh: 33.74.01.001"
               class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm font-mono">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Unit / Sekolah / Kampus</label>
        <input type="text" name="nama_unit" required value="<?= e($editRow['nama_unit'] ?? '') ?>" placeholder="Contoh: KSR Markas..."
               class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Jenis Unsur</label>
        <select name="jenis_unsur" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <?php foreach ($allowedUnsur as $u): ?>
            <option value="<?= $u ?>" <?= ($editRow['jenis_unsur'] ?? '') === $u ? 'selected' : '' ?>><?= e(unsur_label($u)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="flex gap-2 pt-2">
        <button type="submit" class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-semibold">Simpan</button>
        <?php if ($editRow): ?>
          <a href="<?= e(route_url('admin_kabkota/units')) ?>" class="px-4 py-2 rounded-xl border border-slate-300 text-xs font-semibold text-slate-600">Batal</a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200">
      <h2 class="text-sm font-bold text-slate-900">Daftar Unit Wilayah (<?= count($units) ?>)</h2>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 text-xs uppercase text-slate-600 border-b border-slate-200">
          <tr>
            <th class="px-4 py-3">Nomor Induk Unit</th>
            <th class="px-4 py-3">Nama Unit</th>
            <th class="px-4 py-3">Unsur</th>
            <th class="px-4 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($units as $u): ?>
            <tr class="hover:bg-slate-50">
              <td class="px-4 py-3 font-mono text-xs text-slate-700"><?= e($u['nomor_induk_unit'] ?: '-') ?></td>
              <td class="px-4 py-3 font-semibold text-slate-800"><?= e($u['nama_unit']) ?></td>
              <td class="px-4 py-3 text-xs font-medium text-slate-600"><?= e(unsur_label($u['jenis_unsur'])) ?></td>
              <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                <a href="<?= e(route_url('admin_kabkota/units', ['edit' => $u['id']])) ?>" class="text-xs font-semibold text-sky-600 hover:underline">Edit</a>
                <form method="POST" action="<?= e(route_url('admin_kabkota/units')) ?>" class="inline" data-confirm="Hapus unit ini?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                  <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline">Hapus</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
