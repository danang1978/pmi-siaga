<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_once BASE_PATH . '/helpers/upload.php';
require_once BASE_PATH . '/helpers/whatsapp.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('daftar.php'));
}

require_csrf();

$kabkotaId    = (int) ($_POST['kabkota_id'] ?? 0);
$unsurSdm     = trim((string) ($_POST['unsur_sdm'] ?? ''));
$unitId       = (int) ($_POST['unit_id'] ?? 0);
$nik          = preg_replace('/\D+/', '', (string) ($_POST['nik'] ?? '')) ?? '';
$nomorMis     = null_if_empty((string) ($_POST['nomor_mis'] ?? ''));
$namaLengkap  = trim((string) ($_POST['nama_lengkap'] ?? ''));
$jk           = in_array(($_POST['jenis_kelamin'] ?? ''), ['L', 'P'], true) ? $_POST['jenis_kelamin'] : null;
$agama        = in_array(($_POST['agama'] ?? ''), ['ISLAM','KRISTEN','KATOLIK','HINDU','BUDDHA','KONGHUCU','LAINNYA'], true) ? $_POST['agama'] : null;
$isPmr        = in_array($unsurSdm, ['PMR_MULA', 'PMR_MADYA', 'PMR_WIRA'], true);
$nikah        = (!$isPmr && in_array(($_POST['status_pernikahan'] ?? ''), ['BELUM_MENIKAH','MENIKAH','CERAI_HIDUP','CERAI_MATI'], true)) ? $_POST['status_pernikahan'] : null;
$pend         = !$isPmr ? trim((string) ($_POST['pendidikan_terakhir'] ?? '')) : '';
$tempatLahir  = trim((string) ($_POST['tempat_lahir'] ?? ''));
$tglLahir     = null_if_empty((string) ($_POST['tgl_lahir'] ?? ''));
$golDarah     = trim((string) ($_POST['gol_darah'] ?? 'TIDAK_TAHU'));
$statDis      = ($_POST['status_disabilitas'] ?? 'TIDAK') === 'YA' ? 'YA' : 'TIDAK';
$jnsDis       = $statDis === 'YA' ? trim((string) ($_POST['jenis_disabilitas'] ?? '')) : null;
$noWa         = normalize_wa((string) ($_POST['no_wa'] ?? ''));
$email        = null_if_empty((string) ($_POST['email'] ?? ''));
$alamat       = trim((string) ($_POST['alamat'] ?? ''));
$alProv       = trim((string) ($_POST['alamat_provinsi'] ?? ''));
$alKab        = trim((string) ($_POST['alamat_kabkota'] ?? ''));
$alKec        = trim((string) ($_POST['alamat_kecamatan'] ?? ''));
$alDesa       = trim((string) ($_POST['alamat_desa'] ?? ''));
$instansi     = trim((string) ($_POST['instansi_sekolah'] ?? ''));
$angkatan     = trim((string) ($_POST['angkatan_diklat'] ?? ''));
$profesi      = !$isPmr ? (parse_keahlian_input((array) ($_POST['profesi_keahlian_list'] ?? []), (string) ($_POST['profesi_keahlian_lainnya'] ?? '')) ?? '') : '';
$kdNama       = trim((string) ($_POST['kontak_darurat_nama'] ?? ''));
$kdHp         = normalize_wa((string) ($_POST['kontak_darurat_hp'] ?? ''));
$password     = (string) ($_POST['password'] ?? '');
$confirmPass  = (string) ($_POST['confirm_password'] ?? '');

$allowedUnsur = ['PMR_MULA', 'PMR_MADYA', 'PMR_WIRA', 'KSR_PT', 'KSR_MARKAS', 'TSR', 'PEGAWAI', 'PENGURUS'];
$allowedGol   = ['A', 'B', 'AB', 'O', 'TIDAK_TAHU'];

if ($kabkotaId <= 0 || !in_array($unsurSdm, $allowedUnsur, true) || $namaLengkap === '' || strlen($nik) !== 16 || $noWa === '') {
    flash_set('error', 'Lengkapi seluruh data wajib (Kab/Kota, Unsur, NIK 16 digit, Nama Lengkap, No. WhatsApp).');
    redirect(url('daftar.php'));
}

if (strlen($password) < 8 || $password !== $confirmPass) {
    flash_set('error', 'Password minimal 8 karakter dan konfirmasi harus cocok.');
    redirect(url('daftar.php'));
}

if (!in_array($golDarah, $allowedGol, true)) {
    $golDarah = 'TIDAK_TAHU';
}

// Cek duplikasi NIK / Nomor MIS / Email
$chk = db()->prepare("SELECT id, nik, nomor_mis, email FROM users WHERE nik = :nik OR (:mis IS NOT NULL AND nomor_mis = :mis2) OR (:email IS NOT NULL AND email = :email2) LIMIT 1");
$chk->execute([
    ':nik'    => $nik,
    ':mis'    => $nomorMis,
    ':mis2'   => $nomorMis,
    ':email'  => $email,
    ':email2' => $email,
]);
if ($dup = $chk->fetch()) {
    if ($dup['nik'] === $nik) {
        flash_set('error', 'NIK sudah terdaftar di sistem (1 NIK = 1 Akun seumur hidup). Silakan login atau gunakan Lupa Password.');
    } elseif ($nomorMis !== null && $dup['nomor_mis'] === $nomorMis) {
        flash_set('error', 'Nomor MIS sudah terdaftar pada akun lain.');
    } else {
        flash_set('error', 'Email sudah digunakan pada akun lain.');
    }
    redirect(url('daftar.php'));
}

