<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin']);
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = (string) ($_POST['action'] ?? '');

    if ($act === 'save_matrix') {
        $matrix = (array) ($_POST['perms'] ?? []);
        $editableRoles = ['admin_prov', 'kepala_markas', 'pimpinan', 'admin_kabkota', 'personil'];

        $pdo->beginTransaction();
        try {
            $delStmt = $pdo->prepare("DELETE FROM rbac_role_permissions WHERE role_key = :rk");
            $insStmt = $pdo->prepare("INSERT INTO rbac_role_permissions (role_key, permission_id) VALUES (:rk, :pid)");

            foreach ($editableRoles as $rk) {
                $delStmt->execute([':rk' => $rk]);
                $selectedIds = array_unique(array_map('intval', (array) ($matrix[$rk] ?? [])));
                foreach ($selectedIds as $pid) {
                    if ($pid > 0) {
                        $insStmt->execute([':rk' => $rk, ':pid' => $pid]);
                    }
                }
            }
            $pdo->commit();
            audit_log('RBAC_MATRIX_UPDATED', 'rbac_role_permissions', null, 'Memperbarui matriks hak akses role.');
            flash_set('success', 'Matriks hak akses RBAC berhasil disimpan.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash_set('error', 'Gagal menyimpan matriks RBAC: ' . $e->getMessage());
        }
        redirect(route_url('superadmin/rbac'));
    }

    if ($act === 'add_permission') {
        $permKey = strtolower(trim((string) ($_POST['perm_key'] ?? '')));
        $nama    = trim((string) ($_POST['nama_permission'] ?? ''));
        $grup    = trim((string) ($_POST['grup_modul'] ?? 'Lainnya'));
        $desk    = trim((string) ($_POST['deskripsi'] ?? ''));

        if ($permKey === '' || $nama === '' || !preg_match('/^[a-z0-9._-]+$/', $permKey)) {
            flash_set('error', 'Key permission hanya boleh huruf kecil, angka, titik, atau underscore.');
            redirect(route_url('superadmin/rbac'));
        }

        try {
            $pdo->prepare("INSERT INTO rbac_permissions (perm_key, nama_permission, grup_modul, deskripsi) VALUES (:k, :n, :g, :d)")
                ->execute([':k' => $permKey, ':n' => $nama, ':g' => $grup, ':d' => $desk ?: null]);
            audit_log('RBAC_PERMISSION_CREATED', 'rbac_permissions', $permKey, "Menambahkan permission {$nama}");
            flash_set('success', "Permission '{$permKey}' berhasil ditambahkan.");
        } catch (Throwable $e) {
            flash_set('error', 'Permission gagal ditambahkan (key mungkin sudah ada).');
        }
        redirect(route_url('superadmin/rbac'));
    }
}

$roles = $pdo->query("SELECT * FROM rbac_roles ORDER BY FIELD(role_key, 'superadmin','admin_prov','pimpinan','admin_kabkota','personil')")->fetchAll();
$perms = $pdo->query("SELECT * FROM rbac_permissions ORDER BY grup_modul ASC, id ASC")->fetchAll();
$rpRows = $pdo->query("SELECT role_key, permission_id FROM rbac_role_permissions")->fetchAll();

$assigned = [];
foreach ($rpRows as $rp) {
    $assigned[$rp['role_key']][(int) $rp['permission_id']] = true;
}

$groupedPerms = [];
foreach ($perms as $p) {
    $groupedPerms[$p['grup_modul']][] = $p;
}

$pageTitle = 'Manajemen RBAC & Hak Akses';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="space-y-6">
  <!-- Matriks Permission -->
  <form method="POST" action="<?= e(route_url('superadmin/rbac')) ?>" class="bg-white rounded-xl border border-slate-200/90 overflow-hidden">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_matrix">
    <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-sm font-bold text-[#011E41]">Matriks Hak Akses (Role-Based Access Control)</h2>
        <p class="text-xs text-slate-500">Centang izin untuk setiap role. Role <strong>superadmin</strong> otomatis memiliki akses penuh.</p>
      </div>
      <button type="submit" class="px-4 py-2 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-semibold transition">
        Simpan Perubahan RBAC
      </button>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-xs text-left">
        <thead class="bg-[#EEF3F8] text-[#011E41] uppercase tracking-wider border-b border-slate-200">
          <tr>
            <th class="px-4 py-3">Permission / Modul</th>
            <th class="px-3 py-3 text-center">Superadmin</th>
            <th class="px-3 py-3 text-center">Admin Prov</th>
            <th class="px-3 py-3 text-center">Kepala Markas</th>
            <th class="px-3 py-3 text-center">Pimpinan</th>
            <th class="px-3 py-3 text-center">Admin Kab/Kota</th>
            <th class="px-3 py-3 text-center">Personil</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($groupedPerms as $group => $items): ?>
            <tr class="bg-slate-50/80">
              <td colspan="7" class="px-4 py-2 font-bold text-[#011E41] text-[11px] uppercase tracking-wider"><?= e($group) ?></td>
            </tr>
            <?php foreach ($items as $p):
                $pid = (int) $p['id'];
            ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-4 py-2.5">
                  <div class="font-semibold text-[#011E41]"><?= e($p['nama_permission']) ?></div>
                  <div class="text-[11px] font-mono text-slate-400"><?= e($p['perm_key']) ?></div>
                </td>
                <td class="px-3 py-2.5 text-center">
                  <input type="checkbox" checked disabled class="w-4 h-4 accent-[#011E41] opacity-50 cursor-not-allowed" title="Superadmin selalu penuh">
                </td>
                <?php foreach (['admin_prov', 'kepala_markas', 'pimpinan', 'admin_kabkota', 'personil'] as $rk): ?>
                  <td class="px-3 py-2.5 text-center">
                    <input type="checkbox" name="perms[<?= $rk ?>][]" value="<?= $pid ?>"
                           <?= !empty($assigned[$rk][$pid]) ? 'checked' : '' ?>
                           class="w-4 h-4 accent-[#EE2436] rounded cursor-pointer">
                  </td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </form>

  <!-- Tambah Permission Baru -->
  <div class="bg-white rounded-xl border border-slate-200/90 p-5">
    <h3 class="text-sm font-bold text-[#011E41] mb-3">Tambah Permission Kustom</h3>
    <form method="POST" action="<?= e(route_url('superadmin/rbac')) ?>" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_permission">
      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Key Permission *</label>
        <input type="text" name="perm_key" required placeholder="modul.aksi" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs font-mono">
      </div>
      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Nama Permission *</label>
        <input type="text" name="nama_permission" required placeholder="Ekspor Laporan PDF" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
      </div>
      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Grup Modul</label>
        <select name="grup_modul" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
          <option value="Superadmin">Superadmin</option>
          <option value="Provinsi">Provinsi</option>
          <option value="Kab/Kota">Kab/Kota</option>
          <option value="Personil">Personil</option>
        </select>
      </div>
      <button type="submit" class="py-2 px-4 rounded-xl bg-[#011E41] hover:bg-[#10325A] text-white text-xs font-semibold">Tambah Permission</button>
    </form>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
