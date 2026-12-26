<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_login();
$pdo       = db();
$role      = current_role();
$kabkotaId = (int) (current_kabkota_id() ?? 0);
$id        = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {
    http_response_code(404);
    exit('Bacaan tidak ditemukan.');
}

$sql = "SELECT l.*, w.nama_kabkota FROM literasi_bacaan l LEFT JOIN wilayah_kabkota w ON w.id = l.kabkota_id WHERE l.id = :id";
$params = [':id' => $id];

if ($role === 'personil') {
    $sql .= " AND l.is_active = 1 AND (l.tingkat = 'PROVINSI' OR l.kabkota_id = :kab)";
    $params[':kab'] = $kabkotaId;
} elseif ($role === 'admin_kabkota') {
    $sql .= " AND (l.tingkat = 'PROVINSI' OR l.kabkota_id = :kab)";
    $params[':kab'] = $kabkotaId;
}
$sql .= " LIMIT 1";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$row = $stmt->fetch();

if (!$row) {
    http_response_code(404);
    exit('Bacaan tidak ditemukan atau Anda tidak memiliki akses.');
}

$pdo->prepare("UPDATE literasi_bacaan SET total_dibaca = total_dibaca + 1 WHERE id = :id")->execute([':id' => $id]);

$backUrl = match ($role) {
    'admin_kabkota' => route_url('admin_kabkota/literasi'),
    'superadmin', 'admin_prov', 'pimpinan' => route_url('admin_prov/literasi'),
    default => route_url('personil/literasi'),
};

