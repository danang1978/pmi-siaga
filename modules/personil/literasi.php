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

$kategoriMap = [
    'PEDOMAN_PMI'     => 'Pedoman PMI',
    'MODUL_DIKLAT'    => 'Modul Diklat',
    'KEBENCANAAN'     => 'Kebencanaan',
    'KESEHATAN_PP'    => 'Kesehatan & PP',
    'KEPALANGMERAHAN' => 'Kepalangmerahan',
    'LAINNYA'         => 'Lainnya',
];

$q   = trim((string) ($_GET['q'] ?? ''));
$kat = trim((string) ($_GET['kat'] ?? ''));
if ($kat !== '' && !array_key_exists($kat, $kategoriMap)) {
    $kat = '';
}

$items = [];
try {
    $sql = "
        SELECT l.*, w.nama_kabkota
        FROM literasi_bacaan l
        LEFT JOIN wilayah_kabkota w ON w.id = l.kabkota_id
        WHERE l.is_active = 1
          AND (l.tingkat = 'PROVINSI' OR l.kabkota_id = :kab)
    ";
    $params = [':kab' => $kabkotaId];
    if ($kat !== '') {
        $sql .= " AND l.kategori = :kat";
        $params[':kat'] = $kat;
    }
    if ($q !== '') {
        $sql .= " AND (l.judul LIKE :q1 OR l.penulis LIKE :q2)";
        $params[':q1'] = '%' . $q . '%';
        $params[':q2'] = '%' . $q . '%';
    }
    $sql .= " ORDER BY l.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll();
} catch (Throwable $e) {
    $items = [];
}

$pageTitle = 'Literasi & Bacaan PMI';
require BASE_PATH . '/templates/header_mobile.php';
?>
<div class="space-y-4">
  <div class="flex items-center justify-between">
    <a href="<?= e(route_url('personil/dashboard')) ?>" class="text-xs font-bold text-[#011E41] hover:text-[#EE2436]">&laquo; Kembali ke Beranda</a>
    <span class="text-[11px] font-semibold text-slate-500"><?= count($items) ?> bacaan</span>
  </div>

  <!-- Search & Category Filter -->
  <form method="GET" action="<?= e(url('index.php')) ?>" class="space-y-2.5">
    <input type="hidden" name="r" value="personil/literasi">
    <input type="hidden" name="kat" value="<?= e($kat) ?>">
    <div class="flex gap-2">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari judul buku / modul / penulis..."
             class="flex-1 px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-xs">
      <button type="submit" class="px-4 py-2 rounded-xl bg-[#011E41] text-white text-xs font-bold">Cari</button>
    </div>

    <div class="flex gap-1.5 overflow-x-auto pb-1 text-[11px] font-bold">
      <a href="<?= e(route_url('personil/literasi', $q !== '' ? ['q' => $q] : [])) ?>"
         class="px-3 py-1.5 rounded-xl border whitespace-nowrap <?= $kat === '' ? 'bg-[#011E41] text-white border-[#011E41]' : 'bg-white text-slate-600 border-slate-200' ?>">
        Semua
      </a>
      <?php foreach ($kategoriMap as $k => $lbl): ?>
        <a href="<?= e(route_url('personil/literasi', array_filter(['kat' => $k, 'q' => $q]))) ?>"
           class="px-3 py-1.5 rounded-xl border whitespace-nowrap <?= $kat === $k ? 'bg-[#EE2436] text-white border-[#EE2436]' : 'bg-white text-slate-600 border-slate-200' ?>">
          <?= e($lbl) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </form>

  <?php if (!$items): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-400">
      Belum ada bacaan literasi untuk kategori atau pencarian ini.
    </div>
  <?php else: ?>
    <div class="grid grid-cols-2 gap-3">
      <?php foreach ($items as $b):
          $sumber = $b['tingkat'] === 'PROVINSI' ? 'PMI Jateng' : ($b['nama_kabkota'] ?? 'PMI Kab/Kota');
      ?>
        <div class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden shadow-xs flex flex-col justify-between">
          <div>
            <a href="<?= e(route_url('literasi/baca', ['id' => $b['id']])) ?>" class="block aspect-[3/4] bg-gradient-to-br from-[#011E41] to-[#10325A] relative overflow-hidden">
              <?php if (!empty($b['cover_image'])): ?>
                <img src="<?= e(url($b['cover_image'])) ?>" alt="<?= e($b['judul']) ?>" class="w-full h-full object-cover">
              <?php else: ?>
                <div class="w-full h-full p-3 flex flex-col justify-between text-white">
                  <span class="px-2 py-0.5 rounded bg-[#EE2436] text-[9px] font-extrabold w-fit"><?= e($kategoriMap[$b['kategori']] ?? $b['kategori']) ?></span>
                  <div class="text-xs font-extrabold leading-snug line-clamp-4"><?= e($b['judul']) ?></div>
                  <span class="text-[9px] text-slate-300 truncate"><?= e($sumber) ?></span>
                </div>
              <?php endif; ?>
            </a>

            <div class="p-3 space-y-1">
              <div class="text-[9px] font-extrabold text-[#EE2436] uppercase truncate"><?= e($kategoriMap[$b['kategori']] ?? $b['kategori']) ?></div>
              <h2 class="text-xs font-extrabold text-[#011E41] leading-snug line-clamp-2"><?= e($b['judul']) ?></h2>
              <div class="text-[10px] text-slate-500 truncate"><?= e($b['penulis'] ?: $sumber) ?></div>
              <div class="text-[9px] text-slate-400">
                <?= (int) $b['total_dibaca'] ?> dibaca &bull; <?= (int) $b['total_diunduh'] ?> unduh
              </div>
            </div>
          </div>

          <div class="px-3 pb-3 grid grid-cols-2 gap-1.5">
            <a href="<?= e(route_url('literasi/baca', ['id' => $b['id']])) ?>"
               class="py-1.5 rounded-lg bg-[#011E41] hover:bg-[#022b5c] text-white text-[10px] font-bold text-center transition">
              Baca
            </a>
            <a href="<?= e(route_url('literasi/download', ['id' => $b['id']])) ?>"
               class="py-1.5 rounded-lg border border-slate-300 hover:bg-slate-50 text-[#011E41] text-[10px] font-bold text-center transition">
              Unduh
            </a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php require BASE_PATH . '/templates/footer_mobile.php'; ?>
