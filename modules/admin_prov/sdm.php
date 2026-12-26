<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin', 'admin_prov', 'pimpinan']);
$pdo = db();
$canEdit = in_array(current_role(), ['superadmin', 'admin_prov'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    require_csrf();
    if (($_POST['action'] ?? '') === 'delete_sdm') {
        $delId = (int) ($_POST['id'] ?? 0);
        if ($delId > 0) {
            try {
                $stmtDel = $pdo->prepare("DELETE FROM users WHERE id = :id AND role IN ('personil', 'kepala_markas', 'pimpinan')");
                $stmtDel->execute([':id' => $delId]);
                audit_log('PROV_SDM_DELETED', 'users', (string) $delId, 'Menghapus data personil dari direktori provinsi.');
                flash_set('success', 'Data anggota berhasil dihapus.');
            } catch (Throwable $e) {
                flash_set('error', 'Anggota tidak dapat dihapus karena masih terkait riwayat penugasan/mutasi.');
            }
        }
        redirect(route_url('admin_prov/sdm'));
    } elseif (($_POST['action'] ?? '') === 'toggle_status') {
        $uid = (int) ($_POST['id'] ?? 0);
        $allowedTarget = ['AKTIF', 'TIDAK_AKTIF_ALUMNI', 'CUTI', 'DIBEKUKAN'];
        $targetStatus = in_array(($_POST['target_status'] ?? ''), $allowedTarget, true)
            ? $_POST['target_status']
            : 'TIDAK_AKTIF_ALUMNI';
        $alasanKat = trim((string) ($_POST['alasan_kategori'] ?? ''));
        $alasanDet = trim((string) ($_POST['alasan_detail'] ?? ''));
        if ($targetStatus === 'AKTIF') {
            $alasan = $alasanDet !== '' ? $alasanDet : 'Diaktifkan kembali oleh Admin Provinsi';
        } else {
            if ($alasanKat === 'Lainnya') {
                $alasan = $alasanDet;
            } elseif ($alasanKat !== '' && $alasanDet !== '') {
                $alasan = $alasanKat . ' — ' . $alasanDet;
            } else {
                $alasan = $alasanKat !== '' ? $alasanKat : $alasanDet;
            }
            if ($alasan === '') {
                flash_set('error', 'Alasan penonaktifan SDM wajib dipilih atau diisi.');
                redirect(route_url('admin_prov/sdm'));
            }
        }
        if ($uid > 0) {
            $stUser = $pdo->prepare("
                SELECT u.id, u.kabkota_id, u.unsur_sdm, u.status_keanggotaan, p.nama_lengkap, p.jabatan_struktural, p.masa_bakti_selesai
                FROM users u
                LEFT JOIN profil_detail p ON p.user_id = u.id
                WHERE u.id = :id AND u.role IN ('personil', 'kepala_markas', 'pimpinan')
                LIMIT 1
            ");
            $stUser->execute([':id' => $uid]);
            $uRow = $stUser->fetch();
            if ($uRow) {
                if ($targetStatus === 'AKTIF') {
                    $jabErr = check_unique_jabatan_wilayah(
                        $pdo,
                        $uRow['kabkota_id'] ? (int) $uRow['kabkota_id'] : null,
                        (string) $uRow['unsur_sdm'],
                        $uRow['jabatan_struktural'],
                        $uid,
                        $uRow['masa_bakti_selesai']
                    );
                    if ($jabErr !== null) {
                        flash_set('error', $jabErr);
                        redirect(route_url('admin_prov/sdm'));
                    }
                }
                $pdo->prepare("UPDATE users SET status_keanggotaan = :st WHERE id = :id")
                    ->execute([':st' => $targetStatus, ':id' => $uid]);
                $pdo->prepare("INSERT INTO log_status_keanggotaan (user_id, status_lama, status_baru, alasan, changed_by) VALUES (:uid, :sl, :sb, :al, :cb)")
                    ->execute([
                        ':uid' => $uid,
                        ':sl'  => $uRow['status_keanggotaan'],
                        ':sb'  => $targetStatus,
                        ':al'  => $alasan,
                        ':cb'  => current_user_id(),
                    ]);
                audit_log('PROV_SDM_STATUS', 'users', (string) $uid, ($uRow['nama_lengkap'] ?: 'Anggota') . ' -> ' . $targetStatus . ' (' . $alasan . ')');
                flash_set('success', 'Status keanggotaan ' . ($uRow['nama_lengkap'] ?: 'anggota') . ' diubah menjadi ' . $targetStatus . ' (' . $alasan . ').');
            }
        }
        redirect(route_url('admin_prov/sdm'));
    }
}

$kabkotaId = (int) ($_GET['kabkota_id'] ?? 0);
$tab       = trim((string) ($_GET['tab'] ?? 'semua'));
$status    = trim((string) ($_GET['status'] ?? ''));
$misFilter = trim((string) ($_GET['mis_filter'] ?? 'all'));
$q         = trim((string) ($_GET['q'] ?? ''));

$tabMap = [
    'semua'    => 'Semua',
    'pengurus' => 'Pengurus',
    'pegawai'  => 'Pegawai',
    'pmr'      => 'PMR',
    'ksr'      => 'KSR',
    'tsr'      => 'TSR',
];
if (!array_key_exists($tab, $tabMap)) {
    $tab = 'semua';
}

$cntWhere = ["u.role IN ('personil', 'kepala_markas', 'pimpinan')"];
$cntParams = [];
if ($kabkotaId > 0) {
    $cntWhere[] = "u.kabkota_id = :kab";
    $cntParams[':kab'] = $kabkotaId;
}
$cntStmt = $pdo->prepare("
    SELECT
      COUNT(*) AS semua,
      SUM(CASE WHEN u.unsur_sdm = 'PENGURUS' THEN 1 ELSE 0 END) AS pengurus,
      SUM(CASE WHEN u.unsur_sdm = 'PEGAWAI' THEN 1 ELSE 0 END) AS pegawai,
      SUM(CASE WHEN u.unsur_sdm IN ('PMR_MULA','PMR_MADYA','PMR_WIRA') THEN 1 ELSE 0 END) AS pmr,
      SUM(CASE WHEN u.unsur_sdm IN ('KSR_PT','KSR_MARKAS') THEN 1 ELSE 0 END) AS ksr,
      SUM(CASE WHEN u.unsur_sdm = 'TSR' THEN 1 ELSE 0 END) AS tsr
    FROM users u
    WHERE " . implode(' AND ', $cntWhere)
);
$cntStmt->execute($cntParams);
$tabCounts = $cntStmt->fetch() ?: [];

$wilayahList = $pdo->query("SELECT id, nama_kabkota FROM wilayah_kabkota ORDER BY nama_kabkota ASC")->fetchAll();
$pageTitle = 'Direktori SDM Se-Jawa Tengah';
require BASE_PATH . '/templates/header_admin.php';
?>
<div x-data="sdmTableApp({
    apiUrl: '<?= e(url('index.php')) ?>',
    tab: '<?= e($tab) ?>',
    kabkota_id: '<?= $kabkotaId > 0 ? (string) $kabkotaId : '0' ?>',
    status: '<?= e($status) ?>',
    mis_filter: '<?= e($misFilter) ?>',
    q: '<?= e($q) ?>',
    canEdit: <?= $canEdit ? 'true' : 'false' ?>
  })" x-init="loadData()" class="space-y-4">

  <!-- Tab Unsur SDM -->
  <div class="bg-white rounded-xl border border-slate-200/90 px-3 pt-2.5 flex items-center gap-1 overflow-x-auto">
    <?php foreach ($tabMap as $tKey => $tLabel): ?>
      <button type="button" @click="setTab('<?= $tKey ?>')"
              :class="tab === '<?= $tKey ?>' ? 'text-[#EE2436]' : 'text-slate-500 hover:text-[#011E41]'"
              class="relative px-3.5 py-2.5 text-xs font-semibold whitespace-nowrap rounded-t-lg transition flex items-center gap-2">
        <span><?= e($tLabel) ?></span>
        <span :class="tab === '<?= $tKey ?>' ? 'bg-rose-50 text-[#EE2436]' : 'bg-slate-100 text-slate-600'"
              class="px-1.5 py-0.5 rounded-full text-[10px] tabular-nums">
          <?= (int) ($tabCounts[$tKey] ?? 0) ?>
        </span>
        <span x-show="tab === '<?= $tKey ?>'" class="absolute inset-x-2 bottom-0 h-[2.5px] rounded-t bg-[#EE2436]"></span>
      </button>
    <?php endforeach; ?>
  </div>

  <!-- Filter Bar Server-Side -->
  <div class="bg-white rounded-xl border border-slate-200/90 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
    <input type="text" x-model="q" @input.debounce.350ms="resetAndLoad()" placeholder="Cari prefix NIK / MIS / NIA / Nama..."
           class="lg:col-span-2 px-3 py-2 rounded-xl border border-slate-300 text-xs">
    <select x-model="kabkota_id" @change="resetAndLoad()" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
      <option value="0">Semua Provinsi &amp; Kab/Kota</option>
      <option value="prov">PMI Provinsi Jawa Tengah (Tingkat Provinsi)</option>
      <?php foreach ($wilayahList as $w): ?>
        <option value="<?= (int) $w['id'] ?>"><?= e($w['nama_kabkota']) ?></option>
      <?php endforeach; ?>
    </select>
    <select x-model="status" @change="resetAndLoad()" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
      <option value="">Semua Status</option>
      <?php foreach (['AKTIF','MENUNGGU_VERIFIKASI','REVISI','CUTI','PROSES_MUTASI','TIDAK_AKTIF_ALUMNI','DIBEKUKAN','DITOLAK'] as $stOpt): ?>
        <option value="<?= $stOpt ?>"><?= e($stOpt) ?></option>
      <?php endforeach; ?>
    </select>
    <select x-model="mis_filter" @change="resetAndLoad()" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white font-semibold">
      <option value="all">Semua MIS</option>
      <option value="has_mis">Sudah Memiliki Nomor MIS</option>
      <option value="no_mis">Belum Memiliki Nomor MIS</option>
    </select>
    <select x-show="tab === 'pengurus'" x-model="masa_bakti_filter" @change="resetAndLoad()" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white font-semibold text-[#011E41]">
      <option value="">Semua Masa Bakti</option>
      <option value="aktif">Masa Bakti Aktif</option>
      <option value="segera_habis">Segera Berakhir (&le; 90 Hari)</option>
      <option value="habis">Masa Bakti Habis / Demisioner</option>
    </select>
    <select x-model="per_page" @change="resetAndLoad()" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
      <option value="10">10 / halaman</option>
      <option value="25">25 / halaman</option>
      <option value="50">50 / halaman</option>
      <option value="100">100 / halaman</option>
    </select>
  </div>

  <!-- Server-Side DataTable -->
  <div class="bg-white rounded-xl border border-slate-200/90 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-sm font-bold text-[#011E41]">
          Direktori SDM Se-Jawa Tengah
          <span class="font-normal text-slate-500 text-xs ml-1 tabular-nums">(<span x-text="meta.total_filtered.toLocaleString('id-ID')">0</span> data)</span>
        </h2>
        <p class="text-xs text-slate-500">Server-side pagination &bull; Query <span class="font-mono" x-text="meta.query_ms + ' ms'">0 ms</span></p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <a :href="exportUrl('excel')" class="px-3 py-2 rounded-xl border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-semibold transition inline-flex items-center gap-1.5">
          Export Excel
        </a>
        <a :href="exportUrl('pdf')" target="_blank" class="px-3 py-2 rounded-xl border border-rose-300 bg-rose-50 hover:bg-rose-100 text-[#C8102E] text-xs font-semibold transition inline-flex items-center gap-1.5">
          Export PDF
        </a>
        <?php if ($canEdit): ?>
          <a href="<?= e(route_url('admin_prov/sdm_form')) ?>" class="px-3.5 py-2 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-semibold transition">
            + Daftarkan Anggota
          </a>
        <?php endif; ?>
      </div>
    </div>

    <div class="overflow-x-auto relative">
      <div x-show="loading" class="absolute inset-0 bg-white/70 z-10 flex items-center justify-center text-xs font-semibold text-[#011E41]">
        Memuat data dari server...
      </div>
      <table class="w-full text-sm text-left zebra-table">
        <thead class="bg-[#EEF3F8] text-[11px] font-semibold uppercase tracking-wider text-[#011E41] border-b border-slate-200">
          <tr>
            <th class="px-4 py-3 cursor-pointer select-none" @click="toggleSort('nama_lengkap')">
              <span class="ui-tip inline-flex items-center gap-1" data-tip="Klik untuk urutkan Nama">Nama &amp; NIK <span class="text-[10px]" x-text="sortIcon('nama_lengkap')"></span></span>
            </th>
            <th class="px-4 py-3 cursor-pointer select-none" @click="toggleSort('nomor_mis')">
              <span class="ui-tip inline-flex items-center gap-1" data-tip="Klik untuk urutkan Nomor MIS">Nomor MIS <span class="text-[10px]" x-text="sortIcon('nomor_mis')"></span></span>
            </th>
            <th class="px-4 py-3">NIA</th>
            <th class="px-4 py-3">Kab/Kota &amp; Unit</th>
            <th class="px-4 py-3 cursor-pointer select-none" @click="toggleSort('unsur_sdm')">
              <span class="ui-tip inline-flex items-center gap-1" data-tip="Klik untuk urutkan Unsur">Unsur <span class="text-[10px]" x-text="sortIcon('unsur_sdm')"></span></span>
            </th>
            <th class="px-4 py-3 cursor-pointer select-none" @click="toggleSort('status_keanggotaan')">
              <span class="ui-tip inline-flex items-center gap-1" data-tip="Klik untuk urutkan Status">Status <span class="text-[10px]" x-text="sortIcon('status_keanggotaan')"></span></span>
            </th>
            <th class="px-4 py-3 text-right">Aksi</th>
          </tr>
          <tr class="bg-white border-t border-slate-200 normal-case tracking-normal font-normal">
            <th class="px-3 py-2">
              <input type="text" x-model="col_nama" @input.debounce.350ms="resetAndLoad()" placeholder="Cari Nama / NIK..."
                     class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs font-normal text-[#011E41]">
            </th>
            <th class="px-3 py-2">
              <input type="text" x-model="col_mis" @input.debounce.350ms="resetAndLoad()" placeholder="Cari MIS..."
                     class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs font-normal text-[#011E41]">
            </th>
            <th class="px-3 py-2">
              <input type="text" x-model="col_nia" @input.debounce.350ms="resetAndLoad()" placeholder="Cari NIA..."
                     class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs font-normal text-[#011E41]">
            </th>
            <th class="px-3 py-2">
              <input type="text" x-model="col_unit" @input.debounce.350ms="resetAndLoad()" placeholder="Cari Kab/Kota / Unit..."
                     class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs font-normal text-[#011E41]">
            </th>
            <th class="px-3 py-2">
              <select x-model="col_unsur" @change="resetAndLoad()" class="w-full px-2 py-1.5 rounded-lg border border-slate-300 text-xs bg-white font-normal text-[#011E41]">
                <option value="">Semua Unsur</option>
                <?php foreach (['PEGAWAI','PENGURUS','PMR_MULA','PMR_MADYA','PMR_WIRA','KSR_PT','KSR_MARKAS','TSR'] as $uOpt): ?>
                  <option value="<?= $uOpt ?>"><?= e(unsur_label($uOpt)) ?></option>
                <?php endforeach; ?>
              </select>
            </th>
            <th class="px-3 py-2">
              <select x-model="col_status" @change="resetAndLoad()" class="w-full px-2 py-1.5 rounded-lg border border-slate-300 text-xs bg-white font-normal text-[#011E41]">
                <option value="">Semua</option>
                <?php foreach (['AKTIF','MENUNGGU_VERIFIKASI','REVISI','CUTI','PROSES_MUTASI','TIDAK_AKTIF_ALUMNI','DIBEKUKAN','DITOLAK'] as $stOpt): ?>
                  <option value="<?= $stOpt ?>"><?= e($stOpt) ?></option>
                <?php endforeach; ?>
              </select>
            </th>
            <th class="px-3 py-2 text-right">
              <button type="button" @click="resetColumnFilters()" class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-[11px] font-semibold text-slate-600 hover:bg-slate-100">Reset</button>
            </th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200/70">
          <template x-if="!loading && rows.length === 0">
            <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400 text-xs">Tidak ada data SDM yang sesuai filter.</td></tr>
          </template>
          <template x-for="r in rows" :key="r.id">
            <tr class="transition-colors">
              <td class="px-4 py-3">
                <div class="font-semibold text-[#011E41]" x-text="r.nama_lengkap"></div>
                <div class="text-xs font-mono text-slate-500" x-text="r.nik"></div>
              </td>
              <td class="px-4 py-3 font-mono text-xs">
                <template x-if="r.nomor_mis">
                  <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 font-semibold ring-1 ring-inset ring-emerald-600/20" x-text="r.nomor_mis"></span>
                </template>
                <template x-if="!r.nomor_mis">
                  <span class="text-rose-600 text-xs">Belum Ada MIS</span>
                </template>
              </td>
              <td class="px-4 py-3 font-mono text-xs text-slate-600" x-text="r.nia"></td>
              <td class="px-4 py-3">
                <div class="text-xs font-semibold text-[#011E41]" x-text="r.nama_kabkota"></div>
                <div class="text-xs text-slate-500" x-text="r.nama_unit"></div>
              </td>
              <td class="px-4 py-3 text-xs font-medium text-slate-700">
                <div x-text="r.unsur_label"></div>
                <template x-if="r.masa_bakti_status === 'HABIS'">
                  <span class="inline-block mt-0.5 px-2 py-0.5 rounded bg-rose-100 text-rose-800 text-[10px] font-bold" x-text="'Masa Bakti Habis (' + r.masa_bakti_selesai + ')'"></span>
                </template>
                <template x-if="r.masa_bakti_status === 'SEGERA_HABIS'">
                  <span class="inline-block mt-0.5 px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold" x-text="'Segera Habis (' + r.masa_bakti_selesai + ')'"></span>
                </template>
                <template x-if="r.masa_bakti_status === 'AKTIF'">
                  <span class="inline-block mt-0.5 px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-semibold" x-text="'s.d. ' + r.masa_bakti_selesai"></span>
                </template>
              </td>
              <td class="px-4 py-3">
                <span :class="r.status_badge_class" class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold" x-text="r.status_keanggotaan"></span>
                <template x-if="r.status_keanggotaan !== 'AKTIF' && r.alasan_status">
                  <div class="text-[10px] text-slate-500 mt-0.5 max-w-[160px] truncate" :title="r.alasan_status" x-text="r.alasan_status"></div>
                </template>
              </td>
              <td class="px-4 py-3 text-right whitespace-nowrap">
                <div class="inline-flex items-center justify-end gap-1">
                  <a :href="r.detail_url" data-tip="Lihat Detail" aria-label="Lihat Detail"
                     class="ui-tip w-8 h-8 rounded-lg inline-flex items-center justify-center text-[#011E41] bg-slate-100 hover:bg-[#011E41] hover:text-white transition">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                      <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                    </svg>
                  </a>
                  <?php if ($canEdit): ?>
                  <a :href="r.edit_url" data-tip="Edit Biodata" aria-label="Edit Biodata"
                     class="ui-tip w-8 h-8 rounded-lg inline-flex items-center justify-center text-amber-700 bg-amber-50 hover:bg-amber-600 hover:text-white transition">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                  </a>
                  <template x-if="r.status_keanggotaan === 'AKTIF'">
                    <button type="button" @click="openStatusModal(r.id, r.nama_lengkap, 'nonaktif')" data-tip="Nonaktifkan SDM" aria-label="Nonaktifkan SDM"
                            class="ui-tip w-8 h-8 rounded-lg inline-flex items-center justify-center text-orange-700 bg-orange-50 hover:bg-orange-600 hover:text-white transition">
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                      </svg>
                    </button>
                  </template>
                  <template x-if="r.status_keanggotaan !== 'AKTIF'">
                    <button type="button" @click="openStatusModal(r.id, r.nama_lengkap, 'aktif')" data-tip="Aktifkan SDM" aria-label="Aktifkan SDM"
                            class="ui-tip w-8 h-8 rounded-lg inline-flex items-center justify-center text-emerald-700 bg-emerald-50 hover:bg-emerald-600 hover:text-white transition">
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                      </svg>
                    </button>
                  </template>
                  <button type="button" @click="confirmDelete(r.id, r.nama_lengkap)" data-tip="Hapus Anggota" aria-label="Hapus Anggota"
                          class="ui-tip w-8 h-8 rounded-lg inline-flex items-center justify-center text-[#EE2436] bg-rose-50 hover:bg-[#EE2436] hover:text-white transition">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                  </button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
    <?php if ($canEdit): ?>
    <form x-ref="deleteForm" method="POST" action="<?= e(route_url('admin_prov/sdm')) ?>" class="hidden">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="delete_sdm">
      <input type="hidden" name="id" x-ref="deleteId">
    </form>

    <!-- Modal Ubah Status SDM (Aktif / Nonaktif + Alasan) -->
    <div x-show="statusModal.open" x-cloak style="display:none;"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4">
      <div @click.away="statusModal.open = false" class="bg-white rounded-2xl border border-slate-200 shadow-xl w-full max-w-md overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
          <div>
            <h3 class="text-sm font-bold text-[#011E41]" x-text="statusModal.mode === 'aktif' ? 'Aktifkan Status SDM' : 'Nonaktifkan Status SDM'"></h3>
            <p class="text-xs text-slate-500 mt-0.5" x-text="statusModal.nama"></p>
          </div>
          <button type="button" @click="statusModal.open = false" class="text-slate-400 hover:text-slate-600 text-lg leading-none">&times;</button>
        </div>
        <form method="POST" action="<?= e(route_url('admin_prov/sdm')) ?>" class="p-5 space-y-3.5 text-xs">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="toggle_status">
          <input type="hidden" name="id" :value="statusModal.id">

          <template x-if="statusModal.mode === 'nonaktif'">
            <div class="space-y-3">
              <div>
                <label class="block font-semibold text-[#011E41] mb-1">Status Keanggotaan *</label>
                <select name="target_status" x-model="statusModal.target_status" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
                  <option value="TIDAK_AKTIF_ALUMNI">Nonaktif / Alumni (TIDAK_AKTIF_ALUMNI)</option>
                  <option value="CUTI">Cuti Sementara (CUTI)</option>
                  <option value="DIBEKUKAN">Dibekukan (DIBEKUKAN)</option>
                </select>
              </div>
              <div>
                <label class="block font-semibold text-[#011E41] mb-1">Alasan Penonaktifan *</label>
                <select name="alasan_kategori" x-model="statusModal.alasan_kategori" required class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs">
                  <option value="Meninggal Dunia">Meninggal Dunia</option>
                  <option value="Ikut Lembaga / Organisasi Lain">Ikut Lembaga / Organisasi Lain</option>
                  <option value="Pensiun / Purnatugas">Pensiun / Purnatugas</option>
                  <option value="Pindah Domisili / Keluar Daerah">Pindah Domisili / Keluar Daerah</option>
                  <option value="Mengundurkan Diri">Mengundurkan Diri</option>
                  <option value="Masa Bakti / Studi Selesai (Alumni)">Masa Bakti / Studi Selesai (Alumni)</option>
                  <option value="Cuti / Istirahat Sementara">Cuti / Istirahat Sementara</option>
                  <option value="Lainnya">Lainnya (tulis keterangan di bawah)</option>
                </select>
              </div>
              <div>
                <label class="block font-semibold text-[#011E41] mb-1">Keterangan Tambahan</label>
                <input type="text" name="alasan_detail" x-model="statusModal.alasan_detail"
                       :required="statusModal.alasan_kategori === 'Lainnya'"
                       placeholder="Detail keterangan (opsional, wajib jika pilih Lainnya)"
                       class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
              </div>
            </div>
          </template>

          <template x-if="statusModal.mode === 'aktif'">
            <div class="space-y-3">
              <input type="hidden" name="target_status" value="AKTIF">
              <input type="hidden" name="alasan_kategori" value="Aktif Kembali">
              <div>
                <label class="block font-semibold text-[#011E41] mb-1">Catatan Pengaktifan (Opsional)</label>
                <input type="text" name="alasan_detail" x-model="statusModal.alasan_detail"
                       placeholder="Mis. Aktif kembali / SK terbaru"
                       class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
              </div>
            </div>
          </template>

          <div class="pt-2 flex items-center justify-end gap-2">
            <button type="button" @click="statusModal.open = false"
                    class="px-4 py-2 rounded-xl border border-slate-300 text-slate-600 font-semibold hover:bg-slate-50">Batal</button>
            <button type="submit"
                    :class="statusModal.mode === 'aktif' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-[#EE2436] hover:bg-[#CC1829]'"
                    class="px-4 py-2 rounded-xl text-white font-bold"
                    x-text="statusModal.mode === 'aktif' ? 'Simpan & Aktifkan' : 'Simpan & Nonaktifkan'"></button>
          </div>
        </form>
      </div>
    </div>
    <?php endif; ?>

    <!-- Pagination Footer -->
    <div class="px-5 py-3.5 border-t border-slate-200 bg-slate-50/50 flex flex-wrap items-center justify-between gap-3 text-xs">
      <div class="text-slate-500 tabular-nums">
        Halaman <strong class="text-[#011E41]" x-text="meta.page">1</strong> dari <strong class="text-[#011E41]" x-text="meta.total_pages">1</strong>
      </div>
      <div class="flex items-center gap-2">
        <button type="button" @click="prevPage()" :disabled="!meta.has_prev || loading"
                class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-[#011E41] font-semibold disabled:opacity-40 hover:bg-[#EEF3F8] transition">
          &larr; Sebelumnya
        </button>
        <button type="button" @click="nextPage()" :disabled="!meta.has_next || loading"
                class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-[#011E41] font-semibold disabled:opacity-40 hover:bg-[#EEF3F8] transition">
          Berikutnya &rarr;
        </button>
      </div>
    </div>
  </div>
</div>

<script>
function sdmTableApp(init) {
  return {
    apiUrl: init.apiUrl,
    tab: init.tab || 'semua',
    kabkota_id: init.kabkota_id || '0',
    status: init.status || '',
    mis_filter: init.mis_filter || 'all',
    masa_bakti_filter: '',
    q: init.q || '',
    col_nama: '',
    col_mis: '',
    col_nia: '',
    col_unit: '',
    col_unsur: '',
    col_status: '',
    per_page: 25,
    page: 1,
    sort_by: 'id',
    sort_dir: 'DESC',
    cursor_id: 0,
    dir: '',
    loading: false,
    rows: [],
    meta: { page: 1, total_pages: 1, total_filtered: 0, has_next: false, has_prev: false, first_id: null, last_id: null, query_ms: 0 },
    statusModal: { open: false, id: 0, nama: '', mode: 'nonaktif', target_status: 'TIDAK_AKTIF_ALUMNI', alasan_kategori: 'Meninggal Dunia', alasan_detail: '' },

    setTab(t) {
      this.tab = t;
      if (t !== 'pengurus') this.masa_bakti_filter = '';
      this.resetAndLoad();
    },
    toggleSort(col) {
      if (this.sort_by === col) {
        this.sort_dir = this.sort_dir === 'ASC' ? 'DESC' : 'ASC';
      } else {
        this.sort_by = col;
        this.sort_dir = 'ASC';
      }
      this.resetAndLoad();
    },
    sortIcon(col) {
      if (this.sort_by !== col) return '↕';
      return this.sort_dir === 'ASC' ? '▲' : '▼';
    },
    confirmDelete(id, nama) {
      window.swalConfirm('Yakin ingin menghapus data anggota "' + nama + '"?', { title: 'Hapus Anggota', confirmText: 'Ya, Hapus' }).then((ok) => {
        if (!ok) return;
        this.$refs.deleteId.value = id;
        this.$refs.deleteForm.submit();
      });
    },
    openStatusModal(id, nama, mode) {
      this.statusModal = {
        open: true,
        id: id,
        nama: nama,
        mode: mode,
        target_status: mode === 'aktif' ? 'AKTIF' : 'TIDAK_AKTIF_ALUMNI',
        alasan_kategori: 'Meninggal Dunia',
        alasan_detail: '',
      };
    },
    resetAndLoad() {
      this.page = 1;
      this.cursor_id = 0;
      this.dir = '';
      this.loadData();
    },
    resetColumnFilters() {
      this.col_nama = '';
      this.col_mis = '';
      this.col_nia = '';
      this.col_unit = '';
      this.col_unsur = '';
      this.col_status = '';
      this.resetAndLoad();
    },
    nextPage() {
      if (!this.meta.has_next) return;
      this.page++;
      if (this.sort_by === 'id' && this.sort_dir === 'DESC' && this.meta.last_id) {
        this.cursor_id = this.meta.last_id;
        this.dir = 'next';
      } else {
        this.cursor_id = 0;
        this.dir = '';
      }
      this.loadData();
    },
    prevPage() {
      if (!this.meta.has_prev) return;
      this.page = Math.max(1, this.page - 1);
      if (this.sort_by === 'id' && this.sort_dir === 'DESC' && this.meta.first_id) {
        this.cursor_id = this.meta.first_id;
        this.dir = 'prev';
      } else {
        this.cursor_id = 0;
        this.dir = '';
      }
      this.loadData();
    },
    exportUrl(format) {
      const params = new URLSearchParams({
        r: 'api/sdm_export',
        format: format,
        tab: this.tab,
        kabkota_id: this.kabkota_id,
        status: this.status,
        mis_filter: this.mis_filter,
        masa_bakti_filter: this.masa_bakti_filter,
        q: this.q,
        col_nama: this.col_nama,
        col_mis: this.col_mis,
        col_nia: this.col_nia,
        col_unit: this.col_unit,
        col_unsur: this.col_unsur,
        col_status: this.col_status,
        sort_by: this.sort_by,
        sort_dir: this.sort_dir,
      });
      return this.apiUrl + '?' + params.toString();
    },
    async loadData() {
      this.loading = true;
      try {
        const params = new URLSearchParams({
          r: 'api/sdm_table',
          tab: this.tab,
          kabkota_id: this.kabkota_id,
          status: this.status,
          mis_filter: this.mis_filter,
          masa_bakti_filter: this.masa_bakti_filter,
          q: this.q,
          col_nama: this.col_nama,
          col_mis: this.col_mis,
          col_nia: this.col_nia,
          col_unit: this.col_unit,
          col_unsur: this.col_unsur,
          col_status: this.col_status,
          per_page: this.per_page,
          page: this.page,
          sort_by: this.sort_by,
          sort_dir: this.sort_dir,
        });
        if (this.cursor_id > 0 && this.dir) {
          params.set('cursor_id', this.cursor_id);
          params.set('dir', this.dir);
        }
        const res = await fetch(this.apiUrl + '?' + params.toString());
        const json = await res.json();
        this.rows = json.data || [];
        this.meta = json.meta || this.meta;
      } catch (e) {
        console.error(e);
      } finally {
        this.loading = false;
      }
    }
  };
}
</script>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
