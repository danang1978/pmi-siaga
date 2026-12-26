<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['personil']);
$user      = current_user();
$kabkotaId = (int) ($user['kabkota_id'] ?? 0);
$pdo       = db();
$detailId  = (int) ($_GET['id'] ?? 0);

if ($detailId > 0) {
    $row = null;
    $others = [];
    try {
        $stmt = $pdo->prepare("
            SELECT pg.*, w.nama_kabkota, pr.nama_lengkap AS pembuat
            FROM pengumuman pg
            LEFT JOIN wilayah_kabkota w ON w.id = pg.kabkota_id
            LEFT JOIN profil_detail pr ON pr.user_id = pg.created_by
            WHERE pg.id = :id
              AND pg.is_active = 1
              AND (pg.tingkat = 'PROVINSI' OR pg.kabkota_id = :kab)
            LIMIT 1
        ");
        $stmt->execute([':id' => $detailId, ':kab' => $kabkotaId]);
        $row = $stmt->fetch();

        if ($row) {
            $stmtOther = $pdo->prepare("
                SELECT pg.*, w.nama_kabkota
                FROM pengumuman pg
                LEFT JOIN wilayah_kabkota w ON w.id = pg.kabkota_id
                WHERE pg.id <> :id
                  AND pg.is_active = 1
                  AND pg.tanggal_mulai <= CURDATE()
                  AND (pg.tanggal_selesai IS NULL OR pg.tanggal_selesai >= CURDATE())
                  AND (pg.tingkat = 'PROVINSI' OR pg.kabkota_id = :kab)
                ORDER BY FIELD(pg.prioritas, 'DARURAT', 'PENTING', 'INFO'), pg.created_at DESC
                LIMIT 4
            ");
            $stmtOther->execute([':id' => $detailId, ':kab' => $kabkotaId]);
            $others = $stmtOther->fetchAll();
        }
    } catch (Throwable $e) {
        $row = null;
    }

    if (!$row) {
        flash_set('error', 'Pengumuman tidak ditemukan atau sudah tidak aktif.');
        redirect(route_url('personil/pengumuman'));
    }

    $badgeClass = match ($row['prioritas']) {
        'DARURAT' => 'bg-[#EE2436] text-white',
        'PENTING' => 'bg-amber-500 text-white',
        default   => 'bg-[#011E41] text-white',
    };
    $accentBorder = match ($row['prioritas']) {
        'DARURAT' => 'border-t-4 border-t-[#EE2436]',
        'PENTING' => 'border-t-4 border-t-amber-500',
        default   => 'border-t-4 border-t-[#011E41]',
    };
    $sumber = $row['tingkat'] === 'PROVINSI' ? 'PMI Provinsi Jawa Tengah' : ($row['nama_kabkota'] ?? 'PMI Kab/Kota');

    $pageTitle = 'Detail Pengumuman';
    require BASE_PATH . '/templates/header_mobile.php';
    ?>
    <div class="space-y-4">
      <div class="flex items-center justify-between text-xs font-bold">
        <a href="<?= e(route_url('personil/pengumuman')) ?>" class="text-[#011E41] hover:text-[#EE2436]">&laquo; Daftar Pengumuman</a>
        <a href="<?= e(route_url('personil/dashboard')) ?>" class="text-slate-500 hover:text-[#011E41]">Beranda</a>
      </div>

      <article class="bg-white rounded-2xl border border-slate-200/90 shadow-sm p-5 space-y-4 <?= $accentBorder ?>">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase <?= $badgeClass ?>">
            <?= e($row['prioritas']) ?>
          </span>
          <span class="text-[11px] font-bold text-[#011E41]"><?= e($sumber) ?></span>
        </div>

        <h1 class="text-base font-extrabold text-[#011E41] leading-snug"><?= e($row['judul']) ?></h1>

        <div class="bg-slate-50 rounded-xl border border-slate-200/70 p-3 space-y-1 text-[11px] text-slate-600">
          <div class="flex justify-between gap-2">
            <span class="text-slate-400">Masa Berlaku:</span>
            <span class="font-bold text-[#011E41] text-right">
              <?= e(format_tanggal_id($row['tanggal_mulai'])) ?>
              <?= !empty($row['tanggal_selesai']) ? ' s.d. ' . e(format_tanggal_id($row['tanggal_selesai'])) : ' (Seterusnya)' ?>
            </span>
          </div>
          <div class="flex justify-between gap-2">
            <span class="text-slate-400">Diterbitkan oleh:</span>
            <span class="font-semibold text-slate-700 text-right"><?= e($row['pembuat'] ?: 'Admin PMI') ?></span>
          </div>
          <div class="flex justify-between gap-2">
            <span class="text-slate-400">Tanggal Terbit:</span>
            <span class="font-semibold text-slate-700 text-right"><?= e(format_tanggal_id($row['created_at'])) ?></span>
          </div>
        </div>

        <div class="text-sm text-slate-700 leading-relaxed whitespace-pre-line pt-1"><?= e($row['isi']) ?></div>
      </article>

      <?php if (!empty($others)): ?>
      <div class="space-y-2.5 pt-1">
        <h2 class="text-xs font-extrabold uppercase tracking-wider text-[#011E41]">Pengumuman Lainnya</h2>
        <?php foreach ($others as $ot):
            $otSumber = $ot['tingkat'] === 'PROVINSI' ? 'PMI Provinsi Jawa Tengah' : ($ot['nama_kabkota'] ?? 'PMI Kab/Kota');
            $otBorder = match ($ot['prioritas']) {
                'DARURAT' => 'border-l-4 border-l-[#EE2436]',
                'PENTING' => 'border-l-4 border-l-amber-500',
                default   => 'border-l-4 border-l-[#011E41]',
            };
        ?>
          <a href="<?= e(route_url('personil/pengumuman', ['id' => $ot['id']])) ?>"
             class="block bg-white rounded-2xl border border-slate-200 p-3.5 hover:border-[#EE2436]/50 transition <?= $otBorder ?>">
            <div class="flex items-center justify-between gap-2 text-[10px] mb-1">
              <span class="font-extrabold text-[#011E41] uppercase"><?= e($ot['prioritas']) ?></span>
              <span class="text-slate-400 truncate"><?= e($otSumber) ?></span>
            </div>
            <div class="text-xs font-extrabold text-[#011E41] leading-snug"><?= e($ot['judul']) ?></div>
          </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
    <?php
    require BASE_PATH . '/templates/footer_mobile.php';
    exit;
}

// List Mode
$tingkatFilter = strtoupper(trim((string) ($_GET['tingkat'] ?? '')));
if (!in_array($tingkatFilter, ['PROVINSI', 'KABKOTA'], true)) {
    $tingkatFilter = '';
}

$items = [];
try {
    $sql = "
        SELECT pg.*, w.nama_kabkota
        FROM pengumuman pg
        LEFT JOIN wilayah_kabkota w ON w.id = pg.kabkota_id
        WHERE pg.is_active = 1
          AND pg.tanggal_mulai <= CURDATE()
          AND (pg.tanggal_selesai IS NULL OR pg.tanggal_selesai >= CURDATE())
          AND (pg.tingkat = 'PROVINSI' OR pg.kabkota_id = :kab)
    ";
    $params = [':kab' => $kabkotaId];
    if ($tingkatFilter === 'PROVINSI') {
        $sql .= " AND pg.tingkat = 'PROVINSI'";
    } elseif ($tingkatFilter === 'KABKOTA') {
        $sql .= " AND pg.tingkat = 'KABKOTA'";
    }
    $sql .= " ORDER BY FIELD(pg.prioritas, 'DARURAT', 'PENTING', 'INFO'), pg.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll();
} catch (Throwable $e) {
    $items = [];
}

$pageTitle = 'Pengumuman Resmi';
require BASE_PATH . '/templates/header_mobile.php';
?>
<div class="space-y-4">
  <div class="flex items-center justify-between">
    <a href="<?= e(route_url('personil/dashboard')) ?>" class="text-xs font-bold text-[#011E41] hover:text-[#EE2436]">&laquo; Kembali ke Beranda</a>
    <span class="text-[11px] font-semibold text-slate-500"><?= count($items) ?> pengumuman</span>
  </div>

  <!-- Filter Tingkat -->
  <div class="flex items-center gap-1.5 text-[11px] font-bold">
    <a href="<?= e(route_url('personil/pengumuman')) ?>"
       class="px-3 py-1.5 rounded-xl border transition <?= $tingkatFilter === '' ? 'bg-[#011E41] text-white border-[#011E41]' : 'bg-white text-slate-600 border-slate-200' ?>">
      Semua
    </a>
    <a href="<?= e(route_url('personil/pengumuman', ['tingkat' => 'PROVINSI'])) ?>"
       class="px-3 py-1.5 rounded-xl border transition <?= $tingkatFilter === 'PROVINSI' ? 'bg-[#EE2436] text-white border-[#EE2436]' : 'bg-white text-slate-600 border-slate-200' ?>">
      PMI Provinsi
    </a>
    <a href="<?= e(route_url('personil/pengumuman', ['tingkat' => 'KABKOTA'])) ?>"
       class="px-3 py-1.5 rounded-xl border transition <?= $tingkatFilter === 'KABKOTA' ? 'bg-[#011E41] text-white border-[#011E41]' : 'bg-white text-slate-600 border-slate-200' ?>">
      PMI Kab/Kota
    </a>
  </div>

  <?php if (!$items): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-400">
      Belum ada pengumuman aktif untuk kategori ini.
    </div>
  <?php else: ?>
    <div class="space-y-3">
      <?php foreach ($items as $pg):
          $pgStyle = match ($pg['prioritas']) {
              'DARURAT' => 'bg-rose-50/70 border-rose-200 border-l-4 border-l-[#EE2436]',
              'PENTING' => 'bg-amber-50/70 border-amber-200 border-l-4 border-l-amber-500',
              default   => 'bg-white border-slate-200 border-l-4 border-l-[#011E41]',
          };
          $pgBadge = match ($pg['prioritas']) {
              'DARURAT' => 'bg-[#EE2436] text-white',
              'PENTING' => 'bg-amber-500 text-white',
              default   => 'bg-[#011E41] text-white',
          };
          $pgSource = $pg['tingkat'] === 'PROVINSI' ? 'PMI Provinsi Jawa Tengah' : ($pg['nama_kabkota'] ?? 'PMI Kab/Kota');
      ?>
        <a href="<?= e(route_url('personil/pengumuman', ['id' => $pg['id']])) ?>"
           class="block rounded-2xl border p-4 space-y-2 shadow-xs hover:shadow-sm transition <?= $pgStyle ?>">
          <div class="flex items-center justify-between gap-2 text-[10px]">
            <span class="px-2 py-0.5 rounded-full font-extrabold uppercase <?= $pgBadge ?>"><?= e($pg['prioritas']) ?></span>
            <span class="font-semibold text-slate-500 truncate"><?= e($pgSource) ?></span>
          </div>
          <h2 class="text-sm font-extrabold text-[#011E41] leading-snug"><?= e($pg['judul']) ?></h2>
          <p class="text-xs text-slate-600 leading-relaxed line-clamp-3"><?= e($pg['isi']) ?></p>
          <div class="pt-1.5 border-t border-slate-200/70 flex items-center justify-between text-[10px]">
            <span class="text-slate-500"><?= e(format_tanggal_id($pg['tanggal_mulai'])) ?></span>
            <span class="font-bold text-[#EE2436]">Baca Detail &raquo;</span>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php require BASE_PATH . '/templates/footer_mobile.php'; ?>
