<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

/**
 * Widget Rekapitulasi SDM per Unsur untuk Dashboard Admin
 * Membutuhkan: $pdo (PDO), $scopeKabkotaId (?int), $sdmRoute (string)
 */
$unsurWhere  = ["u.role IN ('personil', 'kepala_markas', 'pimpinan')"];
$unsurParams = [];
if (isset($scopeKabkotaId) && $scopeKabkotaId !== null) {
    $unsurWhere[]        = "u.kabkota_id = :kab";
    $unsurParams[':kab'] = (int) $scopeKabkotaId;
}
$unsurWhereSql = implode(' AND ', $unsurWhere);

// 1. Hitung total masing-masing unsur
$stUnsur = $pdo->prepare("
    SELECT
      SUM(CASE WHEN u.unsur_sdm = 'PEGAWAI' THEN 1 ELSE 0 END) AS total_pegawai,
      SUM(CASE WHEN u.unsur_sdm = 'PENGURUS' THEN 1 ELSE 0 END) AS total_pengurus,
      SUM(CASE WHEN u.unsur_sdm = 'PMR_MULA' THEN 1 ELSE 0 END) AS pmr_mula,
      SUM(CASE WHEN u.unsur_sdm = 'PMR_MADYA' THEN 1 ELSE 0 END) AS pmr_madya,
      SUM(CASE WHEN u.unsur_sdm = 'PMR_WIRA' THEN 1 ELSE 0 END) AS pmr_wira,
      SUM(CASE WHEN u.unsur_sdm IN ('PMR_MULA','PMR_MADYA','PMR_WIRA') THEN 1 ELSE 0 END) AS total_pmr,
      SUM(CASE WHEN u.unsur_sdm = 'KSR_MARKAS' THEN 1 ELSE 0 END) AS ksr_markas,
      SUM(CASE WHEN u.unsur_sdm = 'KSR_PT' THEN 1 ELSE 0 END) AS ksr_pt,
      SUM(CASE WHEN u.unsur_sdm IN ('KSR_MARKAS','KSR_PT') THEN 1 ELSE 0 END) AS total_ksr,
      SUM(CASE WHEN u.unsur_sdm = 'TSR' THEN 1 ELSE 0 END) AS total_tsr
    FROM users u
    WHERE {$unsurWhereSql}
");
$stUnsur->execute($unsurParams);
$uSum = $stUnsur->fetch() ?: [];

$totalPegawai  = (int) ($uSum['total_pegawai'] ?? 0);
$totalPengurus = (int) ($uSum['total_pengurus'] ?? 0);
$pmrMula       = (int) ($uSum['pmr_mula'] ?? 0);
$pmrMadya      = (int) ($uSum['pmr_madya'] ?? 0);
$pmrWira       = (int) ($uSum['pmr_wira'] ?? 0);
$totalPmr      = (int) ($uSum['total_pmr'] ?? 0);
$ksrMarkas     = (int) ($uSum['ksr_markas'] ?? 0);
$ksrPt         = (int) ($uSum['ksr_pt'] ?? 0);
$totalKsr      = (int) ($uSum['total_ksr'] ?? 0);
$totalTsr      = (int) ($uSum['total_tsr'] ?? 0);

// 2. Breakdown KSR berdasarkan Spesialisasi (profesi_keahlian)
$ksrSpecCounts = [];
foreach (keahlian_options() as $opt) {
    $ksrSpecCounts[$opt] = 0;
}
$ksrSpecEmpty = 0;

$stKsr = $pdo->prepare("
    SELECT p.profesi_keahlian
    FROM users u
    LEFT JOIN profil_detail p ON p.user_id = u.id
    WHERE {$unsurWhereSql} AND u.unsur_sdm IN ('KSR_MARKAS', 'KSR_PT')
");
$stKsr->execute($unsurParams);
while ($kRow = $stKsr->fetch()) {
    $raw = trim((string) ($kRow['profesi_keahlian'] ?? ''));
    if ($raw === '') {
        $ksrSpecEmpty++;
        continue;
    }
    $parts = array_unique(array_filter(array_map('trim', explode(',', $raw))));
    if (!$parts) {
        $ksrSpecEmpty++;
        continue;
    }
    foreach ($parts as $pt) {
        if (!isset($ksrSpecCounts[$pt])) {
            $ksrSpecCounts[$pt] = 0;
        }
        $ksrSpecCounts[$pt]++;
    }
}
arsort($ksrSpecCounts);
if ($ksrSpecEmpty > 0) {
    $ksrSpecCounts['Belum Mengisi Spesialisasi'] = $ksrSpecEmpty;
}

// 3. Breakdown TSR berdasarkan Kategori (SIBAT, DDS, Lainnya)
$tsrCatCounts = [
    'SIBAT'   => 0,
    'DDS'     => 0,
    'Lainnya' => 0,
];

$stTsr = $pdo->prepare("
    SELECT p.*, un.nama_unit
    FROM users u
    LEFT JOIN profil_detail p ON p.user_id = u.id
    LEFT JOIN units un ON un.id = u.unit_id
    WHERE {$unsurWhereSql} AND u.unsur_sdm = 'TSR'
");
$stTsr->execute($unsurParams);
while ($tRow = $stTsr->fetch()) {
    $katExplicit = strtoupper(trim((string) ($tRow['kategori_tsr'] ?? '')));
    if ($katExplicit === 'SIBAT') {
        $tsrCatCounts['SIBAT']++;
    } elseif ($katExplicit === 'DDS') {
        $tsrCatCounts['DDS']++;
    } elseif ($katExplicit === 'LAINNYA') {
        $tsrCatCounts['Lainnya']++;
    } else {
        $haystack = strtolower(
            (string) ($tRow['profesi_keahlian'] ?? '') . ' ' .
            (string) ($tRow['jabatan_struktural'] ?? '') . ' ' .
            (string) ($tRow['nama_unit'] ?? '')
        );
        if (str_contains($haystack, 'sibat')) {
            $tsrCatCounts['SIBAT']++;
        } elseif (str_contains($haystack, 'dds') || str_contains($haystack, 'donor darah')) {
            $tsrCatCounts['DDS']++;
        } else {
            $tsrCatCounts['Lainnya']++;
        }
    }
}
?>
<div x-data="{ modal: null }" class="mb-6 space-y-3">
  <div class="flex items-center justify-between">
    <h2 class="text-xs font-extrabold uppercase tracking-wider text-[#011E41]">Rekapitulasi SDM &amp; Relawan per Unsur</h2>
    <span class="text-[11px] text-slate-500">Klik kartu KSR / TSR untuk melihat rincian</span>
  </div>

  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
    <!-- 1. Total Pegawai -->
    <a href="<?= e(route_url($sdmRoute, ['tab' => 'pegawai'])) ?>"
       class="bg-white rounded-xl border border-slate-200/90 border-t-[3px] border-t-[#011E41] p-4 hover:shadow-sm transition flex flex-col justify-between">
      <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Total Pegawai</span>
        <span class="w-2 h-2 rounded-full bg-[#011E41]"></span>
      </div>
      <div class="mt-2 text-3xl font-extrabold text-[#011E41] tabular-nums"><?= number_format($totalPegawai, 0, ',', '.') ?></div>
      <div class="mt-2 text-[11px] font-semibold text-[#011E41]">Lihat direktori &rarr;</div>
    </a>

    <!-- 2. Total Pengurus -->
    <a href="<?= e(route_url($sdmRoute, ['tab' => 'pengurus'])) ?>"
       class="bg-white rounded-xl border border-slate-200/90 border-t-[3px] border-t-[#011E41] p-4 hover:shadow-sm transition flex flex-col justify-between">
      <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Total Pengurus</span>
        <span class="w-2 h-2 rounded-full bg-[#011E41]"></span>
      </div>
      <div class="mt-2 text-3xl font-extrabold text-[#011E41] tabular-nums"><?= number_format($totalPengurus, 0, ',', '.') ?></div>
      <div class="mt-2 text-[11px] font-semibold text-[#011E41]">Lihat direktori &rarr;</div>
    </a>

    <!-- 3. Total PMR (Mula, Madya, Wira) -->
    <a href="<?= e(route_url($sdmRoute, ['tab' => 'pmr'])) ?>"
       class="bg-white rounded-xl border border-slate-200/90 border-t-[3px] border-t-[#EE2436] p-4 hover:shadow-sm transition flex flex-col justify-between">
      <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Total PMR</span>
        <span class="w-2 h-2 rounded-full bg-[#EE2436]"></span>
      </div>
      <div class="mt-2 text-3xl font-extrabold text-[#011E41] tabular-nums"><?= number_format($totalPmr, 0, ',', '.') ?></div>
      <div class="mt-2 flex flex-wrap gap-1 text-[10px] font-bold">
        <span class="px-1.5 py-0.5 rounded bg-rose-50 text-[#C8102E] tabular-nums">Mula: <?= $pmrMula ?></span>
        <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 tabular-nums">Madya: <?= $pmrMadya ?></span>
        <span class="px-1.5 py-0.5 rounded bg-[#EEF3F8] text-[#011E41] tabular-nums">Wira: <?= $pmrWira ?></span>
      </div>
    </a>

    <!-- 4. Total KSR (Klik -> Spesialisasi) -->
    <button type="button" @click="modal = 'ksr'"
            class="text-left bg-white rounded-xl border border-slate-200/90 border-t-[3px] border-t-[#EE2436] p-4 hover:border-[#EE2436] hover:shadow-sm transition flex flex-col justify-between">
      <div class="flex items-center justify-between w-full">
        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Total KSR</span>
        <span class="px-1.5 py-0.5 rounded bg-rose-50 text-[#EE2436] text-[9px] font-extrabold">KLIK RINCIAN</span>
      </div>
      <div class="mt-2 text-3xl font-extrabold text-[#011E41] tabular-nums"><?= number_format($totalKsr, 0, ',', '.') ?></div>
      <div class="mt-2 text-[11px] text-slate-500 flex items-center justify-between w-full">
        <span class="tabular-nums">Markas: <?= $ksrMarkas ?> &bull; PT: <?= $ksrPt ?></span>
        <span class="font-bold text-[#EE2436]">&rarr;</span>
      </div>
    </button>

    <!-- 5. Total TSR (Klik -> Kategori SIBAT, DDS, Lainnya) -->
    <button type="button" @click="modal = 'tsr'"
            class="text-left bg-white rounded-xl border border-slate-200/90 border-t-[3px] border-t-[#EE2436] p-4 hover:border-[#EE2436] hover:shadow-sm transition flex flex-col justify-between">
      <div class="flex items-center justify-between w-full">
        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Total TSR</span>
        <span class="px-1.5 py-0.5 rounded bg-rose-50 text-[#EE2436] text-[9px] font-extrabold">KLIK RINCIAN</span>
      </div>
      <div class="mt-2 text-3xl font-extrabold text-[#011E41] tabular-nums"><?= number_format($totalTsr, 0, ',', '.') ?></div>
      <div class="mt-2 text-[10px] font-semibold text-slate-500 flex items-center justify-between w-full">
        <span>SIBAT: <?= $tsrCatCounts['SIBAT'] ?> &bull; DDS: <?= $tsrCatCounts['DDS'] ?> &bull; Lain: <?= $tsrCatCounts['Lainnya'] ?></span>
        <span class="font-bold text-[#EE2436]">&rarr;</span>
      </div>
    </button>
  </div>

  <!-- Modal Breakdown KSR Berdasarkan Spesialisasi -->
  <div x-show="modal === 'ksr'" x-transition.opacity style="display:none;"
       class="fixed inset-0 z-50 bg-[#011E41]/60 backdrop-blur-[1px] flex items-center justify-center p-4"
       @click.self="modal = null">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-xl overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between bg-[#011E41] text-white">
        <div>
          <h3 class="text-sm font-extrabold">Rekap KSR Berdasarkan Spesialisasi</h3>
          <p class="text-[11px] text-slate-300 mt-0.5">Total <?= number_format($totalKsr, 0, ',', '.') ?> KSR (Markas: <?= $ksrMarkas ?>, Perguruan Tinggi: <?= $ksrPt ?>)</p>
        </div>
        <button type="button" @click="modal = null" class="text-white/70 hover:text-white text-xl leading-none">&times;</button>
      </div>
      <div class="p-5 max-h-[65vh] overflow-y-auto space-y-3">
        <?php
        $ksrDenom = max(1, $totalKsr);
        foreach ($ksrSpecCounts as $specName => $cnt):
            $pct = min(100, round(($cnt / $ksrDenom) * 100));
        ?>
          <div class="space-y-1">
            <div class="flex items-center justify-between text-xs">
              <span class="font-semibold text-[#011E41]"><?= e($specName) ?></span>
              <span class="font-extrabold tabular-nums text-[#EE2436]"><?= $cnt ?> <span class="text-[10px] font-normal text-slate-400">(<?= $pct ?>%)</span></span>
            </div>
            <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden">
              <div class="h-full rounded-full <?= $specName === 'Belum Mengisi Spesialisasi' ? 'bg-slate-400' : 'bg-[#011E41]' ?>" style="width: <?= $pct ?>%"></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex items-center justify-between">
        <button type="button" @click="modal = null" class="px-3 py-1.5 rounded-xl border border-slate-300 text-xs font-semibold text-slate-600">Tutup</button>
        <a href="<?= e(route_url($sdmRoute, ['tab' => 'ksr'])) ?>" class="px-4 py-1.5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-bold">
          Buka Direktori KSR &rarr;
        </a>
      </div>
    </div>
  </div>

  <!-- Modal Breakdown TSR Berdasarkan Kategori (SIBAT, DDS, Lainnya) -->
  <div x-show="modal === 'tsr'" x-transition.opacity style="display:none;"
       class="fixed inset-0 z-50 bg-[#011E41]/60 backdrop-blur-[1px] flex items-center justify-center p-4"
       @click.self="modal = null">
    <div class="bg-white rounded-2xl max-w-md w-full shadow-xl overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between bg-[#011E41] text-white">
        <div>
          <h3 class="text-sm font-extrabold">Rekap TSR Berdasarkan Kategori</h3>
          <p class="text-[11px] text-slate-300 mt-0.5">Total <?= number_format($totalTsr, 0, ',', '.') ?> Tenaga Sukarela (TSR)</p>
        </div>
        <button type="button" @click="modal = null" class="text-white/70 hover:text-white text-xl leading-none">&times;</button>
      </div>
      <div class="p-5 space-y-3">
        <?php
        $tsrMeta = [
            'SIBAT'   => ['title' => 'SIBAT', 'desc' => 'Siaga Bencana Berbasis Masyarakat', 'color' => 'bg-[#EE2436]'],
            'DDS'     => ['title' => 'DDS', 'desc' => 'Donor Darah Sukarela', 'color' => 'bg-[#011E41]'],
            'Lainnya' => ['title' => 'Lainnya', 'desc' => 'TSR Profesi / Keahlian Umum Lainnya', 'color' => 'bg-emerald-600'],
        ];
        $tsrDenom = max(1, $totalTsr);
        foreach ($tsrMeta as $k => $meta):
            $cnt = $tsrCatCounts[$k] ?? 0;
            $pct = min(100, round(($cnt / $tsrDenom) * 100));
        ?>
          <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/70 space-y-2">
            <div class="flex items-center justify-between">
              <div>
                <div class="text-sm font-extrabold text-[#011E41]"><?= e($meta['title']) ?></div>
                <div class="text-[11px] text-slate-500"><?= e($meta['desc']) ?></div>
              </div>
              <div class="text-2xl font-extrabold text-[#011E41] tabular-nums"><?= $cnt ?></div>
            </div>
            <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden">
              <div class="h-full rounded-full <?= $meta['color'] ?>" style="width: <?= $pct ?>%"></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex items-center justify-between">
        <button type="button" @click="modal = null" class="px-3 py-1.5 rounded-xl border border-slate-300 text-xs font-semibold text-slate-600">Tutup</button>
        <a href="<?= e(route_url($sdmRoute, ['tab' => 'tsr'])) ?>" class="px-4 py-1.5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-bold">
          Buka Direktori TSR &rarr;
        </a>
      </div>
    </div>
  </div>
</div>
