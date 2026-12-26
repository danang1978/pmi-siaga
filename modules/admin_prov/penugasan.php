<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin', 'admin_prov', 'pimpinan']);
require_once BASE_PATH . '/helpers/whatsapp.php';

$pdo     = db();
$canEdit = in_array(current_role(), ['superadmin', 'admin_prov'], true);
$userId  = (int) current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    require_csrf();
    $act = (string) ($_POST['action'] ?? '');

    if ($act === 'approve_kamarkas') {
        $stId = (int) ($_POST['penugasan_id'] ?? 0);
        $chk  = $pdo->prepare("SELECT id, nomor_surat, judul_kegiatan, tanggal_mulai, tanggal_selesai FROM penugasan WHERE id = :id AND tingkat = 'PROVINSI' LIMIT 1");
        $chk->execute([':id' => $stId]);
        $stRow = $chk->fetch();

        if ($stRow) {
            $pdo->prepare("
                UPDATE penugasan
                SET status_st = 'TERBIT', approved_by = :by1, approved_kamarkas_by = :by2, approved_kamarkas_at = NOW()
                WHERE id = :id AND tingkat = 'PROVINSI'
            ")->execute([':by1' => $userId, ':by2' => $userId, ':id' => $stId]);

            $waStmt = $pdo->prepare("
                SELECT u.no_wa, p.nama_lengkap
                FROM penugasan_personil pp
                INNER JOIN users u ON u.id = pp.user_id
                LEFT JOIN profil_detail p ON p.user_id = u.id
                WHERE pp.penugasan_id = :pid
            ");
            $waStmt->execute([':pid' => $stId]);
            foreach ($waStmt->fetchAll() as $w) {
                kirim_wa($w['no_wa'], "[SIM-SDM PMI] Halo {$w['nama_lengkap']}, Surat Tugas Provinsi {$stRow['nomor_surat']}: {$stRow['judul_kegiatan']} ({$stRow['tanggal_mulai']} s/d {$stRow['tanggal_selesai']}) telah DISETUJUI Kepala Markas & TERBIT.");
            }
            audit_log('PROV_ST_APPROVED', 'penugasan', (string) $stId, "Approval Kepala Markas ST {$stRow['nomor_surat']}");
            flash_set('success', "Surat Tugas {$stRow['nomor_surat']} disetujui Kepala Markas & resmi TERBIT.");
        }
        redirect(route_url('admin_prov/penugasan'));
    }

    if ($act === 'complete_st') {
        $stId = (int) ($_POST['penugasan_id'] ?? 0);
        $pdo->prepare("UPDATE penugasan SET status_st = 'SELESAI' WHERE id = :id AND tingkat = 'PROVINSI' AND status_st = 'TERBIT'")
            ->execute([':id' => $stId]);
        audit_log('PROV_ST_COMPLETED', 'penugasan', (string) $stId, "Menandai selesai ST Provinsi #{$stId}");
        flash_set('success', 'Surat Tugas ditandai SELESAI. Personil terkait kini dapat menerima penugasan baru.');
        redirect(route_url('admin_prov/penugasan'));
    }

    if ($act === 'cancel_st') {
        $stId = (int) ($_POST['penugasan_id'] ?? 0);
        $pdo->prepare("UPDATE penugasan SET status_st = 'DIBATALKAN' WHERE id = :id AND tingkat = 'PROVINSI' AND status_st NOT IN ('SELESAI','DIBATALKAN')")
            ->execute([':id' => $stId]);
        audit_log('PROV_ST_CANCELLED', 'penugasan', (string) $stId, "Membatalkan ST Provinsi #{$stId}");
        flash_set('warning', 'Surat Tugas berhasil DIBATALKAN. Personil terkait dibebaskan dari penugasan ini.');
        redirect(route_url('admin_prov/penugasan'));
    }

    if ($act === 'delete_st') {
        $stId = (int) ($_POST['penugasan_id'] ?? 0);
        $pdo->prepare("DELETE FROM penugasan WHERE id = :id AND tingkat = 'PROVINSI'")
            ->execute([':id' => $stId]);
        audit_log('PROV_ST_DELETED', 'penugasan', (string) $stId, "Menghapus ST Provinsi #{$stId}");
        flash_set('success', 'Surat Tugas berhasil dihapus permanen.');
        redirect(route_url('admin_prov/penugasan'));
    }
}

$pageTitle = 'Surat Tugas Lintas Daerah (Provinsi)';
require BASE_PATH . '/templates/header_admin.php';
?>
<div x-data="penugasanTableApp('<?= e(url('index.php')) ?>')" x-init="loadData()" class="space-y-4">
  <!-- Filter Bar -->
  <div class="bg-white rounded-xl border border-slate-200/90 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5">
    <input type="text" x-model="q" @input.debounce.350ms="resetAndLoad()" placeholder="Cari Nomor ST / Kegiatan / Lokasi..."
           class="lg:col-span-2 px-3 py-2 rounded-xl border border-slate-300 text-xs">
    <select x-model="tipe_st" @change="resetAndLoad()" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
      <option value="">Semua Tipe (Satuan &amp; Kelompok)</option>
      <option value="SATUAN">Satuan (Perorangan)</option>
      <option value="KELOMPOK">Kelompok (Tim)</option>
    </select>
    <select x-model="status_st" @change="resetAndLoad()" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
      <option value="">Semua Status</option>
      <option value="MENUNGGU_APPROVAL">Menunggu Approval Kepala Markas</option>
      <option value="TERBIT">Terbit</option>
      <option value="DRAFT">Draft</option>
      <option value="SELESAI">Selesai</option>
      <option value="DIBATALKAN">Dibatalkan</option>
    </select>
    <select x-model="per_page" @change="resetAndLoad()" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
      <option value="10">10 / halaman</option>
      <option value="25">25 / halaman</option>
      <option value="50">50 / halaman</option>
      <option value="100">100 / halaman</option>
    </select>
  </div>

  <!-- Server-Side Zebra Table -->
  <div class="bg-white rounded-xl border border-slate-200/90 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-sm font-bold text-[#011E41]">
          Daftar Surat Tugas Provinsi
          <span class="font-normal text-slate-500 text-xs ml-1 tabular-nums">(<span x-text="meta.total_filtered.toLocaleString('id-ID')">0</span> surat)</span>
        </h2>
        <p class="text-xs text-slate-500">Approval Kepala Markas &amp; Tanda Tangan QR Sekretaris &bull; Query <span class="font-mono" x-text="meta.query_ms + ' ms'">0 ms</span></p>
      </div>
      <?php if ($canEdit): ?>
        <a href="<?= e(route_url('admin_prov/penugasan_form')) ?>" class="px-3.5 py-2 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-semibold transition">
          + Buat Surat Tugas
        </a>
      <?php endif; ?>
    </div>

    <div class="overflow-x-auto relative">
      <div x-show="loading" class="absolute inset-0 bg-white/70 z-10 flex items-center justify-center text-xs font-semibold text-[#011E41]">
        Memuat data dari server...
      </div>
      <table class="w-full text-sm text-left zebra-table">
        <thead class="bg-[#EEF3F8] text-[11px] font-semibold uppercase tracking-wider text-[#011E41] border-b border-slate-200">
          <tr>
            <th class="px-4 py-3 cursor-pointer select-none" @click="toggleSort('nomor_surat')">
              <span class="ui-tip inline-flex items-center gap-1" data-tip="Urutkan Nomor Surat">Nomor &amp; Tipe <span x-text="sortIcon('nomor_surat')"></span></span>
            </th>
            <th class="px-4 py-3 cursor-pointer select-none" @click="toggleSort('judul_kegiatan')">
              <span class="ui-tip inline-flex items-center gap-1" data-tip="Urutkan Kegiatan">Kegiatan &amp; Lokasi <span x-text="sortIcon('judul_kegiatan')"></span></span>
            </th>
            <th class="px-4 py-3 cursor-pointer select-none" @click="toggleSort('tanggal_mulai')">
              <span class="ui-tip inline-flex items-center gap-1" data-tip="Urutkan Tanggal">Tanggal <span x-text="sortIcon('tanggal_mulai')"></span></span>
            </th>
            <th class="px-4 py-3">Personil</th>
            <th class="px-4 py-3 cursor-pointer select-none" @click="toggleSort('status_st')">
              <span class="ui-tip inline-flex items-center gap-1" data-tip="Urutkan Status">Status <span x-text="sortIcon('status_st')"></span></span>
            </th>
            <th class="px-4 py-3 text-right">Aksi</th>
          </tr>
          <tr class="bg-white border-t border-slate-200 normal-case tracking-normal font-normal">
            <th class="px-3 py-2">
              <input type="text" x-model="col_nomor" @input.debounce.350ms="resetAndLoad()" placeholder="Cari No. Surat..."
                     class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs font-normal text-[#011E41]">
            </th>
            <th class="px-3 py-2">
              <input type="text" x-model="col_kegiatan" @input.debounce.350ms="resetAndLoad()" placeholder="Cari Kegiatan / Lokasi..."
                     class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs font-normal text-[#011E41]">
            </th>
            <th class="px-3 py-2">
              <input type="date" x-model="col_tanggal" @change="resetAndLoad()"
                     class="w-full px-2 py-1.5 rounded-lg border border-slate-300 text-xs font-normal text-[#011E41]">
            </th>
            <th class="px-3 py-2">
              <input type="text" x-model="col_personil" @input.debounce.350ms="resetAndLoad()" placeholder="Cari Personil..."
                     class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs font-normal text-[#011E41]">
            </th>
            <th class="px-3 py-2">
              <select x-model="col_status" @change="resetAndLoad()" class="w-full px-2 py-1.5 rounded-lg border border-slate-300 text-xs bg-white font-normal text-[#011E41]">
                <option value="">Semua</option>
                <option value="DRAFT">DRAFT</option>
                <option value="MENUNGGU_APPROVAL">MENUNGGU_APPROVAL</option>
                <option value="TERBIT">TERBIT</option>
                <option value="SELESAI">SELESAI</option>
                <option value="DIBATALKAN">DIBATALKAN</option>
              </select>
            </th>
            <th class="px-3 py-2 text-right">
              <button type="button" @click="resetColumnFilters()" class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-[11px] font-semibold text-slate-600 hover:bg-slate-100">Reset</button>
            </th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200/70">
          <template x-if="!loading && rows.length === 0">
            <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400 text-xs">Belum ada Surat Tugas Provinsi.</td></tr>
          </template>
          <template x-for="r in rows" :key="r.id">
            <tr class="transition-colors">
              <td class="px-4 py-3">
                <div class="font-mono text-xs font-bold text-[#011E41]" x-text="r.nomor_surat"></div>
                <span class="inline-block mt-0.5 px-2 py-0.5 rounded bg-[#EEF3F8] text-[#011E41] text-[10px] font-semibold" x-text="r.tipe_st"></span>
              </td>
              <td class="px-4 py-3">
                <div class="font-semibold text-[#011E41]" x-text="r.judul_kegiatan"></div>
                <div class="text-xs text-slate-500" x-text="r.lokasi_nama"></div>
              </td>
              <td class="px-4 py-3 text-xs text-slate-600" x-text="r.tanggal_label"></td>
              <td class="px-4 py-3 text-xs whitespace-nowrap">
                <button type="button" @click="openPersonilModal(r)"
                        data-tip="Lihat daftar personil"
                        class="ui-tip inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-[#EEF3F8] hover:bg-[#011E41] text-[#011E41] hover:text-white font-semibold tabular-nums transition">
                  <span x-text="r.jml_personil + ' orang'"></span>
                  <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                </button>
              </td>
              <td class="px-4 py-3">
                <span :class="r.status_badge_class" class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold" x-text="r.status_st"></span>
              </td>
              <td class="px-4 py-3 text-right whitespace-nowrap">
                <div class="inline-flex items-center justify-end gap-1">
                  <?php if ($canEdit): ?>
                  <template x-if="r.can_approve">
                    <button type="button" @click="approveSt(r.id, r.nomor_surat)" data-tip="Approve Kepala Markas" aria-label="Approve Kepala Markas"
                            class="ui-tip w-8 h-8 rounded-lg inline-flex items-center justify-center text-emerald-700 bg-emerald-50 hover:bg-emerald-600 hover:text-white transition">
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    </button>
                  </template>
                  <template x-if="r.can_edit">
                    <a :href="r.edit_url" data-tip="Edit / Kelola Personil" aria-label="Edit / Kelola Personil"
                       class="ui-tip w-8 h-8 rounded-lg inline-flex items-center justify-center text-amber-700 bg-amber-50 hover:bg-amber-500 hover:text-white transition">
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    </a>
                  </template>
                  <template x-if="r.can_complete">
                    <button type="button" @click="confirmStAction('complete_st', r.id, r.nomor_surat, 'Selesaikan Penugasan?', 'Personil pada ST ' + r.nomor_surat + ' akan ditandai selesai dan dapat ditugaskan lagi.', 'Ya, Selesaikan')"
                            data-tip="Tandai Selesai" aria-label="Tandai Selesai"
                            class="ui-tip w-8 h-8 rounded-lg inline-flex items-center justify-center text-indigo-700 bg-indigo-50 hover:bg-indigo-600 hover:text-white transition">
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </button>
                  </template>
                  <template x-if="r.can_cancel">
                    <button type="button" @click="confirmStAction('cancel_st', r.id, r.nomor_surat, 'Batalkan Surat Tugas?', 'Batalkan ST ' + r.nomor_surat + '? Personil terkait akan dibebaskan dari penugasan ini.', 'Ya, Batalkan')"
                            data-tip="Batalkan ST" aria-label="Batalkan ST"
                            class="ui-tip w-8 h-8 rounded-lg inline-flex items-center justify-center text-orange-700 bg-orange-50 hover:bg-orange-600 hover:text-white transition">
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                    </button>
                  </template>
                  <template x-if="r.can_delete">
                    <button type="button" @click="confirmStAction('delete_st', r.id, r.nomor_surat, 'Hapus Surat Tugas?', 'Hapus permanen ST ' + r.nomor_surat + ' beserta daftar personilnya?', 'Ya, Hapus')"
                            data-tip="Hapus ST" aria-label="Hapus ST"
                            class="ui-tip w-8 h-8 rounded-lg inline-flex items-center justify-center text-[#EE2436] bg-rose-50 hover:bg-[#EE2436] hover:text-white transition">
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </button>
                  </template>
                  <?php endif; ?>
                  <a :href="r.pdf_url" target="_blank" data-tip="Cetak PDF ST" aria-label="Cetak PDF ST"
                     class="ui-tip w-8 h-8 rounded-lg inline-flex items-center justify-center text-[#011E41] bg-slate-100 hover:bg-[#011E41] hover:text-white transition">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                  </a>
                  <a :href="r.qr_url" target="_blank" data-tip="Verifikasi QR" aria-label="Verifikasi QR"
                     class="ui-tip w-8 h-8 rounded-lg inline-flex items-center justify-center text-sky-700 bg-sky-50 hover:bg-sky-600 hover:text-white transition">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg>
                  </a>
                </div>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>

    <div class="px-5 py-3.5 border-t border-slate-200 bg-slate-50/50 flex flex-wrap items-center justify-between gap-3 text-xs">
      <div class="text-slate-500 tabular-nums">Halaman <strong class="text-[#011E41]" x-text="meta.page">1</strong> dari <strong class="text-[#011E41]" x-text="meta.total_pages">1</strong></div>
      <div class="flex items-center gap-2">
        <button type="button" @click="prevPage()" :disabled="!meta.has_prev || loading" class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-[#011E41] font-semibold disabled:opacity-40">&larr; Sebelumnya</button>
        <button type="button" @click="nextPage()" :disabled="!meta.has_next || loading" class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-[#011E41] font-semibold disabled:opacity-40">Berikutnya &rarr;</button>
      </div>
    </div>
  </div>

  <?php if ($canEdit): ?>
  <form x-ref="approveForm" method="POST" action="<?= e(route_url('admin_prov/penugasan')) ?>" class="hidden">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="approve_kamarkas">
    <input type="hidden" name="penugasan_id" x-ref="approveId">
  </form>
  <form x-ref="actionForm" method="POST" action="<?= e(route_url('admin_prov/penugasan')) ?>" class="hidden">
    <?= csrf_field() ?>
    <input type="hidden" name="action" x-ref="actionType">
    <input type="hidden" name="penugasan_id" x-ref="actionId">
  </form>
  <?php endif; ?>

  <!-- Modal Daftar Personil Surat Tugas -->
  <div x-show="personilModal.open" x-transition.opacity style="display:none;"
       @keydown.escape.window="personilModal.open = false"
       class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
    <div @click.outside="personilModal.open = false"
         class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl overflow-hidden">
      <div class="px-5 py-4 bg-[#011E41] text-white flex items-center justify-between gap-3">
        <div class="min-w-0">
          <div class="text-[11px] font-mono text-rose-300" x-text="personilModal.nomor"></div>
          <h3 class="text-sm font-bold truncate" x-text="personilModal.judul"></h3>
        </div>
        <button type="button" @click="personilModal.open = false" class="p-1.5 rounded-lg hover:bg-white/10 text-white/80 hover:text-white">&times;</button>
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
            <template x-if="!personilModal.list || personilModal.list.length === 0">
              <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Tidak ada personil terdaftar.</td></tr>
            </template>
            <template x-for="(ps, pIdx) in (personilModal.list || [])" :key="pIdx">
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
        <button type="button" @click="personilModal.open = false" class="px-4 py-1.5 rounded-xl bg-[#011E41] text-white text-xs font-semibold">Tutup</button>
      </div>
    </div>
  </div>
</div>

<script>
function penugasanTableApp(apiUrl) {
  return {
    apiUrl: apiUrl,
    q: '',
    col_nomor: '',
    col_kegiatan: '',
    col_tanggal: '',
    col_personil: '',
    col_status: '',
    tipe_st: '',
    status_st: '',
    per_page: 25,
    page: 1,
    sort_by: 'id',
    sort_dir: 'DESC',
    loading: false,
    rows: [],
    meta: { page: 1, total_pages: 1, total_filtered: 0, has_next: false, has_prev: false, query_ms: 0 },
    personilModal: { open: false, nomor: '', judul: '', list: [] },

    openPersonilModal(row) {
      this.personilModal = {
        open: true,
        nomor: row.nomor_surat || '',
        judul: row.judul_kegiatan || '',
        list: row.personil_list || [],
      };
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
    resetAndLoad() { this.page = 1; this.loadData(); },
    resetColumnFilters() {
      this.col_nomor = '';
      this.col_kegiatan = '';
      this.col_tanggal = '';
      this.col_personil = '';
      this.col_status = '';
      this.resetAndLoad();
    },
    nextPage() { if (this.meta.has_next) { this.page++; this.loadData(); } },
    prevPage() { if (this.meta.has_prev) { this.page = Math.max(1, this.page - 1); this.loadData(); } },
    approveSt(id, nomor) {
      window.swalConfirm('Setujui Surat Tugas "' + nomor + '" sebagai Kepala Markas dan terbitkan sekarang?', { title: 'Approval Surat Tugas', icon: 'question', confirmText: 'Ya, Terbitkan' }).then((ok) => {
        if (!ok) return;
        this.$refs.approveId.value = id;
        this.$refs.approveForm.submit();
      });
    },
    confirmStAction(action, id, nomor, title, msg, confirmText) {
      window.swalConfirm(msg, { title: title, icon: 'warning', confirmText: confirmText }).then((ok) => {
        if (!ok) return;
        this.$refs.actionType.value = action;
        this.$refs.actionId.value = id;
        this.$refs.actionForm.submit();
      });
    },
    async loadData() {
      this.loading = true;
      try {
        const params = new URLSearchParams({
          r: 'api/penugasan_table',
          q: this.q,
          col_nomor: this.col_nomor,
          col_kegiatan: this.col_kegiatan,
          col_tanggal: this.col_tanggal,
          col_personil: this.col_personil,
          col_status: this.col_status,
          tipe_st: this.tipe_st,
          status_st: this.status_st,
          per_page: this.per_page,
          page: this.page,
          sort_by: this.sort_by,
          sort_dir: this.sort_dir,
        });
        const res = await fetch(this.apiUrl + '?' + params.toString());
        const json = await res.json();
        this.rows = json.data || [];
        this.meta = json.meta || this.meta;
      } finally {
        this.loading = false;
      }
    }
  };
}
</script>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
