<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_login(true);
$user = current_user();
$role = current_role();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $oldPass     = (string) ($_POST['old_password'] ?? '');
    $newPass     = (string) ($_POST['new_password'] ?? '');
    $confirmPass = (string) ($_POST['confirm_password'] ?? '');

    $stmt = db()->prepare("SELECT password FROM users WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => (int) $user['id']]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($oldPass, $row['password'])) {
        flash_set('error', 'Password lama tidak sesuai.');
    } elseif (strlen($newPass) < 8) {
        flash_set('error', 'Password baru minimal 8 karakter.');
    } elseif ($newPass !== $confirmPass) {
        flash_set('error', 'Konfirmasi password baru tidak cocok.');
    } else {
        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        $upd = db()->prepare("UPDATE users SET password = :pw, must_change_password = 0 WHERE id = :id");
        $upd->execute([':pw' => $hash, ':id' => (int) $user['id']]);

        session_regenerate_id(true);
        refresh_session_user(db());
        flash_set('success', 'Password berhasil diperbarui.');
        redirect(route_url(dashboard_route_for_role((string) $role)));
    }
    redirect(route_url('auth/ganti_password'));
}

$pageTitle = 'Ganti Password Mandiri';
$isMobile = ($role === 'personil');
require BASE_PATH . ($isMobile ? '/templates/header_mobile.php' : '/templates/header_admin.php');
?>
<div class="<?= $isMobile ? '' : 'max-w-lg mx-auto' ?>">
  <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
    <?php if ((int) $user['must_change_password'] === 1): ?>
      <div class="mb-4 p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-medium">
        Akun Anda menggunakan password awal dari Admin. Harap buat password baru minimal 8 karakter sebelum melanjutkan.
      </div>
    <?php endif; ?>

    <form method="POST" action="<?= e(route_url('auth/ganti_password')) ?>" class="space-y-4">
      <?= csrf_field() ?>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Password Lama</label>
        <input type="password" name="old_password" required autocomplete="current-password"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-red-500 focus:border-red-500">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Password Baru (min. 8 karakter)</label>
        <input type="password" name="new_password" required minlength="8" autocomplete="new-password"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-red-500 focus:border-red-500">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Ulangi Password Baru</label>
        <input type="password" name="confirm_password" required minlength="8" autocomplete="new-password"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-red-500 focus:border-red-500">
      </div>
      <div class="pt-2 flex items-center gap-3">
        <button type="submit" class="px-5 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white text-sm font-semibold">
          Simpan Password Baru
        </button>
        <?php if ((int) $user['must_change_password'] === 0): ?>
          <a href="<?= e(route_url(dashboard_route_for_role((string) $role))) ?>" class="px-4 py-2.5 rounded-xl border border-slate-300 text-slate-700 text-sm font-medium hover:bg-slate-50">
            Batal
          </a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>
<?php
require BASE_PATH . ($isMobile ? '/templates/footer_mobile.php' : '/templates/footer_admin.php');
