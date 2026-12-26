<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['personil']);
require_once BASE_PATH . '/helpers/upload.php';

$user      = current_user();
$userId    = (int) $user['id'];
$kabkotaId = current_kabkota_id();
$pdo       = db();

$allowedKategori = ['KEGIATAN', 'KEBENCANAAN', 'DONOR_DARAH', 'DIKLAT', 'LAINNYA'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = (string) ($_POST['action'] ?? '');

    if ($act === 'add_berita') {
        $judul    = trim((string) ($_POST['judul'] ?? ''));
        $kategori = trim((string) ($_POST['kategori'] ?? 'KEGIATAN'));
        $tanggal  = trim((string) ($_POST['tanggal_kegiatan'] ?? date('Y-m-d')));
        $lokasi   = trim((string) ($_POST['lokasi'] ?? ''));
        $isi      = trim((string) ($_POST['isi_berita'] ?? ''));

        if ($judul === '' || $isi === '' || $tanggal === '') {
            flash_set('error', 'Judul, tanggal kegiatan, dan isi berita wajib diisi.');
            redirect(route_url('personil/berita'));
        }
        if (!in_array($kategori, $allowedKategori, true)) {
            $kategori = 'KEGIATAN';
        }

        $fotoPath = null;
        if (!empty($_FILES['foto_utama']['name'])) {
            $up = upload_file($_FILES['foto_utama'], 'berita', ['image/jpeg', 'image/png', 'image/webp'], 5242880, true, 1200, 80);
            if (!$up['ok']) {
                flash_set('error', 'Foto Berita: ' . $up['error']);
                redirect(route_url('personil/berita'));
            }
            $fotoPath = $up['path'];
        }

        try {
            $pdo->prepare("
                INSERT INTO berita_kegiatan (user_id, kabkota_id, judul, kategori, tanggal_kegiatan, lokasi, isi_berita, foto_utama, status_berita)
                VALUES (:uid, :kab, :jdl, :kat, :tgl, :lok, :isi, :foto, 'MENUNGGU_VERIFIKASI')
            ")->execute([
                ':uid'  => $userId,
                ':kab'  => $kabkotaId ?: null,
                ':jdl'  => mb_substr($judul, 0, 200),
                ':kat'  => $kategori,
                ':tgl'  => $tanggal,
                ':lok'  => $lokasi !== '' ? mb_substr($lokasi, 0, 160) : null,
                ':isi'  => $isi,
                ':foto' => $fotoPath,
            ]);
            audit_log('PERSONIL_BERITA_SUBMITTED', 'berita_kegiatan', (string) $pdo->lastInsertId(), "Usulan berita: {$judul}");
            flash_set('success', 'Berita kegiatan berhasil dikirim dan menunggu verifikasi Admin.');
        } catch (Throwable $e) {
            flash_set('error', 'Gagal menyimpan berita (pastikan migrasi database sudah dijalankan).');
        }
        redirect(route_url('personil/berita'));
    }

    if ($act === 'delete_berita') {
        $bid = (int) ($_POST['berita_id'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM berita_kegiatan WHERE id = :bid AND user_id = :uid AND status_berita <> 'TERBIT'")
                ->execute([':bid' => $bid, ':uid' => $userId]);
            flash_set('success', 'Usulan berita dihapus.');
        } catch (Throwable $e) {
            flash_set('error', 'Gagal menghapus usulan berita.');
        }
        redirect(route_url('personil/berita'));
    }
}

