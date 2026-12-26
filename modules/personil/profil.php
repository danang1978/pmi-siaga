<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['personil']);
require_once BASE_PATH . '/helpers/upload.php';

$userId = (int) current_user()['id'];
$pdo    = db();

$allowedGol    = ['A', 'B', 'AB', 'O', 'TIDAK_TAHU'];
$allowedAgama  = ['ISLAM', 'KRISTEN', 'KATOLIK', 'HINDU', 'BUDDHA', 'KONGHUCU', 'LAINNYA'];
$allowedNikah  = ['BELUM_MENIKAH', 'MENIKAH', 'CERAI_HIDUP', 'CERAI_MATI'];
$allowedRhesus = ['+', '-', 'TIDAK_TAHU'];
$allowedPend   = ['SD/MI', 'SMP/MTs', 'SMA/SMK/MA', 'D3', 'S1/D4', 'S2', 'S3'];

$stmt = $pdo->prepare("
    SELECT u.*, p.*, w.nama_kabkota, un.nama_unit
    FROM users u
    LEFT JOIN profil_detail p ON p.user_id = u.id
    LEFT JOIN wilayah_kabkota w ON w.id = u.kabkota_id
    LEFT JOIN units un ON un.id = u.unit_id
    WHERE u.id = :id LIMIT 1
");
$stmt->execute([':id' => $userId]);
$m = $stmt->fetch();

if (!$m) {
    flash_set('error', 'Data profil tidak ditemukan.');
    redirect(route_url('personil/dashboard'));
}

$unsur     = (string) ($m['unsur_sdm'] ?? '');
$isPmr     = in_array($unsur, ['PMR_MULA', 'PMR_MADYA', 'PMR_WIRA'], true);
$isPegawai = ($unsur === 'PEGAWAI');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = (string) ($_POST['action'] ?? '');

    if ($act === 'update_profil') {
        $nama     = trim((string) ($_POST['nama_lengkap'] ?? ''));
        $noWa     = normalize_wa((string) ($_POST['no_wa'] ?? ''));
        $email    = null_if_empty((string) ($_POST['email'] ?? ''));
        $jk       = in_array(($_POST['jenis_kelamin'] ?? ''), ['L', 'P'], true) ? $_POST['jenis_kelamin'] : null;
        $agama    = in_array(($_POST['agama'] ?? ''), $allowedAgama, true) ? $_POST['agama'] : null;
        $nikah    = (!$isPmr && in_array(($_POST['status_pernikahan'] ?? ''), $allowedNikah, true)) ? $_POST['status_pernikahan'] : null;
        $pend     = !$isPmr ? trim((string) ($_POST['pendidikan_terakhir'] ?? '')) : '';
        $tmpLahir = trim((string) ($_POST['tempat_lahir'] ?? ''));
        $tglLahir = null_if_empty((string) ($_POST['tgl_lahir'] ?? ''));
        $golDarah = in_array(($_POST['gol_darah'] ?? 'TIDAK_TAHU'), $allowedGol, true) ? $_POST['gol_darah'] : 'TIDAK_TAHU';
        $rhesus   = in_array(($_POST['rhesus'] ?? 'TIDAK_TAHU'), $allowedRhesus, true) ? $_POST['rhesus'] : 'TIDAK_TAHU';
        $statDis  = ($_POST['status_disabilitas'] ?? 'TIDAK') === 'YA' ? 'YA' : 'TIDAK';
        $jnsDis   = $statDis === 'YA' ? trim((string) ($_POST['jenis_disabilitas'] ?? '')) : null;
        $instansi = !$isPegawai ? trim((string) ($_POST['instansi_sekolah'] ?? '')) : '';
        $angkatan = !$isPegawai ? trim((string) ($_POST['angkatan_diklat'] ?? '')) : '';
        $profesi  = !$isPmr ? (parse_keahlian_input((array) ($_POST['profesi_keahlian_list'] ?? []), (string) ($_POST['profesi_keahlian_lainnya'] ?? '')) ?? '') : '';
        $alamat   = trim((string) ($_POST['alamat'] ?? ''));
        $kdNama   = trim((string) ($_POST['kontak_darurat_nama'] ?? ''));
        $kdHp     = normalize_wa((string) ($_POST['kontak_darurat_hp'] ?? ''));
        $kdHub    = trim((string) ($_POST['kontak_darurat_hubungan'] ?? ''));

        if ($nama === '' || $noWa === '') {
            flash_set('error', 'Nama Lengkap dan No. WhatsApp wajib diisi.');
            redirect(route_url('personil/profil'));
        }

        $fotoPath = $m['foto_profil'] ?? null;
        if (!empty($_FILES['foto_profil']['name'])) {
            $up = upload_file($_FILES['foto_profil'], 'profil', ['image/jpeg', 'image/png', 'image/webp'], 3145728, true, 800, 80);
            if (!$up['ok']) {
                flash_set('error', 'Pas Foto: ' . $up['error']);
                redirect(route_url('personil/profil'));
            }
            $fotoPath = $up['path'];
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE users SET email = :email, no_wa = :wa, foto_profil = :foto WHERE id = :id")
                ->execute([':email' => $email, ':wa' => $noWa, ':foto' => $fotoPath, ':id' => $userId]);

            $pdo->prepare("
                UPDATE profil_detail
                SET nama_lengkap = :nama, jenis_kelamin = :jk, agama = :agama, status_pernikahan = :nikah,
                    pendidikan_terakhir = :pend, tempat_lahir = :tmpl, tgl_lahir = :tgll,
                    gol_darah = :gol, rhesus = :rh, status_disabilitas = :sdis, jenis_disabilitas = :jdis,
                    alamat = :alamat, instansi_sekolah = :inst, angkatan_diklat = :angk, profesi_keahlian = :prof,
                    kontak_darurat_nama = :kdn, kontak_darurat_hp = :kdh, kontak_darurat_hubungan = :kdhub
                WHERE user_id = :uid
            ")->execute([
                ':nama'   => $nama,
                ':jk'     => $jk,
                ':agama'  => $agama,
                ':nikah'  => $nikah,
                ':pend'   => $pend ?: null,
                ':tmpl'   => $tmpLahir ?: null,
                ':tgll'   => $tglLahir,
                ':gol'    => $golDarah,
                ':rh'     => $rhesus,
                ':sdis'   => $statDis,
                ':jdis'   => $jnsDis ?: null,
                ':alamat' => $alamat ?: null,
                ':inst'   => $instansi ?: null,
                ':angk'   => $angkatan ?: null,
                ':prof'   => $profesi ?: null,
                ':kdn'    => $kdNama ?: null,
                ':kdh'    => $kdHp ?: null,
                ':kdhub'  => $kdHub ?: null,
                ':uid'    => $userId,
            ]);

            $pdo->commit();
            $_SESSION['user']['nama_lengkap'] = $nama;
            $_SESSION['user']['foto_profil']  = $fotoPath;
            $_SESSION['user']['no_wa']        = $noWa;
            audit_log('PERSONIL_PROFILE_UPDATED', 'users', (string) $userId, "Personil melengkapi biodata/foto mandiri");
            flash_set('success', 'Biodata & foto profil berhasil diperbarui.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash_set('error', 'Gagal memperbarui profil (cek duplikasi email): ' . $e->getMessage());
        }
        redirect(route_url('personil/profil'));
    }

    if ($act === 'add_diklat') {
        $namaDiklat = trim((string) ($_POST['nama_diklat'] ?? ''));
        $kategori   = trim((string) ($_POST['kategori_diklat'] ?? 'DASAR'));
        $penyel     = trim((string) ($_POST['penyelenggara'] ?? ''));
        $tglMulai   = null_if_empty((string) ($_POST['tanggal_mulai'] ?? ''));
        $tglSelesai = null_if_empty((string) ($_POST['tanggal_selesai'] ?? ''));
        $noSert     = null_if_empty((string) ($_POST['nomor_sertifikat'] ?? ''));
        $ket        = null_if_empty((string) ($_POST['keterangan'] ?? ''));

        if ($namaDiklat === '' || $penyel === '') {
            flash_set('error', 'Nama diklat dan penyelenggara wajib diisi.');
        } else {
            if (!in_array($kategori, ['DASAR', 'SPESIALISASI', 'MANAJEMEN', 'KEPEMIMPINAN', 'LAINNYA'], true)) {
                $kategori = 'LAINNYA';
            }
            try {
                $pdo->prepare("
                    INSERT INTO riwayat_diklat (user_id, nama_diklat, kategori_diklat, penyelenggara, tanggal_mulai, tanggal_selesai, nomor_sertifikat, keterangan, status_verifikasi, created_by)
                    VALUES (:uid, :nama, :kat, :pen, :tm, :ts, :ns, :ket, 'MENUNGGU_VERIFIKASI', :by)
                ")->execute([
                    ':uid' => $userId, ':nama' => $namaDiklat, ':kat' => $kategori, ':pen' => $penyel,
                    ':tm' => $tglMulai, ':ts' => $tglSelesai, ':ns' => $noSert, ':ket' => $ket, ':by' => $userId,
                ]);
            } catch (Throwable $e) {
                $pdo->prepare("
                    INSERT INTO riwayat_diklat (user_id, nama_diklat, kategori_diklat, penyelenggara, tanggal_mulai, tanggal_selesai, nomor_sertifikat, keterangan, created_by)
                    VALUES (:uid, :nama, :kat, :pen, :tm, :ts, :ns, :ket, :by)
                ")->execute([
                    ':uid' => $userId, ':nama' => $namaDiklat, ':kat' => $kategori, ':pen' => $penyel,
                    ':tm' => $tglMulai, ':ts' => $tglSelesai, ':ns' => $noSert, ':ket' => $ket, ':by' => $userId,
                ]);
            }
            audit_log('PERSONIL_DIKLAT_SUBMITTED', 'users', (string) $userId, "Usulan mandiri diklat: {$namaDiklat}");
            flash_set('success', 'Riwayat diklat ditambahkan (menunggu verifikasi Admin).');
        }
        redirect(route_url('personil/profil'));
    }

    if ($act === 'delete_diklat') {
        $did = (int) ($_POST['diklat_id'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM riwayat_diklat WHERE id = :did AND user_id = :uid AND status_verifikasi <> 'TERVERIFIKASI'")
                ->execute([':did' => $did, ':uid' => $userId]);
            flash_set('success', 'Usulan diklat dihapus.');
        } catch (Throwable $e) {
            flash_set('error', 'Tidak dapat menghapus diklat.');
        }
        redirect(route_url('personil/profil'));
    }

    if ($act === 'add_penghargaan') {
        $namaPeng  = trim((string) ($_POST['nama_penghargaan'] ?? ''));
        $tingkat   = trim((string) ($_POST['tingkat'] ?? 'KABKOTA'));
        $pemberi   = trim((string) ($_POST['pemberi'] ?? ''));
        $tglTerima = null_if_empty((string) ($_POST['tanggal_terima'] ?? ''));
        $noPiagam  = null_if_empty((string) ($_POST['nomor_piagam'] ?? ''));
        $ket       = null_if_empty((string) ($_POST['keterangan'] ?? ''));

        if ($namaPeng === '' || $pemberi === '') {
            flash_set('error', 'Nama penghargaan dan pemberi wajib diisi.');
        } else {
            if (!in_array($tingkat, ['UNIT', 'KABKOTA', 'PROVINSI', 'NASIONAL', 'INTERNASIONAL'], true)) {
                $tingkat = 'KABKOTA';
            }
            try {
                $pdo->prepare("
                    INSERT INTO riwayat_penghargaan (user_id, nama_penghargaan, tingkat, pemberi, tanggal_terima, nomor_piagam, keterangan, status_verifikasi, created_by)
                    VALUES (:uid, :nama, :tkt, :pem, :tt, :np, :ket, 'MENUNGGU_VERIFIKASI', :by)
                ")->execute([
                    ':uid' => $userId, ':nama' => $namaPeng, ':tkt' => $tingkat, ':pem' => $pemberi,
                    ':tt' => $tglTerima, ':np' => $noPiagam, ':ket' => $ket, ':by' => $userId,
                ]);
            } catch (Throwable $e) {
                $pdo->prepare("
                    INSERT INTO riwayat_penghargaan (user_id, nama_penghargaan, tingkat, pemberi, tanggal_terima, nomor_piagam, keterangan, created_by)
                    VALUES (:uid, :nama, :tkt, :pem, :tt, :np, :ket, :by)
                ")->execute([
                    ':uid' => $userId, ':nama' => $namaPeng, ':tkt' => $tingkat, ':pem' => $pemberi,
                    ':tt' => $tglTerima, ':np' => $noPiagam, ':ket' => $ket, ':by' => $userId,
                ]);
            }
            audit_log('PERSONIL_AWARD_SUBMITTED', 'users', (string) $userId, "Usulan mandiri penghargaan: {$namaPeng}");
            flash_set('success', 'Riwayat penghargaan ditambahkan (menunggu verifikasi Admin).');
        }
        redirect(route_url('personil/profil'));
    }

    if ($act === 'delete_penghargaan') {
        $pid = (int) ($_POST['penghargaan_id'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM riwayat_penghargaan WHERE id = :pid AND user_id = :uid AND status_verifikasi <> 'TERVERIFIKASI'")
                ->execute([':pid' => $pid, ':uid' => $userId]);
            flash_set('success', 'Usulan penghargaan dihapus.');
        } catch (Throwable $e) {
            flash_set('error', 'Tidak dapat menghapus penghargaan.');
        }
        redirect(route_url('personil/profil'));
    }
}

