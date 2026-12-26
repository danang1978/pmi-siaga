<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin', 'admin_prov']);
require_once BASE_PATH . '/helpers/upload.php';
require_once BASE_PATH . '/helpers/whatsapp.php';

$pdo = db();
$allowedUnsur  = ['PMR_MULA', 'PMR_MADYA', 'PMR_WIRA', 'KSR_PT', 'KSR_MARKAS', 'TSR', 'PEGAWAI', 'PENGURUS'];
$allowedGol    = ['A', 'B', 'AB', 'O', 'TIDAK_TAHU'];
$allowedAgama  = ['ISLAM', 'KRISTEN', 'KATOLIK', 'HINDU', 'BUDDHA', 'KONGHUCU', 'LAINNYA'];
$allowedNikah  = ['BELUM_MENIKAH', 'MENIKAH', 'CERAI_HIDUP', 'CERAI_MATI'];
$allowedRhesus = ['+', '-', 'TIDAK_TAHU'];
$allowedPend   = ['SD/MI', 'SMP/MTs', 'SMA/SMK/MA', 'D3', 'S1/D4', 'S2', 'S3'];

$editId  = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$editRow = null;

if ($editId > 0) {
    $s = $pdo->prepare("
        SELECT u.*, p.*
        FROM users u
        LEFT JOIN profil_detail p ON p.user_id = u.id
        WHERE u.id = :id AND u.role IN ('personil', 'kepala_markas', 'pimpinan')
        LIMIT 1
    ");
    $s->execute([':id' => $editId]);
    $editRow = $s->fetch();
    if (!$editRow) {
        flash_set('error', 'Data personil tidak ditemukan.');
        redirect(route_url('admin_prov/sdm'));
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $kabRaw    = (string) ($_POST['kabkota_id'] ?? '');
    $kabId     = ($kabRaw === '' ? -1 : (int) $kabRaw);
    $unitId    = (int) ($_POST['unit_id'] ?? 0);
    $unsur     = trim((string) ($_POST['unsur_sdm'] ?? ''));
    $nik       = preg_replace('/\D+/', '', (string) ($_POST['nik'] ?? '')) ?? '';
    $nomorMis  = null_if_empty((string) ($_POST['nomor_mis'] ?? ''));
    $nia       = null_if_empty((string) ($_POST['nia'] ?? ''));
    $nama      = trim((string) ($_POST['nama_lengkap'] ?? ''));
    $jk        = in_array(($_POST['jenis_kelamin'] ?? ''), ['L', 'P'], true) ? $_POST['jenis_kelamin'] : null;
    $agama     = in_array(($_POST['agama'] ?? ''), $allowedAgama, true) ? $_POST['agama'] : null;
    $isPmr     = in_array($unsur, ['PMR_MULA', 'PMR_MADYA', 'PMR_WIRA'], true);
    $nikah     = (!$isPmr && in_array(($_POST['status_pernikahan'] ?? ''), $allowedNikah, true)) ? $_POST['status_pernikahan'] : null;
    $pend      = !$isPmr ? trim((string) ($_POST['pendidikan_terakhir'] ?? '')) : '';
    $tmpLahir  = trim((string) ($_POST['tempat_lahir'] ?? ''));
    $tglLahir  = null_if_empty((string) ($_POST['tgl_lahir'] ?? ''));
    $golDarah  = in_array(($_POST['gol_darah'] ?? 'TIDAK_TAHU'), $allowedGol, true) ? $_POST['gol_darah'] : 'TIDAK_TAHU';
    $rhesus    = in_array(($_POST['rhesus'] ?? 'TIDAK_TAHU'), $allowedRhesus, true) ? $_POST['rhesus'] : 'TIDAK_TAHU';
    $statDis   = ($_POST['status_disabilitas'] ?? 'TIDAK') === 'YA' ? 'YA' : 'TIDAK';
    $jnsDis    = $statDis === 'YA' ? trim((string) ($_POST['jenis_disabilitas'] ?? '')) : null;
    $instansi  = ($unsur !== 'PEGAWAI') ? trim((string) ($_POST['instansi_sekolah'] ?? '')) : '';
    $angkatan  = ($unsur !== 'PEGAWAI') ? trim((string) ($_POST['angkatan_diklat'] ?? '')) : '';
    $profesi   = !$isPmr ? (parse_keahlian_input((array) ($_POST['profesi_keahlian_list'] ?? []), (string) ($_POST['profesi_keahlian_lainnya'] ?? '')) ?? '') : '';
    $jabatanStruktural = null_if_empty(mb_substr(trim((string) ($_POST['jabatan_struktural'] ?? '')), 0, 100));
    $masaBaktiMulai = ($unsur === 'PENGURUS') ? null_if_empty((string) ($_POST['masa_bakti_mulai'] ?? '')) : null;
    $masaBakti      = ($unsur === 'PENGURUS') ? null_if_empty((string) ($_POST['masa_bakti_selesai'] ?? '')) : null;
    $noSkPengurus   = ($unsur === 'PENGURUS') ? null_if_empty((string) ($_POST['nomor_sk_pengurus'] ?? '')) : null;
    $noWa      = normalize_wa((string) ($_POST['no_wa'] ?? ''));
    $email     = null_if_empty((string) ($_POST['email'] ?? ''));
    $alamat    = trim((string) ($_POST['alamat'] ?? ''));
    $alProv    = trim((string) ($_POST['alamat_provinsi'] ?? ''));
    $alKab     = trim((string) ($_POST['alamat_kabkota'] ?? ''));
    $alKec     = trim((string) ($_POST['alamat_kecamatan'] ?? ''));
    $alDesa    = trim((string) ($_POST['alamat_desa'] ?? ''));
    $kdNama    = trim((string) ($_POST['kontak_darurat_nama'] ?? ''));
    $kdHp      = normalize_wa((string) ($_POST['kontak_darurat_hp'] ?? ''));
    $kdHub     = trim((string) ($_POST['kontak_darurat_hubungan'] ?? ''));
    $passRaw   = (string) ($_POST['password'] ?? 'PmiJateng2026!');

    if ($kabId < 0 || strlen($nik) !== 16 || $nama === '' || $noWa === '' || !in_array($unsur, $allowedUnsur, true)) {
        flash_set('error', 'PMI Provinsi/Kab/Kota, Unsur SDM, NIK 16 digit, Nama Lengkap, dan No. WhatsApp wajib diisi.');
        redirect(route_url('admin_prov/sdm_form', $editId > 0 ? ['id' => $editId] : []));
    }

    if ($editId === 0 || ($editRow['status_keanggotaan'] ?? 'AKTIF') === 'AKTIF') {
        $jabErr = check_unique_jabatan_wilayah($pdo, $kabId > 0 ? $kabId : null, $unsur, $jabatanStruktural, $editId, $masaBakti);
        if ($jabErr !== null) {
            flash_set('error', $jabErr);
            redirect(route_url('admin_prov/sdm_form', $editId > 0 ? ['id' => $editId] : []));
        }
    }

    $targetRole = ($unsur === 'PEGAWAI' && $jabatanStruktural === 'Kepala Markas')
        ? 'kepala_markas'
        : (($editRow['role'] ?? '') === 'pimpinan' ? 'pimpinan' : 'personil');

    if ($nia === null) {
        $nia = generate_nia($pdo, $kabId > 0 ? $kabId : null, $tglLahir, (string) ($_POST['kode_wilayah_desa'] ?? ''), $editId);
    }

    $fotoPath = $editRow['foto_profil'] ?? null;
    if (!empty($_FILES['foto_profil']['name'])) {
        $up = upload_file($_FILES['foto_profil'], 'profil', ['image/jpeg', 'image/png', 'image/webp'], 3145728, true, 800, 80);
        if (!$up['ok']) {
            flash_set('error', 'Pas Foto: ' . $up['error']);
            redirect(route_url('admin_prov/sdm_form', $editId > 0 ? ['id' => $editId] : []));
        }
        $fotoPath = $up['path'];
    }

    $pdo->beginTransaction();
    try {
        if ($editId > 0) {
            $pdo->prepare("
                UPDATE users
                SET nik = :nik, nomor_mis = :mis, nia = :nia, email = :email, no_wa = :wa,
                    role = :role, kabkota_id = :kab, unit_id = :unit, unsur_sdm = :unsur, foto_profil = :foto
                WHERE id = :id AND role IN ('personil', 'kepala_markas', 'pimpinan')
            ")->execute([
                ':nik'   => $nik,
                ':mis'   => $nomorMis,
                ':nia'   => $nia,
                ':email' => $email,
                ':wa'    => $noWa,
                ':role'  => $targetRole,
                ':kab'   => $kabId > 0 ? $kabId : null,
                ':unit'  => ($kabId > 0 && $unitId > 0) ? $unitId : null,
                ':unsur' => $unsur,
                ':foto'  => $fotoPath,
                ':id'    => $editId,
            ]);

            $pdo->prepare("
                UPDATE profil_detail
                SET nama_lengkap = :nama, jenis_kelamin = :jk, agama = :agama, status_pernikahan = :nikah,
                    pendidikan_terakhir = :pend, tempat_lahir = :tmpl, tgl_lahir = :tgll,
                    gol_darah = :gol, rhesus = :rh, status_disabilitas = :sdis, jenis_disabilitas = :jdis,
                    alamat = :alamat, alamat_provinsi = :aprov, alamat_kabkota = :akab, alamat_kecamatan = :akec, alamat_desa = :adesa,
                    instansi_sekolah = :inst, angkatan_diklat = :angk, profesi_keahlian = :prof, jabatan_struktural = :jabs,
                    kontak_darurat_nama = :kdn, kontak_darurat_hp = :kdh, kontak_darurat_hubungan = :kdhub,
                    masa_bakti_selesai = :mb
                WHERE user_id = :uid
            ")->execute([
                ':nama'  => $nama,
                ':jk'    => $jk,
                ':agama' => $agama,
                ':nikah' => $nikah,
                ':pend'  => $pend ?: null,
                ':tmpl'  => $tmpLahir ?: null,
                ':tgll'  => $tglLahir,
                ':gol'   => $golDarah,
                ':rh'    => $rhesus,
                ':sdis'  => $statDis,
                ':jdis'  => $jnsDis ?: null,
                ':alamat'=> $alamat ?: null,
                ':aprov' => $alProv ?: null,
                ':akab'  => $alKab ?: null,
                ':akec'  => $alKec ?: null,
                ':adesa' => $alDesa ?: null,
                ':inst'  => $instansi ?: null,
                ':angk'  => $angkatan ?: null,
                ':prof'  => $profesi ?: null,
                ':jabs'  => $jabatanStruktural,
                ':kdn'   => $kdNama ?: null,
                ':kdh'   => $kdHp ?: null,
                ':kdhub' => $kdHub ?: null,
                ':mb'    => $masaBakti,
                ':uid'   => $editId,
            ]);

            $katTsrRaw = strtoupper(trim((string) ($_POST['kategori_tsr'] ?? '')));
            $katTsrVal = ($unsur === 'TSR' && in_array($katTsrRaw, ['SIBAT', 'DDS', 'LAINNYA'], true)) ? $katTsrRaw : null;
            try {
                $pdo->prepare("UPDATE profil_detail SET kategori_tsr = :ktsr WHERE user_id = :uid")
                    ->execute([':ktsr' => $katTsrVal, ':uid' => $editId]);
            } catch (Throwable $e) {
                // Kolom kategori_tsr belum dimigrasi
            }

            if ($unsur === 'PENGURUS' && $masaBakti !== null) {
                $chkRk = $pdo->prepare("SELECT id FROM riwayat_kepengurusan WHERE user_id = :uid AND periode_selesai = :ps LIMIT 1");
                $chkRk->execute([':uid' => $editId, ':ps' => $masaBakti]);
                if (!$chkRk->fetchColumn()) {
                    $yrStart = $masaBaktiMulai ? substr($masaBaktiMulai, 0, 4) : (string) ((int) substr($masaBakti, 0, 4) - 5);
                    $yrEnd   = substr($masaBakti, 0, 4);
                    $pdo->prepare("
                        INSERT INTO riwayat_kepengurusan (user_id, kabkota_id, label_periode, periode_mulai, periode_selesai, jabatan, nomor_sk, status_periode, created_by)
                        VALUES (:uid, :kab, :lbl, :pm, :ps, :jab, :sk, 'AKTIF', :by)
                    ")->execute([
                        ':uid' => $editId,
                        ':kab' => $kabId > 0 ? $kabId : null,
                        ':lbl' => "{$yrStart}-{$yrEnd}",
                        ':pm'  => $masaBaktiMulai,
                        ':ps'  => $masaBakti,
                        ':jab' => $jabatanStruktural ?: 'Anggota Pengurus',
                        ':sk'  => $noSkPengurus,
                        ':by'  => (int) current_user()['id'],
                    ]);
                }
            }

            audit_log('PROV_SDM_UPDATED', 'users', (string) $editId, "Edit biodata lengkap {$nama}");
            $pdo->commit();
            flash_set('success', "Data SDM {$nama} berhasil diperbarui.");
        } else {
            $pdo->prepare("
                INSERT INTO users (nik, nomor_mis, nia, email, no_wa, password, must_change_password, role, kabkota_id, unit_id, unsur_sdm, status_keanggotaan, foto_profil)
                VALUES (:nik, :mis, :nia, :email, :wa, :pw, 1, :role, :kab, :unit, :unsur, 'AKTIF', :foto)
            ")->execute([
                ':nik'   => $nik,
                ':mis'   => $nomorMis,
                ':nia'   => $nia,
                ':email' => $email,
                ':wa'    => $noWa,
                ':pw'    => password_hash($passRaw ?: 'PmiJateng2026!', PASSWORD_DEFAULT),
                ':role'  => $targetRole,
                ':kab'   => $kabId > 0 ? $kabId : null,
                ':unit'  => ($kabId > 0 && $unitId > 0) ? $unitId : null,
                ':unsur' => $unsur,
                ':foto'  => $fotoPath,
            ]);
            $newId = (int) $pdo->lastInsertId();

            $pdo->prepare("
                INSERT INTO profil_detail (
                    user_id, nama_lengkap, jenis_kelamin, agama, status_pernikahan, pendidikan_terakhir,
                    tempat_lahir, tgl_lahir, gol_darah, rhesus, status_disabilitas, jenis_disabilitas,
                    alamat, alamat_provinsi, alamat_kabkota, alamat_kecamatan, alamat_desa,
                    instansi_sekolah, angkatan_diklat, profesi_keahlian, jabatan_struktural,
                    kontak_darurat_nama, kontak_darurat_hp, kontak_darurat_hubungan, masa_bakti_selesai
                ) VALUES (
                    :uid, :nama, :jk, :agama, :nikah, :pend,
                    :tmpl, :tgll, :gol, :rh, :sdis, :jdis,
                    :alamat, :aprov, :akab, :akec, :adesa,
                    :inst, :angk, :prof, :jabs,
                    :kdn, :kdh, :kdhub, :mb
                )
            ")->execute([
                ':uid'   => $newId,
                ':nama'  => $nama,
                ':jk'    => $jk,
                ':agama' => $agama,
                ':nikah' => $nikah,
                ':pend'  => $pend ?: null,
                ':tmpl'  => $tmpLahir ?: null,
                ':tgll'  => $tglLahir,
                ':gol'   => $golDarah,
                ':rh'    => $rhesus,
                ':sdis'  => $statDis,
                ':jdis'  => $jnsDis ?: null,
                ':alamat'=> $alamat ?: null,
                ':aprov' => $alProv ?: null,
                ':akab'  => $alKab ?: null,
                ':akec'  => $alKec ?: null,
                ':adesa' => $alDesa ?: null,
                ':inst'  => $instansi ?: null,
                ':angk'  => $angkatan ?: null,
                ':prof'  => $profesi ?: null,
                ':jabs'  => $jabatanStruktural,
                ':kdn'   => $kdNama ?: null,
                ':kdh'   => $kdHp ?: null,
                ':kdhub' => $kdHub ?: null,
                ':mb'    => $masaBakti,
            ]);

            $katTsrRaw = strtoupper(trim((string) ($_POST['kategori_tsr'] ?? '')));
            $katTsrVal = ($unsur === 'TSR' && in_array($katTsrRaw, ['SIBAT', 'DDS', 'LAINNYA'], true)) ? $katTsrRaw : null;
            try {
                $pdo->prepare("UPDATE profil_detail SET kategori_tsr = :ktsr WHERE user_id = :uid")
                    ->execute([':ktsr' => $katTsrVal, ':uid' => $newId]);
            } catch (Throwable $e) {
                // Kolom kategori_tsr belum dimigrasi
            }

            $pdo->prepare("
                INSERT INTO log_status_keanggotaan (user_id, status_lama, status_baru, alasan, changed_by)
                VALUES (:uid, NULL, 'AKTIF', 'Pendaftaran manual lengkap oleh Admin Provinsi', :by)
            ")->execute([':uid' => $newId, ':by' => (int) current_user()['id']]);

            if ($unsur === 'PENGURUS' && $masaBakti !== null) {
                $yrStart = $masaBaktiMulai ? substr($masaBaktiMulai, 0, 4) : (string) ((int) substr($masaBakti, 0, 4) - 5);
                $yrEnd   = substr($masaBakti, 0, 4);
                $pdo->prepare("
                    INSERT INTO riwayat_kepengurusan (user_id, kabkota_id, label_periode, periode_mulai, periode_selesai, jabatan, nomor_sk, status_periode, created_by)
                    VALUES (:uid, :kab, :lbl, :pm, :ps, :jab, :sk, 'AKTIF', :by)
                ")->execute([
                    ':uid' => $newId,
                    ':kab' => $kabId > 0 ? $kabId : null,
                    ':lbl' => "{$yrStart}-{$yrEnd}",
                    ':pm'  => $masaBaktiMulai,
                    ':ps'  => $masaBakti,
                    ':jab' => $jabatanStruktural ?: 'Anggota Pengurus',
                    ':sk'  => $noSkPengurus,
                    ':by'  => (int) current_user()['id'],
                ]);
            }

            audit_log('PROV_SDM_CREATED', 'users', (string) $newId, "Daftar manual SDM {$nama}");
            $pdo->commit();

            kirim_wa($noWa, "[SIM-SDM PMI] Halo {$nama}, akun relawan Anda telah didaftarkan oleh Admin PMI Provinsi dengan status AKTIF. Login menggunakan NIK {$nik} & password awal: " . ($passRaw ?: 'PmiJateng2026!') . " (wajib diganti saat login pertama).");
            flash_set('success', "Anggota {$nama} berhasil didaftarkan (AKTIF, wajib ganti password saat login pertama).");
        }
        redirect(route_url('admin_prov/sdm'));
    } catch (Throwable $e) {
        $pdo->rollBack();
        flash_set('error', 'Gagal menyimpan data SDM (cek duplikasi NIK/MIS/NIA/Email): ' . $e->getMessage());
        redirect(route_url('admin_prov/sdm_form', $editId > 0 ? ['id' => $editId] : []));
    }
}

