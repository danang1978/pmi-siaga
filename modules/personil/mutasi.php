<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['personil']);
require_once BASE_PATH . '/helpers/upload.php';
require_once BASE_PATH . '/helpers/whatsapp.php';

$user   = current_user();
$userId = (int) $user['id'];
$pdo    = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $kabTujuan = (int) ($_POST['kabkota_tujuan_id'] ?? 0);
    $unitTuj   = (int) ($_POST['unit_tujuan_id'] ?? 0);
    $unsurTuj  = trim((string) ($_POST['unsur_tujuan'] ?? ''));
    $alasan    = trim((string) ($_POST['alasan'] ?? ''));

    if ($kabTujuan <= 0 || $kabTujuan === (int) $user['kabkota_id'] || $alasan === '') {
        flash_set('error', 'Pilih wilayah tujuan yang berbeda dari wilayah saat ini dan isi alasan mutasi.');
        redirect(route_url('personil/mutasi'));
    }

    if ($user['status_keanggotaan'] !== 'AKTIF') {
        flash_set('error', 'Hanya anggota berstatus AKTIF yang dapat mengajukan mutasi baru.');
        redirect(route_url('personil/mutasi'));
    }

    $buktiPath = null;
    if (!empty($_FILES['bukti_dokumen']['name'])) {
        $up = upload_file($_FILES['bukti_dokumen'], 'mutasi', ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], 5242880, false);
        if ($up['ok']) {
            $buktiPath = $up['path'];
        }
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare("
            INSERT INTO riwayat_mutasi (user_id, kabkota_asal_id, unit_asal_id, unsur_asal, kabkota_tujuan_id, unit_tujuan_id, unsur_tujuan, alasan, bukti_dokumen, status_mutasi)
            VALUES (:uid, :asal, :uasal, :unsur_asal, :tuj, :utuj, :unsur_tuj, :alasan, :bukti, 'PENGAJUAN')
        ")->execute([
            ':uid'        => $userId,
            ':asal'       => (int) $user['kabkota_id'],
            ':uasal'      => $user['unit_id'],
            ':unsur_asal' => $user['unsur_sdm'],
            ':tuj'        => $kabTujuan,
            ':utuj'       => $unitTuj > 0 ? $unitTuj : null,
            ':unsur_tuj'  => $unsurTuj ?: $user['unsur_sdm'],
            ':alasan'     => $alasan,
            ':bukti'      => $buktiPath,
        ]);

        $pdo->prepare("UPDATE users SET status_keanggotaan = 'PROSES_MUTASI' WHERE id = :uid")
            ->execute([':uid' => $userId]);
        $pdo->commit();

        $admAsal = $pdo->prepare("SELECT no_wa FROM users WHERE role = 'admin_kabkota' AND kabkota_id = :kab AND status_keanggotaan = 'AKTIF'");
        $admAsal->execute([':kab' => (int) $user['kabkota_id']]);
        foreach ($admAsal->fetchAll() as $a) {
            kirim_wa($a['no_wa'], "[SIM-SDM PMI] Pengajuan mutasi keluar dari {$user['nama_lengkap']} (MIS: " . ($user['nomor_mis'] ?: '-') . "). Silakan proses di panel Mutasi.");
        }

        flash_set('success', 'Pengajuan mutasi berhasil dikirim. Menunggu pelepasan dari Admin Daerah Asal.');
    } catch (Throwable $e) {
        $pdo->rollBack();
        flash_set('error', 'Gagal mengajukan mutasi: ' . $e->getMessage());
    }
    redirect(route_url('personil/mutasi'));
}

$wilayahLain = $pdo->prepare("SELECT id, nama_kabkota FROM wilayah_kabkota WHERE id <> :kab ORDER BY nama_kabkota ASC");
$wilayahLain->execute([':kab' => (int) $user['kabkota_id']]);
$regions = $wilayahLain->fetchAll();

