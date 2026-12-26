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
    SELECT pp.id AS pp_id, p.nomor_surat, p.judul_kegiatan
    FROM penugasan_personil pp
    INNER JOIN penugasan p ON p.id = pp.penugasan_id
    WHERE pp.id = :ppid AND pp.user_id = :uid AND p.status_st IN ('TERBIT', 'SELESAI')
    LIMIT 1
");
$stmt->execute([':ppid' => $ppId, ':uid' => $userId]);
$task = $stmt->fetch();

if (!$task) {
    flash_set('error', 'Penugasan tidak ditemukan.');
    redirect(route_url('personil/penugasan'));
}

$stmtLap = $pdo->prepare("SELECT * FROM laporan_tugas WHERE penugasan_personil_id = :ppid LIMIT 1");
$stmtLap->execute([':ppid' => $ppId]);
$laporan = $stmtLap->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $ringkasan = trim((string) ($_POST['ringkasan_kegiatan'] ?? ''));
    $layanan   = max(0, (int) ($_POST['jumlah_layanan'] ?? 0));
    $kendala   = trim((string) ($_POST['kendala'] ?? ''));
    $saran     = trim((string) ($_POST['saran'] ?? ''));

    if ($ringkasan === '') {
        flash_set('error', 'Ringkasan kegiatan wajib diisi.');
        redirect(route_url('personil/laporan', ['pp_id' => $ppId]));
    }

    $pdo->beginTransaction();
    try {
        if ($laporan) {
            $pdo->prepare("
                UPDATE laporan_tugas
                SET ringkasan_kegiatan = :ring, jumlah_layanan = :jml, kendala = :ken, saran = :sar, status_laporan = 'MENUNGGU_VERIFIKASI'
                WHERE id = :id
            ")->execute([
                ':ring' => $ringkasan,
                ':jml'  => $layanan,
                ':ken'  => $kendala ?: null,
                ':sar'  => $saran ?: null,
                ':id'   => (int) $laporan['id'],
            ]);
            $laporanId = (int) $laporan['id'];
        } else {
            $pdo->prepare("
                INSERT INTO laporan_tugas (penugasan_personil_id, ringkasan_kegiatan, jumlah_layanan, kendala, saran, status_laporan)
                VALUES (:ppid, :ring, :jml, :ken, :sar, 'MENUNGGU_VERIFIKASI')
            ")->execute([
                ':ppid' => $ppId,
                ':ring' => $ringkasan,
                ':jml'  => $layanan,
                ':ken'  => $kendala ?: null,
                ':sar'  => $saran ?: null,
            ]);
            $laporanId = (int) $pdo->lastInsertId();
        }

        // Multi-foto dokumentasi terkompresi GD
        if (!empty($_FILES['fotos']['name'][0])) {
            $countFiles = count($_FILES['fotos']['name']);
            $stmtDok = $pdo->prepare("INSERT INTO laporan_dokumentasi (laporan_id, file_foto, keterangan) VALUES (:lid, :foto, :ket)");
            for ($i = 0; $i < $countFiles; $i++) {
                if (($_FILES['fotos']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    continue;
                }
                $single = [
                    'name'     => $_FILES['fotos']['name'][$i],
                    'type'     => $_FILES['fotos']['type'][$i],
                    'tmp_name' => $_FILES['fotos']['tmp_name'][$i],
                    'error'    => $_FILES['fotos']['error'][$i],
                    'size'     => $_FILES['fotos']['size'][$i],
                ];
                $up = upload_file($single, 'laporan', ['image/jpeg', 'image/png', 'image/webp'], 6291456, true, 1280, 75);
                if ($up['ok']) {
                    $stmtDok->execute([':lid' => $laporanId, ':foto' => $up['path'], ':ket' => 'Dokumentasi tugas']);
                }
            }
        }

        $pdo->commit();
        flash_set('success', 'Laporan tugas berhasil dikirim untuk diverifikasi Admin.');
    } catch (Throwable $e) {
        $pdo->rollBack();
        flash_set('error', 'Gagal menyimpan laporan: ' . $e->getMessage());
    }
    redirect(route_url('personil/laporan', ['pp_id' => $ppId]));
}

$fotos = [];
if ($laporan) {
    $sF = $pdo->prepare("SELECT * FROM laporan_dokumentasi WHERE laporan_id = :lid ORDER BY id DESC");
    $sF->execute([':lid' => (int) $laporan['id']]);
    $fotos = $sF->fetchAll();
}

$pageTitle = 'Laporan Tugas';
require BASE_PATH . '/templates/header_mobile.php';
?>
<div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
  <div class="text-xs font-mono text-slate-500"><?= e($task['nomor_surat']) ?></div>
  <h2 class="text-sm font-bold text-slate-900 mt-0.5"><?= e($task['judul_kegiatan']) ?></h2>
  <?php if ($laporan): ?>
    <div class="mt-2">
      <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold border <?= status_badge_class($laporan['status_laporan']) ?>"><?= e($laporan['status_laporan']) ?></span>
      <?php if (!empty($laporan['catatan_admin'])): ?>
        <p class="text-xs text-slate-600 mt-1">Catatan Admin: <?= e($laporan['catatan_admin']) ?></p>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<form method="POST" action="<?= e(route_url('personil/laporan', ['pp_id' => $ppId])) ?>" enctype="multipart/form-data" class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-3.5">
  <?= csrf_field() ?>
  <input type="hidden" name="pp_id" value="<?= $ppId ?>">

  <div>
    <label class="block text-xs font-semibold text-slate-700 mb-1">Ringkasan Kegiatan *</label>
    <textarea name="ringkasan_kegiatan" rows="4" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"><?= e($laporan['ringkasan_kegiatan'] ?? '') ?></textarea>
  </div>
  <div>
    <label class="block text-xs font-semibold text-slate-700 mb-1">Jumlah Penerima Layanan / Korban Terbantu</label>
    <input type="number" name="jumlah_layanan" min="0" value="<?= (int) ($laporan['jumlah_layanan'] ?? 0) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
  </div>
  <div>
    <label class="block text-xs font-semibold text-slate-700 mb-1">Kendala Lapangan</label>
    <textarea name="kendala" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"><?= e($laporan['kendala'] ?? '') ?></textarea>
  </div>
  <div>
    <label class="block text-xs font-semibold text-slate-700 mb-1">Saran / Rekomendasi</label>
    <textarea name="saran" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"><?= e($laporan['saran'] ?? '') ?></textarea>
  </div>
  <div>
    <label class="block text-xs font-semibold text-slate-700 mb-1">Upload Foto Dokumentasi (bisa lebih dari 1)</label>
    <input type="file" name="fotos[]" multiple accept="image/*" class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:bg-red-50 file:text-red-700 file:font-semibold">
  </div>

  <?php if ($fotos): ?>
    <div class="flex flex-wrap gap-2 pt-1">
      <?php foreach ($fotos as $f): ?>
        <img src="<?= e(url($f['file_foto'])) ?>" alt="Foto" class="w-16 h-16 rounded-xl object-cover border border-slate-200">
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <button type="submit" class="w-full py-3 rounded-xl bg-red-600 hover:bg-red-700 text-white text-sm font-semibold">Simpan &amp; Kirim Laporan</button>
</form>
<?php require BASE_PATH . '/templates/footer_mobile.php'; ?>