$wilayahList = $pdo->query("SELECT id, nama_kabkota FROM wilayah_kabkota ORDER BY nama_kabkota ASC")->fetchAll();
$keahlianSplit = split_keahlian($editRow['profesi_keahlian'] ?? null);
$jabRaw = (string) ($editRow['jabatan_struktural'] ?? '');
$jabParts = explode(' - ', $jabRaw, 2);
$jabUtamaInit = trim($jabParts[0] ?? '');
$jabDetailInit = trim($jabParts[1] ?? '');
$pageTitle = $editRow ? 'Edit Biodata Lengkap SDM (Provinsi)' : 'Pendaftaran Anggota Manual (Provinsi)';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="max-w-4xl mx-auto space-y-5">
  <div class="flex items-center justify-between">
    <a href="<?= e(route_url('admin_prov/sdm')) ?>" class="text-xs font-semibold text-[#011E41] hover:text-[#EE2436]">&larr; Kembali ke Direktori SDM</a>
  </div>

  <form method="POST" action="<?= e(route_url('admin_prov/sdm_form')) ?>" enctype="multipart/form-data"
        x-data="{
          unsur: '<?= e($editRow['unsur_sdm'] ?? 'PMR_MULA') ?>',
          jabatanUtama: '<?= e($jabUtamaInit) ?>',
          detailBidangBagian: '<?= e($jabDetailInit) ?>',
          disabilitas: '<?= e($editRow['status_disabilitas'] ?? 'TIDAK') ?>',
          isPmr() { return ['PMR_MULA','PMR_MADYA','PMR_WIRA'].includes(this.unsur); },
          jabatanOptions() {
            const map = {
              'PEGAWAI': ['Kepala Markas', 'Kepala Bagian', 'Kepala Sub Bagian', 'Staf Bagian', 'Staf Markas'],
              'PENGURUS': ['Ketua', 'Wakil Ketua', 'Ketua Bidang', 'Sekretaris', 'Wakil Sekretaris', 'Bendahara', 'Wakil Bendahara', 'Anggota Pengurus'],
              'PMR_MULA': ['Ketua', 'Ketua FORPIS', 'Wakil Ketua', 'Sekretaris', 'Wakil Sekretaris', 'Bendahara', 'Wakil Bendahara', 'Anggota'],
              'PMR_MADYA': ['Ketua', 'Ketua FORPIS', 'Wakil Ketua', 'Sekretaris', 'Wakil Sekretaris', 'Bendahara', 'Wakil Bendahara', 'Anggota'],
              'PMR_WIRA': ['Ketua', 'Ketua FORPIS', 'Wakil Ketua', 'Sekretaris', 'Wakil Sekretaris', 'Bendahara', 'Wakil Bendahara', 'Anggota'],
              'KSR_PT': ['Komandan KSR', 'Wakil Komandan', 'Ketua FOREL', 'Sekretaris', 'Wakil Sekretaris', 'Bendahara', 'Wakil Bendahara', 'Anggota'],
              'KSR_MARKAS': ['Komandan KSR', 'Wakil Komandan', 'Ketua FOREL', 'Sekretaris', 'Wakil Sekretaris', 'Bendahara', 'Wakil Bendahara', 'Anggota'],
              'TSR': ['Ketua FOREL', 'Koordinator', 'Anggota']
            };
            return map[this.unsur] || ['Anggota'];
          },
          isBidang() { return this.unsur === 'PENGURUS' && this.jabatanUtama.toLowerCase().includes('bidang'); },
          isBagian() { return this.unsur === 'PEGAWAI' && this.jabatanUtama.toLowerCase().includes('bagian'); },
          combinedJabatan() {
            if (!this.jabatanUtama) return '';
            if ((this.isBidang() || this.isBagian()) && this.detailBidangBagian.trim() !== '') {
              return this.jabatanUtama + ' - ' + this.detailBidangBagian.trim();
            }
            return this.jabatanUtama;
          }
        }"
        class="bg-white rounded-2xl border border-slate-200/90 divide-y divide-slate-200 overflow-hidden">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) ($editRow['id'] ?? 0) ?>">

    <!-- 1. Penempatan & Unsur -->
    <div class="p-6 space-y-4">
      <div>
        <h2 class="text-sm font-bold text-[#011E41]">1. Wilayah, Unsur, &amp; Nomor Identitas PMI</h2>
        <p class="text-xs text-slate-500">Tentukan PMI Kab/Kota, unsur keanggotaan, dan Nomor MIS bila sudah tersedia.</p>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">PMI Provinsi / Kab/Kota *</label>
          <select id="prov_kab_id" name="kabkota_id" required class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="">-- Pilih PMI Provinsi / Kab/Kota --</option>
            <option value="0" <?= ($editRow !== null && empty($editRow['kabkota_id'])) ? 'selected' : '' ?>>PMI Provinsi Jawa Tengah (Tingkat Provinsi)</option>
            <?php foreach ($wilayahList as $w): ?>
              <option value="<?= (int) $w['id'] ?>" <?= (int) ($editRow['kabkota_id'] ?? 0) === (int) $w['id'] ? 'selected' : '' ?>><?= e($w['nama_kabkota']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Unsur SDM *</label>
          <select id="prov_unsur" name="unsur_sdm" x-model="unsur" required class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
            <?php foreach ($allowedUnsur as $uOpt): ?>
              <option value="<?= $uOpt ?>" <?= ($editRow['unsur_sdm'] ?? '') === $uOpt ? 'selected' : '' ?>><?= e(unsur_label($uOpt)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Unit / Markas</label>
          <select id="prov_unit_id" name="unit_id" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="0">-- Pilih Kab/Kota dulu --</option>
          </select>
        </div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Nomor MIS PMI Pusat</label>
          <input type="text" name="nomor_mis" value="<?= e($editRow['nomor_mis'] ?? '') ?>" placeholder="MIS-..." class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm font-mono">
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">NIA <span class="font-normal text-slate-400">(Otomatis jika kosong)</span></label>
          <input type="text" name="nia" value="<?= e($editRow['nia'] ?? '') ?>" placeholder="Kosongkan untuk generate otomatis" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm font-mono">
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Jabatan Organisasi / Unit</label>
          <input type="hidden" name="jabatan_struktural" :value="combinedJabatan()">
          <select x-model="jabatanUtama" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="">-- Pilih Jabatan --</option>
            <template x-for="opt in jabatanOptions()" :key="opt">
              <option :value="opt" x-text="opt" :selected="opt === jabatanUtama"></option>
            </template>
          </select>
        </div>
        <div x-show="isBidang()" x-transition>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Bidang Apa? *</label>
          <input type="text" x-model="detailBidangBagian" list="list_bidang_pmi" :required="isBidang()"
                 placeholder="Pilih atau ketik nama bidang..."
                 class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm">
          <datalist id="list_bidang_pmi">
            <option value="Organisasi">
            <option value="Penanggulangan Bencana">
            <option value="Pelayanan Kesehatan & Sosial">
            <option value="Pengembangan SDM & Relawan">
            <option value="PMR & Relawan">
            <option value="Pengembangan Sumber Daya">
            <option value="Informasi & Komunikasi">
            <option value="Kerja Sama & Hubungan Masyarakat">
            <option value="Unit Donor Darah (UDD)">
          </datalist>
        </div>
        <div x-show="isBagian()" x-transition>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Bagian Apa? *</label>
          <input type="text" x-model="detailBidangBagian" list="list_bagian_pmi" :required="isBagian()"
                 placeholder="Pilih atau ketik nama bagian..."
                 class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm">
          <datalist id="list_bagian_pmi">
            <option value="Umum & Administrasi">
            <option value="Keuangan">
            <option value="SDM & Kepegawaian">
            <option value="Logistik & Aset">
            <option value="Penanggulangan Bencana / Posko">
            <option value="Pelayanan Kesehatan & Ambulans">
            <option value="PMR & Relawan">
            <option value="Humas & Infokom">
            <option value="Perencanaan & IT">
          </datalist>
        </div>
        <div x-show="unsur === 'PENGURUS'" x-transition class="sm:col-span-3 grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2 border-t border-slate-100">
          <div>
            <label class="block text-xs font-semibold text-[#011E41] mb-1">Masa Bakti Mulai (Pengurus)</label>
            <input type="date" name="masa_bakti_mulai" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm">
          </div>
          <div>
            <label class="block text-xs font-semibold text-[#011E41] mb-1">Masa Bakti Selesai (Pengurus)</label>
            <input type="date" name="masa_bakti_selesai" value="<?= e($editRow['masa_bakti_selesai'] ?? '') ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm">
          </div>
          <div>
            <label class="block text-xs font-semibold text-[#011E41] mb-1">Nomor SK Pelantikan (Opsional)</label>
            <input type="text" name="nomor_sk_pengurus" placeholder="SK-PMI-..." class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm font-mono">
          </div>
        </div>
      </div>
    </div>

    <!-- 2. Biodata Pribadi -->
    <div class="p-6 space-y-4">
      <div>
        <h2 class="text-sm font-bold text-[#011E41]">2. Identitas &amp; Biodata Pribadi</h2>
        <p class="text-xs text-slate-500">Data kependudukan lengkap untuk KTA Digital dan administrasi keanggotaan.</p>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">NIK (16 Digit) *</label>
          <input type="text" name="nik" required maxlength="16" minlength="16" pattern="[0-9]{16}" value="<?= e($editRow['nik'] ?? '') ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm font-mono">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Nama Lengkap *</label>
          <input type="text" name="nama_lengkap" required value="<?= e($editRow['nama_lengkap'] ?? '') ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Jenis Kelamin</label>
          <select name="jenis_kelamin" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="">-- Pilih --</option>
            <option value="L" <?= ($editRow['jenis_kelamin'] ?? '') === 'L' ? 'selected' : '' ?>>Laki-laki</option>
            <option value="P" <?= ($editRow['jenis_kelamin'] ?? '') === 'P' ? 'selected' : '' ?>>Perempuan</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Agama</label>
          <select name="agama" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="">-- Pilih --</option>
            <?php foreach ($allowedAgama as $ag): ?>
              <option value="<?= $ag ?>" <?= ($editRow['agama'] ?? '') === $ag ? 'selected' : '' ?>><?= e(ucfirst(strtolower($ag))) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div x-show="!isPmr()" x-transition>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Status Pernikahan</label>
          <select name="status_pernikahan" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="">-- Pilih --</option>
            <?php foreach ($allowedNikah as $nk): ?>
              <option value="<?= $nk ?>" <?= ($editRow['status_pernikahan'] ?? '') === $nk ? 'selected' : '' ?>><?= e(str_replace('_', ' ', ucfirst(strtolower($nk)))) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div x-show="!isPmr()" x-transition>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Pendidikan Terakhir</label>
          <select name="pendidikan_terakhir" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="">-- Pilih --</option>
            <?php foreach ($allowedPend as $pd): ?>
              <option value="<?= $pd ?>" <?= ($editRow['pendidikan_terakhir'] ?? '') === $pd ? 'selected' : '' ?>><?= e($pd) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Tempat Lahir</label>
          <input type="text" name="tempat_lahir" value="<?= e($editRow['tempat_lahir'] ?? '') ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Tanggal Lahir</label>
          <input type="date" name="tgl_lahir" value="<?= e($editRow['tgl_lahir'] ?? '') ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm">
        </div>
        <div x-show="unsur !== 'PEGAWAI'" x-transition>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Instansi / Sekolah / Kampus</label>
          <input type="text" name="instansi_sekolah" value="<?= e($editRow['instansi_sekolah'] ?? '') ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
      <div x-show="unsur !== 'PEGAWAI'" x-transition>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Angkatan Diklat</label>
        <input type="text" name="angkatan_diklat" value="<?= e($editRow['angkatan_diklat'] ?? '') ?>" placeholder="2025" class="w-full sm:w-1/2 px-3 py-2.5 rounded-xl border border-slate-300 text-sm">
      </div>
      <div x-show="unsur === 'TSR'" x-transition>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Kategori TSR</label>
        <select name="kategori_tsr" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
          <option value="LAINNYA" <?= ($editRow['kategori_tsr'] ?? 'LAINNYA') === 'LAINNYA' ? 'selected' : '' ?>>Lainnya (TSR Profesi / Umum)</option>
          <option value="SIBAT" <?= ($editRow['kategori_tsr'] ?? '') === 'SIBAT' ? 'selected' : '' ?>>SIBAT (Siaga Bencana Berbasis Masyarakat)</option>
          <option value="DDS" <?= ($editRow['kategori_tsr'] ?? '') === 'DDS' ? 'selected' : '' ?>>DDS (Donor Darah Sukarela)</option>
        </select>
      </div>
      <div x-show="!isPmr()" x-transition class="space-y-2.5 pt-2 border-t border-slate-100">
        <label class="block text-xs font-semibold text-[#011E41]">Profesi / Keahlian (Checklist — boleh pilih lebih dari 1)</label>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
          <?php foreach (keahlian_options() as $opt): ?>
            <label class="flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-[#EEF3F8] cursor-pointer text-xs text-[#011E41]">
              <input type="checkbox" name="profesi_keahlian_list[]" value="<?= e($opt) ?>"
                     <?= in_array($opt, $keahlianSplit['checked'], true) ? 'checked' : '' ?>
                     class="w-4 h-4 accent-[#EE2436] rounded">
              <span><?= e($opt) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <div>
          <input type="text" name="profesi_keahlian_lainnya" value="<?= e($keahlianSplit['lainnya']) ?>"
                 placeholder="Keahlian lainnya (pisahkan dengan koma jika lebih dari 1)..."
                 class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
        </div>
      </div>
    </div>

    <!-- 3. Kesehatan & Inklusi Disabilitas -->
    <div class="p-6 space-y-4">
      <div>
        <h2 class="text-sm font-bold text-[#011E41]">3. Kesehatan &amp; Inklusi Disabilitas</h2>
        <p class="text-xs text-slate-500">Informasi golongan darah dan kebutuhan khusus/disabilitas untuk penugasan yang aman dan inklusif.</p>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Golongan Darah</label>
          <select name="gol_darah" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
            <?php foreach ($allowedGol as $g): ?>
              <option value="<?= $g ?>" <?= ($editRow['gol_darah'] ?? 'TIDAK_TAHU') === $g ? 'selected' : '' ?>><?= $g ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Rhesus</label>
          <select name="rhesus" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="TIDAK_TAHU" <?= ($editRow['rhesus'] ?? '') === 'TIDAK_TAHU' ? 'selected' : '' ?>>Belum Tahu</option>
            <option value="+" <?= ($editRow['rhesus'] ?? '') === '+' ? 'selected' : '' ?>>Positif (+)</option>
            <option value="-" <?= ($editRow['rhesus'] ?? '') === '-' ? 'selected' : '' ?>>Negatif (-)</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Penyandang Disabilitas</label>
          <select name="status_disabilitas" x-model="disabilitas" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="TIDAK">Tidak</option>
            <option value="YA">Ya</option>
          </select>
        </div>
        <div x-show="disabilitas === 'YA'" x-transition>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Jenis / Keterangan Disabilitas</label>
          <input type="text" name="jenis_disabilitas" value="<?= e($editRow['jenis_disabilitas'] ?? '') ?>" placeholder="Contoh: Tunarungu / Fisik" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
    </div>

    <!-- 4. Kontak & Kontak Darurat -->
    <div class="p-6 space-y-4">
      <div>
        <h2 class="text-sm font-bold text-[#011E41]">4. Alamat, Kontak, &amp; Kontak Darurat (ICE)</h2>
        <p class="text-xs text-slate-500">Nomor WhatsApp aktif digunakan untuk notifikasi penugasan &amp; reset password.</p>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">No. WhatsApp Aktif *</label>
          <input type="tel" name="no_wa" required value="<?= e($editRow['no_wa'] ?? '') ?>" placeholder="08xxxxxxxxxx" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm font-mono">
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Email (Opsional)</label>
          <input type="email" name="email" value="<?= e($editRow['email'] ?? '') ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Provinsi</label>
          <select id="al_prov" name="alamat_provinsi" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white"></select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Kabupaten / Kota</label>
          <select id="al_kab" name="alamat_kabkota" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white"></select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Kecamatan</label>
          <select id="al_kec" name="alamat_kecamatan" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white"></select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Desa / Kelurahan</label>
          <select id="al_desa" name="alamat_desa" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm bg-white"></select>
        </div>
      </div>
      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Alamat Jalan / RT / RW</label>
        <textarea name="alamat" rows="2" placeholder="Nama jalan, nomor rumah, RT/RW..." class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm"><?= e($editRow['alamat'] ?? '') ?></textarea>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2 border-t border-slate-100">
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Nama Kontak Darurat</label>
          <input type="text" name="kontak_darurat_nama" value="<?= e($editRow['kontak_darurat_nama'] ?? '') ?>" placeholder="Nama keluarga/wali" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">No. HP Kontak Darurat</label>
          <input type="tel" name="kontak_darurat_hp" value="<?= e($editRow['kontak_darurat_hp'] ?? '') ?>" placeholder="08xxxxxxxxxx" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm font-mono">
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Hubungan</label>
          <input type="text" name="kontak_darurat_hubungan" value="<?= e($editRow['kontak_darurat_hubungan'] ?? '') ?>" placeholder="Orang Tua / Pasangan / Saudara" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
    </div>

    <!-- 5. Berkas & Akun -->
    <div class="p-6 space-y-4">
      <div>
        <h2 class="text-sm font-bold text-[#011E41]">5. Pas Foto &amp; Keamanan Akun</h2>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Pas Foto (Opsional)</label>
          <input type="file" name="foto_profil" accept=".jpg,.jpeg,.png,.webp" class="w-full text-xs text-slate-600">
        </div>
        <?php if (!$editRow): ?>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Password Awal Akun</label>
          <input type="text" name="password" value="PmiJateng2026!" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm">
          <p class="text-[11px] text-slate-500 mt-1">Anggota wajib mengganti password ini saat login pertama.</p>
        </div>
        <?php endif; ?>
      </div>

      <div class="pt-3 border-t border-slate-200 flex items-center justify-end gap-3">
        <a href="<?= e(route_url('admin_prov/sdm')) ?>" class="px-5 py-2.5 rounded-xl border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-50">Batal</a>
        <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-semibold transition">
          <?= $editRow ? 'Simpan Perubahan Data' : 'Simpan & Daftarkan Anggota' ?>
        </button>
      </div>
    </div>
  </form>
</div>

<script>
(function () {
  const kabEl = document.getElementById('prov_kab_id');
  const unsurEl = document.getElementById('prov_unsur');
  const unitEl = document.getElementById('prov_unit_id');
  const selectedUnitId = <?= (int) ($editRow['unit_id'] ?? 0) ?>;

  async function loadProvUnits(isInitial) {
    const kab = kabEl.value;
    const unsur = unsurEl.value;
    if (!kab) {
      unitEl.innerHTML = '<option value="0">-- Pilih Kab/Kota dulu --</option>';
      return;
    }
    try {
      const params = new URLSearchParams({ r: 'api/units', kabkota_id: kab });
      if (unsur) params.set('unsur', unsur);
      const res = await fetch('index.php?' + params.toString());
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const rows = await res.json();
      unitEl.innerHTML = '';
      const defOpt = document.createElement('option');
      defOpt.value = '0';
      defOpt.textContent = rows.length ? '-- Pilih Unit (Opsional) --' : '-- Belum ada unit untuk unsur ini --';
      unitEl.appendChild(defOpt);
      rows.forEach(function (u) {
        const opt = document.createElement('option');
        opt.value = u.id;
        opt.textContent = (u.nomor_induk_unit ? '[' + u.nomor_induk_unit + '] ' : '') + u.nama_unit;
        if (isInitial && Number(u.id) === selectedUnitId) opt.selected = true;
        unitEl.appendChild(opt);
      });
    } catch (err) {
      unitEl.innerHTML = '<option value="0">-- Gagal memuat unit --</option>';
    }
  }

  kabEl.addEventListener('change', function () { loadProvUnits(false); });
  kabEl.addEventListener('input', function () { loadProvUnits(false); });
  unsurEl.addEventListener('change', function () { loadProvUnits(false); });
  unsurEl.addEventListener('input', function () { loadProvUnits(false); });
  document.addEventListener('alpine:initialized', function () {
    if (kabEl.value) loadProvUnits(true);
  });
  if (kabEl.value) loadProvUnits(true);
})();
</script>
<script src="<?= e(url('assets/js/wilayah_picker.js')) ?>"></script>
<script>
window.initWilayahPicker({
  provId: 'al_prov',
  kabId: 'al_kab',
  kecId: 'al_kec',
  desaId: 'al_desa',
  initial: {
    prov: <?= json_encode($editRow['alamat_provinsi'] ?? 'JAWA TENGAH') ?>,
    kab:  <?= json_encode($editRow['alamat_kabkota'] ?? '') ?>,
    kec:  <?= json_encode($editRow['alamat_kecamatan'] ?? '') ?>,
    desa: <?= json_encode($editRow['alamat_desa'] ?? '') ?>
  }
});
</script>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
