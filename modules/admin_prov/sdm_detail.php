<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin', 'admin_prov', 'pimpinan']);
$pdo     = db();
$canEdit = in_array(current_role(), ['superadmin', 'admin_prov'], true);
$id      = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT u.*, p.*, w.nama_kabkota, un.nama_unit
    FROM users u
    LEFT JOIN profil_detail p ON p.user_id = u.id
    LEFT JOIN wilayah_kabkota w ON w.id = u.kabkota_id
    LEFT JOIN units un ON un.id = u.unit_id
    WHERE u.id = :id AND u.role IN ('personil', 'kepala_markas', 'pimpinan')
    LIMIT 1
");
$stmt->execute([':id' => $id]);
$m = $stmt->fetch();

if (!$m) {
    flash_set('error', 'Data anggota tidak ditemukan.');
    redirect(route_url('admin_prov/sdm'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    require_csrf();
    $act     = (string) ($_POST['action'] ?? '');
    $adminId = (int) current_user()['id'];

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
            $pdo->prepare("
                INSERT INTO riwayat_diklat (user_id, nama_diklat, kategori_diklat, penyelenggara, tanggal_mulai, tanggal_selesai, nomor_sertifikat, keterangan, created_by)
                VALUES (:uid, :nama, :kat, :pen, :tm, :ts, :ns, :ket, :by)
            ")->execute([
                ':uid'  => $id,
                ':nama' => $namaDiklat,
                ':kat'  => $kategori,
                ':pen'  => $penyel,
                ':tm'   => $tglMulai,
                ':ts'   => $tglSelesai,
                ':ns'   => $noSert,
                ':ket'  => $ket,
                ':by'   => $adminId,
            ]);
            audit_log('DIKLAT_ADDED', 'users', (string) $id, "Tambah diklat: {$namaDiklat}");
            flash_set('success', 'Riwayat diklat berhasil ditambahkan.');
        }
        redirect(route_url('admin_prov/sdm_detail', ['id' => $id]));
    }

    if ($act === 'delete_diklat') {
        $did = (int) ($_POST['diklat_id'] ?? 0);
        $pdo->prepare("DELETE FROM riwayat_diklat WHERE id = :did AND user_id = :uid")
            ->execute([':did' => $did, ':uid' => $id]);
        audit_log('DIKLAT_DELETED', 'users', (string) $id, "Hapus diklat #{$did}");
        flash_set('success', 'Riwayat diklat dihapus.');
        redirect(route_url('admin_prov/sdm_detail', ['id' => $id]));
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
            $pdo->prepare("
                INSERT INTO riwayat_penghargaan (user_id, nama_penghargaan, tingkat, pemberi, tanggal_terima, nomor_piagam, keterangan, created_by)
                VALUES (:uid, :nama, :tkt, :pmb, :tt, :np, :ket, :by)
            ")->execute([
                ':uid'  => $id,
                ':nama' => $namaPeng,
                ':tkt'  => $tingkat,
                ':pmb'  => $pemberi,
                ':tt'   => $tglTerima,
                ':np'   => $noPiagam,
                ':ket'  => $ket,
                ':by'   => $adminId,
            ]);
            audit_log('PENGHARGAAN_ADDED', 'users', (string) $id, "Tambah penghargaan: {$namaPeng}");
            flash_set('success', 'Riwayat penghargaan berhasil ditambahkan.');
        }
        redirect(route_url('admin_prov/sdm_detail', ['id' => $id]));
    }

    if ($act === 'delete_penghargaan') {
        $pid = (int) ($_POST['penghargaan_id'] ?? 0);
        $pdo->prepare("DELETE FROM riwayat_penghargaan WHERE id = :pid AND user_id = :uid")
            ->execute([':pid' => $pid, ':uid' => $id]);
        audit_log('PENGHARGAAN_DELETED', 'users', (string) $id, "Hapus penghargaan #{$pid}");
        flash_set('success', 'Riwayat penghargaan dihapus.');
        redirect(route_url('admin_prov/sdm_detail', ['id' => $id]));
    }

    if ($act === 'add_kepengurusan') {
        $lblPeriode = trim((string) ($_POST['label_periode'] ?? ''));
        $pMulai     = null_if_empty((string) ($_POST['periode_mulai'] ?? ''));
        $pSelesai   = trim((string) ($_POST['periode_selesai'] ?? ''));
        $jab        = trim((string) ($_POST['jabatan'] ?? ''));
        $noSk       = null_if_empty((string) ($_POST['nomor_sk'] ?? ''));
        $statPer    = (string) ($_POST['status_periode'] ?? 'AKTIF');
        $catatan    = null_if_empty((string) ($_POST['catatan'] ?? ''));

        if ($lblPeriode === '' || $pSelesai === '' || $jab === '') {
            flash_set('error', 'Label Periode, Tanggal Selesai Masa Bakti, dan Jabatan wajib diisi.');
        } else {
            if (!in_array($statPer, ['AKTIF', 'DEMISIONER', 'PAW_BERHENTI', 'PAW_PENGGANTI'], true)) {
                $statPer = 'AKTIF';
            }
            $pdo->prepare("
                INSERT INTO riwayat_kepengurusan (user_id, kabkota_id, label_periode, periode_mulai, periode_selesai, jabatan, nomor_sk, status_periode, catatan, created_by)
                VALUES (:uid, :kab, :lbl, :pm, :ps, :jab, :sk, :st, :cat, :by)
            ")->execute([
                ':uid' => $id,
                ':kab' => !empty($m['kabkota_id']) ? (int) $m['kabkota_id'] : null,
                ':lbl' => $lblPeriode,
                ':pm'  => $pMulai,
                ':ps'  => $pSelesai,
                ':jab' => mb_substr($jab, 0, 100),
                ':sk'  => $noSk,
                ':st'  => $statPer,
                ':cat' => $catatan,
                ':by'  => $adminId,
            ]);
            if (in_array($statPer, ['AKTIF', 'PAW_PENGGANTI'], true)) {
                $pdo->prepare("UPDATE profil_detail SET masa_bakti_selesai = :ps, jabatan_struktural = :jab WHERE user_id = :uid")
                    ->execute([':ps' => $pSelesai, ':jab' => mb_substr($jab, 0, 100), ':uid' => $id]);
            }
            audit_log('KEPENGURUSAN_ADDED', 'users', (string) $id, "Tambah periode kepengurusan {$lblPeriode} ({$jab})");
            flash_set('success', 'Riwayat periode kepengurusan berhasil ditambahkan.');
        }
        redirect(route_url('admin_prov/sdm_detail', ['id' => $id]));
    }

    if ($act === 'demisioner_kepengurusan') {
        $rkId = (int) ($_POST['kepengurusan_id'] ?? 0);
        $pdo->prepare("UPDATE riwayat_kepengurusan SET status_periode = 'DEMISIONER' WHERE id = :rkid AND user_id = :uid")
            ->execute([':rkid' => $rkId, ':uid' => $id]);
        audit_log('KEPENGURUSAN_DEMISIONER', 'users', (string) $id, "Tandai demisioner periode #{$rkId}");
        flash_set('success', 'Periode kepengurusan ditandai DEMISIONER.');
        redirect(route_url('admin_prov/sdm_detail', ['id' => $id]));
    }

    if ($act === 'delete_kepengurusan') {
        $rkId = (int) ($_POST['kepengurusan_id'] ?? 0);
        $pdo->prepare("DELETE FROM riwayat_kepengurusan WHERE id = :rkid AND user_id = :uid")
            ->execute([':rkid' => $rkId, ':uid' => $id]);
        audit_log('KEPENGURUSAN_DELETED', 'users', (string) $id, "Hapus periode kepengurusan #{$rkId}");
        flash_set('success', 'Riwayat kepengurusan dihapus.');
        redirect(route_url('admin_prov/sdm_detail', ['id' => $id]));
    }

    if ($act === 'verify_diklat' || $act === 'verify_penghargaan') {
        $itemId = (int) ($_POST['item_id'] ?? 0);
        $verSt  = (($_POST['verify_status'] ?? '') === 'TERVERIFIKASI') ? 'TERVERIFIKASI' : 'DITOLAK';
        $tbl    = ($act === 'verify_diklat') ? 'riwayat_diklat' : 'riwayat_penghargaan';
        $pdo->prepare("UPDATE {$tbl} SET status_verifikasi = :st WHERE id = :id AND user_id = :uid")
            ->execute([':st' => $verSt, ':id' => $itemId, ':uid' => $id]);
        audit_log(strtoupper($act), 'users', (string) $id, "Verifikasi {$tbl} #{$itemId}: {$verSt}");
        flash_set('success', "Status verifikasi diperbarui menjadi {$verSt}.");
        redirect(route_url('admin_prov/sdm_detail', ['id' => $id]));
    }
}

