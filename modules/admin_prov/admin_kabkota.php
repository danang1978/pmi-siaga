<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin', 'admin_prov']);
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = (string) ($_POST['action'] ?? '');

    if ($act === 'create') {
        $nik       = preg_replace('/\D+/', '', (string) ($_POST['nik'] ?? '')) ?? '';
        $nomorMis  = null_if_empty((string) ($_POST['nomor_mis'] ?? ''));
        $nama      = trim((string) ($_POST['nama_lengkap'] ?? ''));
        $email     = null_if_empty((string) ($_POST['email'] ?? ''));
        $noWa      = normalize_wa((string) ($_POST['no_wa'] ?? ''));
        $role      = trim((string) ($_POST['role'] ?? 'admin_kabkota'));
        $kabkotaId = (int) ($_POST['kabkota_id'] ?? 0);
        $pass      = (string) ($_POST['password'] ?? 'PmiJateng2026!');

        if (!in_array($role, ['admin_kabkota', 'pimpinan'], true)) {
            $role = 'admin_kabkota';
        }
        if (strlen($nik) !== 16 || $nama === '' || $noWa === '' || ($role === 'admin_kabkota' && $kabkotaId <= 0)) {
            flash_set('error', 'Lengkapi NIK 16 digit, Nama, No. WA, dan Wilayah Kab/Kota untuk Admin Kab/Kota.');
            redirect(route_url('admin_prov/admin_kabkota'));
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("
                INSERT INTO users (nik, nomor_mis, email, no_wa, password, must_change_password, role, kabkota_id, unsur_sdm, status_keanggotaan)
                VALUES (:nik, :mis, :email, :wa, :pw, 1, :role, :kab, :unsur, 'AKTIF')
            ");
            $stmt->execute([
                ':nik'   => $nik,
                ':mis'   => $nomorMis,
                ':email' => $email,
                ':wa'    => $noWa,
                ':pw'    => password_hash($pass, PASSWORD_DEFAULT),
                ':role'  => $role,
                ':kab'   => $role === 'admin_kabkota' ? $kabkotaId : null,
                ':unsur' => $role === 'pimpinan' ? 'PENGURUS' : 'PEGAWAI',
            ]);
            $uid = (int) $pdo->lastInsertId();

            $pdo->prepare("INSERT INTO profil_detail (user_id, nama_lengkap) VALUES (:uid, :nama)")
                ->execute([':uid' => $uid, ':nama' => $nama]);
            $pdo->commit();
            flash_set('success', 'Akun pengelola berhasil dibuat (wajib ganti password saat login pertama).');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash_set('error', 'Gagal membuat akun (NIK/MIS/Email mungkin sudah terdaftar): ' . $e->getMessage());
        }
        redirect(route_url('admin_prov/admin_kabkota'));
    }

    if ($act === 'toggle_status') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        $newStatus = (string) ($_POST['status_keanggotaan'] ?? 'AKTIF');
        if (in_array($newStatus, ['AKTIF', 'DIBEKUKAN'], true)) {
            $pdo->prepare("UPDATE users SET status_keanggotaan = :st WHERE id = :id AND role IN ('admin_kabkota','pimpinan')")
                ->execute([':st' => $newStatus, ':id' => $uid]);
            flash_set('success', 'Status akun pengelola diperbarui.');
        }
        redirect(route_url('admin_prov/admin_kabkota'));
    }
}

$wilayahList = $pdo->query("SELECT id, nama_kabkota FROM wilayah_kabkota ORDER BY nama_kabkota ASC")->fetchAll();
$admins = $pdo->query("
    SELECT u.*, p.nama_lengkap, w.nama_kabkota
    FROM users u
    LEFT JOIN profil_detail p ON p.user_id = u.id
    LEFT JOIN wilayah_kabkota w ON w.id = u.kabkota_id
    WHERE u.role IN ('admin_kabkota', 'pimpinan')
    ORDER BY u.role ASC, w.nama_kabkota ASC
")->fetchAll();

$pageTitle = 'Kelola Admin Kab/Kota & Pimpinan';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm h-fit">
    <h2 class="text-sm font-bold text-slate-900 mb-4">Tambah Akun Admin Kab/Kota / Pimpinan</h2>
    <form method="POST" action="<?= e(route_url('admin_prov/admin_kabkota')) ?>" class="space-y-3">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Role Akun</label>
        <select name="role" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <option value="admin_kabkota">Admin PMI Kab/Kota</option>
          <option value="pimpinan">Pimpinan Provinsi</option>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">PMI Kab/Kota (wajib untuk Admin Kab/Kota)</label>
        <select name="kabkota_id" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <option value="">-- Provinsi (Khusus Pimpinan) --</option>
          <?php foreach ($wilayahList as $w): ?>
            <option value="<?= (int) $w['id'] ?>"><?= e($w['nama_kabkota']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">NIK (16 Digit)</label>
        <input type="text" name="nik" required maxlength="16" minlength="16" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Nomor MIS (Opsional)</label>
        <input type="text" name="nomor_mis" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap</label>
        <input type="text" name="nama_lengkap" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Email (Opsional)</label>
        <input type="email" name="email" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">No. WhatsApp</label>
        <input type="tel" name="no_wa" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Password Awal</label>
        <input type="text" name="password" value="PmiJateng2026!" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-semibold">Buat Akun Pengelola</button>
    </form>
  </div>

  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200">
      <h2 class="text-sm font-bold text-slate-900">Daftar Admin Kab/Kota &amp; Pimpinan</h2>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 text-xs uppercase text-slate-600 border-b border-slate-200">
          <tr>
            <th class="px-4 py-3">Nama &amp; NIK</th>
            <th class="px-4 py-3">Role / Wilayah</th>
            <th class="px-4 py-3">Nomor MIS</th>
            <th class="px-4 py-3">Status</th>
            <th class="px-4 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($admins as $a): ?>
            <tr class="hover:bg-slate-50">
              <td class="px-4 py-3">
                <div class="font-semibold text-slate-800"><?= e($a['nama_lengkap']) ?></div>
                <div class="text-xs font-mono text-slate-500"><?= e($a['nik']) ?> &bull; <?= e($a['no_wa']) ?></div>
              </td>
              <td class="px-4 py-3">
                <div class="text-xs font-semibold uppercase text-slate-700"><?= e($a['role']) ?></div>
                <div class="text-xs text-slate-500"><?= e($a['nama_kabkota'] ?? 'Provinsi Jawa Tengah') ?></div>
              </td>
              <td class="px-4 py-3 font-mono text-xs"><?= e($a['nomor_mis'] ?? '-') ?></td>
              <td class="px-4 py-3">
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold border <?= status_badge_class($a['status_keanggotaan']) ?>">
                  <?= e($a['status_keanggotaan']) ?>
                </span>
              </td>
              <td class="px-4 py-3 text-right">
                <form method="POST" action="<?= e(route_url('admin_prov/admin_kabkota')) ?>" class="inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_status">
                  <input type="hidden" name="user_id" value="<?= (int) $a['id'] ?>">
                  <?php if ($a['status_keanggotaan'] === 'AKTIF'): ?>
                    <input type="hidden" name="status_keanggotaan" value="DIBEKUKAN">
                    <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline">Bekukan</button>
                  <?php else: ?>
                    <input type="hidden" name="status_keanggotaan" value="AKTIF">
                    <button type="submit" class="text-xs font-semibold text-emerald-600 hover:underline">Aktifkan</button>
                  <?php endif; ?>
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
