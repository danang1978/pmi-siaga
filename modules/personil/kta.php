<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['personil']);
require_once BASE_PATH . '/helpers/pdf_qr.php';

$userId = (int) current_user()['id'];
$stmt = db()->prepare("
    SELECT u.*, p.nama_lengkap, p.gol_darah, p.tempat_lahir, p.tgl_lahir,
           w.nama_kabkota, un.nama_unit
    FROM users u
    LEFT JOIN profil_detail p ON p.user_id = u.id
    LEFT JOIN wilayah_kabkota w ON w.id = u.kabkota_id
    LEFT JOIN units un ON un.id = u.unit_id
    WHERE u.id = :id LIMIT 1
");
$stmt->execute([':id' => $userId]);
$m = $stmt->fetch();

$qrPayload = json_encode([
    'nik'       => $m['nik'],
    'nomor_mis' => $m['nomor_mis'] ?: null,
    'nia'       => $m['nia'] ?: null,
    'nama'      => $m['nama_lengkap'],
    'status'    => $m['status_keanggotaan'],
    'wilayah'   => $m['nama_kabkota'],
], JSON_UNESCAPED_UNICODE);
$qrBase64 = generate_qr_base64((string) $qrPayload, 160);

$pageTitle = 'KTA Digital PMI';
require BASE_PATH . '/templates/header_mobile.php';
?>
<!-- Authentic PVC-Style Membership Card (IFRC Navy + Red) -->
<div class="kta-surface rounded-2xl border border-slate-200 shadow-md overflow-hidden">
  <!-- Masthead -->
  <div class="bg-[#011E41] text-white px-5 py-4 border-b-[3px] border-b-[#EE2436] flex items-center justify-between gap-3">
    <div class="flex items-center gap-2.5 min-w-0">
      <img src="<?= e(url('assets/img/logo-pmi.svg?v=2')) ?>" alt="PMI" class="w-9 h-9 rounded-lg bg-white p-0.5 shrink-0">
      <div class="min-w-0">
        <div class="text-[11px] font-bold tracking-wider uppercase text-white">Kartu Tanda Anggota</div>
        <div class="text-[11px] text-blue-200/80 truncate"><?= e($m['nama_kabkota'] ?? 'PMI Jawa Tengah') ?></div>
      </div>
    </div>
    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-300 ring-1 ring-inset ring-emerald-400/30 shrink-0">
      <?= e($m['status_keanggotaan']) ?>
    </span>
  </div>

  <!-- Body -->
  <div class="p-5 space-y-4">
    <div class="flex items-center gap-4">
      <div class="w-20 h-24 rounded-xl overflow-hidden border border-slate-200 bg-[#EEF3F8] flex items-center justify-center shrink-0">
        <?php if (!empty($m['foto_profil'])): ?>
          <img src="<?= e(url($m['foto_profil'])) ?>" alt="Pas Foto" class="w-full h-full object-cover">
        <?php else: ?>
          <span class="text-2xl font-bold text-[#011E41]/40"><?= e(substr((string) $m['nama_lengkap'], 0, 1)) ?></span>
        <?php endif; ?>
      </div>
      <div class="min-w-0 flex-1">
        <div class="text-[10px] font-bold uppercase tracking-wider text-[#EE2436]"><?= e(unsur_label($m['unsur_sdm'])) ?></div>
        <h2 class="text-base font-extrabold text-[#011E41] leading-tight mt-0.5"><?= e($m['nama_lengkap']) ?></h2>
        <div class="text-xs text-slate-500 mt-0.5 truncate"><?= e($m['nama_unit'] ?? '-') ?></div>
        <div class="mt-2 inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-rose-50 text-[#EE2436] text-[11px] font-bold border border-rose-200/70">
          Gol. Darah: <?= e($m['gol_darah'] ?? '-') ?>
        </div>
      </div>
    </div>

    <!-- Nomor MIS Prominent Strip -->
    <div class="rounded-xl bg-[#EEF3F8]/70 border border-slate-200 p-3 space-y-2 text-xs">
      <div class="flex items-center justify-between gap-2 pb-2 border-b border-slate-200">
        <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Nomor MIS Pusat</span>
        <span class="font-mono font-bold text-emerald-700 text-sm"><?= e($m['nomor_mis'] ?: 'Belum Terbit') ?></span>
      </div>
      <div class="flex justify-between gap-2">
        <span class="text-slate-500">NIA</span>
        <span class="font-mono font-semibold text-slate-800"><?= e($m['nia'] ?: '-') ?></span>
      </div>
      <div class="flex justify-between gap-2">
        <span class="text-slate-500">NIK</span>
        <span class="font-mono text-slate-700"><?= e($m['nik']) ?></span>
      </div>
    </div>

    <!-- QR Verification Dock -->
    <div class="pt-1 text-center">
      <div class="inline-block p-2 rounded-xl bg-white border border-slate-200 shadow-xs">
        <img src="<?= e($qrBase64) ?>" alt="QR KTA Digital" class="w-32 h-32">
      </div>
      <p class="text-[11px] text-slate-400 mt-2">Pindai QR Code untuk verifikasi keanggotaan resmi PMI.</p>
    </div>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_mobile.php'; ?>