$diklatList = [];
$awardList  = [];
try {
    $sd = $pdo->prepare("SELECT * FROM riwayat_diklat WHERE user_id = :uid ORDER BY tanggal_mulai DESC, id DESC");
    $sd->execute([':uid' => $userId]);
    $diklatList = $sd->fetchAll();

    $sp = $pdo->prepare("SELECT * FROM riwayat_penghargaan WHERE user_id = :uid ORDER BY tanggal_terima DESC, id DESC");
    $sp->execute([':uid' => $userId]);
    $awardList = $sp->fetchAll();
} catch (Throwable $e) {
}

$keahlianSplit = split_keahlian($m['profesi_keahlian'] ?? null);
$pageTitle = 'Profil Personil';
require BASE_PATH . '/templates/header_mobile.php';
?>
<!-- Ringkasan Profil & Edit Mandiri -->
<div x-data="{ editProfil: false, statDis: '<?= e($m['status_disabilitas'] ?? 'TIDAK') ?>' }" class="bg-white rounded-2xl border border-slate-200 border-t-[3px] border-t-[#EE2436] p-5 shadow-sm space-y-4">
  <div class="flex items-center justify-between gap-3">
    <div class="flex items-center gap-3.5 min-w-0">
      <div class="w-16 h-16 rounded-2xl bg-rose-50 border border-rose-200 overflow-hidden flex items-center justify-center shrink-0">
        <?php if (!empty($m['foto_profil'])): ?>
          <img src="<?= e(url($m['foto_profil'])) ?>" alt="Foto" class="w-full h-full object-cover">
        <?php else: ?>
          <span class="text-xl font-bold text-[#C8102E]"><?= e(substr((string) $m['nama_lengkap'], 0, 1)) ?></span>
        <?php endif; ?>
      </div>
      <div class="min-w-0">
        <h2 class="text-base font-bold text-[#011E41] truncate"><?= e($m['nama_lengkap']) ?></h2>
        <div class="text-xs text-slate-500 truncate"><?= e(unsur_label($m['unsur_sdm'])) ?> &bull; <?= e($m['nama_kabkota']) ?></div>
        <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[10px] font-semibold border <?= status_badge_class($m['status_keanggotaan']) ?>"><?= e($m['status_keanggotaan']) ?></span>
      </div>
    </div>
    <button type="button" @click="editProfil = !editProfil"
            class="px-3 py-1.5 rounded-xl bg-[#011E41] hover:bg-[#10325A] text-white text-[11px] font-semibold shrink-0 transition">
      <span x-text="editProfil ? 'Tutup' : 'Lengkapi Data'"></span>
    </button>
  </div>

  <!-- Form Lengkapi Biodata & Foto Mandiri -->
  <form x-show="editProfil" x-transition style="display:none;" method="POST" action="<?= e(route_url('personil/profil')) ?>" enctype="multipart/form-data"
        class="pt-4 border-t border-slate-200 space-y-3 text-xs">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update_profil">

    <div>
      <label class="block font-semibold text-[#011E41] mb-1">Ganti Pas Foto (JPG/PNG/WEBP, maks 3MB)</label>
      <input type="file" name="foto_profil" accept="image/jpeg,image/png,image/webp"
             class="w-full text-[11px] text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-rose-50 file:text-[#EE2436] file:font-semibold">
    </div>

    <div>
      <label class="block font-semibold text-[#011E41] mb-1">Nama Lengkap *</label>
      <input type="text" name="nama_lengkap" required value="<?= e($m['nama_lengkap'] ?? '') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300">
    </div>

    <div class="grid grid-cols-2 gap-2.5">
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">No. WhatsApp *</label>
        <input type="tel" name="no_wa" required value="<?= e($m['no_wa'] ?? '') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 font-mono">
      </div>
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Email</label>
        <input type="email" name="email" value="<?= e($m['email'] ?? '') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300">
      </div>
    </div>

    <div class="grid grid-cols-2 gap-2.5">
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Jenis Kelamin</label>
        <select name="jenis_kelamin" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white">
          <option value="">-- Pilih --</option>
          <option value="L" <?= ($m['jenis_kelamin'] ?? '') === 'L' ? 'selected' : '' ?>>Laki-laki</option>
          <option value="P" <?= ($m['jenis_kelamin'] ?? '') === 'P' ? 'selected' : '' ?>>Perempuan</option>
        </select>
      </div>
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Agama</label>
        <select name="agama" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white">
          <option value="">-- Pilih --</option>
          <?php foreach ($allowedAgama as $ag): ?>
            <option value="<?= $ag ?>" <?= ($m['agama'] ?? '') === $ag ? 'selected' : '' ?>><?= e(ucfirst(strtolower($ag))) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <?php if (!$isPmr): ?>
    <div class="grid grid-cols-2 gap-2.5">
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Pendidikan Terakhir</label>
        <select name="pendidikan_terakhir" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white">
          <option value="">-- Pilih --</option>
          <?php foreach ($allowedPend as $pd): ?>
            <option value="<?= $pd ?>" <?= ($m['pendidikan_terakhir'] ?? '') === $pd ? 'selected' : '' ?>><?= e($pd) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Status Pernikahan</label>
        <select name="status_pernikahan" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white">
          <option value="">-- Pilih --</option>
          <?php foreach ($allowedNikah as $nk): ?>
            <option value="<?= $nk ?>" <?= ($m['status_pernikahan'] ?? '') === $nk ? 'selected' : '' ?>><?= e(str_replace('_', ' ', ucfirst(strtolower($nk)))) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <?php endif; ?>

    <div class="grid grid-cols-2 gap-2.5">
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Tempat Lahir</label>
        <input type="text" name="tempat_lahir" value="<?= e($m['tempat_lahir'] ?? '') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300">
      </div>
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Tanggal Lahir</label>
        <input type="date" name="tgl_lahir" value="<?= e($m['tgl_lahir'] ?? '') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300">
      </div>
    </div>

    <div class="grid grid-cols-3 gap-2">
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Gol. Darah</label>
        <select name="gol_darah" class="w-full px-2.5 py-2 rounded-xl border border-slate-300 bg-white">
          <?php foreach ($allowedGol as $gd): ?>
            <option value="<?= $gd ?>" <?= ($m['gol_darah'] ?? 'TIDAK_TAHU') === $gd ? 'selected' : '' ?>><?= e($gd) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Rhesus</label>
        <select name="rhesus" class="w-full px-2.5 py-2 rounded-xl border border-slate-300 bg-white">
          <?php foreach ($allowedRhesus as $rh): ?>
            <option value="<?= $rh ?>" <?= ($m['rhesus'] ?? 'TIDAK_TAHU') === $rh ? 'selected' : '' ?>><?= e($rh) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Disabilitas</label>
        <select name="status_disabilitas" x-model="statDis" class="w-full px-2.5 py-2 rounded-xl border border-slate-300 bg-white">
          <option value="TIDAK">Tidak</option>
          <option value="YA">Ya</option>
        </select>
      </div>
    </div>

    <div x-show="statDis === 'YA'" x-transition>
      <label class="block font-semibold text-[#011E41] mb-1">Keterangan Disabilitas</label>
      <input type="text" name="jenis_disabilitas" value="<?= e($m['jenis_disabilitas'] ?? '') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300">
    </div>

    <?php if (!$isPegawai): ?>
    <div class="grid grid-cols-2 gap-2.5">
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Instansi / Sekolah</label>
        <input type="text" name="instansi_sekolah" value="<?= e($m['instansi_sekolah'] ?? '') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300">
      </div>
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Angkatan Diklat</label>
        <input type="text" name="angkatan_diklat" value="<?= e($m['angkatan_diklat'] ?? '') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300">
      </div>
    </div>
    <?php endif; ?>

    <?php if (!$isPmr): ?>
    <div class="space-y-1.5">
      <label class="block font-semibold text-[#011E41]">Profesi / Keahlian</label>
      <div class="grid grid-cols-2 gap-1.5">
        <?php foreach (keahlian_options() as $opt): ?>
          <label class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50">
            <input type="checkbox" name="profesi_keahlian_list[]" value="<?= e($opt) ?>" <?= in_array($opt, $keahlianSplit['checked'], true) ? 'checked' : '' ?> class="accent-[#EE2436]">
            <span class="truncate text-[11px]"><?= e($opt) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
      <input type="text" name="profesi_keahlian_lainnya" value="<?= e($keahlianSplit['lainnya']) ?>" placeholder="Keahlian lainnya (pisahkan koma)..." class="w-full px-3 py-2 rounded-xl border border-slate-300">
    </div>
    <?php endif; ?>

    <div>
      <label class="block font-semibold text-[#011E41] mb-1">Alamat Domisili</label>
      <textarea name="alamat" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300"><?= e($m['alamat'] ?? '') ?></textarea>
    </div>

    <div class="grid grid-cols-3 gap-2">
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Kontak Darurat</label>
        <input type="text" name="kontak_darurat_nama" value="<?= e($m['kontak_darurat_nama'] ?? '') ?>" placeholder="Nama" class="w-full px-2.5 py-2 rounded-xl border border-slate-300">
      </div>
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">HP Darurat</label>
        <input type="tel" name="kontak_darurat_hp" value="<?= e($m['kontak_darurat_hp'] ?? '') ?>" placeholder="08..." class="w-full px-2.5 py-2 rounded-xl border border-slate-300 font-mono">
      </div>
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Hubungan</label>
        <input type="text" name="kontak_darurat_hubungan" value="<?= e($m['kontak_darurat_hubungan'] ?? '') ?>" placeholder="Orang Tua" class="w-full px-2.5 py-2 rounded-xl border border-slate-300">
      </div>
    </div>

    <button type="submit" class="w-full py-2.5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white font-bold transition">
      Simpan Perubahan Profil
    </button>
  </form>

  <dl class="divide-y divide-slate-100 text-xs">
    <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">NIK</dt><dd class="font-mono font-semibold"><?= e($m['nik']) ?></dd></div>
    <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">Nomor MIS</dt><dd class="font-mono font-bold text-emerald-700"><?= e($m['nomor_mis'] ?: 'Belum Terbit') ?></dd></div>
    <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">NIA</dt><dd class="font-mono"><?= e($m['nia'] ?: '-') ?></dd></div>
    <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">Unit</dt><dd class="text-right font-medium"><?= e($m['nama_unit'] ?: '-') ?></dd></div>
    <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">No. WhatsApp</dt><dd class="font-mono"><?= e($m['no_wa']) ?></dd></div>
    <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">Gol. Darah</dt><dd class="font-bold text-red-600"><?= e($m['gol_darah'] ?: '-') ?></dd></div>
    <?php if (!$isPmr): ?>
      <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">Pendidikan</dt><dd class="text-right font-medium"><?= e($m['pendidikan_terakhir'] ?: '-') ?></dd></div>
    <?php endif; ?>
    <?php if (!$isPegawai): ?>
      <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">Instansi / Sekolah</dt><dd class="text-right"><?= e($m['instansi_sekolah'] ?: '-') ?></dd></div>
    <?php endif; ?>
  </dl>

  <div class="pt-2 space-y-2">
    <a href="<?= e(route_url('feedback/index')) ?>" class="block w-full py-2.5 rounded-xl border border-[#011E41]/25 bg-[#EEF3F8] text-center text-xs font-bold text-[#011E41] hover:bg-[#011E41] hover:text-white transition">
      Masukan / Lapor Kendala ke Developer
    </a>
    <a href="<?= e(route_url('auth/ganti_password')) ?>" class="block w-full py-2.5 rounded-xl border border-slate-300 text-center text-xs font-semibold text-slate-700 hover:bg-slate-50">
      Ganti Password Mandiri
    </a>
    <form method="POST" action="<?= e(route_url('auth/logout')) ?>">
      <?= csrf_field() ?>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold">
        Keluar dari Akun
      </button>
    </form>
  </div>
