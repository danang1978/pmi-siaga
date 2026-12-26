<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['admin_kabkota']);
require_once BASE_PATH . '/helpers/st_settings.php';

$kabkotaId = (int) current_kabkota_id();
$uid       = (int) current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    save_st_template_settings($kabkotaId, $_POST, $uid);
    audit_log('KABKOTA_ST_SETTINGS_UPDATED', 'system_settings', 'kab_' . $kabkotaId, 'Memperbarui Kop (Header) & Footer Surat Tugas Kab/Kota');
    flash_set('success', 'Pengaturan Header & Footer Surat Tugas wilayah Anda berhasil disimpan.');
    redirect(route_url('admin_kabkota/st_settings'));
}

$cfg = get_st_template_settings($kabkotaId);
$pageTitle = 'Pengaturan Header & Footer Surat Tugas';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="max-w-5xl mx-auto space-y-6" x-data="{
  judul: <?= json_encode($cfg['header_judul'], JSON_UNESCAPED_UNICODE) ?>,
  subjudul: <?= json_encode($cfg['header_subjudul'], JSON_UNESCAPED_UNICODE) ?>,
  alamat: <?= json_encode($cfg['header_alamat'], JSON_UNESCAPED_UNICODE) ?>,
  kontak: <?= json_encode($cfg['header_kontak'], JSON_UNESCAPED_UNICODE) ?>,
  kota_ttd: <?= json_encode($cfg['kota_ttd'], JSON_UNESCAPED_UNICODE) ?>,
  footer: <?= json_encode($cfg['footer_text'], JSON_UNESCAPED_UNICODE) ?>
}">
  <div class="flex items-center justify-between">
    <a href="<?= e(route_url('admin_kabkota/penugasan')) ?>" class="text-xs font-semibold text-[#011E41] hover:text-[#EE2436]">&larr; Kembali ke Surat Tugas</a>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <form method="POST" action="<?= e(route_url('admin_kabkota/st_settings')) ?>" class="bg-white rounded-2xl border border-slate-200/90 p-6 space-y-4">
      <?= csrf_field() ?>
      <div>
        <h2 class="text-sm font-bold text-[#011E41]">Pengaturan Header &amp; Footer Surat Tugas</h2>
        <p class="text-xs text-slate-500 mt-0.5">Mengatur kop surat, kota penetapan TTD, dan catatan footer pada PDF Surat Tugas wilayah Anda.</p>
      </div>

      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Nama Organisasi pada Footer (Merah Tebal) *</label>
        <input type="text" name="header_judul" x-model="judul" required class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <input type="hidden" name="header_subjudul" x-model="subjudul">
      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Alamat Markas pada Footer *</label>
        <textarea name="header_alamat" x-model="alamat" rows="2" required class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
      </div>
      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Kontak pada Footer (Telp / Fax / Email / Website)</label>
        <input type="text" name="header_kontak" x-model="kontak" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Kota Penetapan Tanda Tangan *</label>
        <input type="text" name="kota_ttd" x-model="kota_ttd" required class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Catatan Tambahan Footer (Opsional)</label>
        <textarea name="footer_text" x-model="footer" rows="2" placeholder="Kosongkan jika hanya 2 baris footer resmi PMI" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
      </div>

      <div class="pt-2 flex justify-end">
        <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-bold transition">
          Simpan Pengaturan Kop &amp; Footer
        </button>
      </div>
    </form>

    <!-- Live Preview -->
    <div class="bg-white rounded-2xl border border-slate-200/90 p-6 flex flex-col justify-between space-y-6">
      <div>
        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-3">Pratinjau Kop &amp; Footer Resmi PMI</div>
        <div class="border border-slate-200 rounded-xl overflow-hidden bg-white shadow-sm">
          <!-- Official PMI Header Bar + Logo -->
          <div class="flex items-start justify-between">
            <div class="w-3/4 grid grid-cols-6 h-10">
              <div class="bg-[#DE2018]"></div>
              <div class="bg-[#E33E33]"></div>
              <div class="bg-[#E8635A]"></div>
              <div class="bg-[#ED827B]"></div>
              <div class="bg-[#F3A29C]"></div>
              <div class="bg-[#F8C4C0]"></div>
            </div>
            <div class="w-1/4 flex items-center gap-1.5 px-2.5 pt-2">
              <img src="<?= e(pmi_emblem_svg_data_uri()) ?>" alt="PMI" class="w-7 h-7 shrink-0">
              <div class="text-[8.5px] font-extrabold leading-tight text-slate-900">Palang<br>Merah<br>Indonesia</div>
            </div>
          </div>

          <div class="p-5 space-y-6">
            <div class="text-[11px] text-slate-700"><span x-text="kota_ttd"></span>, <?= e(date('d F Y')) ?></div>
            <div class="py-10 text-center text-xs text-slate-400 border border-dashed border-slate-200 rounded-lg">
              [ Isi Surat Tugas, Tabel Personil, &amp; TTD QR Sekretaris ]
            </div>
          </div>

          <!-- Official PMI 2-line Footer -->
          <div class="px-4 py-3 border-t border-slate-100 text-left text-[9.5px] leading-snug text-slate-800">
            <div><span class="font-bold text-[#C81E1E]" x-text="judul"></span> <span x-text="alamat"></span></div>
            <div x-show="kontak" x-text="kontak"></div>
            <div x-show="footer" class="text-[8.5px] text-slate-400 mt-1" x-text="footer"></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