// Upload Pas Foto (wajib)
if (empty($_FILES['foto_profil']['name'])) {
    flash_set('error', 'Pas Foto wajib diisi.');
    redirect(url('daftar.php'));
}

$upFoto = upload_file($_FILES['foto_profil'], 'profil', ['image/jpeg', 'image/png', 'image/webp'], 3145728, true, 800, 80);
if (!$upFoto['ok']) {
    flash_set('error', 'Pas Foto: ' . $upFoto['error']);
    redirect(url('daftar.php'));
}

$pdo = db();
$pdo->beginTransaction();
try {
    $stmtUser = $pdo->prepare("
        INSERT INTO users (nik, nomor_mis, email, no_wa, password, must_change_password, role, kabkota_id, unit_id, unsur_sdm, status_keanggotaan, foto_profil)
        VALUES (:nik, :mis, :email, :wa, :pw, 0, 'personil', :kab, :unit, :unsur, 'MENUNGGU_VERIFIKASI', :foto)
    ");
    $stmtUser->execute([
        ':nik'   => $nik,
        ':mis'   => $nomorMis,
        ':email' => $email,
        ':wa'    => $noWa,
        ':pw'    => password_hash($password, PASSWORD_DEFAULT),
        ':kab'   => $kabkotaId,
        ':unit'  => $unitId > 0 ? $unitId : null,
        ':unsur' => $unsurSdm,
        ':foto'  => $upFoto['path'],
    ]);
    $userId = (int) $pdo->lastInsertId();

    $stmtProf = $pdo->prepare("
        INSERT INTO profil_detail (
            user_id, nama_lengkap, jenis_kelamin, agama, status_pernikahan, pendidikan_terakhir,
            tempat_lahir, tgl_lahir, gol_darah, status_disabilitas, jenis_disabilitas,
            alamat, alamat_provinsi, alamat_kabkota, alamat_kecamatan, alamat_desa,
            instansi_sekolah, angkatan_diklat, profesi_keahlian,
            kontak_darurat_nama, kontak_darurat_hp
        ) VALUES (
            :uid, :nama, :jk, :agama, :nikah, :pend,
            :tmplahir, :tgllahir, :gol, :sdis, :jdis,
            :alamat, :aprov, :akab, :akec, :adesa,
            :instansi, :angkatan, :profesi,
            :kdn, :kdh
        )
    ");
    $stmtProf->execute([
        ':uid'      => $userId,
        ':nama'     => $namaLengkap,
        ':jk'       => $jk,
        ':agama'    => $agama,
        ':nikah'    => $nikah,
        ':pend'     => $pend ?: null,
        ':tmplahir' => $tempatLahir ?: null,
        ':tgllahir' => $tglLahir,
        ':gol'      => $golDarah,
        ':sdis'     => $statDis,
        ':jdis'     => $jnsDis ?: null,
        ':alamat'   => $alamat ?: null,
        ':aprov'    => $alProv ?: null,
        ':akab'     => $alKab ?: null,
        ':akec'     => $alKec ?: null,
        ':adesa'    => $alDesa ?: null,
        ':instansi' => $instansi ?: null,
        ':angkatan' => $angkatan ?: null,
        ':profesi'  => $profesi ?: null,
        ':kdn'      => $kdNama ?: null,
        ':kdh'      => $kdHp ?: null,
    ]);

    $stmtLog = $pdo->prepare("
        INSERT INTO log_status_keanggotaan (user_id, status_lama, status_baru, alasan, changed_by)
        VALUES (:uid, NULL, 'MENUNGGU_VERIFIKASI', 'Pendaftaran mandiri publik', :by)
    ");
    $stmtLog->execute([':uid' => $userId, ':by' => $userId]);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    flash_set('error', 'Terjadi kesalahan saat menyimpan pendaftaran: ' . $e->getMessage());
    redirect(url('daftar.php'));
}

// Kirim notifikasi WA ke Admin Kab/Kota tujuan
$admStmt = $pdo->prepare("SELECT no_wa FROM users WHERE role = 'admin_kabkota' AND kabkota_id = :kab AND status_keanggotaan = 'AKTIF'");
$admStmt->execute([':kab' => $kabkotaId]);
foreach ($admStmt->fetchAll() as $adm) {
    kirim_wa($adm['no_wa'], "[SIM-SDM PMI] Pendaftar baru: {$namaLengkap} (NIK: {$nik}, Unsur: " . unsur_label($unsurSdm) . "). Silakan verifikasi melalui panel Admin Kab/Kota.");
}

flash_set('success', 'Pendaftaran berhasil dikirim! Akun Anda berstatus MENUNGGU VERIFIKASI Admin PMI Kab/Kota.');
redirect(route_url('auth/login'));
