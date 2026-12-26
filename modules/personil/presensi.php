<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['personil']);
require_once BASE_PATH . '/helpers/upload.php';

$userId = (int) current_user()['id'];
$ppId   = (int) ($_GET['pp_id'] ?? $_POST['pp_id'] ?? 0);
$pdo    = db();

$stmt = $pdo->prepare("
    SELECT pp.id AS pp_id, pp.peran_dalam_tugas, p.*, pr.*
    FROM penugasan_personil pp
    INNER JOIN penugasan p ON p.id = pp.penugasan_id
    LEFT JOIN presensi_tugas pr ON pr.penugasan_personil_id = pp.id
    WHERE pp.id = :ppid AND pp.user_id = :uid AND p.status_st IN ('TERBIT', 'SELESAI')
    LIMIT 1
");
$stmt->execute([':ppid' => $ppId, ':uid' => $userId]);
$task = $stmt->fetch();

if (!$task) {
    flash_set('error', 'Penugasan tidak ditemukan.');
    redirect(route_url('personil/penugasan'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $mode = (string) ($_POST['mode'] ?? 'checkin');
    $lat  = trim((string) ($_POST['lat'] ?? ''));
    $lng  = trim((string) ($_POST['lng'] ?? ''));

    if ($lat === '' || $lng === '' || !is_numeric($lat) || !is_numeric($lng)) {
        flash_set('error', 'Koordinat GPS belum didapatkan. Izinkan akses lokasi pada browser.');
        redirect(route_url('personil/presensi', ['pp_id' => $ppId]));
    }

    if (empty($_FILES['foto']['name'])) {
        flash_set('error', 'Swafoto kamera wajib diambil.');
        redirect(route_url('personil/presensi', ['pp_id' => $ppId]));
    }

    $up = upload_file($_FILES['foto'], 'presensi', ['image/jpeg', 'image/png', 'image/webp'], 6291456, true, 1024, 75);
    if (!$up['ok']) {
        flash_set('error', $up['error']);
        redirect(route_url('personil/presensi', ['pp_id' => $ppId]));
    }

    $validasiJarak = 'TANPA_KOORDINAT';

    if ($mode === 'checkin' && empty($task['waktu_checkin'])) {
        $ins = $pdo->prepare("
            INSERT INTO presensi_tugas (penugasan_personil_id, waktu_checkin, lat_checkin, lng_checkin, foto_checkin, validasi_jarak)
            VALUES (:ppid, NOW(), :lat, :lng, :foto, :vj)
            ON DUPLICATE KEY UPDATE waktu_checkin = NOW(), lat_checkin = VALUES(lat_checkin), lng_checkin = VALUES(lng_checkin), foto_checkin = VALUES(foto_checkin), validasi_jarak = VALUES(validasi_jarak)
        ");
        $ins->execute([
            ':ppid' => $ppId,
            ':lat'  => (float) $lat,
            ':lng'  => (float) $lng,
            ':foto' => $up['path'],
            ':vj'   => $validasiJarak,
        ]);
        flash_set('success', 'Check-In &amp; koordinat GPS berhasil dicatat.');
    } elseif ($mode === 'checkout' && !empty($task['waktu_checkin']) && empty($task['waktu_checkout'])) {
        $upd = $pdo->prepare("
            UPDATE presensi_tugas
            SET waktu_checkout = NOW(), lat_checkout = :lat, lng_checkout = :lng, foto_checkout = :foto
            WHERE penugasan_personil_id = :ppid
        ");
        $upd->execute([
            ':lat'  => (float) $lat,
            ':lng'  => (float) $lng,
            ':foto' => $up['path'],
            ':ppid' => $ppId,
        ]);
        flash_set('success', 'Check-Out berhasil dicatat.');
    }

    redirect(route_url('personil/presensi', ['pp_id' => $ppId]));
}

$pageTitle = 'Presensi Lapangan';
require BASE_PATH . '/templates/header_mobile.php';
?>
<div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
  <div class="text-xs font-mono text-slate-500"><?= e($task['nomor_surat']) ?></div>
  <h2 class="text-sm font-bold text-slate-900 mt-0.5"><?= e($task['judul_kegiatan']) ?></h2>
  <div class="text-xs text-slate-500 mt-1"><?= e($task['lokasi_nama']) ?></div>
</div>

<?php if (!empty($task['waktu_checkin'])): ?>
  <div class="bg-emerald-50 border border-emerald-200 rounded-2xl p-4 text-xs space-y-1">
    <div class="font-bold text-emerald-900">Check-In Tercatat</div>
    <div class="text-emerald-700">Waktu: <?= e($task['waktu_checkin']) ?></div>
    <?php if ($task['lat_checkin'] !== null && $task['lng_checkin'] !== null): ?>
      <div class="text-emerald-700 font-mono text-[11px]">Koordinat: <?= e($task['lat_checkin']) ?>, <?= e($task['lng_checkin']) ?></div>
    <?php endif; ?>
    <?php if (!empty($task['waktu_checkout'])): ?>
      <div class="font-bold text-emerald-900 pt-2">Check-Out Tercatat</div>
      <div class="text-emerald-700">Waktu: <?= e($task['waktu_checkout']) ?></div>
      <?php if ($task['lat_checkout'] !== null && $task['lng_checkout'] !== null): ?>
        <div class="text-emerald-700 font-mono text-[11px]">Koordinat: <?= e($task['lat_checkout']) ?>, <?= e($task['lng_checkout']) ?></div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if (empty($task['waktu_checkin']) || empty($task['waktu_checkout'])): ?>
  <?php $nextMode = empty($task['waktu_checkin']) ? 'checkin' : 'checkout'; ?>
  <form method="POST" action="<?= e(route_url('personil/presensi', ['pp_id' => $ppId])) ?>" enctype="multipart/form-data" class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-4">
    <?= csrf_field() ?>
    <input type="hidden" name="pp_id" value="<?= $ppId ?>">
    <input type="hidden" name="mode" value="<?= $nextMode ?>">
    <input type="hidden" id="lat" name="lat">
    <input type="hidden" id="lng" name="lng">

    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
      <div class="font-semibold text-slate-700 mb-1">Status Lokasi GPS</div>
      <div id="gps-status" class="text-amber-600 font-medium">Mengambil koordinat GPS...</div>
      <button type="button" id="btn-refresh-gps" class="mt-2 px-3 py-1 rounded-lg bg-slate-200 text-slate-700 font-semibold text-[11px]">Perbarui Lokasi GPS</button>
    </div>

    <div>
      <label class="block text-xs font-semibold text-slate-700 mb-1.5">Swafoto Lapangan (Kamera) *</label>
      <input type="file" name="foto" required accept="image/*" capture="user"
             class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:bg-red-50 file:text-red-700 file:font-semibold">
    </div>

    <button type="submit" id="btn-submit" disabled class="w-full py-3 rounded-xl bg-red-600 disabled:bg-slate-300 text-white text-sm font-semibold">
      <?= $nextMode === 'checkin' ? 'Kirim Check-In Sekarang' : 'Kirim Check-Out Sekarang' ?>
    </button>
  </form>

  <script>
  (function () {
    const statusEl = document.getElementById('gps-status');
    const latEl = document.getElementById('lat');
    const lngEl = document.getElementById('lng');
    const btnSubmit = document.getElementById('btn-submit');
    const btnRefresh = document.getElementById('btn-refresh-gps');

    function fetchGps() {
      if (!navigator.geolocation) {
        statusEl.textContent = 'Browser tidak mendukung Geolocation.';
        return;
      }
      statusEl.textContent = 'Mengambil koordinat GPS...';
      navigator.geolocation.getCurrentPosition(function (pos) {
        latEl.value = pos.coords.latitude.toFixed(7);
        lngEl.value = pos.coords.longitude.toFixed(7);
        statusEl.className = 'text-emerald-700 font-semibold';
        statusEl.textContent = 'GPS Terkunci: ' + latEl.value + ', ' + lngEl.value;
        btnSubmit.disabled = false;
      }, function (err) {
        statusEl.className = 'text-rose-600 font-medium';
        statusEl.textContent = 'Gagal mengambil GPS (' + err.message + '). Pastikan izin lokasi aktif.';
      }, { enableHighAccuracy: true, timeout: 10000 });
    }

    btnRefresh.addEventListener('click', fetchGps);
    fetchGps();
  })();
  </script>
<?php endif; ?>
<?php require BASE_PATH . '/templates/footer_mobile.php'; ?>
