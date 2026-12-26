<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin', 'admin_prov']);
$pdo    = db();
$userId = (int) current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $tipeSt      = in_array(($_POST['tipe_st'] ?? 'KELOMPOK'), ['SATUAN', 'KELOMPOK'], true) ? $_POST['tipe_st'] : 'KELOMPOK';
    $judul       = trim((string) ($_POST['judul_kegiatan'] ?? ''));
    $jenis       = trim((string) ($_POST['jenis_tugas'] ?? ''));
    $mulai       = trim((string) ($_POST['tanggal_mulai'] ?? ''));
    $selesai     = trim((string) ($_POST['tanggal_selesai'] ?? ''));
    $lokasi      = trim((string) ($_POST['lokasi_nama'] ?? ''));
    $desk        = trim((string) ($_POST['deskripsi'] ?? ''));
    $namaKamarkas = trim((string) ($_POST['nama_kepala_markas'] ?? ''));
    $namaSekre   = trim((string) ($_POST['nama_sekretaris'] ?? ''));
    $statusSt    = in_array(($_POST['status_st'] ?? 'MENUNGGU_APPROVAL'), ['DRAFT', 'MENUNGGU_APPROVAL'], true)
        ? $_POST['status_st'] : 'MENUNGGU_APPROVAL';

    $pIds   = array_map('intval', (array) ($_POST['personil_ids'] ?? []));
    $perans = (array) ($_POST['peran_tugas'] ?? []);

    $selected = [];
    foreach ($pIds as $idx => $pid) {
        if ($pid > 0 && !isset($selected[$pid])) {
            $selected[$pid] = trim((string) ($perans[$idx] ?? '')) ?: 'Anggota Tim';
        }
    }

    if ($judul === '' || $jenis === '' || $mulai === '' || $selesai === '' || $lokasi === '' || !$selected) {
        flash_set('error', 'Lengkapi data Surat Tugas dan pilih minimal 1 personil aktif.');
        redirect(route_url('admin_prov/penugasan_form'));
    }

    if ($tipeSt === 'SATUAN' && count($selected) > 1) {
        $firstKey = array_key_first($selected);
        $selected = [$firstKey => $selected[$firstKey]];
    }

    // Validasi seluruh personil benar-benar AKTIF
    $inPlace = implode(',', array_fill(0, count($selected), '?'));
    $chkStmt = $pdo->prepare("SELECT id FROM users WHERE role = 'personil' AND status_keanggotaan = 'AKTIF' AND id IN ({$inPlace})");
    $chkStmt->execute(array_keys($selected));
    $validIds = $chkStmt->fetchAll(PDO::FETCH_COLUMN);

    if (!$validIds) {
        flash_set('error', 'Personil yang dipilih tidak valid atau tidak berstatus AKTIF.');
        redirect(route_url('admin_prov/penugasan_form'));
    }

    $count = (int) $pdo->query("SELECT COUNT(*) FROM penugasan")->fetchColumn() + 1;
    $nomorSurat = sprintf('%03d/ST-PMI-JTG/%s/%s', $count, date('m'), date('Y'));
    $qrToken    = bin2hex(random_bytes(16));

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            INSERT INTO penugasan (
                nomor_surat, tingkat, kabkota_id, tipe_st, judul_kegiatan, jenis_tugas,
                tanggal_mulai, tanggal_selesai, lokasi_nama, latitude, longitude, radius_meter,
                deskripsi, status_st, nama_kepala_markas, nama_sekretaris, qr_token, created_by
            ) VALUES (
                :nomor, 'PROVINSI', NULL, :tipe, :judul, :jenis,
                :mulai, :selesai, :lokasi, NULL, NULL, 0,
                :desk, :st, :km, :sek, :qr, :by
            )
        ");
        $stmt->execute([
            ':nomor'   => $nomorSurat,
            ':tipe'    => $tipeSt,
            ':judul'   => $judul,
            ':jenis'   => $jenis,
            ':mulai'   => $mulai,
            ':selesai' => $selesai,
            ':lokasi'  => $lokasi,
            ':desk'    => $desk ?: null,
            ':st'      => $statusSt,
            ':km'      => $namaKamarkas ?: 'Kepala Markas PMI Provinsi Jawa Tengah',
            ':sek'     => $namaSekre ?: 'Sekretaris PMI Provinsi Jawa Tengah',
            ':qr'      => $qrToken,
            ':by'      => $userId,
        ]);
        $stId = (int) $pdo->lastInsertId();

        $stmtPp = $pdo->prepare("INSERT INTO penugasan_personil (penugasan_id, user_id, peran_dalam_tugas) VALUES (:pid, :uid, :peran)");
        foreach ($validIds as $vid) {
            $vid = (int) $vid;
            $stmtPp->execute([':pid' => $stId, ':uid' => $vid, ':peran' => $selected[$vid] ?? 'Anggota Tim']);
        }
        $pdo->commit();
        audit_log('PROV_ST_CREATED', 'penugasan', (string) $stId, "Buat ST {$nomorSurat} ({$tipeSt}, {$statusSt})");
        flash_set('success', "Surat Tugas {$nomorSurat} berhasil dibuat ({$statusSt}). Menunggu approval Kepala Markas untuk terbit.");
        redirect(route_url('admin_prov/penugasan'));
    } catch (Throwable $e) {
        $pdo->rollBack();
        flash_set('error', 'Gagal membuat Surat Tugas: ' . $e->getMessage());
        redirect(route_url('admin_prov/penugasan_form'));
    }
}

