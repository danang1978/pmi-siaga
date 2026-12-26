<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin']);
$pdo = db();
$allRoles = ['superadmin', 'admin_prov', 'kepala_markas', 'pimpinan', 'admin_kabkota', 'personil'];
$allStatuses = ['AKTIF', 'MENUNGGU_VERIFIKASI', 'REVISI', 'CUTI', 'PROSES_MUTASI', 'TIDAK_AKTIF_ALUMNI', 'DIBEKUKAN', 'DITOLAK'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = (string) ($_POST['action'] ?? '');

    if ($act === 'create_user') {
        $nik      = preg_replace('/\D+/', '', (string) ($_POST['nik'] ?? '')) ?? '';
        $nomorMis = null_if_empty((string) ($_POST['nomor_mis'] ?? ''));
        $nama     = trim((string) ($_POST['nama_lengkap'] ?? ''));
        $email    = null_if_empty((string) ($_POST['email'] ?? ''));
        $noWa     = normalize_wa((string) ($_POST['no_wa'] ?? ''));
        $role     = trim((string) ($_POST['role'] ?? 'personil'));
        $kabId    = (int) ($_POST['kabkota_id'] ?? 0);
        $pass     = (string) ($_POST['password'] ?? 'PmiJateng2026!');

        if (!in_array($role, $allRoles, true) || strlen($nik) !== 16 || $nama === '' || $noWa === '') {
            flash_set('error', 'NIK 16 digit, Nama Lengkap, No. WA, dan Role wajib valid.');
            redirect(route_url('superadmin/users'));
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare("
                INSERT INTO users (nik, nomor_mis, email, no_wa, password, must_change_password, role, kabkota_id, unsur_sdm, status_keanggotaan)
                VALUES (:nik, :mis, :email, :wa, :pw, 1, :role, :kab, :unsur, 'AKTIF')
            ")->execute([
                ':nik'   => $nik,
                ':mis'   => $nomorMis,
                ':email' => $email,
                ':wa'    => $noWa,
                ':pw'    => password_hash($pass ?: 'PmiJateng2026!', PASSWORD_DEFAULT),
                ':role'  => $role,
                ':kab'   => $kabId > 0 ? $kabId : null,
                ':unsur' => in_array($role, ['superadmin', 'admin_prov', 'admin_kabkota'], true) ? 'PEGAWAI' : ($role === 'pimpinan' ? 'PENGURUS' : 'TSR'),
            ]);
            $uid = (int) $pdo->lastInsertId();
            $pdo->prepare("INSERT INTO profil_detail (user_id, nama_lengkap) VALUES (:uid, :nama)")
                ->execute([':uid' => $uid, ':nama' => $nama]);
            $pdo->commit();
            audit_log('USER_CREATED', 'users', (string) $uid, "Buat akun {$nama} sebagai role {$role}");
            flash_set('success', "Pengguna {$nama} ({$role}) berhasil dibuat.");
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash_set('error', 'Gagal membuat pengguna: ' . $e->getMessage());
        }
        redirect(route_url('superadmin/users'));
    }

    if ($act === 'update_role_status') {
        $uid       = (int) ($_POST['user_id'] ?? 0);
        $newRole   = trim((string) ($_POST['role'] ?? ''));
        $newStatus = trim((string) ($_POST['status_keanggotaan'] ?? ''));
        $kabId     = (int) ($_POST['kabkota_id'] ?? 0);

        if (!in_array($newRole, $allRoles, true) || !in_array($newStatus, $allStatuses, true)) {
            flash_set('error', 'Role atau status tidak valid.');
            redirect(route_url('superadmin/users'));
        }

        if ($uid === (int) current_user()['id'] && $newRole !== 'superadmin') {
            flash_set('error', 'Anda tidak dapat menurunkan role akun superadmin yang sedang digunakan.');
            redirect(route_url('superadmin/users'));
        }

        $pdo->prepare("UPDATE users SET role = :r, status_keanggotaan = :s, kabkota_id = :k WHERE id = :id")
            ->execute([':r' => $newRole, ':s' => $newStatus, ':k' => $kabId > 0 ? $kabId : null, ':id' => $uid]);
        audit_log('USER_ROLE_STATUS_UPDATED', 'users', (string) $uid, "Role={$newRole}, Status={$newStatus}, Kab={$kabId}");
        flash_set('success', 'Role & status pengguna berhasil diperbarui.');
        redirect(route_url('superadmin/users'));
    }

    if ($act === 'reset_password') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        $tempPass = 'PmiJateng2026!';
        $pdo->prepare("UPDATE users SET password = :pw, must_change_password = 1 WHERE id = :id")
            ->execute([':pw' => password_hash($tempPass, PASSWORD_DEFAULT), ':id' => $uid]);
        audit_log('USER_PASSWORD_RESET', 'users', (string) $uid, 'Reset password ke default + wajib ganti password');
        flash_set('success', "Password pengguna #{$uid} direset ke '{$tempPass}' (wajib ganti saat login).");
        redirect(route_url('superadmin/users'));
    }
}

