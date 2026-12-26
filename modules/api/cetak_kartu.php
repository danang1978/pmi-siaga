<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin', 'admin_prov', 'pimpinan', 'admin_kabkota']);
require_once BASE_PATH . '/helpers/pdf_qr.php';

$pdo          = db();
$role         = current_role();
$adminId      = (int) current_user()['id'];
$targetUserId = (int) ($_GET['user_id'] ?? 0);
$jenis        = strtoupper(trim((string) ($_GET['jenis'] ?? 'KTA')));
if (!in_array($jenis, ['KTA', 'IDCARD'], true)) {
    $jenis = 'KTA';
}

if ($targetUserId <= 0) {
    http_response_code(404);
    exit('Anggota tidak valid.');
}

$sql = "
    SELECT u.*, p.*, w.nama_kabkota, w.alamat_markas, un.nama_unit
    FROM users u
    LEFT JOIN profil_detail p ON p.user_id = u.id
    LEFT JOIN wilayah_kabkota w ON w.id = u.kabkota_id
    LEFT JOIN units un ON un.id = u.unit_id
    WHERE u.id = :id AND u.role IN ('personil', 'kepala_markas', 'pimpinan')
";
$params = [':id' => $targetUserId];
if ($role === 'admin_kabkota') {
    $sql .= " AND u.kabkota_id = :kab";
    $params[':kab'] = (int) current_kabkota_id();
}
$sql .= " LIMIT 1";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$m = $stmt->fetch();

if (!$m) {
    http_response_code(404);
    exit('Data anggota tidak ditemukan atau berada di luar wilayah Anda.');
}

// Catat riwayat cetak kartu
$cetakKe = 1;
try {
    $pdo->prepare("INSERT INTO riwayat_cetak_kartu (user_id, jenis_kartu, dicetak_oleh) VALUES (:uid, :j, :by)")
        ->execute([':uid' => $targetUserId, ':j' => $jenis, ':by' => $adminId]);

    $stCnt = $pdo->prepare("SELECT COUNT(*) FROM riwayat_cetak_kartu WHERE user_id = :uid AND jenis_kartu = :j");
    $stCnt->execute([':uid' => $targetUserId, ':j' => $jenis]);
    $cetakKe = max(1, (int) $stCnt->fetchColumn());
} catch (Throwable $e) {
    // Abaikan jika tabel riwayat_cetak_kartu belum dimigrasi
}

audit_log('KARTU_DICETAK', 'users', (string) $targetUserId, "Cetak {$jenis} ke-{$cetakKe} untuk " . ($m['nama_lengkap'] ?? $m['nik']));

$unsur    = (string) ($m['unsur_sdm'] ?? 'KSR_MARKAS');
$cardType = match ($unsur) {
    'PEGAWAI'  => 'PEGAWAI',
    'PENGURUS' => 'PENGURUS',
    default    => 'RELAWAN',
};

$nomorInduk      = (string) ($m['nomor_mis'] ?: ($m['nia'] ?: $m['nik']));
$ktaNomorDisplay = ctype_digit($nomorInduk) ? trim(chunk_split($nomorInduk, 4, ' ')) : $nomorInduk;
$namaLengkap     = strtoupper((string) ($m['nama_lengkap'] ?: 'PERSONIL PMI'));
$wilayahNama     = (string) ($m['nama_kabkota'] ?: 'PMI Provinsi Jawa Tengah');
$alamatMarkas    = trim((string) ($m['alamat_markas'] ?? '')) ?: 'Jl. Arumsari No. 12, Kota Semarang, Jawa Tengah';
$unitNama        = (string) ($m['nama_unit'] ?: '');
$jabatan         = trim((string) ($m['jabatan_struktural'] ?? ''));
$kabId           = !empty($m['kabkota_id']) ? (int) $m['kabkota_id'] : null;

