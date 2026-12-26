<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_login();
require_once BASE_PATH . '/helpers/upload.php';

$user      = current_user();
$userId    = (int) $user['id'];
$role      = (string) current_role();
$kabkotaId = current_kabkota_id();
$pdo       = db();

$allowedKat  = ['BUG_ERROR', 'MASUKAN_FITUR', 'TAMPILAN_UI', 'PERFORMA', 'LAINNYA'];
$allowedPrio = ['RENDAH', 'SEDANG', 'TINGGI'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = (string) ($_POST['action'] ?? '');

    if ($act === 'submit_feedback') {
        $kategori  = trim((string) ($_POST['kategori'] ?? 'BUG_ERROR'));
        $prioritas = trim((string) ($_POST['prioritas'] ?? 'SEDANG'));
        $judul     = trim((string) ($_POST['judul'] ?? ''));
        $halaman   = trim((string) ($_POST['halaman_url'] ?? ''));
        $deskripsi = trim((string) ($_POST['deskripsi'] ?? ''));

        if ($judul === '' || $deskripsi === '') {
            flash_set('error', 'Judul dan deskripsi kendala/masukan wajib diisi.');
            redirect(route_url('feedback/index'));
        }
        if (!in_array($kategori, $allowedKat, true)) $kategori = 'BUG_ERROR';
        if (!in_array($prioritas, $allowedPrio, true)) $prioritas = 'SEDANG';

        $fotoPath = null;
        if (!empty($_FILES['lampiran_foto']['name'])) {
            $up = upload_file($_FILES['lampiran_foto'], 'feedback', ['image/jpeg', 'image/png', 'image/webp'], 5242880, true, 1280, 80);
            if (!$up['ok']) {
                flash_set('error', 'Screenshot: ' . $up['error']);
                redirect(route_url('feedback/index'));
            }
            $fotoPath = $up['path'];
        }

        try {
            $pdo->prepare("
                INSERT INTO laporan_developer (user_id, role_pelapor, kabkota_id, kategori, prioritas, judul, halaman_url, deskripsi, lampiran_foto, status_tiket)
                VALUES (:uid, :role, :kab, :kat, :prio, :jdl, :hal, :desk, :foto, 'BARU')
            ")->execute([
                ':uid'  => $userId,
                ':role' => $role,
                ':kab'  => $kabkotaId ?: null,
                ':kat'  => $kategori,
                ':prio' => $prioritas,
                ':jdl'  => mb_substr($judul, 0, 200),
                ':hal'  => $halaman !== '' ? mb_substr($halaman, 0, 255) : null,
                ':desk' => $deskripsi,
                ':foto' => $fotoPath,
            ]);
            audit_log('FEEDBACK_SUBMITTED', 'laporan_developer', (string) $pdo->lastInsertId(), "Laporan ke developer: {$judul}");
            flash_set('success', 'Laporan masukan/kendala berhasil dikirim ke Developer & Superadmin.');
        } catch (Throwable $e) {
            flash_set('error', 'Gagal mengirim laporan (pastikan sync_all_migrations.sql sudah dijalankan).');
        }
        redirect(route_url('feedback/index'));
    }
}

$myTickets = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM laporan_developer WHERE user_id = :uid ORDER BY created_at DESC");
    $stmt->execute([':uid' => $userId]);
    $myTickets = $stmt->fetchAll();
} catch (Throwable $e) {
}

