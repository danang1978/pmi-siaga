<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once BASE_PATH . '/helpers/whatsapp.php';

$step = $_SESSION['otp_reset_step'] ?? 'request';
$resetIdentifier = $_SESSION['otp_reset_identifier'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? 'request_otp');

    if ($action === 'request_otp') {
        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        $waNorm = normalize_wa($identifier);

        $stmt = db()->prepare("
            SELECT u.id, u.no_wa, p.nama_lengkap
            FROM users u
            LEFT JOIN profil_detail p ON p.user_id = u.id
            WHERE u.nik = :id_nik
               OR u.nomor_mis = :id_mis
               OR u.nia = :id_nia
               OR u.no_wa = :id_wa
            LIMIT 1
        ");
        $stmt->execute([
            ':id_nik' => $identifier,
            ':id_mis' => $identifier,
            ':id_nia' => $identifier,
            ':id_wa'  => $waNorm !== '' ? $waNorm : $identifier,
        ]);
        $user = $stmt->fetch();

        if (!$user) {
            flash_set('error', 'Akun tidak ditemukan berdasarkan NIK / Nomor MIS / NIA / No. WhatsApp tersebut.');
        } else {
            $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $expiresAt = date('Y-m-d H:i:s', time() + 600); // 10 menit

            $ins = db()->prepare("INSERT INTO password_resets (user_id, otp_code, expires_at, is_used) VALUES (:uid, :otp, :exp, 0)");
            $ins->execute([
                ':uid' => (int) $user['id'],
                ':otp' => $otp,
                ':exp' => $expiresAt,
            ]);

            $nama = $user['nama_lengkap'] ?: 'Relawan PMI';
            kirim_wa($user['no_wa'], "[SIM-SDM PMI] Halo {$nama}, kode OTP reset password Anda adalah: *{$otp}*. Berlaku 10 menit. Jangan berikan kode ini kepada siapapun.");

            $_SESSION['otp_reset_step'] = 'verify';
            $_SESSION['otp_reset_user_id'] = (int) $user['id'];
            $_SESSION['otp_reset_identifier'] = $identifier;

            flash_set('success', 'Kode OTP 6 digit telah dikirim ke nomor WhatsApp terdaftar (berlaku 10 menit).');
            redirect(url('lupa_password.php'));
        }
    } elseif ($action === 'verify_otp') {
        $userId      = (int) ($_SESSION['otp_reset_user_id'] ?? 0);
        $otpCode     = trim((string) ($_POST['otp_code'] ?? ''));
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPass = (string) ($_POST['confirm_password'] ?? '');

        if ($userId <= 0 || $otpCode === '') {
            flash_set('error', 'Sesi OTP tidak valid. Silakan minta ulang OTP.');
            unset($_SESSION['otp_reset_step'], $_SESSION['otp_reset_user_id']);
            redirect(url('lupa_password.php'));
        }

        if (strlen($newPassword) < 8 || $newPassword !== $confirmPass) {
            flash_set('error', 'Password baru minimal 8 karakter dan konfirmasi harus cocok.');
            redirect(url('lupa_password.php'));
        }

        $chk = db()->prepare("
            SELECT id FROM password_resets
            WHERE user_id = :uid AND otp_code = :otp AND is_used = 0 AND expires_at >= NOW()
            ORDER BY id DESC LIMIT 1
        ");
        $chk->execute([':uid' => $userId, ':otp' => $otpCode]);
        $otpRow = $chk->fetch();

        if (!$otpRow) {
            flash_set('error', 'Kode OTP salah, sudah digunakan, atau sudah kedaluwarsa.');
        } else {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $updUser = $pdo->prepare("UPDATE users SET password = :pw, must_change_password = 0 WHERE id = :uid");
                $updUser->execute([':pw' => password_hash($newPassword, PASSWORD_DEFAULT), ':uid' => $userId]);

                $updOtp = $pdo->prepare("UPDATE password_resets SET is_used = 1 WHERE id = :id");
                $updOtp->execute([':id' => (int) $otpRow['id']]);

                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                flash_set('error', 'Gagal memperbarui password.');
                redirect(url('lupa_password.php'));
            }

            unset($_SESSION['otp_reset_step'], $_SESSION['otp_reset_user_id'], $_SESSION['otp_reset_identifier']);
            flash_set('success', 'Password berhasil direset! Silakan login dengan password baru Anda.');
            redirect(route_url('auth/login'));
        }
    } elseif ($action === 'reset_flow') {
        unset($_SESSION['otp_reset_step'], $_SESSION['otp_reset_user_id'], $_SESSION['otp_reset_identifier']);
        redirect(url('lupa_password.php'));
    }
}