$pdfUrl      = url((string) $row['file_pdf']);
$downloadUrl = route_url('literasi/download', ['id' => $id]);
$sumber      = $row['tingkat'] === 'PROVINSI' ? 'PMI Provinsi Jawa Tengah' : ($row['nama_kabkota'] ?? 'PMI Kab/Kota');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($row['judul']) ?> — Flipbook Literasi PMI</title>
  <link rel="icon" type="image/jpeg" href="<?= e(url('assets/img/logo-siaga-jateng.jpg')) ?>">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/page-flip@2.0.7/src/Style/stPageFlip.css">
  <style>
    html, body { height: 100%; margin: 0; background: #0f172a; color: #fff; overflow: hidden; }
    .flip-page { background: #ffffff; box-shadow: inset 0 0 24px rgba(15, 23, 42, 0.08); display: flex; align-items: center; justify-content: center; overflow: hidden; }
    .flip-page canvas { max-width: 100%; max-height: 100%; width: auto; height: auto; display: block; }
    #flipStage { transition: transform 0.2s ease; transform-origin: center center; }
  </style>
</head>
<body class="flex flex-col h-screen select-none">

  <!-- Top Navy Toolbar -->
  <header class="bg-[#011E41] border-b border-white/10 px-3 sm:px-5 py-2.5 flex items-center justify-between gap-2 shrink-0 z-30">
    <div class="flex items-center gap-2.5 min-w-0">
      <a href="<?= e($backUrl) ?>"
         class="px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white text-xs font-bold shrink-0 transition">
        &larr; Kembali
      </a>
      <div class="min-w-0">
        <h1 class="text-xs sm:text-sm font-extrabold text-white truncate"><?= e($row['judul']) ?></h1>
        <div class="text-[10px] text-slate-300 truncate"><?= e($sumber) ?></div>
      </div>
    </div>

    <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
      <div class="hidden sm:flex items-center bg-white/10 rounded-lg px-2 py-1 text-xs font-bold gap-2">
        <button type="button" id="btnZoomOut" class="hover:text-rose-300 px-1" title="Perkecil">&minus;</button>
        <span id="zoomLabel" class="tabular-nums text-[11px]">100%</span>
        <button type="button" id="btnZoomIn" class="hover:text-rose-300 px-1" title="Perbesar">+</button>
      </div>
      <div class="bg-white/10 rounded-lg px-2.5 py-1 text-[11px] font-bold tabular-nums">
        Hal <span id="pageNow">1</span> / <span id="pageTotal">-</span>
      </div>
      <button type="button" id="btnFullscreen" class="hidden sm:inline-flex px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-xs font-bold" title="Layar Penuh">
        &#x26F6;
      </button>
      <a href="<?= e($downloadUrl) ?>"
         class="px-3 py-1.5 rounded-lg bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-bold transition">
        Download PDF
      </a>
    </div>
  </header>

  <!-- Main Flipbook Desk -->
  <main class="relative flex-1 flex items-center justify-center overflow-auto p-3 sm:p-6">
    <!-- Loading Overlay -->
    <div id="loadingOverlay" class="absolute inset-0 z-20 bg-[#0f172a]/95 flex flex-col items-center justify-center gap-3 p-6 text-center">
      <div class="w-10 h-10 border-4 border-white/20 border-t-[#EE2436] rounded-full animate-spin"></div>
      <div class="text-sm font-bold text-white" id="loadingText">Menyiapkan Flipbook PDF...</div>
      <div class="text-xs text-slate-400">Geser sudut halaman atau gunakan tombol panah untuk membalik halaman</div>
    </div>

    <!-- Prev / Next Floating Buttons -->
    <button type="button" id="btnPrev"
            class="fixed left-2 sm:left-5 top-1/2 -translate-y-1/2 z-20 w-10 h-10 rounded-full bg-[#011E41]/85 hover:bg-[#EE2436] text-white border border-white/20 shadow-lg flex items-center justify-center text-xl font-bold transition">
      &lsaquo;
    </button>
    <button type="button" id="btnNext"
            class="fixed right-2 sm:right-5 top-1/2 -translate-y-1/2 z-20 w-10 h-10 rounded-full bg-[#011E41]/85 hover:bg-[#EE2436] text-white border border-white/20 shadow-lg flex items-center justify-center text-xl font-bold transition">
      &rsaquo;
    </button>

    <!-- Flipbook Stage -->
    <div id="flipStage" class="flex items-center justify-center">
      <div id="flipbook"></div>
    </div>
  </main>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/page-flip@2.0.7/dist/js/page-flip.browser.min.js"></script>
  <script>
  (async function () {
    const pdfUrl         = <?= json_encode($pdfUrl, JSON_UNESCAPED_SLASHES) ?>;
    const loadingOverlay = document.getElementById('loadingOverlay');
    const loadingText    = document.getElementById('loadingText');
    const flipbookEl     = document.getElementById('flipbook');
    const flipStage      = document.getElementById('flipStage');
    const pageNowEl      = document.getElementById('pageNow');
    const pageTotalEl    = document.getElementById('pageTotal');
    const btnPrev        = document.getElementById('btnPrev');
    const btnNext        = document.getElementById('btnNext');

    let zoom = 1;
    const updateZoom = (val) => {
      zoom = Math.min(1.8, Math.max(0.7, val));
      flipStage.style.transform = `scale(${zoom})`;
      const lbl = document.getElementById('zoomLabel');
      if (lbl) lbl.textContent = Math.round(zoom * 100) + '%';
    };
    document.getElementById('btnZoomIn')?.addEventListener('click', () => updateZoom(zoom + 0.15));
    document.getElementById('btnZoomOut')?.addEventListener('click', () => updateZoom(zoom - 0.15));
    document.getElementById('btnFullscreen')?.addEventListener('click', () => {
      if (!document.fullscreenElement) document.documentElement.requestFullscreen?.();
      else document.exitFullscreen?.();
    });

    if (typeof pdfjsLib === 'undefined') {
      loadingText.textContent = 'Gagal memuat PDF.js. Silakan gunakan tombol Download PDF.';
      return;
    }

    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

    try {
      const pdf = await pdfjsLib.getDocument(pdfUrl).promise;
      const totalPages = pdf.numPages;
      pageTotalEl.textContent = String(totalPages);

      const isMobile = window.innerWidth < 768;
      const firstPage = await pdf.getPage(1);
      const baseVp = firstPage.getViewport({ scale: 1 });
      const aspect = baseVp.height / baseVp.width;

      const maxStageW = isMobile ? Math.min(window.innerWidth - 32, 420) : Math.min((window.innerWidth - 140) / 2, 460);
      const maxStageH = window.innerHeight - 110;
      let pageW = Math.floor(maxStageW);
      let pageH = Math.floor(pageW * aspect);
      if (pageH > maxStageH) {
        pageH = Math.floor(maxStageH);
        pageW = Math.floor(pageH / aspect);
      }

      const renderScale = Math.max(1.5, (pageW * (window.devicePixelRatio || 1)) / baseVp.width);
      const pageNodes = [];

      for (let num = 1; num <= totalPages; num++) {
        loadingText.textContent = `Menyiapkan halaman ${num} dari ${totalPages}...`;
        const page = await pdf.getPage(num);
        const vp = page.getViewport({ scale: renderScale });

        const pageDiv = document.createElement('div');
        pageDiv.className = 'flip-page';
        const canvas = document.createElement('canvas');
        canvas.width = vp.width;
        canvas.height = vp.height;
        const ctx = canvas.getContext('2d');
        await page.render({ canvasContext: ctx, viewport: vp }).promise;

        pageDiv.appendChild(canvas);
        flipbookEl.appendChild(pageDiv);
        pageNodes.push(pageDiv);
      }

      // Initialize StPageFlip if available, else fallback to clean page-by-page reader
      if (typeof St !== 'undefined' && St.PageFlip) {
        const pageFlip = new St.PageFlip(flipbookEl, {
          width: pageW,
          height: pageH,
          size: 'fixed',
          minWidth: 260,
          maxWidth: 900,
          minHeight: 340,
          maxHeight: 1200,
          showCover: true,
          usePortrait: isMobile,
          mobileScrollSupport: false,
          maxShadowOpacity: 0.45,
          flippingTime: 650,
        });

        pageFlip.loadFromHTML(pageNodes);
        pageFlip.on('flip', (e) => {
          pageNowEl.textContent = String((e.data ?? 0) + 1);
        });

        btnPrev.addEventListener('click', () => pageFlip.flipPrev());
        btnNext.addEventListener('click', () => pageFlip.flipNext());
        document.addEventListener('keydown', (e) => {
          if (e.key === 'ArrowLeft') pageFlip.flipPrev();
          if (e.key === 'ArrowRight') pageFlip.flipNext();
        });
      } else {
        // Fallback single-page reader if StPageFlip CDN unavailable
        let cur = 0;
        const showFallbackPage = (idx) => {
          cur = Math.max(0, Math.min(totalPages - 1, idx));
          pageNodes.forEach((n, i) => {
            n.style.display = i === cur ? 'flex' : 'none';
            n.style.width = pageW + 'px';
            n.style.height = pageH + 'px';
          });
          pageNowEl.textContent = String(cur + 1);
        };
        showFallbackPage(0);
        btnPrev.addEventListener('click', () => showFallbackPage(cur - 1));
        btnNext.addEventListener('click', () => showFallbackPage(cur + 1));
        document.addEventListener('keydown', (e) => {
          if (e.key === 'ArrowLeft') showFallbackPage(cur - 1);
          if (e.key === 'ArrowRight') showFallbackPage(cur + 1);
        });
      }

      loadingOverlay.style.display = 'none';
    } catch (err) {
      console.error(err);
      loadingText.textContent = 'Gagal merender PDF. Silakan gunakan tombol Download PDF di kanan atas.';
    }
  })();
  </script>
</body>
</html>
