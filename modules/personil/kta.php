<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_login();
require_once BASE_PATH . '/helpers/pdf_qr.php';

$pdo    = db();
$userId = (int) current_user()['id'];
$stmt   = $pdo->prepare("
    SELECT u.*, p.*, w.nama_kabkota, w.alamat_markas, un.nama_unit
    FROM users u
    LEFT JOIN profil_detail p ON p.user_id = u.id
    LEFT JOIN wilayah_kabkota w ON w.id = u.kabkota_id
    LEFT JOIN units un ON un.id = u.unit_id
    WHERE u.id = :id LIMIT 1
");
$stmt->execute([':id' => $userId]);
$m = $stmt->fetch();

if (!$m) {
    flash_set('error', 'Data anggota tidak ditemukan.');
    redirect(route_url('personil/dashboard'));
}

$unsur    = (string) ($m['unsur_sdm'] ?? 'KSR_MARKAS');
$cardType = match ($unsur) {
    'PEGAWAI'  => 'PEGAWAI',
    'PENGURUS' => 'PENGURUS',
    default    => 'RELAWAN',
};

$nomorInduk  = (string) ($m['nomor_mis'] ?: ($m['nia'] ?: $m['nik']));
$namaLengkap = strtoupper((string) ($m['nama_lengkap'] ?: 'PERSONIL PMI'));
$wilayahNama = (string) ($m['nama_kabkota'] ?: 'PMI Provinsi Jawa Tengah');
$unitNama    = (string) ($m['nama_unit'] ?: '');
$jabatan      = trim((string) ($m['jabatan_struktural'] ?? ''));
$kabId        = !empty($m['kabkota_id']) ? (int) $m['kabkota_id'] : null;
$alamatMarkas = trim((string) ($m['alamat_markas'] ?? '')) ?: 'Jl. Arumsari No. 12, Kota Semarang, Jawa Tengah';
$ktaNomorDisplay = ctype_digit($nomorInduk) ? trim(chunk_split($nomorInduk, 4, ' ')) : $nomorInduk;

// Cari penandatangan resmi sesuai wilayah (Ketua untuk Pengurus, Sekretaris untuk Pegawai/Relawan)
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
    $ttdRole = 'Ketua,';
    $ttdNama = $findSignatory($pdo, $kabId, ['ketua']) ?: 'Ketua ' . $wilayahNama;
    $backTitleTop = 'KARTU TANDA<br>PENGURUS PMI';
    $frontRoleTitle = 'PENGURUS';
    $frontLine1 = $wilayahNama;
    $frontLine2 = $jabatan !== '' ? $jabatan : 'Pengurus PMI';
} elseif ($cardType === 'PEGAWAI') {
    $ttdRole = 'Sekretaris,';
    $ttdNama = $findSignatory($pdo, $kabId, ['sekretaris', 'kepala markas']) ?: 'Sekretaris ' . $wilayahNama;
    $backTitleTop = 'KARTU TANDA<br>PEGAWAI PMI';
    $frontRoleTitle = 'PEGAWAI';
    $frontLine1 = $unitNama !== '' ? $unitNama : 'Markas ' . $wilayahNama;
    $frontLine2 = $jabatan !== '' ? $jabatan : 'Palang Merah Indonesia';
} else {
    $ttdRole = 'Sekretaris,';
    $ttdNama = $findSignatory($pdo, $kabId, ['sekretaris', 'kepala markas']) ?: 'Sekretaris ' . $wilayahNama;
    $backTitleTop = 'KARTU TANDA<br>RELAWAN PMI';
    $frontRoleTitle = match ($unsur) {
        'PMR_MULA'   => 'PMR MULA',
        'PMR_MADYA'  => 'PMR MADYA',
        'PMR_WIRA'   => 'PMR WIRA',
        'TSR'        => 'TENAGA SUKARELA',
        default      => 'KORPS SUKARELA',
    };
    $kedudukanRelawan = match ($unsur) {
        'PMR_MULA', 'PMR_MADYA', 'PMR_WIRA' => 'anggota Palang Merah Remaja (' . unsur_label($unsur) . ')',
        'TSR'                               => 'anggota Tenaga Sukarela (TSR)',
        default                             => 'anggota Korps Sukarela (KSR)',
    };
    $frontLine1 = $wilayahNama;
    $frontLine2 = $unitNama !== '' ? $unitNama : unsur_label($unsur);
}