$findSignatory = static function (PDO $pdo, ?int $kabId, array $keywords): string {
    $sql = "
        SELECT p.nama_lengkap
        FROM users u
        INNER JOIN profil_detail p ON p.user_id = u.id
        WHERE u.status_keanggotaan = 'AKTIF'
          AND " . ($kabId ? "u.kabkota_id = :kab" : "u.kabkota_id IS NULL");
    $params = $kabId ? [':kab' => $kabId] : [];
    $likes = [];
    foreach ($keywords as $idx => $kw) {
        $likes[] = "LOWER(COALESCE(p.jabatan_struktural, '')) LIKE :kw{$idx}";
        $params[":kw{$idx}"] = '%' . strtolower($kw) . '%';
    }
    $sql .= " AND (" . implode(' OR ', $likes) . ") ORDER BY u.id ASC LIMIT 1";
    try {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $res = $st->fetchColumn();
        if ($res) {
            return (string) $res;
        }
    } catch (Throwable $e) {
    }
    return '';
};

if ($cardType === 'PENGURUS') {
    $ttdRole        = 'Ketua,';
    $ttdNama        = $findSignatory($pdo, $kabId, ['ketua']) ?: 'Ketua ' . $wilayahNama;
    $backTitleTop   = 'KARTU TANDA<br>PENGURUS PMI';
    $frontRoleTitle = 'PENGURUS';
    $frontLine1     = $wilayahNama;
    $frontLine2     = $jabatan !== '' ? $jabatan : 'Pengurus PMI';
} elseif ($cardType === 'PEGAWAI') {
    $ttdRole        = 'Sekretaris,';
    $ttdNama        = $findSignatory($pdo, $kabId, ['sekretaris', 'kepala markas']) ?: 'Sekretaris ' . $wilayahNama;
    $backTitleTop   = 'KARTU TANDA<br>PEGAWAI PMI';
    $frontRoleTitle = 'PEGAWAI';
    $frontLine1     = $unitNama !== '' ? $unitNama : 'Markas ' . $wilayahNama;
    $frontLine2     = $jabatan !== '' ? $jabatan : 'Palang Merah Indonesia';
} else {
    $ttdRole        = 'Sekretaris,';
    $ttdNama        = $findSignatory($pdo, $kabId, ['sekretaris', 'kepala markas']) ?: 'Sekretaris ' . $wilayahNama;
    $backTitleTop   = 'KARTU TANDA<br>RELAWAN PMI';
    $frontRoleTitle = match ($unsur) {
        'PMR_MULA'  => 'PMR MULA',
        'PMR_MADYA' => 'PMR MADYA',
        'PMR_WIRA'  => 'PMR WIRA',
        'TSR'       => 'TENAGA SUKARELA',
        default     => 'KORPS SUKARELA',
    };
    $kedudukanRelawan = match ($unsur) {
        'PMR_MULA', 'PMR_MADYA', 'PMR_WIRA' => 'anggota Palang Merah Remaja (' . unsur_label($unsur) . ')',
        'TSR'                               => 'anggota Tenaga Sukarela (TSR)',
        default                             => 'anggota Korps Sukarela (KSR)',
    };
    $frontLine1 = $wilayahNama;
    $frontLine2 = $unitNama !== '' ? $unitNama : unsur_label($unsur);
}
$ktaTtdNama = $findSignatory($pdo, $kabId, ['ketua', 'sekretaris']) ?: $ttdNama;

$qrPayload = json_encode([
    'ni'      => $nomorInduk,
    'nik'     => $m['nik'],
    'nama'    => $m['nama_lengkap'],
    'unsur'   => $unsur,
    'wilayah' => $wilayahNama,
    'status'  => $m['status_keanggotaan'],
], JSON_UNESCAPED_UNICODE);
$qrBase64 = generate_qr_base64((string) $qrPayload, 140);
$pmiLogoUrl = get_pmi_logo_url();