$wilayahList = $pdo->query("SELECT id, nama_kabkota FROM wilayah_kabkota ORDER BY nama_kabkota ASC")->fetchAll();
$kepalaMarkasList = $pdo->query("
    SELECT u.id, p.nama_lengkap, u.nia
    FROM users u
    JOIN profil_detail p ON p.user_id = u.id
    WHERE u.status_keanggotaan = 'AKTIF'
      AND u.kabkota_id IS NULL
      AND u.unsur_sdm = 'PEGAWAI'
      AND p.jabatan_struktural = 'Kepala Markas'
    ORDER BY p.nama_lengkap ASC
")->fetchAll();
$sekretarisList = $pdo->query("
    SELECT u.id, p.nama_lengkap, u.nia
    FROM users u
    JOIN profil_detail p ON p.user_id = u.id
    WHERE u.status_keanggotaan = 'AKTIF'
      AND u.kabkota_id IS NULL
      AND u.unsur_sdm = 'PENGURUS'
      AND p.jabatan_struktural = 'Sekretaris'
      AND (p.masa_bakti_selesai IS NULL OR p.masa_bakti_selesai >= CURDATE())
    ORDER BY p.nama_lengkap ASC
")->fetchAll();
$pageTitle = 'Buat Surat Tugas Lintas Daerah (Provinsi)';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="max-w-5xl mx-auto space-y-5" x-data="stFormApp('<?= e(url('index.php')) ?>', 0)">
  <div class="flex items-center justify-between">
    <a href="<?= e(route_url('admin_prov/penugasan')) ?>" class="text-xs font-semibold text-[#011E41] hover:text-[#EE2436]">&larr; Kembali ke Daftar Surat Tugas</a>
  </div>

  <form method="POST" action="<?= e(route_url('admin_prov/penugasan_form')) ?>" class="bg-white rounded-2xl border border-slate-200/90 divide-y divide-slate-200 overflow-hidden">
    <?= csrf_field() ?>

    <!-- 1. Tipe & Informasi Surat Tugas -->
    <div class="p-6 space-y-4">
      <div>
        <h2 class="text-sm font-bold text-[#011E41]">1. Jenis &amp; Informasi Kegiatan Surat Tugas</h2>
        <p class="text-xs text-slate-500">Pilih apakah Surat Tugas bersifat Satuan (1 personil) atau Kelompok (tim multi-personil).</p>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <label :class="tipe_st === 'KELOMPOK' ? 'border-[#EE2436] bg-rose-50/40' : 'border-slate-200 bg-white'"
               class="flex items-start gap-3 p-3.5 rounded-xl border cursor-pointer transition">
          <input type="radio" name="tipe_st" value="KELOMPOK" x-model="tipe_st" class="mt-0.5 accent-[#EE2436]">
          <div>
            <div class="text-xs font-bold text-[#011E41]">Surat Tugas Kelompok (Tim)</div>
            <div class="text-[11px] text-slate-500">Menugaskan beberapa personil lintas daerah dalam satu daftar lampiran tim.</div>
          </div>
        </label>
        <label :class="tipe_st === 'SATUAN' ? 'border-[#EE2436] bg-rose-50/40' : 'border-slate-200 bg-white'"
               class="flex items-start gap-3 p-3.5 rounded-xl border cursor-pointer transition" @click="enforceSatuan()">
          <input type="radio" name="tipe_st" value="SATUAN" x-model="tipe_st" class="mt-0.5 accent-[#EE2436]">
          <div>
            <div class="text-xs font-bold text-[#011E41]">Surat Tugas Satuan (Perorangan)</div>
            <div class="text-[11px] text-slate-500">Menugaskan 1 orang personil secara khusus dengan format biodata individu.</div>
          </div>
        </label>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Judul Kegiatan *</label>
          <input type="text" name="judul_kegiatan" required placeholder="Contoh: Tanggap Darurat Banjir Pantura" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Jenis Tugas *</label>
          <input type="text" name="jenis_tugas" required placeholder="Tanggap Darurat / Pelayanan Medis / Pelatihan" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Tanggal Mulai *</label>
          <input type="date" name="tanggal_mulai" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Tanggal Selesai *</label>
          <input type="date" name="tanggal_selesai" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Lokasi Tugas *</label>
          <input type="text" name="lokasi_nama" required placeholder="Nama posko / lokasi kegiatan" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>

      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Uraian Tugas</label>
        <textarea name="deskripsi" rows="2" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm"></textarea>
      </div>
    </div>

    <!-- 2. Pemilihan Personil Server-Side -->
    <div class="p-6 space-y-4">
      <div>
        <h2 class="text-sm font-bold text-[#011E41]">2. Pilih Personil AKTIF (Pencarian Server-Side)</h2>
        <p class="text-xs text-slate-500">Cari personil berstatus <strong>AKTIF</strong> berdasarkan Nama, NIK, Nomor MIS, atau NIA lalu klik <strong>+ Pilih</strong>.</p>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
        <select x-model="filterKab" @change="searchPersonil()" class="px-3 py-2.5 rounded-xl border border-slate-300 text-xs bg-white">
          <option value="0">Semua PMI Kab/Kota</option>
          <?php foreach ($wilayahList as $w): ?>
            <option value="<?= (int) $w['id'] ?>"><?= e($w['nama_kabkota']) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="sm:col-span-2 relative">
          <input type="text" x-model="query" @input.debounce.300ms="searchPersonil()" @focus="if (results.length === 0) searchPersonil()"
                 placeholder="Ketik Nama / NIK / Nomor MIS / NIA..."
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-xs">
        </div>
      </div>

      <!-- Hasil Pencarian Server-Side -->
      <div class="border border-slate-200 rounded-xl overflow-hidden">
        <div class="px-4 py-2 bg-[#EEF3F8] text-[11px] font-bold uppercase tracking-wider text-[#011E41] flex justify-between">
          <span>Hasil Pencarian Personil Aktif (Maks. 20)</span>
          <span x-show="searching" class="text-[#EE2436]">Mencari...</span>
        </div>
        <div class="max-h-56 overflow-y-auto divide-y divide-slate-100">
          <template x-if="results.length === 0">
            <div class="p-4 text-center text-xs text-slate-400">Ketik kata kunci untuk mencari personil aktif.</div>
          </template>
          <template x-for="p in results" :key="p.id">
            <div class="px-4 py-2.5 flex items-center justify-between gap-3 hover:bg-slate-50 text-xs">
              <div class="min-w-0">
                <div class="font-semibold text-[#011E41]" x-text="p.nama_lengkap"></div>
                <div class="text-slate-500 font-mono text-[11px]">
                  NIK: <span x-text="p.nik"></span> &bull; MIS: <span x-text="p.nomor_mis"></span> &bull; <span class="font-sans" x-text="p.unsur_label + ' - ' + p.nama_kabkota"></span>
                </div>
              </div>
              <button type="button" @click="addPersonil(p)"
                      :disabled="isSelected(p.id)"
                      class="px-3 py-1.5 rounded-lg text-xs font-semibold shrink-0 transition"
                      :class="isSelected(p.id) ? 'bg-emerald-50 text-emerald-700 cursor-default' : 'bg-[#011E41] hover:bg-[#EE2436] text-white'">
                <span x-text="isSelected(p.id) ? 'Terpilih ✓' : '+ Pilih'"></span>
              </button>
            </div>
          </template>
        </div>
      </div>

      <!-- Daftar Personil Terpilih -->
      <div class="border border-slate-200 rounded-xl overflow-hidden">
        <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
          <span class="text-xs font-bold text-[#011E41]">Personil Terpilih (<span x-text="selected.length">0</span>)</span>
          <span x-show="tipe_st === 'SATUAN'" class="text-[11px] font-semibold text-[#EE2436]">Mode Satuan: Maksimal 1 personil</span>
        </div>
        <div x-show="selected.length > 0" class="hidden sm:grid sm:grid-cols-12 gap-3 px-4 py-2 bg-[#EEF3F8] border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-[#011E41]">
          <div class="col-span-1">No</div>
          <div class="col-span-5">Personil</div>
          <div class="col-span-5">Ditugaskan Sebagai</div>
          <div class="col-span-1 text-right">Aksi</div>
        </div>
        <div class="divide-y divide-slate-100">
          <template x-if="selected.length === 0">
            <div class="p-4 text-center text-xs text-slate-400">Belum ada personil yang dipilih.</div>
          </template>
          <template x-for="(item, idx) in selected" :key="item.id">
            <div class="p-3.5 grid grid-cols-1 sm:grid-cols-12 items-center gap-3 text-xs">
              <input type="hidden" name="personil_ids[]" :value="item.id">
              <input type="hidden" name="peran_tugas[]" :value="item.peran_preset === 'LAINNYA' ? (item.peran_custom.trim() || 'Anggota Tim') : item.peran_preset">
              <div class="hidden sm:block sm:col-span-1 font-mono font-bold text-slate-500" x-text="idx + 1"></div>
              <div class="sm:col-span-5 min-w-0">
                <div class="font-bold text-[#011E41] truncate" x-text="item.nama_lengkap"></div>
                <div class="text-[11px] text-slate-500 font-mono truncate" x-text="'MIS: ' + item.nomor_mis + ' • ' + item.nama_kabkota"></div>
              </div>
              <div class="sm:col-span-5 space-y-1.5">
                <select x-model="item.peran_preset" class="w-full px-3 py-1.5 rounded-lg border border-slate-300 text-xs bg-white">
                  <option value="Koordinator Lapangan / Ketua Tim">Koordinator Lapangan / Ketua Tim</option>
                  <option value="Anggota Tim">Anggota Tim</option>
                  <option value="Tim Pertolongan Pertama (PP)">Tim Pertolongan Pertama (PP)</option>
                  <option value="Tim Evakuasi / SAR">Tim Evakuasi / SAR</option>
                  <option value="Tim Asesmen / Kaji Cepat">Tim Asesmen / Kaji Cepat</option>
                  <option value="Tim Medis / Ambulans">Tim Medis / Ambulans</option>
                  <option value="Tim Logistik &amp; Distribusi">Tim Logistik &amp; Distribusi</option>
                  <option value="Tim Dapur Umum">Tim Dapur Umum</option>
                  <option value="Tim WASH (Air &amp; Sanitasi)">Tim WASH (Air &amp; Sanitasi)</option>
                  <option value="Tim Psikososial (PSP)">Tim Psikososial (PSP)</option>
                  <option value="Tim Humas &amp; Dokumentasi">Tim Humas &amp; Dokumentasi</option>
                  <option value="Driver / Pengemudi">Driver / Pengemudi</option>
                  <option value="Narasumber / Fasilitator">Narasumber / Fasilitator</option>
                  <option value="Peserta / Delegasi">Peserta / Delegasi</option>
                  <option value="Pendamping / Pembina">Pendamping / Pembina</option>
                  <option value="LAINNYA">Lainnya (Ketik Manual)</option>
                </select>
                <input x-show="item.peran_preset === 'LAINNYA'" type="text" x-model="item.peran_custom"
                       :required="item.peran_preset === 'LAINNYA'" placeholder="Ketik peran tugas..."
                       class="w-full px-3 py-1.5 rounded-lg border border-slate-300 text-xs">
              </div>
              <div class="sm:col-span-1 text-right">
                <button type="button" @click="removePersonil(idx)" class="px-2.5 py-1.5 rounded-lg bg-rose-50 text-[#EE2436] hover:bg-[#EE2436] hover:text-white font-semibold transition">
                  Hapus
                </button>
              </div>
            </div>
          </template>
        </div>
      </div>
    </div>

    <!-- 3. Approval Kepala Markas & TTD Sekretaris -->
    <div class="p-6 space-y-4">
      <div>
        <h2 class="text-sm font-bold text-[#011E41]">3. Approval Kepala Markas &amp; Penandatangan Sekretaris</h2>
        <p class="text-xs text-slate-500">Surat Tugas memerlukan persetujuan Kepala Markas sebelum dapat dicetak dengan Tanda Tangan QR Sekretaris.</p>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Kepala Markas (Penyetuju)</label>
          <select name="nama_kepala_markas" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
            <?php if (empty($kepalaMarkasList)): ?>
              <option value="">-- Belum ada Pegawai (Jabatan: Kepala Markas) --</option>
            <?php else: ?>
              <?php foreach ($kepalaMarkasList as $idx => $km): ?>
                <option value="<?= e($km['nama_lengkap']) ?>" <?= $idx === 0 ? 'selected' : '' ?>>
                  <?= e($km['nama_lengkap']) ?><?= !empty($km['nia']) ? ' (' . e($km['nia']) . ')' : '' ?>
                </option>
              <?php endforeach; ?>
            <?php endif; ?>
          </select>
          <?php if (empty($kepalaMarkasList)): ?>
            <p class="text-[11px] text-amber-700 mt-1">Atur jabatan struktural "Kepala Markas" pada data Pegawai di Direktori SDM.</p>
          <?php endif; ?>
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Sekretaris (Penandatangan QR)</label>
          <select name="nama_sekretaris" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
            <?php if (empty($sekretarisList)): ?>
              <option value="">-- Belum ada Pengurus (Jabatan: Sekretaris) --</option>
            <?php else: ?>
              <?php foreach ($sekretarisList as $idx => $sk): ?>
                <option value="<?= e($sk['nama_lengkap']) ?>" <?= $idx === 0 ? 'selected' : '' ?>>
                  <?= e($sk['nama_lengkap']) ?><?= !empty($sk['nia']) ? ' (' . e($sk['nia']) . ')' : '' ?>
                </option>
              <?php endforeach; ?>
            <?php endif; ?>
          </select>
          <?php if (empty($sekretarisList)): ?>
            <p class="text-[11px] text-amber-700 mt-1">Atur jabatan struktural "Sekretaris" pada data Pengurus di Direktori SDM.</p>
          <?php endif; ?>
        </div>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1">Status Pengajuan</label>
          <select name="status_st" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="MENUNGGU_APPROVAL">Ajukan Approval Kepala Markas</option>
            <option value="DRAFT">Simpan sebagai DRAFT</option>
          </select>
        </div>
      </div>

      <div class="pt-3 border-t border-slate-200 flex items-center justify-end gap-3">
        <a href="<?= e(route_url('admin_prov/penugasan')) ?>" class="px-5 py-2.5 rounded-xl border border-slate-300 text-xs font-semibold text-slate-700">Batal</a>
        <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-semibold transition">
          Simpan &amp; Ajukan Surat Tugas
        </button>
      </div>
    </div>
  </form>
</div>

<script>
function stFormApp(apiUrl, defaultKab) {
  return {
    apiUrl: apiUrl,
    tipe_st: 'KELOMPOK',
    filterKab: String(defaultKab || 0),
    query: '',
    searching: false,
    results: [],
    selected: [],

    enforceSatuan() {
      if (this.selected.length > 1) {
        this.selected = [this.selected[0]];
      }
    },
    isSelected(id) {
      return this.selected.some(s => s.id === id);
    },
    addPersonil(p) {
      if (this.isSelected(p.id)) return;
      const defaultPeran = (this.selected.length === 0 && this.tipe_st === 'KELOMPOK')
        ? 'Koordinator Lapangan / Ketua Tim'
        : 'Anggota Tim';
      const item = { id: p.id, nama_lengkap: p.nama_lengkap, nomor_mis: p.nomor_mis, nama_kabkota: p.nama_kabkota, peran_preset: defaultPeran, peran_custom: '' };
      if (this.tipe_st === 'SATUAN') {
        this.selected = [item];
      } else {
        this.selected.push(item);
      }
    },
    removePersonil(idx) {
      this.selected.splice(idx, 1);
    },
    async searchPersonil() {
      this.searching = true;
      try {
        const params = new URLSearchParams({ r: 'api/personil_search', q: this.query, kabkota_id: this.filterKab });
        const res = await fetch(this.apiUrl + '?' + params.toString());
        this.results = await res.json();
      } catch (e) {
        this.results = [];
      } finally {
        this.searching = false;
      }
    }
  };
}
</script>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
