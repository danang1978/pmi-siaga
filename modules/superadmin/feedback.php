<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin']);
$pdo     = db();
$adminId = (int) current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = (string) ($_POST['action'] ?? '');
    $tid = (int) ($_POST['ticket_id'] ?? 0);

    if ($act === 'update_ticket') {
        $status    = (string) ($_POST['status_tiket'] ?? 'DIPROSES');
        $tanggapan = trim((string) ($_POST['tanggapan_developer'] ?? ''));
        if (!in_array($status, ['BARU', 'DIPROSES', 'SELESAI', 'DITOLAK'], true)) {
            $status = 'DIPROSES';
        }
        $pdo->prepare("
            UPDATE laporan_developer
            SET status_tiket = :st, tanggapan_developer = :tang, handled_by = :by, handled_at = NOW()
            WHERE id = :id
        ")->execute([
            ':st'   => $status,
            ':tang' => $tanggapan !== '' ? $tanggapan : null,
            ':by'   => $adminId,
            ':id'   => $tid,
        ]);
        audit_log('DEV_TICKET_UPDATED', 'laporan_developer', (string) $tid, "Update tiket #{$tid} -> {$status}");
        flash_set('success', "Tiket #{$tid} diperbarui ke status {$status}.");
        redirect(route_url('superadmin/feedback'));
    }

    if ($act === 'delete_ticket') {
        $pdo->prepare("DELETE FROM laporan_developer WHERE id = :id")->execute([':id' => $tid]);
        audit_log('DEV_TICKET_DELETED', 'laporan_developer', (string) $tid, "Hapus tiket #{$tid}");
        flash_set('success', "Tiket #{$tid} dihapus.");
        redirect(route_url('superadmin/feedback'));
    }
}

$statusFilter = trim((string) ($_GET['status'] ?? ''));
$katFilter    = trim((string) ($_GET['kategori'] ?? ''));
$prioFilter   = trim((string) ($_GET['prioritas'] ?? ''));

$where  = ['1=1'];
$params = [];
if ($statusFilter !== '' && in_array($statusFilter, ['BARU', 'DIPROSES', 'SELESAI', 'DITOLAK'], true)) {
    $where[] = 'l.status_tiket = :st';
    $params[':st'] = $statusFilter;
}
if ($katFilter !== '' && in_array($katFilter, ['BUG_ERROR', 'MASUKAN_FITUR', 'TAMPILAN_UI', 'PERFORMA', 'LAINNYA'], true)) {
    $where[] = 'l.kategori = :kat';
    $params[':kat'] = $katFilter;
}
if ($prioFilter !== '' && in_array($prioFilter, ['RENDAH', 'SEDANG', 'TINGGI'], true)) {
    $where[] = 'l.prioritas = :prio';
    $params[':prio'] = $prioFilter;
}