$cardW = $jenis === 'KTA' ? '85mm' : '55mm';
$cardH = $jenis === 'KTA' ? '54mm' : '85mm';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Cetak <?= e($jenis) ?> — <?= e($namaLengkap) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    @page { size: <?= $cardW ?> <?= $cardH ?>; margin: 0; }
    * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
    .card-sheet { width: <?= $cardW ?>; height: <?= $cardH ?>; }
    @media print {
      body { background: #ffffff !important; margin: 0 !important; padding: 0 !important; }
      .no-print { display: none !important; }
      .print-stack { gap: 0 !important; padding: 0 !important; }
      .card-sheet { box-shadow: none !important; border: none !important; border-radius: 0 !important; page-break-after: always; break-after: page; }
      .card-sheet:last-child { page-break-after: auto; break-after: auto; }
    }
  </style>
</head>
<body class="bg-slate-200 min-h-screen text-[#1E293B]">

  <!-- Toolbar Cetak (Tidak ikut tercetak) -->
  <div class="no-print sticky top-0 z-30 bg-[#011E41] text-white px-5 py-3 shadow-md flex flex-wrap items-center justify-between gap-3">
    <div>
      <div class="text-sm font-extrabold">Cetak <?= e($jenis === 'KTA' ? 'KTA' : 'ID Card') ?> &mdash; <?= e($namaLengkap) ?></div>
      <div class="text-[11px] text-slate-300">
        Cetakan ke-<strong class="text-amber-300"><?= $cetakKe ?></strong> &bull; Dicetak pada: <?= e(date('d/m/Y H:i')) ?> WIB
      </div>
    </div>
    <div class="flex items-center gap-2">
      <button type="button" onclick="window.print()" class="px-4 py-2 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-bold transition">
        Cetak / Simpan PDF
      </button>
      <button type="button" onclick="window.close()" class="px-3.5 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs font-semibold transition">
        Tutup
      </button>
    </div>
  </div>

  <!-- Lembar Kartu (Depan & Belakang Terpisah per Halaman) -->
  <div class="print-stack py-8 px-4 flex flex-col items-center gap-6">

    <?php if ($jenis === 'KTA'): ?>
      <!-- KTA DEPAN (85x54 mm) -->
      <div class="card-sheet bg-white rounded-xl border border-slate-300 shadow-lg overflow-hidden flex flex-col justify-between relative">
        <div class="px-4 pt-2.5 pb-1.5 flex items-start justify-end">
          <div class="flex items-center gap-1.5">
            <img src="<?= e($pmiLogoUrl) ?>" alt="PMI" class="w-8 h-8 object-contain shrink-0">
            <div class="text-[9.5px] font-extrabold text-[#1E293B] leading-[1.1]">
              Palang<br>Merah<br>Indonesia
            </div>
          </div>
        </div>

        <div class="absolute left-3.5 top-3 w-[60px] h-[68px] border-[2.5px] border-white bg-[#E30613] shadow overflow-hidden z-20 flex items-center justify-center">
          <?php if (!empty($m['foto_profil'])): ?>
            <img src="<?= e(url($m['foto_profil'])) ?>" alt="Pas Foto" class="w-full h-full object-cover">
          <?php else: ?>
            <span class="text-xl font-extrabold text-white/80"><?= e(substr($namaLengkap, 0, 1)) ?></span>
          <?php endif; ?>
        </div>

        <div class="flex-1 flex flex-col justify-end">
          <div class="h-1.5 w-full grid grid-cols-4 shrink-0">
            <div class="bg-[#E30613]"></div><div class="bg-[#EE5236]"></div><div class="bg-[#F38C6B]"></div><div class="bg-[#F9D6C9]"></div>
          </div>
          <div class="flex-1 bg-gradient-to-r from-[#5A0610] via-[#9E0B1C] to-[#4A040C] px-3.5 py-2.5 flex flex-col justify-end text-white relative">
            <div class="text-[11.5px] font-black tracking-wide uppercase leading-tight truncate"><?= e($namaLengkap) ?></div>
            <div class="text-[10px] font-extrabold font-mono tracking-wider text-white/95 mt-0.5 truncate"><?= e($ktaNomorDisplay) ?></div>
          </div>
        </div>
      </div>

      <!-- KTA BELAKANG (85x54 mm) -->
      <div class="card-sheet bg-white rounded-xl border border-slate-300 shadow-lg overflow-hidden flex flex-col justify-between">
        <div class="h-5 bg-[#575756] mt-2 w-full shrink-0"></div>
        <div class="flex-1 px-3.5 py-2 grid grid-cols-12 gap-2.5 text-[#1E293B]">
          <div class="col-span-6 flex flex-col justify-between">
            <div>
              <div class="text-[9px] font-black text-[#C8102E] uppercase tracking-tight">KARTU TANDA PERSONEL PMI</div>
              <div class="mt-1 text-[6.5px] leading-[1.28] text-slate-800 space-y-0.5">
                <div class="flex gap-1"><span class="font-bold">1.</span><span>Pemegang kartu ini adalah Personel Palang Merah Indonesia (PMI).</span></div>
                <div class="flex gap-1"><span class="font-bold">2.</span><span>Pemegang kartu ini bekerja sesuai tugas pokok dan fungsinya berdasarkan Prinsip-Prinsip Dasar Gerakan Palang Merah dan Bulan Sabit Merah Internasional serta UU No. 1 Tahun 2018 Tentang Kepalangmerahan.</span></div>
              </div>
            </div>
            <div><img src="<?= e($qrBase64) ?>" alt="QR KTA" class="w-9 h-9 border border-slate-200 rounded p-0.5 bg-white"></div>
          </div>
          <div class="col-span-6 flex flex-col justify-between text-[6.5px] leading-[1.24]">
            <div>
              <div>Pengurus</div>
              <div class="font-extrabold uppercase truncate">PALANG MERAH INDONESIA</div>
              <div class="font-extrabold uppercase truncate"><?= e($wilayahNama) ?></div>
              <div>Ketua,</div>
              <div class="mt-2.5 font-extrabold text-[#011E41] truncate"><?= e($ktaTtdNama) ?></div>
            </div>
            <div class="border border-slate-400 px-1.5 py-1 italic text-[6px] leading-[1.2] text-slate-700">
              Palang Merah Indonesia memohon kepada semua pihak yang berkepentingan untuk memberikan bantuan kepada pemegang Kartu Personel PMI ini.
            </div>
            <div class="text-[6px] leading-[1.18] text-[#C8102E]">
              <div class="font-bold truncate">Markas <?= e($wilayahNama) ?>:</div>
              <div class="line-clamp-2 text-slate-700"><?= e($alamatMarkas) ?></div>
            </div>
          </div>
        </div>
      </div>

    <?php else: ?>
      <!-- ID CARD DEPAN (55x85 mm) -->
      <div class="card-sheet bg-white rounded-xl border border-slate-300 shadow-lg overflow-hidden flex flex-col justify-between">
        <?php if ($cardType === 'PEGAWAI' || $cardType === 'PENGURUS'): ?>
          <div class="pt-3.5 pb-1 px-4 flex items-center justify-center gap-2">
            <img src="<?= e($pmiLogoUrl) ?>" alt="PMI" class="w-8 h-8 object-contain shrink-0">
            <div class="text-left font-extrabold text-[#1E293B] text-[9.5px] leading-[1.12]">Palang<br>Merah<br>Indonesia</div>
          </div>
          <div class="relative pt-2">
            <svg viewBox="0 0 330 34" class="w-full h-5 block" preserveAspectRatio="none">
              <polygon points="0,8 165,26 0,26" fill="#EE5236"/><polygon points="330,10 165,26 330,26" fill="#F37B5C"/><polygon points="0,24 165,26 330,18 330,34 0,34" fill="#9E0B1C"/>
            </svg>
            <div class="h-16 bg-gradient-to-r from-[#50050E] via-[#8F0A1B] to-[#4A040C]"></div>
            <div class="absolute left-1/2 -translate-x-1/2 top-2 w-20 h-20 rounded-xl border-[3px] border-[#E30613] bg-white shadow overflow-hidden flex items-center justify-center">
              <?php if (!empty($m['foto_profil'])): ?>
                <img src="<?= e(url($m['foto_profil'])) ?>" alt="Pas Foto" class="w-full h-full object-cover">
              <?php else: ?>
                <span class="text-2xl font-extrabold text-[#011E41]/30"><?= e(substr($namaLengkap, 0, 1)) ?></span>
              <?php endif; ?>
            </div>
          </div>
          <div class="pt-5 px-3 text-center">
            <div class="text-[11px] font-black text-[#1E293B] leading-tight line-clamp-2"><?= e($namaLengkap) ?></div>
            <div class="text-[8.5px] font-semibold text-slate-600 font-mono mt-0.5">NI. <?= e($nomorInduk) ?></div>
          </div>
          <div class="px-3.5 pb-3.5 pt-1 flex items-center gap-2">
            <img src="<?= e($qrBase64) ?>" alt="QR" class="w-11 h-11 border border-slate-200 rounded p-0.5 bg-white shrink-0">
            <div class="min-w-0 leading-tight">
              <div class="text-[12px] font-black text-[#C8102E] uppercase"><?= e($frontRoleTitle) ?></div>
              <div class="text-[8px] font-bold text-[#C8102E] truncate"><?= e($frontLine1) ?></div>
              <div class="text-[7.5px] font-medium text-[#C8102E] truncate"><?= e($frontLine2) ?></div>
            </div>
          </div>
        <?php else: ?>
          <div class="h-2 w-full grid grid-cols-4 shrink-0">
            <div class="bg-[#E30613]"></div><div class="bg-[#EE5236]"></div><div class="bg-[#F38C6B]"></div><div class="bg-[#F9D6C9]"></div>
          </div>
          <div class="pt-2.5 pb-1 px-4 flex items-center justify-center gap-2">
            <img src="<?= e($pmiLogoUrl) ?>" alt="PMI" class="w-8 h-8 object-contain shrink-0">
            <div class="text-left font-extrabold text-[#1E293B] text-[9.5px] leading-[1.12]">Palang<br>Merah<br>Indonesia</div>
          </div>
          <div class="relative flex-1 flex flex-col justify-end">
            <div class="w-20 h-24 mx-auto border-[3px] border-[#E30613] bg-white shadow overflow-hidden z-10 flex items-center justify-center">
              <?php if (!empty($m['foto_profil'])): ?>
                <img src="<?= e(url($m['foto_profil'])) ?>" alt="Pas Foto" class="w-full h-full object-cover">
              <?php else: ?>
                <span class="text-2xl font-extrabold text-[#011E41]/30"><?= e(substr($namaLengkap, 0, 1)) ?></span>
              <?php endif; ?>
            </div>
            <div class="-mt-8 pt-9 pb-2 px-3 bg-gradient-to-r from-[#4A040C] via-[#8F0A1B] to-[#4A040C] text-center text-white">
              <div class="text-[10px] font-black leading-tight line-clamp-2"><?= e($namaLengkap) ?></div>
              <div class="text-[8px] font-semibold text-rose-100 font-mono mt-0.5">NI. <?= e($nomorInduk) ?></div>
            </div>
          </div>
          <div class="px-3.5 py-2.5 flex items-center gap-2 bg-white">
            <img src="<?= e($qrBase64) ?>" alt="QR" class="w-11 h-11 border border-slate-200 rounded p-0.5 bg-white shrink-0">
            <div class="min-w-0 leading-tight">
              <div class="text-[10.5px] font-black text-[#C8102E] uppercase"><?= e($frontRoleTitle) ?></div>
              <div class="text-[8px] font-bold text-[#C8102E] truncate"><?= e($frontLine1) ?></div>
              <div class="text-[7.5px] font-medium text-[#C8102E] truncate"><?= e($frontLine2) ?></div>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <!-- ID CARD BELAKANG (55x85 mm) -->
      <div class="card-sheet bg-white rounded-xl border border-slate-300 shadow-lg overflow-hidden flex flex-col justify-between">
        <div class="h-2 w-full grid grid-cols-4 shrink-0">
          <div class="bg-[#E30613]"></div><div class="bg-[#EE5236]"></div><div class="bg-[#F38C6B]"></div><div class="bg-[#F9D6C9]"></div>
        </div>
        <div class="px-3.5 py-2 flex-1 flex flex-col justify-between text-[#1E293B]">
          <div class="flex items-center justify-center gap-2">
            <div class="flex items-center gap-1 shrink-0">
              <img src="<?= e($pmiLogoUrl) ?>" alt="PMI" class="w-6 h-6 object-contain">
              <div class="text-[7px] font-extrabold leading-[1.1]">Palang<br>Merah<br>Indonesia</div>
            </div>
            <div class="w-[1px] h-6 bg-[#C8102E]"></div>
            <div class="text-[9.5px] font-black text-[#C8102E] leading-[1.1] uppercase"><?= $backTitleTop ?></div>
          </div>

          <div class="text-[6.8px] leading-[1.3] text-slate-800 space-y-1">
            <?php if ($cardType === 'PEGAWAI'): ?>
              <div class="flex gap-1"><span class="font-bold">1.</span><span>Pemegang kartu ini adalah personel Palang Merah Indonesia (PMI) dengan kedudukan sebagai Pegawai.</span></div>
            <?php elseif ($cardType === 'PENGURUS'): ?>
              <div class="flex gap-1"><span class="font-bold">1.</span><span>Pemegang kartu ini adalah personel Palang Merah Indonesia (PMI) dengan kedudukan sebagai Pengurus.</span></div>
            <?php else: ?>
              <div class="flex gap-1"><span class="font-bold">1.</span><span>Pemegang kartu ini adalah Relawan Palang Merah Indonesia (PMI) dengan kedudukan sebagai <?= e($kedudukanRelawan) ?>.</span></div>
            <?php endif; ?>
            <div class="flex gap-1"><span class="font-bold">2.</span><span>Pemegang kartu ini bekerja sesuai tugas pokok dan fungsinya berdasarkan Prinsip-Prinsip Dasar Gerakan Palang Merah dan Bulan Sabit Merah Internasional serta UU No. 1 Tahun 2018 Tentang Kepalangmerahan.</span></div>
          </div>

          <div class="text-[6.8px] leading-[1.25] text-slate-800">
            <?php if ($cardType === 'PENGURUS'): ?><div>Mengesahkan</div><?php endif; ?>
            <div>Pengurus</div>
            <div class="font-extrabold uppercase truncate"><?= e($wilayahNama) ?></div>
            <div><?= e($ttdRole) ?></div>
            <div class="mt-2.5 font-bold text-[#011E41] truncate"><?= e($ttdNama) ?></div>
          </div>

          <div class="relative border border-[#C8102E] px-2 pt-2 pb-1.5">
            <span class="absolute -top-1.5 left-2 bg-white px-1 text-[7.5px] font-black text-[#C8102E] uppercase">PERHATIAN</span>
            <?php if ($cardType === 'PENGURUS'): ?>
              <p class="text-[6.2px] leading-[1.25] text-[#C8102E]">Kepada semua pihak, baik pemerintah, lembaga swadaya masyarakat, korporasi/swasta maupun perseorangan harap memberikan bantuan dan kemudahan kepada pemegang kartu ini dalam melaksanakan tugas-tugas kepalangmerahannya.</p>
            <?php else: ?>
              <div class="text-[6.2px] leading-[1.25] text-[#C8102E] space-y-0.5">
                <div class="flex gap-1"><span>1.</span><span>Kepada semua pihak harap memberikan bantuan dan kemudahan kepada pemegang kartu ini dalam melaksanakan tugas-tugas kepalangmerahannya.</span></div>
                <div class="flex gap-1"><span>2.</span><span>Apabila menemukan kartu ini agar mengembalikan ke Markas PMI.</span></div>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endif; ?>

  </div>
</body>
</html>