$q      = trim((string) ($_GET['q'] ?? ''));
$roleF  = trim((string) ($_GET['role'] ?? ''));
$statF  = trim((string) ($_GET['status'] ?? ''));

$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = "(u.nik LIKE :q1 OR u.nomor_mis LIKE :q2 OR u.email LIKE :q3 OR p.nama_lengkap LIKE :q4)";
    $like = '%' . $q . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
    $params[':q4'] = $like;
}
if ($roleF !== '') {
    $where[] = "u.role = :rf";
    $params[':rf'] = $roleF;
}
if ($statF !== '') {
    $where[] = "u.status_keanggotaan = :sf";
    $params[':sf'] = $statF;
}

$stmt = $pdo->prepare("
    SELECT u.*, p.nama_lengkap, w.nama_kabkota
    FROM users u
    LEFT JOIN profil_detail p ON p.user_id = u.id
    LEFT JOIN wilayah_kabkota w ON w.id = u.kabkota_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY FIELD(u.role, 'superadmin','admin_prov','pimpinan','admin_kabkota','personil'), u.id DESC
    LIMIT 150
");
$stmt->execute($params);
$users = $stmt->fetchAll();

$wilayahList = $pdo->query("SELECT id, nama_kabkota FROM wilayah_kabkota ORDER BY nama_kabkota ASC")->fetchAll();
$pageTitle = 'Kelola Pengguna & Role Global';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
  <div class="bg-white rounded-xl border border-slate-200/90 p-5 h-fit">
    <h2 class="text-sm font-bold text-[#011E41] mb-4">Buat Akun Pengguna Baru</h2>
    <form method="POST" action="<?= e(route_url('superadmin/users')) ?>" class="space-y-3">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_user">
      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Role *</label>
        <select name="role" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
          <?php foreach ($allRoles as $rOpt): ?>
            <option value="<?= $rOpt ?>"><?= e($rOpt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Wilayah Kab/Kota (Opsional)</label>
        <select name="kabkota_id" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
          <option value="0">-- Tingkat Provinsi / Pusat --</option>
          <?php foreach ($wilayahList as $w): ?>
            <option value="<?= (int) $w['id'] ?>"><?= e($w['nama_kabkota']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">NIK (16 Digit) *</label>
        <input type="text" name="nik" required maxlength="16" minlength="16" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs font-mono">
      </div>
      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Nomor MIS (Opsional)</label>
        <input type="text" name="nomor_mis" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs font-mono">
      </div>
      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Nama Lengkap *</label>
        <input type="text" name="nama_lengkap" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Email</label>
          <input type="email" name="email" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">No. WA *</label>
          <input type="tel" name="no_wa" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
        </div>
      </div>
      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Password Awal</label>
        <input type="text" name="password" value="PmiJateng2026!" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-semibold">Buat Pengguna</button>
    </form>
  </div>

  <div class="xl:col-span-2 space-y-4">
    <form method="GET" action="<?= e(url('index.php')) ?>" class="bg-white rounded-xl border border-slate-200/90 p-4 grid grid-cols-1 sm:grid-cols-4 gap-2.5">
      <input type="hidden" name="r" value="superadmin/users">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari NIK / MIS / Email / Nama..." class="px-3 py-2 rounded-xl border border-slate-300 text-xs">
      <select name="role" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
        <option value="">Semua Role</option>
        <?php foreach ($allRoles as $rOpt): ?>
          <option value="<?= $rOpt ?>" <?= $roleF === $rOpt ? 'selected' : '' ?>><?= e($rOpt) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="status" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
        <option value="">Semua Status</option>
        <?php foreach ($allStatuses as $sOpt): ?>
          <option value="<?= $sOpt ?>" <?= $statF === $sOpt ? 'selected' : '' ?>><?= e($sOpt) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="px-4 py-2 rounded-xl bg-[#011E41] text-white text-xs font-semibold">Filter</button>
    </form>

    <div class="bg-white rounded-xl border border-slate-200/90 overflow-hidden">
      <div class="px-5 py-3.5 border-b border-slate-200">
        <h2 class="text-sm font-bold text-[#011E41]">Daftar Pengguna (<?= count($users) ?>)</h2>
      </div>
      <div class="divide-y divide-slate-100">
        <?php foreach ($users as $u): ?>
          <div class="p-4 space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <div class="font-bold text-sm text-[#011E41]"><?= e($u['nama_lengkap'] ?? $u['nik']) ?></div>
                <div class="text-xs font-mono text-slate-500">
                  NIK: <?= e($u['nik']) ?> &bull; MIS: <?= e($u['nomor_mis'] ?: '-') ?> &bull; <?= e($u['email'] ?: $u['no_wa']) ?>
                </div>
              </div>
              <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold <?= status_badge_class($u['status_keanggotaan']) ?>"><?= e($u['status_keanggotaan']) ?></span>
            </div>

            <form method="POST" action="<?= e(route_url('superadmin/users')) ?>" class="grid grid-cols-1 sm:grid-cols-4 gap-2 items-center pt-1">
              <?= csrf_field() ?>
              <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
              <select name="role" class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs bg-white font-semibold">
                <?php foreach ($allRoles as $rOpt): ?>
                  <option value="<?= $rOpt ?>" <?= $u['role'] === $rOpt ? 'selected' : '' ?>><?= e($rOpt) ?></option>
                <?php endforeach; ?>
              </select>
              <select name="status_keanggotaan" class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs bg-white">
                <?php foreach ($allStatuses as $sOpt): ?>
                  <option value="<?= $sOpt ?>" <?= $u['status_keanggotaan'] === $sOpt ? 'selected' : '' ?>><?= e($sOpt) ?></option>
                <?php endforeach; ?>
              </select>
              <select name="kabkota_id" class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs bg-white">
                <option value="0">-- Provinsi / Pusat --</option>
                <?php foreach ($wilayahList as $w): ?>
                  <option value="<?= (int) $w['id'] ?>" <?= (int) $u['kabkota_id'] === (int) $w['id'] ? 'selected' : '' ?>><?= e($w['nama_kabkota']) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="flex gap-1.5">
                <button type="submit" name="action" value="update_role_status" class="flex-1 py-1.5 px-2.5 rounded-lg bg-[#011E41] text-white text-xs font-semibold">Simpan</button>
                <button type="submit" name="action" value="reset_password" data-confirm="Reset password akun ini ke default?" class="py-1.5 px-2.5 rounded-lg border border-rose-200 text-rose-700 hover:bg-rose-50 text-xs font-semibold">Reset PW</button>
              </div>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