$kpi = ['baru' => 0, 'diproses' => 0, 'selesai' => 0, 'total' => 0];
$rows = [];
try {
    $kpi = $pdo->query("
        SELECT
            SUM(CASE WHEN status_tiket = 'BARU' THEN 1 ELSE 0 END) AS baru,
            SUM(CASE WHEN status_tiket = 'DIPROSES' THEN 1 ELSE 0 END) AS diproses,
            SUM(CASE WHEN status_tiket = 'SELESAI' THEN 1 ELSE 0 END) AS selesai,
            COUNT(*) AS total
        FROM laporan_developer
    ")->fetch() ?: $kpi;

    $stmt = $pdo->prepare("
        SELECT l.*, p.nama_lengkap AS pelapor_nama, u.nik, u.no_wa, w.nama_kabkota
        FROM laporan_developer l
        INNER JOIN users u ON u.id = l.user_id
        LEFT JOIN profil_detail p ON p.user_id = u.id
        LEFT JOIN wilayah_kabkota w ON w.id = l.kabkota_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY FIELD(l.status_tiket, 'BARU', 'DIPROSES', 'SELESAI', 'DITOLAK'), FIELD(l.prioritas, 'TINGGI', 'SEDANG', 'RENDAH'), l.created_at DESC
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} catch (Throwable $e) {
    flash_set('warning', 'Tabel laporan_developer belum tersedia. Jalankan sync_all_migrations.sql.');
}

$pageTitle = 'Laporan Masukan & Kendala Developer';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="space-y-6">
  <!-- KPI Cards -->
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="bg-white rounded-xl border border-slate-200/90 p-5">
      <div class="text-xs font-semibold text-slate-500">Laporan Baru</div>
      <div class="text-2xl font-extrabold text-[#EE2436] mt-1"><?= (int) $kpi['baru'] ?></div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200/90 p-5">
      <div class="text-xs font-semibold text-slate-500">Sedang Diproses</div>
      <div class="text-2xl font-extrabold text-amber-600 mt-1"><?= (int) $kpi['diproses'] ?></div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200/90 p-5">
      <div class="text-xs font-semibold text-slate-500">Selesai Ditangani</div>
      <div class="text-2xl font-extrabold text-emerald-700 mt-1"><?= (int) $kpi['selesai'] ?></div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200/90 p-5">
      <div class="text-xs font-semibold text-slate-500">Total Tiket</div>
      <div class="text-2xl font-extrabold text-[#011E41] mt-1"><?= (int) $kpi['total'] ?></div>
    </div>
  </div>

  <!-- Filter Bar -->
  <div class="bg-white rounded-xl border border-slate-200/90 p-4 flex flex-wrap items-center justify-between gap-3">
    <div>
      <h2 class="text-sm font-bold text-[#011E41]">Kotak Masuk Kendala &amp; Masukan Pengguna (<?= count($rows) ?>)</h2>
      <p class="text-xs text-slate-500">Kelola bug, error, serta saran fitur dari Admin Kab/Kota, Provinsi, Kepala Markas, maupun Personil.</p>
    </div>
    <form method="GET" action="<?= e(url('index.php')) ?>" class="flex flex-wrap items-center gap-2">
      <input type="hidden" name="r" value="superadmin/feedback">
      <select name="status" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
        <option value="">Semua Status</option>
        <?php foreach (['BARU', 'DIPROSES', 'SELESAI', 'DITOLAK'] as $stOpt): ?>
          <option value="<?= $stOpt ?>" <?= $statusFilter === $stOpt ? 'selected' : '' ?>><?= e($stOpt) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="kategori" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
        <option value="">Semua Kategori</option>
        <?php foreach (['BUG_ERROR', 'MASUKAN_FITUR', 'TAMPILAN_UI', 'PERFORMA', 'LAINNYA'] as $kOpt): ?>
          <option value="<?= $kOpt ?>" <?= $katFilter === $kOpt ? 'selected' : '' ?>><?= e($kOpt) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="prioritas" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
        <option value="">Semua Prioritas</option>
        <?php foreach (['TINGGI', 'SEDANG', 'RENDAH'] as $pOpt): ?>
          <option value="<?= $pOpt ?>" <?= $prioFilter === $pOpt ? 'selected' : '' ?>><?= e($pOpt) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="px-3.5 py-2 rounded-xl bg-[#011E41] text-white text-xs font-semibold">Filter</button>
    </form>
  </div>

  <?php if (!$rows): ?>
    <div class="bg-white rounded-xl border border-slate-200 p-10 text-center text-sm text-slate-400">
      Belum ada laporan masukan/kendala pada filter ini.
    </div>
  <?php endif; ?>

  <div class="space-y-4">
    <?php foreach ($rows as $r):
        $st = (string) $r['status_tiket'];
        $badge = match ($st) {
            'SELESAI'  => 'bg-emerald-100 text-emerald-800',
            'DIPROSES' => 'bg-amber-100 text-amber-800',
            'DITOLAK'  => 'bg-rose-100 text-rose-800',
            default    => 'bg-sky-100 text-sky-800',
        };
        $prioBadge = match ($r['prioritas']) {
            'TINGGI' => 'bg-rose-50 text-[#EE2436]',
            'SEDANG' => 'bg-amber-50 text-amber-800',
            default  => 'bg-slate-100 text-slate-600',
        };
    ?>
      <div class="bg-white rounded-2xl border border-slate-200/90 p-5 shadow-xs space-y-4">
        <div class="flex flex-col md:flex-row gap-4">
          <?php if (!empty($r['lampiran_foto'])): ?>
            <a href="<?= e(url($r['lampiran_foto'])) ?>" target="_blank" class="shrink-0">
              <img src="<?= e(url($r['lampiran_foto'])) ?>" alt="Screenshot" class="w-full md:w-52 h-36 object-cover rounded-xl border border-slate-200">
            </a>
          <?php endif; ?>
          <div class="flex-1 space-y-1.5">
            <div class="flex flex-wrap items-center gap-2">
              <span class="font-mono text-xs font-bold text-slate-400">#<?= (int) $r['id'] ?></span>
              <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold <?= $badge ?>"><?= e($st) ?></span>
              <span class="px-2 py-0.5 rounded text-[10px] font-bold <?= $prioBadge ?>"><?= e($r['prioritas']) ?></span>
              <span class="px-2 py-0.5 rounded bg-[#EEF3F8] text-[#011E41] text-[10px] font-semibold"><?= e($r['kategori']) ?></span>
              <span class="text-xs text-slate-400"><?= e($r['created_at']) ?></span>
            </div>
            <h3 class="text-base font-extrabold text-[#011E41]"><?= e($r['judul']) ?></h3>
            <?php if (!empty($r['halaman_url'])): ?>
              <div class="text-[11px] font-mono text-slate-500">Halaman: <?= e($r['halaman_url']) ?></div>
            <?php endif; ?>
            <p class="text-xs text-slate-600 leading-relaxed"><?= nl2br(e($r['deskripsi'])) ?></p>
            <div class="text-[11px] text-slate-500 pt-1">
              Pelapor: <strong class="text-[#011E41]"><?= e($r['pelapor_nama'] ?: $r['nik']) ?></strong>
              (<?= e(strtoupper((string) $r['role_pelapor'])) ?>) &bull;
              <?= e($r['nama_kabkota'] ?? 'Provinsi / Pusat') ?> &bull;
              WA: <span class="font-mono"><?= e($r['no_wa'] ?: '-') ?></span>
            </div>
          </div>
        </div>

        <form method="POST" action="<?= e(route_url('superadmin/feedback')) ?>" class="pt-3 border-t border-slate-100 flex flex-wrap items-end gap-2.5">
          <?= csrf_field() ?>
          <input type="hidden" name="ticket_id" value="<?= (int) $r['id'] ?>">
          <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Status Tiket</label>
            <select name="status_tiket" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
              <?php foreach (['BARU', 'DIPROSES', 'SELESAI', 'DITOLAK'] as $stOpt): ?>
                <option value="<?= $stOpt ?>" <?= $st === $stOpt ? 'selected' : '' ?>><?= e($stOpt) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="flex-1 min-w-[220px]">
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Tanggapan Developer / Superadmin</label>
            <input type="text" name="tanggapan_developer" value="<?= e($r['tanggapan_developer'] ?? '') ?>" placeholder="Tulis tindak lanjut atau solusi..." class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
          </div>
          <button type="submit" name="action" value="update_ticket" class="px-4 py-2 rounded-xl bg-[#011E41] hover:bg-[#10325A] text-white text-xs font-bold">Simpan Tanggapan</button>
          <button type="submit" name="action" value="delete_ticket" class="px-3.5 py-2 rounded-xl border border-slate-300 text-rose-600 hover:bg-rose-50 text-xs font-semibold" data-confirm="Hapus tiket laporan ini?">Hapus</button>
        </form>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
