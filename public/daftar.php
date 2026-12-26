<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';

$wilayahList = db()->query("SELECT id, kode_wilayah, nama_kabkota FROM wilayah_kabkota ORDER BY nama_kabkota ASC")->fetchAll();
$flashes = flash_get();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#FFFFFF">
  <title>Pendaftaran Mandiri Relawan — PMI Jawa Tengah</title>
  <link rel="icon" type="image/jpeg" href="<?= e(url('assets/img/logo-siaga-jateng.jpg')) ?>">
  <script src="https://cdn.tailwindcss.com"></script>
  <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
  <link rel="stylesheet" href="<?= e(url('assets/css/app.css?v=3')) ?>">
</head>
<body class="bg-[#F4F6F9] min-h-screen border-t-[3px] border-t-[#EE2436]">
  <header class="bg-white border-b border-slate-200">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
      <div class="flex items-center gap-3 min-w-0">
        <img src="<?= e(url('assets/img/logo-siaga-jateng.jpg')) ?>" alt="SIAGA JATENG" width="36" height="36" class="w-9 h-9 rounded-lg border border-slate-200 object-cover bg-white shrink-0">
        <div class="min-w-0">
          <div class="text-sm font-bold text-[#011E41] truncate">Pendaftaran Mandiri Anggota &amp; Relawan</div>
          <div class="text-[11px] text-slate-500 truncate">PMI Provinsi Jawa Tengah &bull; 1 NIK = 1 Akun Seumur Hidup</div>
        </div>
      </div>
      <a href="<?= e(route_url('auth/login')) ?>" class="px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-[#EEF3F8] text-xs font-semibold text-[#011E41] shrink-0">
        Masuk
      </a>
    </div>
  </header>

  <main class="max-w-3xl mx-auto px-4 sm:px-6 py-8">
    <?php foreach ($flashes as $f): ?>
      <div class="mb-5 px-4 py-3 rounded-xl text-xs font-medium border <?= $f['type'] === 'error' ? 'bg-rose-50 border-rose-200 border-l-4 border-l-rose-600 text-rose-900' : 'bg-emerald-50 border-emerald-200 border-l-4 border-l-emerald-600 text-emerald-900' ?>">
        <?= e($f['message']) ?>
      </div>
    <?php endforeach; ?>

    <form method="POST" action="<?= e(route_url('auth/proses_daftar')) ?>" enctype="multipart/form-data"
          x-data="{ unsur: '', isPmr() { return ['PMR_MULA','PMR_MADYA','PMR_WIRA'].includes(this.unsur); } }"
          class="bg-white rounded-2xl border border-slate-200 shadow-sm divide-y divide-slate-200">
      <?= csrf_field() ?>

      <!-- Section 1 -->
      <div class="p-6 space-y-4">
        <div>
          <h2 class="text-sm font-bold text-slate-900">1. Wilayah &amp; Unsur Keanggotaan</h2>
          <p class="text-xs text-slate-500">Pilih PMI Kab/Kota tujuan verifikasi dan unsur keanggotaan Anda.</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">PMI Kab/Kota Tujuan <span class="text-[#C8102E]">*</span></label>
            <select id="kabkota_id" name="kabkota_id" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
              <option value="">-- Pilih Kab/Kota --</option>
              <?php foreach ($wilayahList as $w): ?>
                <option value="<?= (int) $w['id'] ?>"><?= e($w['nama_kabkota']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Unsur SDM / Relawan <span class="text-[#C8102E]">*</span></label>
            <select id="unsur_sdm" name="unsur_sdm" x-model="unsur" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
              <option value="">-- Pilih Unsur --</option>
              <option value="PMR_MULA">PMR Mula (SD/MI)</option>
              <option value="PMR_MADYA">PMR Madya (SMP/MTs)</option>
              <option value="PMR_WIRA">PMR Wira (SMA/SMK/MA)</option>
              <option value="KSR_PT">KSR Perguruan Tinggi</option>
              <option value="KSR_MARKAS">KSR Markas</option>
              <option value="TSR">Tenaga Sukarela (TSR)</option>
            </select>
          </div>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Unit / Markas / Sekolah</label>
          <select id="unit_id" name="unit_id" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="">-- Pilih Kab/Kota &amp; Unsur terlebih dahulu --</option>
          </select>
        </div>
      </div>

      <!-- Section 2 -->
      <div class="p-6 space-y-4">
        <div>
          <h2 class="text-sm font-bold text-slate-900">2. Identitas &amp; Biodata Personil</h2>
          <p class="text-xs text-slate-500">Pastikan NIK 16 digit sesuai KTP/KK dan Nomor WhatsApp aktif untuk notifikasi.</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">NIK (16 Digit) <span class="text-[#C8102E]">*</span></label>
            <input type="text" name="nik" required maxlength="16" minlength="16" pattern="[0-9]{16}" placeholder="33xxxxxxxxxxxxxx"
                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-mono">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nomor MIS PMI Pusat (Opsional)</label>
            <input type="text" name="nomor_mis" placeholder="Isi jika relawan lama sudah punya MIS"
                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-mono">
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Lengkap <span class="text-[#C8102E]">*</span></label>
            <input type="text" name="nama_lengkap" required placeholder="Sesuai KTP / Kartu Pelajar"
                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nomor WhatsApp Aktif <span class="text-[#C8102E]">*</span></label>
            <input type="tel" name="no_wa" required placeholder="08xxxxxxxxxx"
                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-mono">
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Jenis Kelamin</label>
            <select name="jenis_kelamin" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
              <option value="">-- Pilih --</option>
              <option value="L">Laki-laki</option>
              <option value="P">Perempuan</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Agama</label>
            <select name="agama" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
              <option value="">-- Pilih --</option>
              <option value="ISLAM">Islam</option>
              <option value="KRISTEN">Kristen</option>
              <option value="KATOLIK">Katolik</option>
              <option value="HINDU">Hindu</option>
              <option value="BUDDHA">Buddha</option>
              <option value="KONGHUCU">Konghucu</option>
              <option value="LAINNYA">Lainnya</option>
            </select>
          </div>
          <div x-show="!isPmr()" x-transition>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Pendidikan Terakhir</label>
            <select name="pendidikan_terakhir" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
              <option value="">-- Pilih --</option>
              <option value="SD/MI">SD/MI</option>
              <option value="SMP/MTs">SMP/MTs</option>
              <option value="SMA/SMK/MA">SMA/SMK/MA</option>
              <option value="D3">D3</option>
              <option value="S1/D4">S1/D4</option>
              <option value="S2">S2</option>
              <option value="S3">S3</option>
            </select>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Tempat Lahir</label>
            <input type="text" name="tempat_lahir" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Tanggal Lahir</label>
            <input type="date" name="tgl_lahir" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Golongan Darah</label>
            <select name="gol_darah" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
              <option value="TIDAK_TAHU">Belum Tahu</option>
              <option value="A">A</option>
              <option value="B">B</option>
              <option value="AB">AB</option>
              <option value="O">O</option>
            </select>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Penyandang Disabilitas</label>
            <select name="status_disabilitas" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
              <option value="TIDAK">Tidak</option>
              <option value="YA">Ya</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Jenis Disabilitas (jika Ya)</label>
            <input type="text" name="jenis_disabilitas" placeholder="Contoh: Tunarungu / Fisik" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Kontak Darurat</label>
            <input type="text" name="kontak_darurat_nama" placeholder="Nama keluarga/wali" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">No. HP Kontak Darurat</label>
            <input type="tel" name="kontak_darurat_hp" placeholder="08xxxxxxxxxx" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-mono">
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Email (Opsional)</label>
            <input type="email" name="email" placeholder="nama@email.com" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Instansi / Sekolah / Kampus</label>
            <input type="text" name="instansi_sekolah" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
          </div>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Angkatan Diklat</label>
          <input type="text" name="angkatan_diklat" placeholder="Misal: 2024" class="w-full sm:w-1/2 px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
        </div>

        <div x-show="!isPmr()" x-transition class="space-y-2.5 pt-2 border-t border-slate-100">
          <label class="block text-xs font-semibold text-slate-700">Profesi / Keahlian (Checklist — boleh pilih lebih dari 1)</label>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
            <?php foreach (keahlian_options() as $opt): ?>
              <label class="flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-[#EEF3F8] cursor-pointer text-xs text-[#011E41]">
                <input type="checkbox" name="profesi_keahlian_list[]" value="<?= e($opt) ?>" class="w-4 h-4 accent-[#EE2436] rounded">
                <span><?= e($opt) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
          <input type="text" name="profesi_keahlian_lainnya" placeholder="Keahlian lainnya (opsional, pisahkan koma)..."
                 class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-xs">
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Provinsi</label>
            <select id="al_prov" name="alamat_provinsi" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white"></select>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Kabupaten / Kota</label>
            <select id="al_kab" name="alamat_kabkota" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white"></select>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Kecamatan</label>
            <select id="al_kec" name="alamat_kecamatan" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white"></select>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Desa / Kelurahan</label>
            <select id="al_desa" name="alamat_desa" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white"></select>
          </div>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Alamat Jalan / RT / RW</label>
          <textarea name="alamat" rows="2" placeholder="Nama jalan, nomor rumah, RT/RW..." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm"></textarea>
        </div>
      </div>

      <!-- Section 3 -->
      <div class="p-6 space-y-4">
        <div>
          <h2 class="text-sm font-bold text-slate-900">3. Berkas Verifikasi &amp; Keamanan Akun</h2>
          <p class="text-xs text-slate-500">Unggah foto identitas dan pas foto untuk keperluan KTA Digital.</p>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Pas Foto Terbaru <span class="text-[#C8102E]">*</span></label>
          <input type="file" name="foto_profil" required accept=".jpg,.jpeg,.png,.webp"
                 class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border file:border-slate-200 file:bg-slate-50 file:text-slate-700 file:font-semibold">
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Password Akun (min. 8 karakter) <span class="text-[#C8102E]">*</span></label>
            <input type="password" name="password" required minlength="8" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Konfirmasi Password <span class="text-[#C8102E]">*</span></label>
            <input type="password" name="confirm_password" required minlength="8" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
          </div>
        </div>

        <div class="pt-2">
          <button type="submit" class="w-full py-3 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white font-semibold text-sm shadow-sm transition">
            Kirim Pendaftaran
          </button>
        </div>
      </div>
    </form>
  </main>

<script>
(function () {
  const kabEl = document.getElementById('kabkota_id');
  const unsurEl = document.getElementById('unsur_sdm');
  const unitEl = document.getElementById('unit_id');

  async function loadUnits() {
    const kab = kabEl.value;
    const unsur = unsurEl.value;
    if (!kab) {
      unitEl.innerHTML = '<option value="">-- Pilih Kab/Kota terlebih dahulu --</option>';
      return;
    }
    unitEl.innerHTML = '<option value="">Memuat unit...</option>';
    try {
      const params = new URLSearchParams({ r: 'api/units', kabkota_id: kab });
      if (unsur) params.set('unsur', unsur);
      const res = await fetch('index.php?' + params.toString());
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const rows = await res.json();
      unitEl.innerHTML = '';
      const defOpt = document.createElement('option');
      defOpt.value = '';
      defOpt.textContent = rows.length ? '-- Pilih Unit (Opsional) --' : '-- Belum ada unit untuk unsur ini --';
      unitEl.appendChild(defOpt);
      rows.forEach(function (u) {
        const opt = document.createElement('option');
        opt.value = u.id;
        opt.textContent = (u.nomor_induk_unit ? '[' + u.nomor_induk_unit + '] ' : '') + u.nama_unit;
        unitEl.appendChild(opt);
      });
    } catch (err) {
      unitEl.innerHTML = '<option value="">Gagal memuat unit</option>';
    }
  }

  kabEl.addEventListener('change', loadUnits);
  kabEl.addEventListener('input', loadUnits);
  unsurEl.addEventListener('change', loadUnits);
  unsurEl.addEventListener('input', loadUnits);
  document.addEventListener('alpine:initialized', function () {
    if (kabEl.value) loadUnits();
  });
  if (kabEl.value) loadUnits();
})();
</script>
<script src="<?= e(url('assets/js/wilayah_picker.js')) ?>"></script>
<script>
window.initWilayahPicker({
  provId: 'al_prov',
  kabId: 'al_kab',
  kecId: 'al_kec',
  desaId: 'al_desa',
  initial: { prov: 'JAWA TENGAH' }
});
</script>
</body>
</html>