$stmtTugas = $pdo->prepare("
    SELECT p.nomor_surat, p.judul_kegiatan, p.tanggal_mulai, p.tanggal_selesai, p.lokasi_nama, p.status_st,
           pp.peran_dalam_tugas, pr.waktu_checkin, pr.validasi_jarak, lp.status_laporan
    FROM penugasan_personil pp
    INNER JOIN penugasan p ON p.id = pp.penugasan_id
    LEFT JOIN presensi_tugas pr ON pr.penugasan_personil_id = pp.id
    LEFT JOIN laporan_tugas lp ON lp.penugasan_personil_id = pp.id
    WHERE pp.user_id = :uid
    ORDER BY p.tanggal_mulai DESC
");
$stmtTugas->execute([':uid' => $id]);
$riwayatTugas = $stmtTugas->fetchAll();

$stmtMutasi = $pdo->prepare("
    SELECT m.*, wa.nama_kabkota AS asal, wt.nama_kabkota AS tujuan
    FROM riwayat_mutasi m
    LEFT JOIN wilayah_kabkota wa ON wa.id = m.kabkota_asal_id
    LEFT JOIN wilayah_kabkota wt ON wt.id = m.kabkota_tujuan_id
    WHERE m.user_id = :uid
    ORDER BY m.created_at DESC
");
$stmtMutasi->execute([':uid' => $id]);
$riwayatMutasi = $stmtMutasi->fetchAll();

$stmtLogs = $pdo->prepare("
    SELECT l.*, adm.nama_lengkap AS admin_nama
    FROM log_status_keanggotaan l
    LEFT JOIN profil_detail adm ON adm.user_id = l.changed_by
    WHERE l.user_id = :uid
    ORDER BY l.created_at DESC
");
$stmtLogs->execute([':uid' => $id]);
$riwayatStatus = $stmtLogs->fetchAll();

$riwayatDiklat = [];
$riwayatPenghargaan = [];
$riwayatPengurus = [];
try {
    $sd = $pdo->prepare("SELECT * FROM riwayat_diklat WHERE user_id = :uid ORDER BY tanggal_mulai DESC, id DESC");
    $sd->execute([':uid' => $id]);
    $riwayatDiklat = $sd->fetchAll();

    $sp = $pdo->prepare("SELECT * FROM riwayat_penghargaan WHERE user_id = :uid ORDER BY tanggal_terima DESC, id DESC");
    $sp->execute([':uid' => $id]);
    $riwayatPenghargaan = $sp->fetchAll();

    $srk = $pdo->prepare("SELECT * FROM riwayat_kepengurusan WHERE user_id = :uid ORDER BY periode_selesai DESC, id DESC");
    $srk->execute([':uid' => $id]);
    $riwayatPengurus = $srk->fetchAll();
} catch (Throwable $e) {
    // Abaikan jika tabel migrasi belum dijalankan
}

$riwayatCetakKartu  = [];
$totalCetakKta      = 0;
$totalCetakIdcard   = 0;
try {
    $sc = $pdo->prepare("
        SELECT rc.*, pr.nama_lengkap AS nama_pencetak
        FROM riwayat_cetak_kartu rc
        LEFT JOIN profil_detail pr ON pr.user_id = rc.dicetak_oleh
        WHERE rc.user_id = :uid
        ORDER BY rc.dicetak_pada DESC, rc.id DESC
    ");
    $sc->execute([':uid' => $id]);
    $riwayatCetakKartu = $sc->fetchAll();
    foreach ($riwayatCetakKartu as $rc) {
        if ($rc['jenis_kartu'] === 'KTA') {
            $totalCetakKta++;
        } else {
            $totalCetakIdcard++;
        }
    }
} catch (Throwable $e) {
    // Abaikan jika tabel riwayat_cetak_kartu belum dimigrasi
}

$pageTitle = 'Detail Anggota: ' . ($m['nama_lengkap'] ?? $m['nik']);
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="max-w-5xl mx-auto space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <a href="<?= e(route_url('admin_prov/sdm')) ?>" class="text-xs font-semibold text-[#011E41] hover:text-[#EE2436]">&larr; Kembali ke Direktori SDM</a>
    <div class="flex flex-wrap items-center gap-2">
      <a href="<?= e(route_url('api/cetak_kartu', ['user_id' => $id, 'jenis' => 'KTA'])) ?>" target="_blank"
         class="px-3.5 py-2 rounded-xl border border-[#011E41] bg-white hover:bg-[#EEF3F8] text-[#011E41] text-xs font-semibold transition">
        Cetak KTA (<?= $totalCetakKta ?>x)
      </a>
      <a href="<?= e(route_url('api/cetak_kartu', ['user_id' => $id, 'jenis' => 'IDCARD'])) ?>" target="_blank"
         class="px-3.5 py-2 rounded-xl border border-[#EE2436] bg-rose-50 hover:bg-rose-100 text-[#C8102E] text-xs font-semibold transition">
        Cetak ID Card (<?= $totalCetakIdcard ?>x)
      </a>
      <?php if ($canEdit): ?>
        <a href="<?= e(route_url('admin_prov/sdm_form', ['id' => $id])) ?>" class="px-4 py-2 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-semibold transition">
          Edit Biodata Anggota
        </a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Header Kartu Identitas -->
  <div class="bg-white rounded-2xl border border-slate-200/90 p-6 flex flex-col sm:flex-row items-start sm:items-center gap-5">
    <div class="w-24 h-28 rounded-xl border border-slate-200 bg-[#EEF3F8] overflow-hidden flex items-center justify-center shrink-0">
      <?php if (!empty($m['foto_profil'])): ?>
        <img src="<?= e(url($m['foto_profil'])) ?>" alt="Pas Foto" class="w-full h-full object-cover">
      <?php else: ?>
        <span class="text-3xl font-bold text-[#011E41]/40"><?= e(substr((string) ($m['nama_lengkap'] ?? 'A'), 0, 1)) ?></span>
      <?php endif; ?>
    </div>
    <div class="flex-1 min-w-0 space-y-2">
      <div class="flex flex-wrap items-center gap-2">
        <span class="text-[11px] font-bold uppercase tracking-wider text-[#EE2436]"><?= e(unsur_label($m['unsur_sdm'])) ?></span>
        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold <?= status_badge_class($m['status_keanggotaan']) ?>"><?= e($m['status_keanggotaan']) ?></span>
        <?php if (($m['status_disabilitas'] ?? 'TIDAK') === 'YA'): ?>
          <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/20">Disabilitas: <?= e($m['jenis_disabilitas'] ?: 'Ya') ?></span>
        <?php endif; ?>
      </div>
      <h2 class="text-xl font-extrabold text-[#011E41]"><?= e($m['nama_lengkap'] ?? '-') ?></h2>
      <div class="text-xs text-slate-500"><?= e($m['nama_kabkota'] ?? '-') ?> &bull; <?= e($m['nama_unit'] ?? 'Belum ada unit') ?></div>
      <div class="flex flex-wrap gap-3 pt-1 text-xs font-mono">
        <span class="px-2.5 py-1 rounded-lg bg-[#EEF3F8] text-[#011E41]">NIK: <strong><?= e($m['nik']) ?></strong></span>
        <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800">MIS: <strong><?= e($m['nomor_mis'] ?: 'Belum Terbit') ?></strong></span>
        <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700">NIA: <strong><?= e($m['nia'] ?: '-') ?></strong></span>
      </div>
    </div>
  </div>

  <!-- Riwayat Cetak KTA & ID Card -->
  <div class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden">
    <div class="px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 bg-[#F8FAFC]">
      <div class="text-xs font-extrabold uppercase tracking-wider text-[#011E41]">Riwayat Cetak KTA &amp; ID Card</div>
      <div class="flex items-center gap-2 text-[11px] font-bold">
        <span class="px-2.5 py-0.5 rounded-full bg-[#EEF3F8] text-[#011E41]">KTA: <?= $totalCetakKta ?>x</span>
        <span class="px-2.5 py-0.5 rounded-full bg-rose-50 text-[#C8102E]">ID Card: <?= $totalCetakIdcard ?>x</span>
      </div>
    </div>
    <?php if (!$riwayatCetakKartu): ?>
      <div class="px-5 py-4 text-xs text-slate-400">Belum pernah dicetak oleh admin.</div>
    <?php else: ?>
      <div class="max-h-48 overflow-y-auto">
        <table class="w-full text-xs text-left">
          <thead class="bg-slate-50 text-[10px] uppercase text-slate-500 border-b border-slate-200">
            <tr>
              <th class="px-5 py-2">Jenis Kartu</th>
              <th class="px-5 py-2">Tanggal &amp; Jam Cetak</th>
              <th class="px-5 py-2">Dicetak Oleh</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php foreach ($riwayatCetakKartu as $rc): ?>
              <tr>
                <td class="px-5 py-2 font-bold <?= $rc['jenis_kartu'] === 'KTA' ? 'text-[#011E41]' : 'text-[#EE2436]' ?>"><?= e($rc['jenis_kartu']) ?></td>
                <td class="px-5 py-2 font-mono text-slate-700"><?= e(date('d/m/Y H:i', strtotime((string) $rc['dicetak_pada']))) ?> WIB</td>
                <td class="px-5 py-2 text-slate-600"><?= e($rc['nama_pencetak'] ?: 'Admin PMI') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <!-- Biodata Grid -->
  <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
    <div class="bg-white rounded-xl border border-slate-200/90 p-5">
      <h3 class="text-xs font-bold uppercase tracking-wider text-[#011E41] mb-3 pb-2 border-b border-slate-100">Biodata &amp; Kependudukan</h3>
      <?php $isPmrDetail = in_array($m['unsur_sdm'] ?? '', ['PMR_MULA', 'PMR_MADYA', 'PMR_WIRA'], true); ?>
      <dl class="divide-y divide-slate-100 text-xs">
        <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">Jenis Kelamin</dt><dd class="font-semibold"><?= ($m['jenis_kelamin'] ?? '') === 'L' ? 'Laki-laki' : (($m['jenis_kelamin'] ?? '') === 'P' ? 'Perempuan' : '-') ?></dd></div>
        <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">Tempat, Tgl Lahir</dt><dd class="font-medium"><?= e(($m['tempat_lahir'] ?: '-') . ', ' . format_tanggal_id($m['tgl_lahir'] ?? null)) ?></dd></div>
        <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">Agama</dt><dd class="font-medium"><?= !empty($m['agama']) ? e(ucfirst(strtolower($m['agama']))) : '-' ?></dd></div>
        <?php if (!$isPmrDetail): ?>
          <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">Status Pernikahan</dt><dd class="font-medium"><?= !empty($m['status_pernikahan']) ? e(str_replace('_', ' ', ucfirst(strtolower($m['status_pernikahan'])))) : '-' ?></dd></div>
          <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">Pendidikan Terakhir</dt><dd class="font-medium"><?= e(($m['pendidikan_terakhir'] ?? '') ?: '-') ?></dd></div>
        <?php endif; ?>
        <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">Golongan Darah / Rhesus</dt><dd class="font-bold text-[#EE2436]"><?= e((($m['gol_darah'] ?? '') ?: '-') . ' (' . ($m['rhesus'] ?? '-') . ')') ?></dd></div>
      </dl>
    </div>

    <div class="bg-white rounded-xl border border-slate-200/90 p-5">
      <h3 class="text-xs font-bold uppercase tracking-wider text-[#011E41] mb-3 pb-2 border-b border-slate-100">Kontak, Keahlian, &amp; Berkas</h3>
      <dl class="divide-y divide-slate-100 text-xs">
        <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">No. WhatsApp</dt><dd class="font-mono font-semibold"><?= e($m['no_wa']) ?></dd></div>
        <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">Email</dt><dd class="font-medium"><?= e($m['email'] ?: '-') ?></dd></div>
        <?php if (($m['unsur_sdm'] ?? '') !== 'PEGAWAI'): ?>
          <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">Instansi / Sekolah</dt><dd class="text-right font-medium"><?= e($m['instansi_sekolah'] ?: '-') ?></dd></div>
        <?php endif; ?>
        <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">Jabatan Organisasi / Unit</dt><dd class="text-right font-semibold text-[#011E41]"><?= e($m['jabatan_struktural'] ?: '-') ?></dd></div>
        <?php if (($m['unsur_sdm'] ?? '') !== 'PEGAWAI'): ?>
          <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">Angkatan Diklat</dt><dd class="font-medium"><?= e($m['angkatan_diklat'] ?: '-') ?></dd></div>
        <?php endif; ?>
        <?php if (!$isPmrDetail): ?>
          <div class="py-2 flex justify-between gap-2">
            <dt class="text-slate-500 shrink-0">Profesi / Keahlian</dt>
            <dd class="text-right flex flex-wrap justify-end gap-1">
              <?php
                $skillTags = array_filter(array_map('trim', explode(',', (string) ($m['profesi_keahlian'] ?? ''))));
                if (!$skillTags) {
                    echo '<span class="text-slate-400">-</span>';
                } else {
                    foreach ($skillTags as $tag) {
                        echo '<span class="px-2 py-0.5 rounded-md bg-[#EEF3F8] text-[#011E41] text-[11px] font-semibold">' . e($tag) . '</span>';
                    }
                }
              ?>
            </dd>
          </div>
        <?php endif; ?>
        <div class="py-2 flex justify-between gap-2"><dt class="text-slate-500">Kontak Darurat (ICE)</dt><dd class="text-right font-medium"><?= e((($m['kontak_darurat_nama'] ?? '') ?: '-') . (!empty($m['kontak_darurat_hp']) ? ' (' . $m['kontak_darurat_hp'] . ')' : '')) ?></dd></div>
        <div class="py-2 flex justify-between gap-2">
          <dt class="text-slate-500">Alamat Domisili</dt>
          <dd class="text-right max-w-xs">
            <?= e($m['alamat'] ?: '-') ?>
            <?php
              $wilParts = array_filter([$m['alamat_desa'] ?? '', $m['alamat_kecamatan'] ?? '', $m['alamat_kabkota'] ?? '', $m['alamat_provinsi'] ?? '']);
              if ($wilParts):
            ?>
              <div class="text-[11px] text-slate-500 mt-0.5"><?= e(implode(', ', $wilParts)) ?></div>
            <?php endif; ?>
          </dd>
        </div>
      </dl>
    </div>
  </div>

  <!-- Riwayat Diklat / Pelatihan -->
  <div x-data="{ openDiklat: false }" class="bg-white rounded-xl border border-slate-200/90 overflow-hidden">
    <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between gap-3">
      <h3 class="text-sm font-bold text-[#011E41]">Riwayat Diklat &amp; Pelatihan (<?= count($riwayatDiklat) ?>)</h3>
      <?php if ($canEdit): ?>
        <button type="button" @click="openDiklat = !openDiklat" class="px-3 py-1.5 rounded-lg bg-[#011E41] hover:bg-[#10325A] text-white text-xs font-semibold transition">
          <span x-text="openDiklat ? 'Tutup Form' : '+ Tambah Diklat'"></span>
        </button>
      <?php endif; ?>
    </div>

    <?php if ($canEdit): ?>
    <form x-show="openDiklat" x-transition style="display:none;" method="POST" action="<?= e(route_url('admin_prov/sdm_detail', ['id' => $id])) ?>" class="p-4 bg-[#EEF3F8]/60 border-b border-slate-200 grid grid-cols-1 sm:grid-cols-3 gap-3">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_diklat">
      <input type="hidden" name="id" value="<?= $id ?>">
      <input type="text" name="nama_diklat" required placeholder="Nama Diklat / Pelatihan *" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
      <select name="kategori_diklat" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
        <option value="DASAR">Diklat Dasar</option>
        <option value="SPESIALISASI">Spesialisasi</option>
        <option value="MANAJEMEN">Manajemen</option>
        <option value="KEPEMIMPINAN">Kepemimpinan</option>
        <option value="LAINNYA">Lainnya</option>
      </select>
      <input type="text" name="penyelenggara" required placeholder="Penyelenggara (mis. PMI Prov. Jateng) *" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
      <input type="date" name="tanggal_mulai" title="Tanggal Mulai" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
      <input type="date" name="tanggal_selesai" title="Tanggal Selesai" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
      <input type="text" name="nomor_sertifikat" placeholder="Nomor Sertifikat (Opsional)" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-mono">
      <input type="text" name="keterangan" placeholder="Keterangan tambahan (opsional)" class="sm:col-span-2 px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
      <button type="submit" class="py-2 px-4 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-semibold">Simpan Diklat</button>
    </form>
    <?php endif; ?>

    <div class="overflow-x-auto">
      <table class="w-full text-xs text-left zebra-table">
        <thead class="bg-[#EEF3F8] text-[#011E41] uppercase border-b border-slate-200">
          <tr>
            <th class="px-4 py-2.5">Nama Diklat &amp; Kategori</th>
            <th class="px-4 py-2.5">Penyelenggara</th>
            <th class="px-4 py-2.5">Tanggal</th>
            <th class="px-4 py-2.5">No. Sertifikat</th>
            <?php if ($canEdit): ?><th class="px-4 py-2.5 text-right">Aksi</th><?php endif; ?>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200/70">
          <?php if (!$riwayatDiklat): ?>
            <tr><td colspan="<?= $canEdit ? 5 : 4 ?>" class="px-4 py-5 text-center text-slate-400">Belum ada riwayat diklat.</td></tr>
          <?php endif; ?>
          <?php foreach ($riwayatDiklat as $d):
              $sv = (string) ($d['status_verifikasi'] ?? 'TERVERIFIKASI');
              $svCls = $sv === 'TERVERIFIKASI' ? 'bg-emerald-50 text-emerald-700' : ($sv === 'DITOLAK' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-800');
          ?>
            <tr>
              <td class="px-4 py-2.5">
                <div class="font-semibold text-[#011E41]"><?= e($d['nama_diklat']) ?></div>
                <span class="inline-block mt-0.5 px-2 py-0.5 rounded bg-slate-100 text-[10px] font-semibold text-slate-600"><?= e($d['kategori_diklat']) ?></span>
                <span class="inline-block mt-0.5 ml-1 px-2 py-0.5 rounded text-[10px] font-bold <?= $svCls ?>"><?= e($sv) ?></span>
              </td>
              <td class="px-4 py-2.5 text-slate-700"><?= e($d['penyelenggara']) ?></td>
              <td class="px-4 py-2.5 text-slate-600"><?= e(format_tanggal_id($d['tanggal_mulai'])) ?><?= !empty($d['tanggal_selesai']) ? ' - ' . e(format_tanggal_id($d['tanggal_selesai'])) : '' ?></td>
              <td class="px-4 py-2.5 font-mono text-slate-700"><?= e($d['nomor_sertifikat'] ?: '-') ?></td>
              <?php if ($canEdit): ?>
              <td class="px-4 py-2.5 text-right whitespace-nowrap">
                <?php if ($sv === 'MENUNGGU_VERIFIKASI'): ?>
                  <form method="POST" action="<?= e(route_url('admin_prov/sdm_detail', ['id' => $id])) ?>" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="verify_diklat">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <input type="hidden" name="item_id" value="<?= (int) $d['id'] ?>">
                    <button type="submit" name="verify_status" value="TERVERIFIKASI" data-tip="Setujui Diklat" class="ui-tip px-2 py-1 rounded-lg bg-emerald-600 text-white text-[10px] font-bold">Verifikasi</button>
                  </form>
                <?php endif; ?>
                <form method="POST" action="<?= e(route_url('admin_prov/sdm_detail', ['id' => $id])) ?>" class="inline" data-confirm="Hapus riwayat diklat ini?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_diklat">
                  <input type="hidden" name="id" value="<?= $id ?>">
                  <input type="hidden" name="diklat_id" value="<?= (int) $d['id'] ?>">
                  <button type="submit" data-tip="Hapus Diklat" class="ui-tip w-7 h-7 rounded-lg inline-flex items-center justify-center text-[#EE2436] bg-rose-50 hover:bg-[#EE2436] hover:text-white transition">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                  </button>
                </form>
              </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Riwayat Penghargaan -->
  <div x-data="{ openAward: false }" class="bg-white rounded-xl border border-slate-200/90 overflow-hidden">
    <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between gap-3">
      <h3 class="text-sm font-bold text-[#011E41]">Riwayat Penghargaan Diterima (<?= count($riwayatPenghargaan) ?>)</h3>
      <?php if ($canEdit): ?>
        <button type="button" @click="openAward = !openAward" class="px-3 py-1.5 rounded-lg bg-[#011E41] hover:bg-[#10325A] text-white text-xs font-semibold transition">
          <span x-text="openAward ? 'Tutup Form' : '+ Tambah Penghargaan'"></span>
        </button>
      <?php endif; ?>
    </div>

    <?php if ($canEdit): ?>
    <form x-show="openAward" x-transition style="display:none;" method="POST" action="<?= e(route_url('admin_prov/sdm_detail', ['id' => $id])) ?>" class="p-4 bg-[#EEF3F8]/60 border-b border-slate-200 grid grid-cols-1 sm:grid-cols-3 gap-3">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_penghargaan">
      <input type="hidden" name="id" value="<?= $id ?>">
      <input type="text" name="nama_penghargaan" required placeholder="Nama Penghargaan / Satyalancana *" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
      <select name="tingkat" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
        <option value="UNIT">Tingkat Unit</option>
        <option value="KABKOTA">Tingkat Kab/Kota</option>
        <option value="PROVINSI">Tingkat Provinsi</option>
        <option value="NASIONAL">Tingkat Nasional</option>
        <option value="INTERNASIONAL">Tingkat Internasional</option>
      </select>
      <input type="text" name="pemberi" required placeholder="Instansi Pemberi *" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
      <input type="date" name="tanggal_terima" title="Tanggal Diterima" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
      <input type="text" name="nomor_piagam" placeholder="Nomor Piagam / SK (Opsional)" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-mono">
      <input type="text" name="keterangan" placeholder="Keterangan (opsional)" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
      <div class="sm:col-span-3 flex justify-end">
        <button type="submit" class="py-2 px-5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-semibold">Simpan Penghargaan</button>
      </div>
    </form>
    <?php endif; ?>

    <div class="overflow-x-auto">
      <table class="w-full text-xs text-left zebra-table">
        <thead class="bg-[#EEF3F8] text-[#011E41] uppercase border-b border-slate-200">
          <tr>
            <th class="px-4 py-2.5">Penghargaan &amp; Tingkat</th>
            <th class="px-4 py-2.5">Pemberi</th>
            <th class="px-4 py-2.5">Tanggal</th>
            <th class="px-4 py-2.5">No. Piagam</th>
            <?php if ($canEdit): ?><th class="px-4 py-2.5 text-right">Aksi</th><?php endif; ?>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200/70">
          <?php if (!$riwayatPenghargaan): ?>
            <tr><td colspan="<?= $canEdit ? 5 : 4 ?>" class="px-4 py-5 text-center text-slate-400">Belum ada riwayat penghargaan.</td></tr>
          <?php endif; ?>
          <?php foreach ($riwayatPenghargaan as $pg):
              $sv = (string) ($pg['status_verifikasi'] ?? 'TERVERIFIKASI');
              $svCls = $sv === 'TERVERIFIKASI' ? 'bg-emerald-50 text-emerald-700' : ($sv === 'DITOLAK' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-800');
          ?>
            <tr>
              <td class="px-4 py-2.5">
                <div class="font-semibold text-[#011E41]"><?= e($pg['nama_penghargaan']) ?></div>
                <span class="inline-block mt-0.5 px-2 py-0.5 rounded bg-amber-50 text-amber-800 text-[10px] font-semibold"><?= e($pg['tingkat']) ?></span>
                <span class="inline-block mt-0.5 ml-1 px-2 py-0.5 rounded text-[10px] font-bold <?= $svCls ?>"><?= e($sv) ?></span>
              </td>
              <td class="px-4 py-2.5 text-slate-700"><?= e($pg['pemberi']) ?></td>
              <td class="px-4 py-2.5 text-slate-600"><?= e(format_tanggal_id($pg['tanggal_terima'])) ?></td>
              <td class="px-4 py-2.5 font-mono text-slate-700"><?= e($pg['nomor_piagam'] ?: '-') ?></td>
              <?php if ($canEdit): ?>
              <td class="px-4 py-2.5 text-right whitespace-nowrap">
                <?php if ($sv === 'MENUNGGU_VERIFIKASI'): ?>
                  <form method="POST" action="<?= e(route_url('admin_prov/sdm_detail', ['id' => $id])) ?>" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="verify_penghargaan">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <input type="hidden" name="item_id" value="<?= (int) $pg['id'] ?>">
                    <button type="submit" name="verify_status" value="TERVERIFIKASI" data-tip="Setujui Penghargaan" class="ui-tip px-2 py-1 rounded-lg bg-emerald-600 text-white text-[10px] font-bold">Verifikasi</button>
                  </form>
                <?php endif; ?>
                <form method="POST" action="<?= e(route_url('admin_prov/sdm_detail', ['id' => $id])) ?>" class="inline" data-confirm="Hapus riwayat penghargaan ini?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_penghargaan">
                  <input type="hidden" name="id" value="<?= $id ?>">
                  <input type="hidden" name="penghargaan_id" value="<?= (int) $pg['id'] ?>">
                  <button type="submit" data-tip="Hapus Penghargaan" class="ui-tip w-7 h-7 rounded-lg inline-flex items-center justify-center text-[#EE2436] bg-rose-50 hover:bg-[#EE2436] hover:text-white transition">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                  </button>
                </form>
              </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php if (($m['unsur_sdm'] ?? '') === 'PENGURUS' || !empty($riwayatPengurus)): ?>
  <!-- Riwayat Kepengurusan & Masa Bakti -->
  <div x-data="{ openPeriode: false }" class="bg-white rounded-xl border border-slate-200/90 overflow-hidden">
    <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between gap-3">
      <div>
        <h3 class="text-sm font-bold text-[#011E41]">Riwayat Kepengurusan &amp; Masa Bakti (<?= count($riwayatPengurus) ?>)</h3>
        <p class="text-[11px] text-slate-500">Mendukung multi-periode (2+ periode), PAW, dan status Demisioner tanpa duplikasi akun NIK.</p>
      </div>
      <?php if ($canEdit): ?>
        <button type="button" @click="openPeriode = !openPeriode" class="px-3 py-1.5 rounded-lg bg-[#011E41] hover:bg-[#10325A] text-white text-xs font-semibold transition shrink-0">
          <span x-text="openPeriode ? 'Tutup Form' : '+ Tambah Periode Kepengurusan'"></span>
        </button>
      <?php endif; ?>
    </div>

    <?php if ($canEdit): ?>
    <form x-show="openPeriode" x-transition style="display:none;" method="POST" action="<?= e(route_url('admin_prov/sdm_detail', ['id' => $id])) ?>" class="p-4 bg-[#EEF3F8]/60 border-b border-slate-200 grid grid-cols-1 sm:grid-cols-3 gap-3">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_kepengurusan">
      <input type="hidden" name="id" value="<?= $id ?>">
      <input type="text" name="label_periode" required placeholder="Label Periode (mis. 2025-2030) *" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
      <input type="text" name="jabatan" required value="<?= e($m['jabatan_struktural'] ?? '') ?>" placeholder="Jabatan (mis. Sekretaris / Ketua Bidang - ...) *" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
      <input type="text" name="nomor_sk" placeholder="Nomor SK Pelantikan (Opsional)" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-mono">
      <input type="date" name="periode_mulai" title="Tanggal Mulai Masa Bakti" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
      <input type="date" name="periode_selesai" required title="Tanggal Selesai Masa Bakti *" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
      <select name="status_periode" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
        <option value="AKTIF">AKTIF (Periode Berjalan)</option>
        <option value="PAW_PENGGANTI">PAW_PENGGANTI (Pengganti Antar Waktu)</option>
        <option value="DEMISIONER">DEMISIONER (Selesai Masa Bakti)</option>
        <option value="PAW_BERHENTI">PAW_BERHENTI (Berhenti Antar Waktu)</option>
      </select>
      <input type="text" name="catatan" placeholder="Catatan (opsional)" class="sm:col-span-2 px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
      <div class="flex justify-end">
        <button type="submit" class="w-full sm:w-auto py-2 px-5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-semibold">Simpan Periode</button>
      </div>
    </form>
    <?php endif; ?>

    <div class="overflow-x-auto">
      <table class="w-full text-xs text-left zebra-table">
        <thead class="bg-[#EEF3F8] text-[#011E41] uppercase border-b border-slate-200">
          <tr>
            <th class="px-4 py-2.5">Periode &amp; Masa Bakti</th>
            <th class="px-4 py-2.5">Jabatan</th>
            <th class="px-4 py-2.5">Nomor SK</th>
            <th class="px-4 py-2.5">Status</th>
            <?php if ($canEdit): ?><th class="px-4 py-2.5 text-right">Aksi</th><?php endif; ?>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200/70">
          <?php if (!$riwayatPengurus): ?>
            <tr><td colspan="<?= $canEdit ? 5 : 4 ?>" class="px-4 py-5 text-center text-slate-400">Belum ada riwayat periode kepengurusan tercatat.</td></tr>
          <?php endif; ?>
          <?php foreach ($riwayatPengurus as $rk):
              $isExpired = ($rk['periode_selesai'] < date('Y-m-d'));
              $isSoon    = !$isExpired && ((strtotime($rk['periode_selesai']) - time()) <= 90 * 86400);
          ?>
            <tr>
              <td class="px-4 py-2.5">
                <div class="font-bold text-[#011E41]"><?= e($rk['label_periode']) ?></div>
                <div class="text-[11px] text-slate-500"><?= e($rk['periode_mulai'] ? format_tanggal_id($rk['periode_mulai']) : '-') ?> s.d. <?= e(format_tanggal_id($rk['periode_selesai'])) ?></div>
              </td>
              <td class="px-4 py-2.5 font-semibold text-[#011E41]"><?= e($rk['jabatan']) ?></td>
              <td class="px-4 py-2.5 font-mono text-slate-700"><?= e($rk['nomor_sk'] ?: '-') ?></td>
              <td class="px-4 py-2.5">
                <?php
                  $rkBadge = match ($rk['status_periode']) {
                      'AKTIF', 'PAW_PENGGANTI' => $isExpired ? 'bg-rose-100 text-rose-800' : ($isSoon ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'),
                      default => 'bg-slate-100 text-slate-600',
                  };
                  $rkLabel = $rk['status_periode'];
                  if (in_array($rk['status_periode'], ['AKTIF', 'PAW_PENGGANTI'], true)) {
                      if ($isExpired) $rkLabel .= ' • HABIS';
                      elseif ($isSoon) $rkLabel .= ' • SEGERA HABIS';
                  }
                ?>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $rkBadge ?>"><?= e($rkLabel) ?></span>
              </td>
              <?php if ($canEdit): ?>
              <td class="px-4 py-2.5 text-right whitespace-nowrap">
                <div class="inline-flex items-center gap-1">
                  <?php if (in_array($rk['status_periode'], ['AKTIF', 'PAW_PENGGANTI'], true)): ?>
                    <form method="POST" action="<?= e(route_url('admin_prov/sdm_detail', ['id' => $id])) ?>" class="inline" data-confirm="Tandai periode ini sebagai DEMISIONER?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="demisioner_kepengurusan">
                      <input type="hidden" name="id" value="<?= $id ?>">
                      <input type="hidden" name="kepengurusan_id" value="<?= (int) $rk['id'] ?>">
                      <button type="submit" data-tip="Tandai Demisioner" class="ui-tip px-2 py-1 rounded-lg bg-amber-50 hover:bg-amber-500 hover:text-white text-amber-800 text-[11px] font-semibold transition">Demisioner</button>
                    </form>
                  <?php endif; ?>
                  <form method="POST" action="<?= e(route_url('admin_prov/sdm_detail', ['id' => $id])) ?>" class="inline" data-confirm="Hapus riwayat periode ini?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_kepengurusan">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <input type="hidden" name="kepengurusan_id" value="<?= (int) $rk['id'] ?>">
                    <button type="submit" data-tip="Hapus Periode" class="ui-tip w-7 h-7 rounded-lg inline-flex items-center justify-center text-[#EE2436] bg-rose-50 hover:bg-[#EE2436] hover:text-white transition">
                      <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </button>
                  </form>
                </div>
              </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

  <!-- Riwayat Penugasan -->
  <div class="bg-white rounded-xl border border-slate-200/90 overflow-hidden">
    <div class="px-5 py-3.5 border-b border-slate-200">
      <h3 class="text-sm font-bold text-[#011E41]">Riwayat Penugasan (<?= count($riwayatTugas) ?>)</h3>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-xs text-left">
        <thead class="bg-[#EEF3F8] text-[#011E41] uppercase border-b border-slate-200">
          <tr>
            <th class="px-4 py-2.5">Nomor ST &amp; Kegiatan</th>
            <th class="px-4 py-2.5">Peran</th>
            <th class="px-4 py-2.5">Tanggal</th>
            <th class="px-4 py-2.5">Presensi &amp; Laporan</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php if (!$riwayatTugas): ?>
            <tr><td colspan="4" class="px-4 py-5 text-center text-slate-400">Belum ada riwayat penugasan.</td></tr>
          <?php endif; ?>
          <?php foreach ($riwayatTugas as $rt): ?>
            <tr>
              <td class="px-4 py-2.5"><div class="font-mono font-semibold"><?= e($rt['nomor_surat']) ?></div><div class="text-slate-700"><?= e($rt['judul_kegiatan']) ?></div></td>
              <td class="px-4 py-2.5 font-medium"><?= e($rt['peran_dalam_tugas']) ?></td>
              <td class="px-4 py-2.5 text-slate-600"><?= e(format_tanggal_id($rt['tanggal_mulai'])) ?> - <?= e(format_tanggal_id($rt['tanggal_selesai'])) ?></td>
              <td class="px-4 py-2.5 text-slate-600">Check-in: <?= e($rt['waktu_checkin'] ?: '-') ?> &bull; Laporan: <?= e($rt['status_laporan'] ?: '-') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Riwayat Mutasi & Log Status -->
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    <div class="bg-white rounded-xl border border-slate-200/90 overflow-hidden">
      <div class="px-5 py-3.5 border-b border-slate-200"><h3 class="text-sm font-bold text-[#011E41]">Riwayat Mutasi (<?= count($riwayatMutasi) ?>)</h3></div>
      <div class="divide-y divide-slate-100 text-xs">
        <?php if (!$riwayatMutasi): ?><div class="p-5 text-center text-slate-400">Belum ada riwayat mutasi.</div><?php endif; ?>
        <?php foreach ($riwayatMutasi as $rm): ?>
          <div class="p-4 flex items-center justify-between gap-2">
            <div><div class="font-semibold text-[#011E41]"><?= e($rm['asal']) ?> &rarr; <?= e($rm['tujuan']) ?></div><div class="text-slate-500"><?= e($rm['alasan']) ?></div></div>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold <?= status_badge_class($rm['status_mutasi']) ?>"><?= e($rm['status_mutasi']) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200/90 overflow-hidden">
      <div class="px-5 py-3.5 border-b border-slate-200"><h3 class="text-sm font-bold text-[#011E41]">Log Status Keanggotaan (<?= count($riwayatStatus) ?>)</h3></div>
      <div class="divide-y divide-slate-100 text-xs">
        <?php if (!$riwayatStatus): ?><div class="p-5 text-center text-slate-400">Belum ada log perubahan status.</div><?php endif; ?>
        <?php foreach ($riwayatStatus as $rs): ?>
          <div class="p-4">
            <div class="flex items-center justify-between gap-2">
              <span class="font-semibold text-[#011E41]"><?= e($rs['status_lama'] ?: '-') ?> &rarr; <?= e($rs['status_baru']) ?></span>
              <span class="font-mono text-[10px] text-slate-400"><?= e($rs['created_at']) ?></span>
            </div>
            <div class="text-slate-500 mt-0.5"><?= e($rs['alasan'] ?: '-') ?> (Oleh: <?= e($rs['admin_nama'] ?: 'Sistem') ?>)</div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