$published = [];
$myList    = [];
try {
    $stmtPub = $pdo->prepare("
        SELECT b.*, p.nama_lengkap AS penulis, w.nama_kabkota
        FROM berita_kegiatan b
        INNER JOIN users u ON u.id = b.user_id
        LEFT JOIN profil_detail p ON p.user_id = u.id
        LEFT JOIN wilayah_kabkota w ON w.id = b.kabkota_id
        WHERE b.status_berita = 'TERBIT' AND (b.kabkota_id IS NULL OR b.kabkota_id = :kab)
        ORDER BY b.tanggal_kegiatan DESC, b.id DESC
        LIMIT 25
    ");
    $stmtPub->execute([':kab' => (int) ($kabkotaId ?? 0)]);
    $published = $stmtPub->fetchAll();

    $stmtMy = $pdo->prepare("
        SELECT b.*, w.nama_kabkota
        FROM berita_kegiatan b
        LEFT JOIN wilayah_kabkota w ON w.id = b.kabkota_id
        WHERE b.user_id = :uid
        ORDER BY b.created_at DESC
    ");
    $stmtMy->execute([':uid' => $userId]);
    $myList = $stmtMy->fetchAll();
} catch (Throwable $e) {
}

$pageTitle = 'Berita Kegiatan';
require BASE_PATH . '/templates/header_mobile.php';
?>
<div x-data="{ tab: 'terbit', openForm: false }" class="space-y-4">
  <!-- Header & Tombol Input Berita -->
  <div class="bg-white rounded-2xl border border-slate-200 border-t-[3px] border-t-[#EE2436] p-4 shadow-sm space-y-3">
    <div class="flex items-center justify-between gap-2">
      <div>
        <h2 class="text-sm font-bold text-[#011E41]">Berita &amp; Laporan Kegiatan</h2>
        <p class="text-[11px] text-slate-500">Kirim liputan kegiatan relawan untuk diverifikasi &amp; diterbitkan Admin.</p>
      </div>
      <button type="button" @click="openForm = !openForm"
              class="px-3 py-2 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-bold shrink-0 transition">
        <span x-text="openForm ? 'Tutup' : '+ Tulis Berita'"></span>
      </button>
    </div>

    <form x-show="openForm" x-transition style="display:none;" method="POST" action="<?= e(route_url('personil/berita')) ?>" enctype="multipart/form-data"
          class="pt-3 border-t border-slate-200 space-y-3 text-xs">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_berita">
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Judul Berita *</label>
        <input type="text" name="judul" required placeholder="Contoh: Aksi Donor Darah & Pemeriksaan Gratis..." class="w-full px-3 py-2 rounded-xl border border-slate-300">
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="block font-semibold text-[#011E41] mb-1">Kategori</label>
          <select name="kategori" class="w-full px-2.5 py-2 rounded-xl border border-slate-300 bg-white">
            <option value="KEGIATAN">Kegiatan Umum</option>
            <option value="KEBENCANAAN">Kebencanaan</option>
            <option value="DONOR_DARAH">Donor Darah</option>
            <option value="DIKLAT">Diklat / Pelatihan</option>
            <option value="LAINNYA">Lainnya</option>
          </select>
        </div>
        <div>
          <label class="block font-semibold text-[#011E41] mb-1">Tanggal Kegiatan *</label>
          <input type="date" name="tanggal_kegiatan" required value="<?= e(date('Y-m-d')) ?>" class="w-full px-2.5 py-2 rounded-xl border border-slate-300">
        </div>
      </div>
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Lokasi Kegiatan</label>
        <input type="text" name="lokasi" placeholder="Kecamatan / Posko / Sekolah..." class="w-full px-3 py-2 rounded-xl border border-slate-300">
      </div>
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Isi Berita / Kronologi Singkat *</label>
        <textarea name="isi_berita" rows="4" required placeholder="Tuliskan 5W+1H kegiatan..." class="w-full px-3 py-2 rounded-xl border border-slate-300"></textarea>
      </div>
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Foto Dokumentasi (JPG/PNG/WEBP, maks 5MB)</label>
        <input type="file" name="foto_utama" accept="image/jpeg,image/png,image/webp"
               class="w-full text-[11px] text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-rose-50 file:text-[#EE2436] file:font-semibold">
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-[#011E41] hover:bg-[#10325A] text-white font-bold transition">
        Kirim Berita untuk Verifikasi Admin
      </button>
    </form>
  </div>

  <!-- Tab Switcher -->
  <div class="grid grid-cols-2 gap-2 bg-white p-1.5 rounded-xl border border-slate-200 text-xs font-bold">
    <button type="button" @click="tab = 'terbit'"
            :class="tab === 'terbit' ? 'bg-[#011E41] text-white' : 'text-slate-600'"
            class="py-2 rounded-lg transition">
      Berita Terbit (<?= count($published) ?>)
    </button>
    <button type="button" @click="tab = 'saya'"
            :class="tab === 'saya' ? 'bg-[#EE2436] text-white' : 'text-slate-600'"
            class="py-2 rounded-lg transition">
      Kiriman Saya (<?= count($myList) ?>)
    </button>
  </div>

  <!-- Daftar Berita Terbit -->
  <div x-show="tab === 'terbit'" class="space-y-3">
    <?php if (!$published): ?>
      <div class="bg-white rounded-2xl border border-slate-200 p-6 text-center text-xs text-slate-400">
        Belum ada berita yang diterbitkan.
      </div>
    <?php endif; ?>
    <?php foreach ($published as $b): ?>
      <article class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
        <?php if (!empty($b['foto_utama'])): ?>
          <img src="<?= e(url($b['foto_utama'])) ?>" alt="<?= e($b['judul']) ?>" class="w-full h-40 object-cover">
        <?php endif; ?>
        <div class="p-4 space-y-1.5">
          <div class="flex items-center justify-between gap-2 text-[10px]">
            <span class="px-2 py-0.5 rounded-full bg-rose-50 text-[#EE2436] font-bold"><?= e($b['kategori']) ?></span>
            <span class="text-slate-500"><?= e(format_tanggal_id($b['tanggal_kegiatan'])) ?></span>
          </div>
          <h3 class="text-sm font-bold text-[#011E41] leading-snug"><?= e($b['judul']) ?></h3>
          <p class="text-xs text-slate-600 leading-relaxed"><?= nl2br(e($b['isi_berita'])) ?></p>
          <div class="pt-2 border-t border-slate-100 text-[10px] text-slate-400 flex justify-between">
            <span>Oleh: <?= e($b['penulis'] ?: 'Relawan PMI') ?></span>
            <span><?= e($b['lokasi'] ?: ($b['nama_kabkota'] ?? 'PMI Jateng')) ?></span>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>

  <!-- Daftar Kiriman Saya -->
  <div x-show="tab === 'saya'" style="display:none;" class="space-y-3">
    <?php if (!$myList): ?>
      <div class="bg-white rounded-2xl border border-slate-200 p-6 text-center text-xs text-slate-400">
        Anda belum pernah mengirim berita kegiatan.
      </div>
    <?php endif; ?>
    <?php foreach ($myList as $b):
        $st = (string) $b['status_berita'];
        $stCls = match ($st) {
            'TERBIT'  => 'bg-emerald-50 text-emerald-700',
            'REVISI'  => 'bg-amber-50 text-amber-800',
            'DITOLAK' => 'bg-rose-50 text-rose-700',
            default   => 'bg-sky-50 text-sky-700',
        };
    ?>
      <div class="bg-white rounded-2xl border border-slate-200 p-4 space-y-2 text-xs">
        <div class="flex items-start justify-between gap-2">
          <div>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $stCls ?>"><?= e($st) ?></span>
            <h3 class="font-bold text-[#011E41] mt-1"><?= e($b['judul']) ?></h3>
            <div class="text-[11px] text-slate-500"><?= e(format_tanggal_id($b['tanggal_kegiatan'])) ?> &bull; <?= e($b['kategori']) ?></div>
          </div>
          <?php if ($st !== 'TERBIT'): ?>
            <form method="POST" action="<?= e(route_url('personil/berita')) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete_berita">
              <input type="hidden" name="berita_id" value="<?= (int) $b['id'] ?>">
              <button type="submit" class="text-[11px] font-semibold text-[#EE2436]">Hapus</button>
            </form>
          <?php endif; ?>
        </div>
        <?php if (!empty($b['catatan_admin'])): ?>
          <div class="px-3 py-2 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-[11px]">
            <strong>Catatan Admin:</strong> <?= e($b['catatan_admin']) ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_mobile.php'; ?>