$qrPayload = json_encode([
    'ni'      => $nomorInduk,
    'nik'     => $m['nik'],
    'nama'    => $m['nama_lengkap'],
    'unsur'   => $unsur,
    'wilayah' => $wilayahNama,
    'status'  => $m['status_keanggotaan'],
], JSON_UNESCAPED_UNICODE);
$qrBase64 = generate_qr_base64((string) $qrPayload, 140);
$ktaTtdNama = $findSignatory($pdo, $kabId, ['ketua', 'sekretaris']) ?: $ttdNama;
$initMode = (($_GET['mode'] ?? '') === 'idcard') ? 'idcard' : 'kta';
$pmiLogoUrl = get_pmi_logo_url();

$pageTitle = 'KTA & ID Card Digital PMI';
require BASE_PATH . '/templates/header_mobile.php';
?>
<div class="space-y-4" x-data="{ cardMode: '<?= e($initMode) ?>', flipped: false }">
  <!-- Switcher Jenis Kartu (KTA / ID Card) & Sisi Depan / Belakang -->
  <div class="flex flex-col items-center gap-2">
    <div class="inline-flex rounded-xl bg-white border border-slate-200 p-1 shadow-xs text-xs font-bold">
      <button type="button" @click="cardMode = 'kta'; flipped = false"
              :class="cardMode === 'kta' ? 'bg-[#011E41] text-white shadow-xs' : 'text-slate-600 hover:text-[#011E41]'"
              class="px-5 py-1.5 rounded-lg transition">
        KTA
      </button>
      <button type="button" @click="cardMode = 'idcard'; flipped = false"
              :class="cardMode === 'idcard' ? 'bg-[#011E41] text-white shadow-xs' : 'text-slate-600 hover:text-[#011E41]'"
              class="px-5 py-1.5 rounded-lg transition">
        ID Card
      </button>
    </div>

    <div class="inline-flex rounded-xl bg-white border border-slate-200 p-1 shadow-xs text-[11px] font-bold">
      <button type="button" @click="flipped = false"
              :class="!flipped ? 'bg-[#EE2436] text-white shadow-xs' : 'text-slate-600 hover:text-[#011E41]'"
              class="px-4 py-1 rounded-lg transition">
        Sisi Depan
      </button>
      <button type="button" @click="flipped = true"
              :class="flipped ? 'bg-[#011E41] text-white shadow-xs' : 'text-slate-600 hover:text-[#011E41]'"
              class="px-4 py-1 rounded-lg transition">
        Sisi Belakang
      </button>
    </div>
  </div>

  <!-- ==================== KTA LANDSCAPE ==================== -->
  <div x-show="cardMode === 'kta'" class="w-full max-w-[390px] mx-auto aspect-[85/54] cursor-pointer" @click="flipped = !flipped">
      <!-- KTA SISI DEPAN -->
      <div x-show="!flipped" x-transition.opacity.duration.200ms class="w-full h-full bg-white rounded-2xl border border-slate-300 shadow-xl overflow-hidden flex flex-col justify-between relative">
        <!-- Bagian Atas Putih + Logo PMI Kanan Atas -->
        <div class="px-4 pt-3 pb-2 flex items-start justify-end">
          <div class="flex items-center gap-2">
            <img src="<?= e($pmiLogoUrl) ?>" alt="PMI" class="w-9 h-9 object-contain shrink-0">
            <div class="text-[10.5px] font-extrabold text-[#1E293B] leading-[1.15]">
              Palang<br>Merah<br>Indonesia
            </div>
          </div>
        </div>

        <!-- Foto Kiri (Overlap Strip 4 Warna) -->
        <div class="absolute left-4 top-3.5 w-[70px] h-[78px] border-[3px] border-white bg-[#E30613] shadow-md overflow-hidden z-20 flex items-center justify-center">
          <?php if (!empty($m['foto_profil'])): ?>
            <img src="<?= e(url($m['foto_profil'])) ?>" alt="Pas Foto" class="w-full h-full object-cover">
          <?php else: ?>
            <span class="text-2xl font-extrabold text-white/80"><?= e(substr($namaLengkap, 0, 1)) ?></span>
          <?php endif; ?>
        </div>

        <!-- Strip 4 Warna Horizontal + Banner Crimson Nama & Nomor -->
        <div class="flex-1 flex flex-col justify-end">
          <div class="h-2 w-full grid grid-cols-4 shrink-0">
            <div class="bg-[#E30613]"></div>
            <div class="bg-[#EE5236]"></div>
            <div class="bg-[#F38C6B]"></div>
            <div class="bg-[#F9D6C9]"></div>
          </div>
          <div class="flex-1 bg-gradient-to-r from-[#5A0610] via-[#9E0B1C] to-[#4A040C] px-4 py-3 flex flex-col justify-end text-white relative overflow-hidden">
            <div class="absolute inset-0 opacity-15" style="background-image: radial-gradient(#ffffff 1px, transparent 1px); background-size: 9px 9px;"></div>
            <div class="relative z-10">
              <div class="text-[13px] sm:text-[14px] font-black tracking-wide uppercase leading-tight truncate"><?= e($namaLengkap) ?></div>
              <div class="text-[11px] sm:text-[12px] font-extrabold font-mono tracking-wider text-white/95 mt-0.5 truncate"><?= e($ktaNomorDisplay) ?></div>
            </div>
          </div>
        </div>
      </div>

      <!-- KTA SISI BELAKANG -->
      <div x-show="flipped" x-transition.opacity.duration.200ms style="display:none;" class="w-full h-full bg-white rounded-2xl border border-slate-300 shadow-xl overflow-hidden flex flex-col justify-between">
        <!-- Strip Magnetik Abu-abu Gelap -->
        <div class="h-6 bg-[#575756] mt-2.5 w-full shrink-0"></div>

        <!-- Konten 2 Kolom -->
        <div class="flex-1 px-4 py-2.5 grid grid-cols-12 gap-3 text-[#1E293B]">
          <!-- Kolom Kiri: Judul, Ketentuan, QR -->
          <div class="col-span-6 flex flex-col justify-between">
            <div>
              <div class="text-[10.5px] font-black text-[#C8102E] uppercase tracking-tight">KARTU TANDA PERSONEL PMI</div>
              <div class="mt-1 text-[7.5px] leading-[1.32] text-slate-800 space-y-1">
                <div class="flex gap-1">
                  <span class="font-bold">1.</span>
                  <span>Pemegang kartu ini adalah Personel Palang Merah Indonesia (PMI).</span>
                </div>
                <div class="flex gap-1">
                  <span class="font-bold">2.</span>
                  <span>Pemegang kartu ini bekerja sesuai tugas pokok dan fungsinya berdasarkan Prinsip-Prinsip Dasar Gerakan Palang Merah dan Bulan Sabit Merah Internasional serta Undang-Undang No. 1 Tahun 2018 Tentang Kepalangmerahan.</span>
                </div>
              </div>
            </div>
            <div class="pt-1">
              <img src="<?= e($qrBase64) ?>" alt="QR KTA" class="w-11 h-11 border border-slate-200 rounded p-0.5 bg-white">
            </div>
          </div>

          <!-- Kolom Kanan: Pengesahan, Kotak Permohonan, Alamat Markas -->
          <div class="col-span-6 flex flex-col justify-between text-[7.5px] leading-[1.28]">
            <div>
              <div>Pengurus</div>
              <div class="font-extrabold uppercase truncate">PALANG MERAH INDONESIA</div>
              <div class="font-extrabold uppercase truncate"><?= e($wilayahNama) ?></div>
              <div>Ketua,</div>
              <div class="mt-3 font-extrabold text-[#011E41] truncate"><?= e($ktaTtdNama) ?></div>
            </div>

            <div class="border border-slate-400 px-2 py-1 italic text-[7px] leading-[1.25] text-slate-700 my-1">
              Palang Merah Indonesia memohon kepada semua pihak yang berkepentingan untuk memberikan bantuan kepada pemegang Kartu Personel PMI ini.
            </div>

            <div class="text-[6.8px] leading-[1.22] text-[#C8102E]">
              <div class="font-bold truncate">Markas <?= e($wilayahNama) ?>:</div>
              <div class="line-clamp-2 text-slate-700"><?= e($alamatMarkas) ?></div>
            </div>
          </div>
        </div>
      </div>
  </div>

  <!-- ==================== ID CARD PORTRAIT ==================== -->
  <div x-show="cardMode === 'idcard'" style="display:none;" class="w-full max-w-[330px] mx-auto aspect-[55/85] cursor-pointer" @click="flipped = !flipped">

      <!-- ==================== SISI DEPAN ==================== -->
      <div x-show="!flipped" x-transition.opacity.duration.200ms class="w-full h-full bg-white rounded-2xl border border-slate-300 shadow-xl overflow-hidden flex flex-col justify-between">
        <?php if ($cardType === 'PEGAWAI' || $cardType === 'PENGURUS'): ?>
          <!-- Header Logo PMI (Pegawai / Pengurus) -->
          <div class="pt-5 pb-2 px-5 flex items-center justify-center gap-2.5">
            <img src="<?= e($pmiLogoUrl) ?>" alt="PMI" class="w-11 h-11 object-contain shrink-0">
            <div class="text-left font-extrabold text-[#1E293B] text-[13px] leading-[1.15]">
              Palang<br>Merah<br>Indonesia
            </div>
          </div>

          <!-- Ribbon Oranye-Merah & Pita Crimson + Foto Membulat -->
          <div class="relative pt-3">
            <svg viewBox="0 0 330 34" class="w-full h-7 block" preserveAspectRatio="none">
              <polygon points="0,8 165,26 0,26" fill="#EE5236"/>
              <polygon points="330,10 165,26 330,26" fill="#F37B5C"/>
              <polygon points="0,24 165,26 330,18 330,34 0,34" fill="#9E0B1C"/>
            </svg>
            <div class="h-24 bg-gradient-to-r from-[#50050E] via-[#8F0A1B] to-[#4A040C] relative overflow-hidden">
              <div class="absolute inset-0 opacity-20" style="background-image: radial-gradient(#ffffff 1px, transparent 1px); background-size: 10px 10px;"></div>
            </div>
            <!-- Foto Profil -->
            <div class="absolute left-1/2 -translate-x-1/2 top-3 w-32 h-32 rounded-2xl border-[4px] border-[#E30613] bg-white shadow-md overflow-hidden flex items-center justify-center">
              <?php if (!empty($m['foto_profil'])): ?>
                <img src="<?= e(url($m['foto_profil'])) ?>" alt="Pas Foto" class="w-full h-full object-cover">
              <?php else: ?>
                <span class="text-4xl font-extrabold text-[#011E41]/30"><?= e(substr($namaLengkap, 0, 1)) ?></span>
              <?php endif; ?>
            </div>
          </div>

          <!-- Nama & NI -->
          <div class="pt-7 px-4 text-center">
            <div class="text-[15px] font-black text-[#1E293B] tracking-tight leading-tight line-clamp-2"><?= e($namaLengkap) ?></div>
            <div class="text-[12px] font-semibold text-slate-600 font-mono mt-1">NI. <?= e($nomorInduk) ?></div>
          </div>

          <!-- Footer QR + Unsur & Unit/Jabatan -->
          <div class="px-5 pb-5 pt-2 flex items-center gap-3">
            <img src="<?= e($qrBase64) ?>" alt="QR" class="w-16 h-16 border border-slate-200 rounded-md p-0.5 bg-white shrink-0">
            <div class="min-w-0 leading-tight">
              <div class="text-[17px] font-black text-[#C8102E] tracking-tight uppercase"><?= e($frontRoleTitle) ?></div>
              <div class="text-[11px] font-bold text-[#C8102E] truncate mt-0.5"><?= e($frontLine1) ?></div>
              <div class="text-[10.5px] font-medium text-[#C8102E] truncate"><?= e($frontLine2) ?></div>
            </div>
          </div>

        <?php else: ?>
          <!-- Strip 4 Warna Khas Relawan di Atas -->
          <div class="h-2.5 w-full grid grid-cols-4 shrink-0">
            <div class="bg-[#E30613]"></div>
            <div class="bg-[#EE5236]"></div>
            <div class="bg-[#F38C6B]"></div>
            <div class="bg-[#F9D6C9]"></div>
          </div>

          <!-- Header Logo PMI -->
          <div class="pt-3.5 pb-1 px-5 flex items-center justify-center gap-2.5">
            <img src="<?= e($pmiLogoUrl) ?>" alt="PMI" class="w-11 h-11 object-contain shrink-0">
            <div class="text-left font-extrabold text-[#1E293B] text-[13px] leading-[1.15]">
              Palang<br>Merah<br>Indonesia
            </div>
          </div>

          <!-- Foto Kotak Merah di atas Banner Crimson Nama & NI -->
          <div class="relative flex-1 flex flex-col justify-end mt-1">
            <div class="w-32 h-36 mx-auto border-[4px] border-[#E30613] bg-white shadow-md overflow-hidden z-10 flex items-center justify-center">
              <?php if (!empty($m['foto_profil'])): ?>
                <img src="<?= e(url($m['foto_profil'])) ?>" alt="Pas Foto" class="w-full h-full object-cover">
              <?php else: ?>
                <span class="text-4xl font-extrabold text-[#011E41]/30"><?= e(substr($namaLengkap, 0, 1)) ?></span>
              <?php endif; ?>
            </div>
            <div class="-mt-12 pt-14 pb-3.5 px-4 bg-gradient-to-r from-[#4A040C] via-[#8F0A1B] to-[#4A040C] text-center text-white relative">
              <div class="text-[14px] font-black tracking-tight leading-tight line-clamp-2"><?= e($namaLengkap) ?></div>
              <div class="text-[11px] font-semibold text-rose-100 font-mono mt-0.5">NI. <?= e($nomorInduk) ?></div>
            </div>
          </div>

          <!-- Footer QR + KORPS SUKARELA / PMR / TSR -->
          <div class="px-5 py-4 flex items-center gap-3 bg-white">
            <img src="<?= e($qrBase64) ?>" alt="QR" class="w-16 h-16 border border-slate-200 rounded-md p-0.5 bg-white shrink-0">
            <div class="min-w-0 leading-tight">
              <div class="text-[15px] font-black text-[#C8102E] tracking-tight uppercase"><?= e($frontRoleTitle) ?></div>
              <div class="text-[11px] font-bold text-[#C8102E] truncate mt-0.5"><?= e($frontLine1) ?></div>
              <div class="text-[10.5px] font-medium text-[#C8102E] truncate"><?= e($frontLine2) ?></div>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <!-- ==================== SISI BELAKANG ==================== -->
      <div x-show="flipped" x-transition.opacity.duration.200ms style="display:none;" class="w-full h-full bg-white rounded-2xl border border-slate-300 shadow-xl overflow-hidden flex flex-col justify-between">
        <!-- Strip 4 Warna Atas -->
        <div class="h-3 w-full grid grid-cols-4 shrink-0">
          <div class="bg-[#E30613]"></div>
          <div class="bg-[#EE5236]"></div>
          <div class="bg-[#F38C6B]"></div>
          <div class="bg-[#F9D6C9]"></div>
        </div>

        <div class="px-5 py-3 flex-1 flex flex-col justify-between text-[#1E293B]">
          <!-- Header Belakang: Logo | KARTU TANDA ... -->
          <div class="flex items-center justify-center gap-2.5 pt-1 pb-2">
            <div class="flex items-center gap-1.5 shrink-0">
              <img src="<?= e($pmiLogoUrl) ?>" alt="PMI" class="w-8 h-8 object-contain">
              <div class="text-[9.5px] font-extrabold leading-[1.1] text-[#1E293B]">
                Palang<br>Merah<br>Indonesia
              </div>
            </div>
            <div class="w-[1.5px] h-8 bg-[#C8102E]"></div>
            <div class="text-[13px] font-black text-[#C8102E] leading-[1.15] uppercase">
              <?= $backTitleTop ?>
            </div>
          </div>

          <!-- Poin Ketentuan -->
          <div class="text-[9.5px] leading-[1.38] text-slate-800 space-y-1.5">
            <?php if ($cardType === 'PEGAWAI'): ?>
              <div class="flex gap-1.5">
                <span class="font-bold">1.</span>
                <span>Pemegang kartu ini adalah personel Palang Merah Indonesia (PMI) dengan kedudukan sebagai Pegawai.</span>
              </div>
              <div class="flex gap-1.5">
                <span class="font-bold">2.</span>
                <span>Pemegang kartu ini bekerja sesuai tugas pokok dan fungsinya berdasarkan Prinsip-Prinsip Dasar Gerakan Palang Merah dan Bulan Sabit Merah Internasional serta Undang-Undang No. 1 Tahun 2018 Tentang Kepalangmerahan.</span>
              </div>
            <?php elseif ($cardType === 'PENGURUS'): ?>
              <div class="flex gap-1.5">
                <span class="font-bold">1.</span>
                <span>Pemegang kartu ini adalah personel Palang Merah Indonesia (PMI) dengan kedudukan sebagai Pengurus.</span>
              </div>
              <div class="flex gap-1.5">
                <span class="font-bold">2.</span>
                <span>Pemegang kartu ini bekerja sesuai tugas pokok dan fungsinya berdasarkan Prinsip-Prinsip Dasar Gerakan Palang Merah dan Bulan Sabit Merah Internasional serta Undang-Undang No. 1 Tahun 2018 Tentang Kepalangmerahan.</span>
              </div>
            <?php else: ?>
              <div class="flex gap-1.5">
                <span class="font-bold">1.</span>
                <span>Pemegang kartu ini adalah Relawan Palang Merah Indonesia (PMI) dengan kedudukan sebagai <?= e($kedudukanRelawan) ?>.</span>
              </div>
              <div class="flex gap-1.5">
                <span class="font-bold">2.</span>
                <span>Pemegang kartu ini bekerja sesuai tugas pokok dan fungsinya berdasarkan Prinsip-Prinsip Dasar Gerakan Palang Merah dan Bulan Sabit Merah Internasional serta Undang-Undang No. 1 Tahun 2018 Tentang Kepalangmerahan.</span>
              </div>
            <?php endif; ?>
          </div>

          <!-- Blok Pengesahan -->
          <div class="text-[9.5px] leading-[1.3] text-slate-800 py-1">
            <?php if ($cardType === 'PENGURUS'): ?>
              <div>Mengesahkan</div>
            <?php endif; ?>
            <div>Pengurus</div>
            <div class="font-extrabold uppercase"><?= e($wilayahNama) ?></div>
            <div><?= e($ttdRole) ?></div>
            <div class="mt-4 font-bold text-[#011E41]"><?= e($ttdNama) ?></div>
          </div>

          <!-- Kotak PERHATIAN -->
          <div class="relative border-[1.5px] border-[#C8102E] px-2.5 pt-2.5 pb-2 mt-1">
            <span class="absolute -top-2 left-2.5 bg-white px-1.5 text-[10.5px] font-black text-[#C8102E] uppercase tracking-wide">
              PERHATIAN
            </span>
            <?php if ($cardType === 'PENGURUS'): ?>
              <p class="text-[8.8px] leading-[1.32] text-[#C8102E]">
                Kepada semua pihak, baik pemerintah, lembaga swadaya masyarakat, korporasi/swasta maupun perseorangan harap memberikan bantuan dan kemudahan kepada pemegang kartu ini dalam melaksanakan tugas-tugas kepalangmerahannya.
              </p>
            <?php else: ?>
              <div class="text-[8.8px] leading-[1.3] text-[#C8102E] space-y-0.5">
                <div class="flex gap-1">
                  <span>1.</span>
                  <span>Kepada semua pihak harap memberikan bantuan dan kemudahan kepada pemegang kartu ini dalam melaksanakan tugas-tugas kepalangmerahannya.</span>
                </div>
                <div class="flex gap-1">
                  <span>2.</span>
                  <span>Apabila menemukan kartu ini agar mengembalikan ke Markas PMI.</span>
                </div>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
  </div>

  <!-- Tombol Balik & Info Ringkas -->
  <div class="max-w-[390px] mx-auto space-y-2.5">
    <button type="button" @click="flipped = !flipped"
            class="w-full py-2.5 rounded-xl bg-[#011E41] hover:bg-[#022b5c] text-white text-xs font-bold shadow-sm transition">
      &#8635; <span x-text="flipped ? 'Lihat Sisi Depan' : 'Lihat Sisi Belakang'"></span>
    </button>

    <div class="bg-white rounded-xl border border-slate-200 px-3.5 py-2.5 flex items-center justify-between text-[11px]">
      <span class="text-slate-500">Status: <strong class="text-emerald-700"><?= e($m['status_keanggotaan']) ?></strong></span>
      <span class="text-slate-500">Gol. Darah: <strong class="text-[#C8102E]"><?= e($m['gol_darah'] ?: '-') ?></strong></span>
    </div>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_mobile.php'; ?>
