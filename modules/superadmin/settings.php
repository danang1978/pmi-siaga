<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin']);
require_once BASE_PATH . '/helpers/whatsapp.php';
require_once BASE_PATH . '/helpers/upload.php';
$pdo = db();
$uid = (int) current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = (string) ($_POST['action'] ?? '');

    if ($act === 'upload_pmi_logo') {
        if (empty($_FILES['pmi_logo']) || ($_FILES['pmi_logo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            flash_set('error', 'Pilih file logo PMI terlebih dahulu.');
            redirect(route_url('superadmin/settings'));
        }
        $up = upload_file($_FILES['pmi_logo'], 'kop', ['image/png', 'image/jpeg', 'image/webp'], 3 * 1024 * 1024, false);
        if (!$up['ok']) {
            flash_set('error', 'Upload logo gagal: ' . $up['error']);
            redirect(route_url('superadmin/settings'));
        }
        $pdo->prepare("
            INSERT INTO system_settings (setting_key, setting_value, label, updated_by)
            VALUES ('pmi_logo_path', :val, 'Logo Resmi PMI (KTA & ID Card)', :by)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)
        ")->execute([':val' => $up['path'], ':by' => $uid]);
        audit_log('PMI_LOGO_UPDATED', 'system_settings', 'pmi_logo_path', 'Upload logo resmi PMI baru.');
        flash_set('success', 'Logo resmi PMI berhasil diperbarui untuk KTA & ID Card.');
        redirect(route_url('superadmin/settings'));
    }

    if ($act === 'reset_pmi_logo') {
        $pdo->prepare("DELETE FROM system_settings WHERE setting_key = 'pmi_logo_path'")->execute();
        audit_log('PMI_LOGO_RESET', 'system_settings', 'pmi_logo_path', 'Kembalikan logo PMI ke default.');
        flash_set('success', 'Logo PMI dikembalikan ke bawaan sistem.');
        redirect(route_url('superadmin/settings'));
    }

    if ($act === 'save_settings') {
        $settings = (array) ($_POST['settings'] ?? []);
        $stmt = $pdo->prepare("UPDATE system_settings SET setting_value = :val, updated_by = :by WHERE setting_key = :k");
        foreach ($settings as $k => $v) {
            $stmt->execute([':val' => trim((string) $v), ':by' => $uid, ':k' => (string) $k]);
        }
        audit_log('SYSTEM_SETTINGS_UPDATED', 'system_settings', null, 'Memperbarui konfigurasi sistem.');
        flash_set('success', 'Pengaturan sistem berhasil disimpan.');
        redirect(route_url('superadmin/settings'));
    }

    if ($act === 'test_wa') {
        $phone = trim((string) ($_POST['test_phone'] ?? ''));
        $msg   = trim((string) ($_POST['test_message'] ?? 'Uji koneksi WA Gateway SIM-SDM PMI Jawa Tengah.'));
        $res   = kirim_wa($phone, $msg);
        if (!empty($res['ok'])) {
            $note = !empty($res['simulated']) ? ' (Mode Simulasi: tercatat di storage/wa_dev.log)' : '';
            flash_set('success', 'Pesan uji WA berhasil diproses' . $note . '.');
        } else {
            flash_set('error', 'Gagal mengirim WA: ' . ($res['error'] ?? 'Unknown'));
        }
        redirect(route_url('superadmin/settings'));
    }
}

$rows = $pdo->query("SELECT * FROM system_settings ORDER BY setting_key ASC")->fetchAll();
$pageTitle = 'Pengaturan Sistem & WA Gateway';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
  <div class="bg-white rounded-xl border border-slate-200/90 p-6">
    <h2 class="text-sm font-bold text-[#011E41] mb-4">Konfigurasi Parameter Global</h2>
    <form method="POST" action="<?= e(route_url('superadmin/settings')) ?>" class="space-y-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_settings">
      <?php foreach ($rows as $r): if ($r['setting_key'] === 'pmi_logo_path') continue; ?>
        <div>
          <label class="block text-xs font-semibold text-[#011E41] mb-1"><?= e($r['label']) ?> <span class="font-mono text-[10px] text-slate-400">(<?= e($r['setting_key']) ?>)</span></label>
          <input type="text" name="settings[<?= e($r['setting_key']) ?>]" value="<?= e($r['setting_value'] ?? '') ?>"
                 class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      <?php endforeach; ?>
      <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-semibold">Simpan Pengaturan</button>
    </form>
  </div>

  <div class="space-y-6">
    <!-- Upload Logo Resmi PMI -->
    <div class="bg-white rounded-xl border border-slate-200/90 p-6 space-y-4">
      <div class="flex items-start justify-between gap-3">
        <div>
          <h2 class="text-sm font-bold text-[#011E41]">Logo Resmi PMI (KTA &amp; ID Card)</h2>
          <p class="text-xs text-slate-500 mt-0.5">Digunakan pada KTA, ID Card digital, dan cetak kartu seluruh anggota.</p>
        </div>
        <img src="<?= e(get_pmi_logo_url()) ?>" alt="Logo PMI Aktif" class="w-12 h-12 rounded-xl border border-slate-200 p-1 bg-white object-contain shrink-0">
      </div>
      <form method="POST" action="<?= e(route_url('superadmin/settings')) ?>" enctype="multipart/form-data" class="space-y-3">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="upload_pmi_logo">
        <input type="file" name="pmi_logo" accept="image/png,image/jpeg,image/webp" required
               class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-[#011E41] file:text-white file:font-semibold">
        <p class="text-[11px] text-slate-400">Disarankan format PNG transparan (maks. 3 MB).</p>
        <div class="flex items-center gap-2">
          <button type="submit" class="px-4 py-2 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-semibold">Upload Logo PMI</button>
        </div>
      </form>
      <?php if (get_system_setting('pmi_logo_path', '') !== ''): ?>
        <form method="POST" action="<?= e(route_url('superadmin/settings')) ?>" class="pt-2 border-t border-slate-100">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="reset_pmi_logo">
          <button type="submit" class="text-[11px] font-semibold text-slate-500 hover:text-[#EE2436]">Kembalikan ke Logo Default</button>
        </form>
      <?php endif; ?>
    </div>

    <div class="bg-white rounded-xl border border-slate-200/90 p-6 h-fit">
    <h2 class="text-sm font-bold text-[#011E41] mb-1">Uji Koneksi WhatsApp Gateway</h2>
    <p class="text-xs text-slate-500 mb-4">Endpoint aktif (.env): <code class="font-mono text-[#011E41]"><?= e((string) env_val('WA_GATEWAY_URL')) ?></code></p>
    <form method="POST" action="<?= e(route_url('superadmin/settings')) ?>" class="space-y-3.5">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="test_wa">
      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Nomor WhatsApp Tujuan</label>
        <input type="tel" name="test_phone" required placeholder="08xxxxxxxxxx" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm font-mono">
      </div>
      <div>
        <label class="block text-xs font-semibold text-[#011E41] mb-1">Isi Pesan Uji</label>
        <textarea name="test_message" rows="3" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">[SIM-SDM PMI] Uji koneksi WhatsApp Gateway berhasil.</textarea>
      </div>
      <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#011E41] hover:bg-[#10325A] text-white text-xs font-semibold">Kirim Pesan Uji</button>
    </form>
    </div>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
