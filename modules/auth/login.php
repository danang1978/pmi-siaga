<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_once BASE_PATH . '/helpers/captcha.php';

if (is_logged_in()) {
    redirect(route_url(dashboard_route_for_role((string) current_role())));
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $identifier   = trim((string) ($_POST['identifier'] ?? ''));
    $password     = (string) ($_POST['password'] ?? '');
    $captchaInput = trim((string) ($_POST['captcha'] ?? ''));

    if ($captchaInput === '' || !verify_captcha_code($captchaInput, 'login')) {
        $error = 'Kode keamanan (CAPTCHA) salah atau kedaluwarsa. Silakan coba lagi.';
    } elseif ($identifier === '' || $password === '') {
        $error = 'Masukkan NIK / Nomor MIS / NIA / Email dan Password.';
    } else {
        $stmt = db()->prepare("
            SELECT u.*, p.nama_lengkap, p.catatan_verifikasi
            FROM users u
            LEFT JOIN profil_detail p ON p.user_id = u.id
            WHERE u.nik = :id_nik
               OR u.nomor_mis = :id_mis
               OR u.nia = :id_nia
               OR u.email = :id_email
            LIMIT 1
        ");
        $stmt->execute([
            ':id_nik'   => $identifier,
            ':id_mis'   => $identifier,
            ':id_nia'   => $identifier,
            ':id_email' => $identifier,
        ]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            $error = 'Identitas atau password salah.';
        } else {
            $status = $user['status_keanggotaan'];
            $blocked = [
                'MENUNGGU_VERIFIKASI' => 'Akun Anda masih menunggu verifikasi Admin PMI Kab/Kota.',
                'REVISI'              => 'Pendaftaran Anda perlu revisi. Catatan Admin: ' . ($user['catatan_verifikasi'] ?: 'Silakan hubungi Admin Kab/Kota.'),
                'DITOLAK'             => 'Mohon maaf, pendaftaran Anda ditolak oleh Admin Kab/Kota.',
                'DIBEKUKAN'           => 'Akun Anda sedang dibekukan. Hubungi Admin PMI Kab/Kota.',
                'TIDAK_AKTIF_ALUMNI'  => 'Status keanggotaan Anda tercatat Tidak Aktif / Alumni.',
            ];

            if (isset($blocked[$status])) {
                $error = $blocked[$status];
            } else {
                session_regenerate_id(true);
                $_SESSION['user'] = ['id' => (int) $user['id']];
                refresh_session_user(db());
                unset($_SESSION['_csrf_token']);
                generate_csrf_token();

                if ((int) $user['must_change_password'] === 1) {
                    flash_set('warning', 'Selamat datang! Anda wajib mengganti password default pada login pertama.');
                    redirect(route_url('auth/ganti_password'));
                }

                flash_set('success', 'Selamat datang kembali, ' . ($user['nama_lengkap'] ?? $user['nik']) . '.');
                redirect(route_url(dashboard_route_for_role($user['role'])));
            }
        }
    }
}

$flashes = flash_get();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#011E41">
  <title>Masuk — <?= e(env_val('APP_NAME', 'SIM-SDM PMI Jawa Tengah')) ?></title>
  <link rel="manifest" href="<?= e(url('manifest.json')) ?>">
  <link rel="icon" type="image/jpeg" href="<?= e(url('assets/img/logo-siaga-jateng.jpg')) ?>">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="<?= e(url('assets/css/app.css?v=2')) ?>">
</head>
<body class="bg-white min-h-screen flex">
  <!-- Left Editorial Panel (IFRC Navy) -->
  <div class="hidden lg:flex lg:w-[46%] xl:w-[44%] surface-obsidian text-white flex-col justify-between p-12 border-r border-white/10">
    <div class="flex items-center gap-3">
      <img src="<?= e(url('assets/img/logo-siaga-jateng.jpg')) ?>" alt="Logo SIAGA JATENG" width="40" height="40" class="w-10 h-10 rounded-xl bg-white object-cover">
      <div>
        <div class="text-sm font-bold tracking-tight">PALANG MERAH INDONESIA</div>
        <div class="text-xs text-blue-200/75">Provinsi Jawa Tengah</div>
      </div>
    </div>

    <div class="max-w-md space-y-6">
      <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/15 text-[11px] font-medium text-blue-100">
        <span class="w-2 h-2 rounded-full bg-[#EE2436]"></span>
        Portal SDM &amp; Penugasan Terpadu 35 Kab/Kota
      </div>
      <h1 class="text-3xl xl:text-4xl font-extrabold tracking-tight leading-[1.15]">
        Sistem Informasi SDM &amp; Penugasan Relawan
      </h1>
      <p class="text-sm text-blue-100/75 leading-relaxed">
        Platform terintegrasi untuk pengelolaan data relawan berbasis Nomor MIS, penerbitan Surat Tugas digital ber-QR Code, serta presensi lapangan real-time.
      </p>

      <div class="pt-4 space-y-3 border-t border-white/15 text-xs text-blue-100/90">
        <div class="flex items-center gap-2.5">
          <span class="w-5 h-5 rounded-md bg-[#EE2436]/20 text-[#FF5A67] flex items-center justify-center text-[11px] font-bold">&#10003;</span>
          <span>Identitas Tunggal 1 NIK &amp; Sinkronisasi Nomor MIS Pusat</span>
        </div>
        <div class="flex items-center gap-2.5">
          <span class="w-5 h-5 rounded-md bg-[#EE2436]/20 text-[#FF5A67] flex items-center justify-center text-[11px] font-bold">&#10003;</span>
          <span>Mutasi Anggota Antar Kab/Kota dengan Dual-Approval</span>
        </div>
        <div class="flex items-center gap-2.5">
          <span class="w-5 h-5 rounded-md bg-[#EE2436]/20 text-[#FF5A67] flex items-center justify-center text-[11px] font-bold">&#10003;</span>
          <span>Surat Tugas Resmi PDF + Verifikasi QR &amp; KTA Digital</span>
        </div>
      </div>
    </div>

    <div class="text-xs text-blue-200/60 flex items-center justify-between">
      <span>&copy; <?= date('Y') ?> PMI Provinsi Jawa Tengah</span>
      <span class="font-mono">SIM-SDM v1.0</span>
    </div>
  </div>

  <!-- Right Login Form Canvas -->
  <div class="flex-1 flex flex-col justify-center px-6 py-10 sm:px-12 lg:px-16 bg-[#F4F6F9] lg:bg-white">
    <div class="max-w-sm w-full mx-auto">
      <!-- Mobile Brand Lockup -->
      <div class="flex items-center gap-3 mb-8 lg:hidden">
        <img src="<?= e(url('assets/img/logo-siaga-jateng.jpg')) ?>" alt="Logo SIAGA JATENG" width="40" height="40" class="w-10 h-10 rounded-xl border border-slate-200 object-cover bg-white">
        <div>
          <div class="text-sm font-bold text-[#011E41]">SIM-SDM PMI Jawa Tengah</div>
          <div class="text-xs text-slate-500">Portal Personil &amp; Pengelola</div>
        </div>
      </div>

      <div class="mb-7">
        <h2 class="text-2xl font-extrabold text-[#011E41] tracking-tight">Masuk ke Akun</h2>
        <p class="text-xs text-slate-500 mt-1">Gunakan NIK, Nomor MIS, NIA, atau Email terdaftar.</p>
      </div>

      <?php foreach ($flashes as $f): ?>
        <div class="mb-4 px-3.5 py-2.5 rounded-xl text-xs font-medium border <?= $f['type'] === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-amber-50 border-amber-200 text-amber-800' ?>">
          <?= e($f['message']) ?>
        </div>
      <?php endforeach; ?>

      <?php if ($error !== null): ?>
        <div class="mb-4 px-3.5 py-2.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium">
          <?= e($error) ?>
        </div>
      <?php endif; ?>

      <form method="POST" action="<?= e(route_url('auth/login')) ?>" class="space-y-4">
        <?= csrf_field() ?>
        <div>
          <label for="identifier" class="block text-xs font-semibold text-[#011E41] mb-1.5">Identitas Akun</label>
          <input id="identifier" name="identifier" type="text" required autocomplete="username"
                 value="<?= e(old_input('identifier')) ?>"
                 placeholder="NIK / Nomor MIS / NIA / Email"
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-sm text-[#011E41] placeholder:text-slate-400 focus:border-[#EE2436] focus:ring-2 focus:ring-[#EE2436]/15 transition">
        </div>

        <div>
          <div class="flex items-center justify-between mb-1.5">
            <label for="password" class="block text-xs font-semibold text-[#011E41]">Password</label>
            <a href="<?= e(url('lupa_password.php')) ?>" class="text-xs font-semibold text-[#EE2436] hover:underline">Lupa Password?</a>
          </div>
          <input id="password" name="password" type="password" required autocomplete="current-password"
                 placeholder="••••••••"
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-sm text-[#011E41] placeholder:text-slate-400 focus:border-[#EE2436] focus:ring-2 focus:ring-[#EE2436]/15 transition">
        </div>

        <div>
          <label for="captcha" class="block text-xs font-semibold text-[#011E41] mb-1.5">Kode Keamanan (CAPTCHA)</label>
          <div class="flex items-center gap-2 mb-2">
            <img id="captchaImg"
                 src="<?= e(route_url('captcha/image', ['t' => time()])) ?>"
                 alt="Kode CAPTCHA"
                 class="h-12 w-40 rounded-xl border border-slate-300 bg-[#EEF3F8] shrink-0 select-none">
            <button type="button"
                    onclick="document.getElementById('captchaImg').src='<?= e(route_url('captcha/image')) ?>&t=' + Date.now();"
                    class="px-3 py-2.5 rounded-xl border border-slate-300 bg-slate-50 hover:bg-[#EEF3F8] text-xs font-semibold text-[#011E41] transition shrink-0"
                    title="Muat ulang kode">
              &#8635; Ganti Kode
            </button>
          </div>
          <input id="captcha" name="captcha" type="text" required maxlength="10" autocomplete="off"
                 placeholder="Masukkan 5 karakter di atas"
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-sm font-mono uppercase tracking-widest text-[#011E41] placeholder:font-sans placeholder:normal-case placeholder:tracking-normal placeholder:text-slate-400 focus:border-[#EE2436] focus:ring-2 focus:ring-[#EE2436]/15 transition">
        </div>

        <button type="submit" class="w-full py-2.5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white font-semibold text-sm shadow-sm transition">
          Masuk
        </button>
      </form>

      <div class="mt-7 pt-5 border-t border-slate-200 flex items-center justify-between text-xs text-slate-600">
        <span>Relawan / anggota baru?</span>
        <a href="<?= e(url('daftar.php')) ?>" class="font-semibold text-[#EE2436] hover:underline">Daftar Mandiri &rarr;</a>
      </div>
    </div>
  </div>
</body>
</html>