$stmtHist = $pdo->prepare("
    SELECT m.*, wa.nama_kabkota AS asal, wt.nama_kabkota AS tujuan
    FROM riwayat_mutasi m
    LEFT JOIN wilayah_kabkota wa ON wa.id = m.kabkota_asal_id
    LEFT JOIN wilayah_kabkota wt ON wt.id = m.kabkota_tujuan_id
    WHERE m.user_id = :uid
    ORDER BY m.created_at DESC
");
$stmtHist->execute([':uid' => $userId]);
$history = $stmtHist->fetchAll();

$pageTitle = 'Pengajuan Mutasi Wilayah';
require BASE_PATH . '/templates/header_mobile.php';
?>
<?php if ($user['status_keanggotaan'] === 'AKTIF'): ?>
<form method="POST" action="<?= e(route_url('personil/mutasi')) ?>" enctype="multipart/form-data" class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-3.5">
  <?= csrf_field() ?>
  <div>
    <h2 class="text-sm font-bold text-[#011E41]">Ajukan Mutasi Antar PMI Kab/Kota</h2>
    <p class="text-[11px] text-slate-500 mt-0.5">Pengajuan mutasi akan diverifikasi &amp; diproses oleh Admin Daerah Asal dan Admin Daerah Tujuan.</p>
  </div>
  <div>
    <label class="block text-xs font-semibold text-slate-700 mb-1">PMI Kab/Kota Tujuan *</label>
    <select id="kabkota_tujuan_id" name="kabkota_tujuan_id" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
      <option value="">-- Pilih Kab/Kota Tujuan --</option>
      <?php foreach ($regions as $r): ?>
        <option value="<?= (int) $r['id'] ?>"><?= e($r['nama_kabkota']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label class="block text-xs font-semibold text-slate-700 mb-1">Unit Tujuan (Opsional)</label>
    <select id="unit_tujuan_id" name="unit_tujuan_id" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
      <option value="0">-- Pilih Kab/Kota Tujuan dulu --</option>
    </select>
  </div>
  <div>
    <label class="block text-xs font-semibold text-slate-700 mb-1">Unsur di Tempat Baru</label>
    <select name="unsur_tujuan" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
      <option value="">-- Tetap (<?= e(unsur_label($user['unsur_sdm'])) ?>) --</option>
      <?php foreach (['PMR_MULA','PMR_MADYA','PMR_WIRA','KSR_PT','KSR_MARKAS','TSR','PEGAWAI','PENGURUS'] as $uo): ?>
        <option value="<?= $uo ?>"><?= e(unsur_label($uo)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label class="block text-xs font-semibold text-slate-700 mb-1">Alasan Mutasi *</label>
    <textarea name="alasan" rows="2" required placeholder="Misal: Pindah domisili / kuliah / kerja..." class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
  </div>
  <div>
    <label class="block text-xs font-semibold text-slate-700 mb-1">Surat Pengantar / Bukti (Opsional)</label>
    <input type="file" name="bukti_dokumen" accept=".jpg,.jpeg,.png,.pdf" class="w-full text-xs text-slate-600">
  </div>
  <button type="submit" class="w-full py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white text-sm font-semibold">Kirim Pengajuan Mutasi</button>
</form>
<script>
document.getElementById('kabkota_tujuan_id').addEventListener('change', async function () {
  const unitEl = document.getElementById('unit_tujuan_id');
  if (!this.value) {
    unitEl.innerHTML = '<option value="0">-- Pilih Kab/Kota Tujuan dulu --</option>';
    return;
  }
  const res = await fetch('<?= e(url('index.php')) ?>?r=api/units&kabkota_id=' + encodeURIComponent(this.value));
  const rows = await res.json();
  unitEl.innerHTML = '<option value="0">-- Pilih Unit Tujuan (Opsional) --</option>';
  rows.forEach(function (u) {
    const opt = document.createElement('option');
    opt.value = u.id;
    opt.textContent = u.nama_unit;
    unitEl.appendChild(opt);
  });
});
</script>
<?php endif; ?>

<div class="space-y-3">
  <h3 class="text-sm font-bold text-slate-900">Riwayat &amp; Status Mutasi</h3>
  <?php if (!$history): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-6 text-center text-xs text-slate-400">Belum ada pengajuan mutasi.</div>
  <?php endif; ?>
  <?php foreach ($history as $h): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-1.5">
      <div class="flex items-center justify-between">
        <span class="text-xs font-bold text-slate-800"><?= e($h['asal']) ?> &rarr; <?= e($h['tujuan']) ?></span>
        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold border <?= status_badge_class($h['status_mutasi']) ?>"><?= e($h['status_mutasi']) ?></span>
      </div>
      <div class="text-xs text-slate-600"><?= e($h['alasan']) ?></div>
      <div class="text-[11px] text-slate-400">Diajukan: <?= e($h['created_at']) ?></div>
    </div>
  <?php endforeach; ?>
</div>
<?php require BASE_PATH . '/templates/footer_mobile.php'; ?>