$flashes = flash_get();
$step = $_SESSION['otp_reset_step'] ?? 'request';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#FFFFFF">
  <title>Reset Password (OTP WhatsApp) — PMI Jawa Tengah</title>
  <link rel="icon" type="image/jpeg" href="<?= e(url('assets/img/logo-siaga-jateng.jpg')) ?>">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="<?= e(url('assets/css/app.css?v=2')) ?>">
</head>
<body class="bg-[#F4F6F9] min-h-screen flex items-center justify-center p-4 border-t-[3px] border-t-[#EE2436]">
  <div class="max-w-md w-full bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
    <div class="px-6 py-5 border-b border-slate-200 flex items-center gap-3">
      <img src="<?= e(url('assets/img/logo-siaga-jateng.jpg')) ?>" alt="SIAGA JATENG" width="40" height="40" class="w-10 h-10 rounded-xl border border-slate-200 object-cover bg-white">
      <div>
        <h1 class="text-base font-bold text-[#011E41]">Reset Password via OTP WhatsApp</h1>
        <p class="text-xs text-slate-500">SIM-SDM PMI Provinsi Jawa Tengah</p>
      </div>
    </div>

    <div class="p-6 sm:p-7">
      <?php foreach ($flashes as $f): ?>
        <div class="mb-4 px-3.5 py-2.5 rounded-xl text-xs font-medium border <?= $f['type'] === 'error' ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-emerald-50 border-emerald-200 text-emerald-800' ?>">
          <?= e($f['message']) ?>
        </div>
      <?php endforeach; ?>

      <?php if ($step === 'verify'): ?>
        <form method="POST" action="<?= e(url('lupa_password.php')) ?>" class="space-y-4">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="verify_otp">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Kode OTP (6 Digit dari WhatsApp)</label>
            <input type="text" name="otp_code" required maxlength="6" pattern="[0-9]{6}" placeholder="123456"
                   class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-center tracking-[0.35em] font-mono text-lg">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Password Baru (min. 8 karakter)</label>
            <input type="password" name="new_password" required minlength="8" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Ulangi Password Baru</label>
            <input type="password" name="confirm_password" required minlength="8" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
          </div>
          <button type="submit" class="w-full py-2.5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white font-semibold text-sm">
            Verifikasi OTP &amp; Simpan Password
          </button>
        </form>
        <form method="POST" action="<?= e(url('lupa_password.php')) ?>" class="mt-3 text-center">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="reset_flow">
          <button type="submit" class="text-xs text-slate-500 hover:text-[#EE2436] underline">Minta OTP ulang / ganti akun</button>
        </form>
      <?php else: ?>
        <form method="POST" action="<?= e(url('lupa_password.php')) ?>" class="space-y-4">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="request_otp">
          <div>
            <label class="block text-xs font-semibold text-[#011E41] mb-1.5">NIK / Nomor MIS / NIA / Nomor WhatsApp</label>
            <input type="text" name="identifier" required placeholder="Contoh: 3374... atau 0856..."
                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
          </div>
          <button type="submit" class="w-full py-2.5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white font-semibold text-sm">
            Kirim Kode OTP ke WhatsApp
          </button>
        </form>
      <?php endif; ?>

      <div class="mt-6 pt-4 border-t border-slate-200 text-center">
        <a href="<?= e(route_url('auth/login')) ?>" class="text-xs font-semibold text-[#EE2436] hover:underline">&larr; Kembali ke Halaman Login</a>
      </div>
    </div>
  </div>
</body>
</html>
