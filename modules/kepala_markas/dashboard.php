<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['kepala_markas', 'superadmin']);
require_once BASE_PATH . '/helpers/whatsapp.php';

$pdo       = db();
$user      = current_user();
$role      = current_role();
$userId    = (int) ($user['id'] ?? 0);
$kabkotaId = current_kabkota_id();

// Tentukan scope wilayah Kepala Markas:
// - superadmin: semua
// - kepala_markas dengan kabkota_id: hanya ST KABKOTA wilayahnya
// - kepala_markas tanpa kabkota_id (Provinsi): hanya ST PROVINSI
$scopeWhere  = '1=1';
$scopeParams = [];
$scopeLabel  = 'Seluruh Wilayah (Superadmin)';
if ($role === 'kepala_markas') {
    if ($kabkotaId !== null && $kabkotaId > 0) {
        $scopeWhere  = "p.tingkat = 'KABKOTA' AND p.kabkota_id = :scope_kab";
        $scopeParams = [':scope_kab' => $kabkotaId];
        $scopeLabel  = $user['nama_kabkota'] ?? 'PMI Kab/Kota';
    } else {
        $scopeWhere  = "p.tingkat = 'PROVINSI'";
        $scopeLabel  = 'PMI Provinsi Jawa Tengah';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action  = (string) ($_POST['action'] ?? '');
    $stId    = (int) ($_POST['penugasan_id'] ?? 0);
    $catatan = trim((string) ($_POST['catatan_approval'] ?? ''));

    $checkSql = "SELECT p.* FROM penugasan p WHERE p.id = :id AND {$scopeWhere} LIMIT 1";
    $stmtCheck = $pdo->prepare($checkSql);
    $stmtCheck->execute(array_merge([':id' => $stId], $scopeParams));
    $stRow = $stmtCheck->fetch();

    if (!$stRow) {
        flash_set('error', 'Surat Tugas tidak ditemukan atau di luar kewenangan wilayah Anda.');
        redirect(route_url('kepala_markas/dashboard'));
    }

    if ($stRow['status_st'] !== 'MENUNGGU_APPROVAL') {
        flash_set('error', 'Surat Tugas ini tidak dalam status MENUNGGU_APPROVAL.');
        redirect(route_url('kepala_markas/dashboard'));
    }

    if ($action === 'approve') {
        $stmtUpd = $pdo->prepare("
            UPDATE penugasan
            SET status_st = 'TERBIT',
                approved_by = :uby,
                approved_kamarkas_by = :kby,
                approved_kamarkas_at = NOW(),
                catatan_approval = :cat
            WHERE id = :id
        ");
        $stmtUpd->execute([
            ':uby' => $userId,
            ':kby' => $userId,
            ':cat' => $catatan !== '' ? $catatan : 'Disetujui dan diterbitkan oleh Kepala Markas',
            ':id'  => $stId,
        ]);

        // Kirim notifikasi WhatsApp ke personil yang ditugaskan
        $stmtPers = $pdo->prepare("
            SELECT u.no_wa, pr.nama_lengkap
            FROM penugasan_personil pp
            INNER JOIN users u ON u.id = pp.user_id
            LEFT JOIN profil_detail pr ON pr.user_id = u.id
            WHERE pp.penugasan_id = :pid
        ");
        $stmtPers->execute([':pid' => $stId]);
        $sentCount = 0;
        foreach ($stmtPers->fetchAll() as $pItem) {
            if (!empty($pItem['no_wa'])) {
                $pesan = "[SIAGA PMI JATENG] Halo {$pItem['nama_lengkap']}, Surat Tugas Anda telah DISETUJUI & TERBIT.\n"
                    . "No. Surat: {$stRow['nomor_surat']}\n"
                    . "Kegiatan: {$stRow['judul_kegiatan']}\n"
                    . "Tanggal: {$stRow['tanggal_mulai']} s.d. {$stRow['tanggal_selesai']}\n"
                    . "Lokasi: {$stRow['lokasi_nama']}\n"
                    . "Silakan cek & unduh PDF ST di aplikasi SIAGA PMI.";
                kirim_wa((string) $pItem['no_wa'], $pesan);
                $sentCount++;
            }
        }

        audit_log('KAMARKAS_ST_APPROVED', 'penugasan', (string) $stId, "Approve & Terbitkan ST {$stRow['nomor_surat']} (WA: {$sentCount})");
        flash_set('success', "Surat Tugas {$stRow['nomor_surat']} berhasil disetujui & diterbitkan. Notifikasi WA dikirim ke {$sentCount} personil.");
        redirect(route_url('kepala_markas/dashboard'));
    } elseif ($action === 'return_draft') {
        $stmtUpd = $pdo->prepare("
            UPDATE penugasan
            SET status_st = 'DRAFT',
                catatan_approval = :cat
            WHERE id = :id
        ");
        $stmtUpd->execute([
            ':cat' => $catatan !== '' ? $catatan : 'Dikembalikan ke Draft oleh Kepala Markas untuk perbaikan',
            ':id'  => $stId,
        ]);

        audit_log('KAMARKAS_ST_RETURNED', 'penugasan', (string) $stId, "Kembalikan ST {$stRow['nomor_surat']} ke DRAFT");
        flash_set('warning', "Surat Tugas {$stRow['nomor_surat']} dikembalikan ke status DRAFT.");
        redirect(route_url('kepala_markas/dashboard'));
    }
}

// KPI counts
$stmtKpi = $pdo->prepare("
    SELECT
        SUM(CASE WHEN p.status_st = 'MENUNGGU_APPROVAL' THEN 1 ELSE 0 END) AS pending_count,
        SUM(CASE WHEN p.status_st = 'TERBIT' THEN 1 ELSE 0 END) AS terbit_count,
        SUM(CASE WHEN p.status_st = 'SELESAI' THEN 1 ELSE 0 END) AS selesai_count,
        COUNT(*) AS total_count
    FROM penugasan p
    WHERE {$scopeWhere}
");
$stmtKpi->execute($scopeParams);
$kpi = $stmtKpi->fetch() ?: ['pending_count' => 0, 'terbit_count' => 0, 'selesai_count' => 0, 'total_count' => 0];

// Antrean MENUNGGU_APPROVAL
$stmtPending = $pdo->prepare("
    SELECT p.*, w.nama_kabkota, pr.nama_lengkap AS pembuat_nama
    FROM penugasan p
    LEFT JOIN wilayah_kabkota w ON w.id = p.kabkota_id
    LEFT JOIN profil_detail pr ON pr.user_id = p.created_by
    WHERE {$scopeWhere} AND p.status_st = 'MENUNGGU_APPROVAL'
    ORDER BY p.created_at ASC
");
$stmtPending->execute($scopeParams);
$pendingList = $stmtPending->fetchAll();

// Ambil daftar personil untuk setiap ST pending
$personilBySt = [];
if (!empty($pendingList)) {
    $stIds = array_map(static fn($r) => (int) $r['id'], $pendingList);
    $placeholders = implode(',', array_fill(0, count($stIds), '?'));
    $stmtAllPers = $pdo->prepare("
        SELECT pp.penugasan_id, pp.peran_dalam_tugas, u.unsur_sdm, u.nomor_mis, u.nia, pr.nama_lengkap
        FROM penugasan_personil pp
        INNER JOIN users u ON u.id = pp.user_id
        LEFT JOIN profil_detail pr ON pr.user_id = u.id
        WHERE pp.penugasan_id IN ({$placeholders})
        ORDER BY pr.nama_lengkap ASC
    ");
    $stmtAllPers->execute($stIds);
    foreach ($stmtAllPers->fetchAll() as $prRow) {
        $personilBySt[(int) $prRow['penugasan_id']][] = $prRow;
    }
}

// Riwayat ST terbaru (TERBIT, SELESAI, DRAFT)
$stmtHistory = $pdo->prepare("
    SELECT p.*, w.nama_kabkota,
           (SELECT COUNT(*) FROM penugasan_personil pp WHERE pp.penugasan_id = p.id) AS jml_personil
    FROM penugasan p
    LEFT JOIN wilayah_kabkota w ON w.id = p.kabkota_id
    WHERE {$scopeWhere} AND p.status_st <> 'MENUNGGU_APPROVAL'
    ORDER BY p.created_at DESC
    LIMIT 25
");
$stmtHistory->execute($scopeParams);
$historyList = $stmtHistory->fetchAll();

$historyPersonilBySt = [];
if (!empty($historyList)) {
    $hIds = array_map(static fn($r) => (int) $r['id'], $historyList);
    $hPh  = implode(',', array_fill(0, count($hIds), '?'));
    $stmtHP = $pdo->prepare("
        SELECT pp.penugasan_id, pp.peran_dalam_tugas, u.unsur_sdm, u.nomor_mis, pr.nama_lengkap
        FROM penugasan_personil pp
        INNER JOIN users u ON u.id = pp.user_id
        LEFT JOIN profil_detail pr ON pr.user_id = u.id
        WHERE pp.penugasan_id IN ({$hPh})
        ORDER BY pr.nama_lengkap ASC
    ");
    $stmtHP->execute($hIds);
    foreach ($stmtHP->fetchAll() as $hpRow) {
        $historyPersonilBySt[(int) $hpRow['penugasan_id']][] = $hpRow;
    }
}

$pageTitle = 'Dashboard Approval Kepala Markas';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="space-y-6">
  <!-- Header Banner -->
  <div class="bg-[#011E41] text-white rounded-2xl p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
    <div>
      <div class="text-[11px] font-bold uppercase tracking-widest text-rose-300">Otoritas Kepala Markas</div>
      <h1 class="text-xl font-extrabold mt-1">Approval Penerbitan Surat Tugas</h1>
      <p class="text-xs text-slate-300 mt-1">Wilayah Kewenangan: <span class="font-semibold text-white"><?= e($scopeLabel) ?></span></p>
    </div>
    <div class="flex items-center gap-3">
      <div class="bg-white/10 rounded-xl px-4 py-2.5 text-center">
        <div class="text-[10px] uppercase tracking-wider text-slate-300">Menunggu Approval</div>
        <div class="text-2xl font-extrabold text-[#EE2436]"><?= (int) $kpi['pending_count'] ?></div>
      </div>
    </div>
  </div>

  <!-- KPI Cards -->
  <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
    <div class="bg-white rounded-xl border border-slate-200/90 p-5">
      <div class="text-xs font-semibold text-slate-500">Antrean Approval</div>
      <div class="text-2xl font-extrabold text-[#EE2436] mt-1"><?= (int) $kpi['pending_count'] ?></div>
      <div class="text-[11px] text-slate-400 mt-1">Menunggu persetujuan Kepala Markas</div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200/90 p-5">
      <div class="text-xs font-semibold text-slate-500">Surat Tugas Terbit</div>
      <div class="text-2xl font-extrabold text-emerald-700 mt-1"><?= (int) $kpi['terbit_count'] ?></div>
      <div class="text-[11px] text-slate-400 mt-1">Aktif &amp; sah ditandatangani QR Sekretaris</div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200/90 p-5">
      <div class="text-xs font-semibold text-slate-500">Total Penugasan Wilayah</div>
      <div class="text-2xl font-extrabold text-[#011E41] mt-1"><?= (int) $kpi['total_count'] ?></div>
      <div class="text-[11px] text-slate-400 mt-1">Termasuk Selesai (<?= (int) $kpi['selesai_count'] ?>)</div>
    </div>
  </div>

  <!-- Antrean Persetujuan -->
  <div class="space-y-4">
    <div class="flex items-center justify-between">
      <h2 class="text-sm font-bold text-[#011E41] uppercase tracking-wider">Antrean Persetujuan Surat Tugas</h2>
      <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-amber-100 text-amber-800"><?= count($pendingList) ?> Dokumen</span>
    </div>

    <?php if (empty($pendingList)): ?>
      <div class="bg-white rounded-2xl border border-slate-200/90 p-10 text-center">
        <div class="text-sm font-bold text-[#011E41]">Tidak ada Surat Tugas yang menunggu approval.</div>
        <p class="text-xs text-slate-500 mt-1">Semua pengajuan Surat Tugas pada wilayah <?= e($scopeLabel) ?> telah diproses.</p>
      </div>
    <?php else: ?>
      <div class="space-y-4">
        <?php foreach ($pendingList as $st):
            $stId = (int) $st['id'];
            $pers = $personilBySt[$stId] ?? [];
        ?>
          <div class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden shadow-sm">
            <div class="px-6 py-4 bg-[#EEF3F8] border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
              <div>
                <div class="flex items-center gap-2 flex-wrap">
                  <span class="font-mono text-xs font-bold text-[#011E41]"><?= e($st['nomor_surat']) ?></span>
                  <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= ($st['tipe_st'] ?? 'KELOMPOK') === 'SATUAN' ? 'bg-sky-100 text-sky-800' : 'bg-indigo-100 text-indigo-800' ?>"><?= e($st['tipe_st'] ?? 'KELOMPOK') ?></span>
                  <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">MENUNGGU APPROVAL</span>
                </div>
                <h3 class="text-base font-extrabold text-[#011E41] mt-1"><?= e($st['judul_kegiatan']) ?></h3>
              </div>
              <a href="<?= e(route_url('kepala_markas/penugasan_pdf', ['id' => $stId])) ?>" target="_blank"
                 class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-[#011E41] hover:bg-slate-50">
                Preview Draft PDF
              </a>
            </div>

            <div class="p-6 grid grid-cols-1 lg:grid-cols-3 gap-6">
              <div class="space-y-2 text-xs">
                <div><span class="text-slate-500">Jenis Tugas:</span> <span class="font-semibold text-[#011E41]"><?= e($st['jenis_tugas']) ?></span></div>
                <div><span class="text-slate-500">Tanggal Tugas:</span> <span class="font-semibold"><?= e($st['tanggal_mulai']) ?> s.d. <?= e($st['tanggal_selesai']) ?></span></div>
                <div><span class="text-slate-500">Lokasi:</span> <span class="font-semibold"><?= e($st['lokasi_nama']) ?></span></div>
                <?php if (!empty($st['nama_kabkota'])): ?>
                  <div><span class="text-slate-500">Wilayah Tujuan:</span> <span class="font-semibold"><?= e($st['nama_kabkota']) ?></span></div>
                <?php endif; ?>
                <div><span class="text-slate-500">Kepala Markas:</span> <span class="font-semibold"><?= e($st['nama_kepala_markas'] ?: '-') ?></span></div>
                <div><span class="text-slate-500">Penandatangan Sekretaris:</span> <span class="font-semibold"><?= e($st['nama_sekretaris'] ?: '-') ?></span></div>
                <div><span class="text-slate-500">Diajukan oleh:</span> <span class="font-semibold"><?= e($st['pembuat_nama'] ?: 'Admin') ?></span></div>
                <?php if (!empty($st['deskripsi'])): ?>
                  <div class="pt-2 text-slate-600 border-t border-slate-100"><?= nl2br(e($st['deskripsi'])) ?></div>
                <?php endif; ?>
              </div>

              <div class="lg:col-span-2 space-y-4">
                <div>
                  <div class="text-xs font-bold text-[#011E41] mb-2">Personil yang Ditugaskan (<?= count($pers) ?> orang)</div>
                  <div class="overflow-x-auto border border-slate-200 rounded-xl">
                    <table class="zebra-table w-full text-left text-xs">
                      <thead class="bg-[#011E41] text-white text-[10px] uppercase tracking-wider">
                        <tr>
                          <th class="px-3 py-2">Nama Lengkap</th>
                          <th class="px-3 py-2">Unsur</th>
                          <th class="px-3 py-2">No. MIS / NIA</th>
                          <th class="px-3 py-2">Peran dalam Tugas</th>
                        </tr>
                      </thead>
                      <tbody class="divide-y divide-slate-100">
                        <?php foreach ($pers as $pr): ?>
                          <tr>
                            <td class="px-3 py-2 font-semibold text-[#011E41]"><?= e($pr['nama_lengkap']) ?></td>
                            <td class="px-3 py-2"><?= e($pr['unsur_sdm']) ?></td>
                            <td class="px-3 py-2 font-mono text-[11px]"><?= e($pr['nomor_mis'] ?: ($pr['nia'] ?: '-')) ?></td>
                            <td class="px-3 py-2"><?= e($pr['peran_dalam_tugas']) ?></td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                </div>

                <form method="POST" action="<?= e(route_url('kepala_markas/dashboard')) ?>" class="bg-slate-50 rounded-xl p-4 border border-slate-200 space-y-3">
                  <?= csrf_field() ?>
                  <input type="hidden" name="penugasan_id" value="<?= $stId ?>">
                  <div>
                    <label class="block text-xs font-semibold text-[#011E41] mb-1">Catatan Kepala Markas (Opsional / Alasan Pengembalian)</label>
                    <input type="text" name="catatan_approval" placeholder="Contoh: Disetujui, laksanakan sesuai SOP keselamatan relawan..." class="w-full px-3 py-2 rounded-lg border border-slate-300 text-xs bg-white">
                  </div>
                  <div class="flex flex-wrap items-center justify-end gap-2">
                    <button type="submit" name="action" value="return_draft"
                            data-confirm="Kembalikan Surat Tugas ini ke status DRAFT untuk direvisi admin?"
                            class="px-4 py-2 rounded-xl border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-900 text-xs font-bold">
                      Kembalikan ke Draft
                    </button>
                    <button type="submit" name="action" value="approve"
                            data-confirm="Setujui dan Terbitkan Surat Tugas ini? QR Tanda Tangan Sekretaris akan aktif dan notifikasi WA dikirim ke personil."
                            class="px-5 py-2 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-bold shadow-sm">
                      Setujui &amp; Terbitkan ST
                    </button>
                  </div>
                </form>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- Riwayat Surat Tugas -->
  <?php
    $historyPersonilMap = [];
    foreach ($historyPersonilBySt as $hid => $hList) {
        foreach ($hList as $hp) {
            $historyPersonilMap[$hid][] = [
                'nama'  => $hp['nama_lengkap'] ?: '-',
                'peran' => $hp['peran_dalam_tugas'] ?: 'Anggota Tim',
                'unsur' => unsur_label((string) $hp['unsur_sdm']),
                'mis'   => $hp['nomor_mis'] ?: '-',
            ];
        }
    }
  ?>
  <script>
    window.kmHistoryPersonil = <?= json_encode($historyPersonilMap, JSON_UNESCAPED_UNICODE) ?>;
  </script>
  <div x-data="{ modalOpen: false, modalNomor: '', modalJudul: '', modalList: [] }"
       class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
      <h2 class="text-sm font-bold text-[#011E41]">Riwayat Surat Tugas Wilayah</h2>
      <span class="text-xs text-slate-500">25 dokumen terbaru</span>
    </div>
    <div class="overflow-x-auto">
      <table class="zebra-table w-full text-left text-xs">
        <thead class="bg-[#011E41] text-white text-[11px] uppercase tracking-wider">
          <tr>
            <th class="px-4 py-3">Nomor Surat</th>
            <th class="px-4 py-3">Kegiatan &amp; Tanggal</th>
            <th class="px-4 py-3">Tipe &amp; Personil</th>
            <th class="px-4 py-3">Sekretaris QR</th>
            <th class="px-4 py-3">Status</th>
            <th class="px-4 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php if (empty($historyList)): ?>
            <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada riwayat Surat Tugas.</td></tr>
          <?php else: ?>
            <?php foreach ($historyList as $h): ?>
              <tr>
                <td class="px-4 py-3 font-mono font-semibold text-[#011E41]"><?= e($h['nomor_surat']) ?></td>
                <td class="px-4 py-3">
                  <div class="font-bold text-[#011E41]"><?= e($h['judul_kegiatan']) ?></div>
                  <div class="text-[11px] text-slate-500"><?= e($h['tanggal_mulai']) ?> s.d. <?= e($h['tanggal_selesai']) ?> &bull; <?= e($h['lokasi_nama']) ?></div>
                </td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700"><?= e($h['tipe_st'] ?? 'KELOMPOK') ?></span>
                  <button type="button"
                          data-nomor="<?= e($h['nomor_surat']) ?>"
                          data-judul="<?= e($h['judul_kegiatan']) ?>"
                          @click="modalNomor = $el.dataset.nomor; modalJudul = $el.dataset.judul; modalList = window.kmHistoryPersonil[<?= (int) $h['id'] ?>] || []; modalOpen = true"
                          data-tip="Lihat daftar personil"
                          class="ui-tip ml-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-[#EEF3F8] hover:bg-[#011E41] text-[#011E41] hover:text-white text-[11px] font-semibold transition">
                    <span><?= (int) $h['jml_personil'] ?> org</span>
                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                  </button>
                </td>
                <td class="px-4 py-3"><?= e($h['nama_sekretaris'] ?: '-') ?></td>
                <td class="px-4 py-3">
                  <?php
                    $stBadge = match ($h['status_st']) {
                        'TERBIT'  => 'bg-emerald-100 text-emerald-800',
                        'SELESAI' => 'bg-sky-100 text-sky-800',
                        default   => 'bg-slate-100 text-slate-700',
                    };
                  ?>
                  <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $stBadge ?>"><?= e($h['status_st']) ?></span>
                  <?php if (!empty($h['approved_kamarkas_at'])): ?>
                    <div class="text-[10px] text-slate-400 mt-0.5">Appr: <?= e($h['approved_kamarkas_at']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3 text-right">
                  <div class="inline-flex items-center gap-1.5">
                    <a href="<?= e(route_url('kepala_markas/penugasan_pdf', ['id' => $h['id']])) ?>" target="_blank"
                       data-tip="Cetak / Unduh PDF Surat Tugas"
                       class="ui-tip p-1.5 rounded-lg border border-slate-200 hover:bg-rose-50 text-[#EE2436]">
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </a>
                    <a href="<?= e(url('cek-st.php?token=' . urlencode($h['qr_token']))) ?>" target="_blank"
                       data-tip="Verifikasi QR Keaslian ST"
                       class="ui-tip p-1.5 rounded-lg border border-slate-200 hover:bg-slate-100 text-[#011E41]">
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg>
                    </a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Modal Daftar Personil -->
    <div x-show="modalOpen" x-transition.opacity style="display:none;"
         @keydown.escape.window="modalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
      <div @click.outside="modalOpen = false"
           class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl overflow-hidden">
        <div class="px-5 py-4 bg-[#011E41] text-white flex items-center justify-between gap-3">
          <div class="min-w-0">
            <div class="text-[11px] font-mono text-rose-300" x-text="modalNomor"></div>
            <h3 class="text-sm font-bold truncate" x-text="modalJudul"></h3>
          </div>
          <button type="button" @click="modalOpen = false" class="p-1.5 rounded-lg hover:bg-white/10 text-white/80 hover:text-white">&times;</button>
        </div>
        <div class="max-h-96 overflow-y-auto">
          <table class="w-full text-xs text-left zebra-table">
            <thead class="bg-[#EEF3F8] text-[#011E41] uppercase text-[11px] border-b border-slate-200">
              <tr>
                <th class="px-4 py-2.5 w-10">No</th>
                <th class="px-4 py-2.5">Nama Lengkap</th>
                <th class="px-4 py-2.5">Peran Tugas</th>
                <th class="px-4 py-2.5">Unsur</th>
                <th class="px-4 py-2.5">No. MIS</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <template x-if="!modalList || modalList.length === 0">
                <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Tidak ada personil terdaftar.</td></tr>
              </template>
              <template x-for="(ps, pIdx) in (modalList || [])" :key="pIdx">
                <tr>
                  <td class="px-4 py-2.5 font-mono text-slate-500" x-text="pIdx + 1"></td>
                  <td class="px-4 py-2.5 font-bold text-[#011E41]" x-text="ps.nama"></td>
                  <td class="px-4 py-2.5 text-slate-700" x-text="ps.peran"></td>
                  <td class="px-4 py-2.5 text-slate-600" x-text="ps.unsur"></td>
                  <td class="px-4 py-2.5 font-mono text-slate-600" x-text="ps.mis"></td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
        <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex justify-end">
          <button type="button" @click="modalOpen = false" class="px-4 py-1.5 rounded-xl bg-[#011E41] text-white text-xs font-semibold">Tutup</button>
        </div>
      </div>
    </div>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