$isMobile  = ($role === 'personil');
$pageTitle = 'Masukan & Lapor Kendala ke Developer';
require BASE_PATH . ($isMobile ? '/templates/header_mobile.php' : '/templates/header_admin.php');
?>
<div class="<?= $isMobile ? 'space-y-4' : 'max-w-4xl mx-auto space-y-6' ?>">
  <div class="bg-white rounded-2xl border border-slate-200 border-t-[3px] border-t-[#EE2436] p-5 shadow-xs space-y-4">
    <div>
      <h2 class="text-sm font-bold text-[#011E41]">Kirim Masukan atau Laporkan Kendala ke Developer</h2>
      <p class="text-xs text-slate-500 mt-0.5">Laporan Anda akan masuk langsung ke panel Superadmin untuk ditindaklanjuti.</p>
    </div>

    <form method="POST" action="<?= e(route_url('feedback/index')) ?>" enctype="multipart/form-data" class="space-y-3.5 text-xs">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="submit_feedback">

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="block font-semibold text-[#011E41] mb-1">Kategori</label>
          <select name="kategori" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white">
            <option value="BUG_ERROR">Bug / Error Sistem</option>
            <option value="MASUKAN_FITUR">Masukan / Usulan Fitur</option>
            <option value="TAMPILAN_UI">Tampilan / UI Mobile &amp; Desktop</option>
            <option value="PERFORMA">Kecepatan / Performa</option>
            <option value="LAINNYA">Lainnya</option>
          </select>
        </div>
        <div>
          <label class="block font-semibold text-[#011E41] mb-1">Prioritas</label>
          <select name="prioritas" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-white">
            <option value="SEDANG">Sedang</option>
            <option value="TINGGI">Tinggi (Menghambat Pekerjaan)</option>
            <option value="RENDAH">Rendah (Saran Ringan)</option>
          </select>
        </div>
      </div>

      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Judul Kendala / Masukan *</label>
        <input type="text" name="judul" required placeholder="Contoh: Tombol cetak PDF tidak merespon di halaman..." class="w-full px-3 py-2.5 rounded-xl border border-slate-300">
      </div>

      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Menu / Halaman Terkait (Opsional)</label>
        <input type="text" name="halaman_url" placeholder="Contoh: Surat Tugas / Profil / Verifikasi" class="w-full px-3 py-2.5 rounded-xl border border-slate-300">
      </div>

      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Deskripsi Lengkap *</label>
        <textarea name="deskripsi" rows="4" required placeholder="Jelaskan kronologi kendala atau detail masukan Anda..." class="w-full px-3 py-2.5 rounded-xl border border-slate-300"></textarea>
      </div>

      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Screenshot / Lampiran Gambar (Opsional, maks 5MB)</label>
        <input type="file" name="lampiran_foto" accept="image/jpeg,image/png,image/webp"
               class="w-full text-[11px] text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-rose-50 file:text-[#EE2436] file:font-semibold">
      </div>

      <button type="submit" class="w-full sm:w-auto px-6 py-2.5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white font-bold transition">
        Kirim Laporan ke Developer
      </button>
    </form>
  </div>

  <!-- Riwayat Laporan Saya -->
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs space-y-3">
    <h3 class="text-xs font-bold uppercase tracking-wider text-[#011E41]">Riwayat Laporan Saya (<?= count($myTickets) ?>)</h3>
    <?php if (!$myTickets): ?>
      <p class="text-xs text-slate-400">Belum ada laporan yang dikirim.</p>
    <?php else: ?>
      <div class="divide-y divide-slate-100 space-y-3">
        <?php foreach ($myTickets as $t):
            $st = (string) $t['status_tiket'];
            $stCls = match ($st) {
                'SELESAI'  => 'bg-emerald-100 text-emerald-800',
                'DIPROSES' => 'bg-amber-100 text-amber-800',
                'DITOLAK'  => 'bg-rose-100 text-rose-800',
                default    => 'bg-sky-100 text-sky-800',
            };
        ?>
          <div class="pt-3 first:pt-0 text-xs space-y-1.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="flex items-center gap-1.5">
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $stCls ?>"><?= e($st) ?></span>
                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-semibold"><?= e($t['kategori']) ?></span>
                <span class="text-[10px] font-bold text-[#EE2436]"><?= e($t['prioritas']) ?></span>
              </div>
              <span class="text-[10px] text-slate-400"><?= e($t['created_at']) ?></span>
            </div>
            <div class="font-bold text-[#011E41]"><?= e($t['judul']) ?></div>
            <p class="text-slate-600"><?= nl2br(e($t['deskripsi'])) ?></p>
            <?php if (!empty($t['tanggapan_developer'])): ?>
              <div class="px-3 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-[11px]">
                <strong>Tanggapan Developer:</strong> <?= nl2br(e($t['tanggapan_developer'])) ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php require BASE_PATH . ($isMobile ? '/templates/footer_mobile.php' : '/templates/footer_admin.php'); ?>