</div>

<!-- Riwayat Diklat & Pelatihan Mandiri -->
<div x-data="{ openDiklat: false }" class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-3">
  <div class="flex items-center justify-between gap-2">
    <h3 class="text-xs font-bold uppercase tracking-wider text-[#011E41]">Riwayat Diklat &amp; Pelatihan (<?= count($diklatList) ?>)</h3>
    <button type="button" @click="openDiklat = !openDiklat" class="px-2.5 py-1 rounded-lg bg-[#011E41] text-white text-[11px] font-semibold">
      <span x-text="openDiklat ? 'Tutup' : '+ Tambah'"></span>
    </button>
  </div>

  <form x-show="openDiklat" x-transition style="display:none;" method="POST" action="<?= e(route_url('personil/profil')) ?>" class="p-3 bg-[#EEF3F8]/70 rounded-xl space-y-2.5 text-xs">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add_diklat">
    <input type="text" name="nama_diklat" required placeholder="Nama Diklat / Pelatihan *" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white">
    <div class="grid grid-cols-2 gap-2">
      <select name="kategori_diklat" class="px-2.5 py-2 rounded-xl border border-slate-300 bg-white">
        <option value="DASAR">Dasar</option>
        <option value="SPESIALISASI">Spesialisasi</option>
        <option value="MANAJEMEN">Manajemen</option>
        <option value="KEPEMIMPINAN">Kepemimpinan</option>
        <option value="LAINNYA">Lainnya</option>
      </select>
      <input type="text" name="penyelenggara" required placeholder="Penyelenggara *" class="px-3 py-2 rounded-xl border border-slate-300 bg-white">
    </div>
    <div class="grid grid-cols-2 gap-2">
      <input type="date" name="tanggal_mulai" title="Tanggal Mulai" class="px-2.5 py-2 rounded-xl border border-slate-300 bg-white">
      <input type="date" name="tanggal_selesai" title="Tanggal Selesai" class="px-2.5 py-2 rounded-xl border border-slate-300 bg-white">
    </div>
    <input type="text" name="nomor_sertifikat" placeholder="Nomor Sertifikat (Opsional)" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-mono">
    <button type="submit" class="w-full py-2 rounded-xl bg-[#EE2436] text-white font-bold">Ajukan Diklat (Verifikasi Admin)</button>
  </form>

  <?php if (!$diklatList): ?>
    <p class="text-xs text-slate-400">Belum ada riwayat diklat tercatat.</p>
  <?php else: ?>
    <div class="divide-y divide-slate-100">
      <?php foreach ($diklatList as $d):
          $sv = (string) ($d['status_verifikasi'] ?? 'TERVERIFIKASI');
          $svBadge = match ($sv) {
              'TERVERIFIKASI' => 'bg-emerald-50 text-emerald-700',
              'DITOLAK'       => 'bg-rose-50 text-rose-700',
              default         => 'bg-amber-50 text-amber-800',
          };
      ?>
        <div class="py-2.5 text-xs flex items-start justify-between gap-2">
          <div>
            <div class="font-semibold text-[#011E41]"><?= e($d['nama_diklat']) ?></div>
            <div class="text-slate-500"><?= e($d['penyelenggara']) ?> &bull; <?= e($d['kategori_diklat']) ?></div>
            <?php if (!empty($d['nomor_sertifikat'])): ?>
              <div class="font-mono text-[11px] text-emerald-700 mt-0.5">No: <?= e($d['nomor_sertifikat']) ?></div>
            <?php endif; ?>
            <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[10px] font-bold <?= $svBadge ?>"><?= e($sv) ?></span>
          </div>
          <?php if ($sv !== 'TERVERIFIKASI'): ?>
            <form method="POST" action="<?= e(route_url('personil/profil')) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete_diklat">
              <input type="hidden" name="diklat_id" value="<?= (int) $d['id'] ?>">
              <button type="submit" class="text-[11px] font-semibold text-[#EE2436]">Hapus</button>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<!-- Riwayat Penghargaan Mandiri -->
<div x-data="{ openAward: false }" class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-3">
  <div class="flex items-center justify-between gap-2">
    <h3 class="text-xs font-bold uppercase tracking-wider text-[#011E41]">Penghargaan Diterima (<?= count($awardList) ?>)</h3>
    <button type="button" @click="openAward = !openAward" class="px-2.5 py-1 rounded-lg bg-[#011E41] text-white text-[11px] font-semibold">
      <span x-text="openAward ? 'Tutup' : '+ Tambah'"></span>
    </button>
  </div>

  <form x-show="openAward" x-transition style="display:none;" method="POST" action="<?= e(route_url('personil/profil')) ?>" class="p-3 bg-[#EEF3F8]/70 rounded-xl space-y-2.5 text-xs">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add_penghargaan">
    <input type="text" name="nama_penghargaan" required placeholder="Nama Penghargaan / Piagam *" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white">
    <div class="grid grid-cols-2 gap-2">
      <select name="tingkat" class="px-2.5 py-2 rounded-xl border border-slate-300 bg-white">
        <option value="UNIT">Unit</option>
        <option value="KABKOTA">Kab/Kota</option>
        <option value="PROVINSI">Provinsi</option>
        <option value="NASIONAL">Nasional</option>
        <option value="INTERNASIONAL">Internasional</option>
      </select>
      <input type="text" name="pemberi" required placeholder="Instansi Pemberi *" class="px-3 py-2 rounded-xl border border-slate-300 bg-white">
    </div>
    <div class="grid grid-cols-2 gap-2">
      <input type="date" name="tanggal_terima" title="Tanggal Diterima" class="px-2.5 py-2 rounded-xl border border-slate-300 bg-white">
      <input type="text" name="nomor_piagam" placeholder="No. Piagam (Opsional)" class="px-3 py-2 rounded-xl border border-slate-300 bg-white font-mono">
    </div>
    <button type="submit" class="w-full py-2 rounded-xl bg-[#EE2436] text-white font-bold">Ajukan Penghargaan (Verifikasi Admin)</button>
  </form>

  <?php if (!$awardList): ?>
    <p class="text-xs text-slate-400">Belum ada riwayat penghargaan tercatat.</p>
  <?php else: ?>
    <div class="divide-y divide-slate-100">
      <?php foreach ($awardList as $pg):
          $sv = (string) ($pg['status_verifikasi'] ?? 'TERVERIFIKASI');
          $svBadge = match ($sv) {
              'TERVERIFIKASI' => 'bg-emerald-50 text-emerald-700',
              'DITOLAK'       => 'bg-rose-50 text-rose-700',
              default         => 'bg-amber-50 text-amber-800',
          };
      ?>
        <div class="py-2.5 text-xs flex items-start justify-between gap-2">
          <div>
            <div class="font-semibold text-[#011E41]"><?= e($pg['nama_penghargaan']) ?></div>
            <div class="text-slate-500"><?= e($pg['pemberi']) ?> &bull; Tingkat <?= e($pg['tingkat']) ?></div>
            <div class="text-[11px] text-slate-400 mt-0.5"><?= e(format_tanggal_id($pg['tanggal_terima'])) ?><?= !empty($pg['nomor_piagam']) ? ' • ' . e($pg['nomor_piagam']) : '' ?></div>
            <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[10px] font-bold <?= $svBadge ?>"><?= e($sv) ?></span>
          </div>
          <?php if ($sv !== 'TERVERIFIKASI'): ?>
            <form method="POST" action="<?= e(route_url('personil/profil')) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete_penghargaan">
              <input type="hidden" name="penghargaan_id" value="<?= (int) $pg['id'] ?>">
              <button type="submit" class="text-[11px] font-semibold text-[#EE2436]">Hapus</button>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php require BASE_PATH . '/templates/footer_mobile.php'; ?>
