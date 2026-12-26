<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['admin_kabkota']);
$kabkotaId = current_kabkota_id();
$adminId   = (int) current_user()['id'];
$pdo = db();
$report = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    if (!class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
        flash_set('error', 'Library PhpSpreadsheet belum terpasang. Jalankan composer install.');
        redirect(route_url('admin_kabkota/sdm_import'));
    }

    if (empty($_FILES['excel_file']['tmp_name'])) {
        flash_set('error', 'Pilih file Excel (.xlsx/.xls) atau CSV terlebih dahulu.');
        redirect(route_url('admin_kabkota/sdm_import'));
    }

    $defaultPass = (string) ($_POST['default_password'] ?? 'PmiJateng2026!');
    $unitId      = (int) ($_POST['default_unit_id'] ?? 0);
    $allowedUnsur = ['PMR_MULA','PMR_MADYA','PMR_WIRA','KSR_PT','KSR_MARKAS','TSR','PEGAWAI','PENGURUS'];
    $allowedGol   = ['A','B','AB','O','TIDAK_TAHU'];

    try {
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($_FILES['excel_file']['tmp_name']);
        $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
    } catch (Throwable $e) {
        flash_set('error', 'Gagal membaca file spreadsheet: ' . $e->getMessage());
        redirect(route_url('admin_kabkota/sdm_import'));
    }

    $inserted = 0;
    $skipped  = [];
    $passHash = password_hash($defaultPass ?: 'PmiJateng2026!', PASSWORD_DEFAULT);

    $pdo->beginTransaction();
    try {
        $stmtUser = $pdo->prepare("
            INSERT INTO users (nik, nomor_mis, nia, email, no_wa, password, must_change_password, role, kabkota_id, unit_id, unsur_sdm, status_keanggotaan)
            VALUES (:nik, :mis, :nia, :email, :wa, :pw, 1, 'personil', :kab, :unit, :unsur, 'AKTIF')
        ");
        $stmtProf = $pdo->prepare("
            INSERT INTO profil_detail (user_id, nama_lengkap, gol_darah, instansi_sekolah)
            VALUES (:uid, :nama, :gol, :inst)
        ");
        $stmtLog = $pdo->prepare("
            INSERT INTO log_status_keanggotaan (user_id, status_lama, status_baru, alasan, changed_by)
            VALUES (:uid, NULL, 'AKTIF', 'Import massal Excel oleh Admin Kab/Kota', :by)
        ");
        $stmtDup = $pdo->prepare("SELECT id FROM users WHERE nik = :nik OR (:mis IS NOT NULL AND nomor_mis = :mis2) LIMIT 1");

        foreach ($rows as $i => $r) {
            if ($i === 0) {
                continue; // skip header
            }
            $nik      = preg_replace('/\D+/', '', (string) ($r[0] ?? '')) ?? '';
            $nomorMis = null_if_empty((string) ($r[1] ?? ''));
            $nia      = null_if_empty((string) ($r[2] ?? ''));
            $nama     = trim((string) ($r[3] ?? ''));
            $noWa     = normalize_wa((string) ($r[4] ?? ''));
            $email    = null_if_empty((string) ($r[5] ?? ''));
            $unsur    = strtoupper(trim((string) ($r[6] ?? 'TSR')));
            $gol      = strtoupper(trim((string) ($r[7] ?? 'TIDAK_TAHU')));
            $instansi = trim((string) ($r[8] ?? ''));

            if (strlen($nik) !== 16 || $nama === '' || $noWa === '') {
                if ($nik !== '' || $nama !== '') {
                    $skipped[] = 'Baris ' . ($i + 1) . ': NIK harus 16 digit, Nama & No. WA wajib diisi.';
                }
                continue;
            }
            if (!in_array($unsur, $allowedUnsur, true)) {
                $unsur = 'TSR';
            }
            if (!in_array($gol, $allowedGol, true)) {
                $gol = 'TIDAK_TAHU';
            }

            $stmtDup->execute([':nik' => $nik, ':mis' => $nomorMis, ':mis2' => $nomorMis]);
            if ($stmtDup->fetch()) {
                $skipped[] = 'Baris ' . ($i + 1) . " ({$nama}): NIK atau Nomor MIS sudah terdaftar.";
                continue;
            }

            $stmtUser->execute([
                ':nik'   => $nik,
                ':mis'   => $nomorMis,
                ':nia'   => $nia,
                ':email' => $email,
                ':wa'    => $noWa,
                ':pw'    => $passHash,
                ':kab'   => $kabkotaId,
                ':unit'  => $unitId > 0 ? $unitId : null,
                ':unsur' => $unsur,
            ]);
            $uid = (int) $pdo->lastInsertId();
            $stmtProf->execute([':uid' => $uid, ':nama' => $nama, ':gol' => $gol, ':inst' => $instansi ?: null]);
            $stmtLog->execute([':uid' => $uid, ':by' => $adminId]);
            $inserted++;
        }

        $pdo->commit();
        $report = ['inserted' => $inserted, 'skipped' => $skipped];
        flash_set('success', "Import selesai: {$inserted} SDM berhasil ditambahkan dengan status AKTIF.");
    } catch (Throwable $e) {
        $pdo->rollBack();
        flash_set('error', 'Import dibatalkan karena error: ' . $e->getMessage());
    }
}

$stmtUnits = $pdo->prepare("SELECT id, nama_unit FROM units WHERE kabkota_id = :kab ORDER BY nama_unit ASC");
$stmtUnits->execute([':kab' => $kabkotaId]);
$units = $stmtUnits->fetchAll();

$pageTitle = 'Import Massal Excel SDM';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="max-w-3xl space-y-6">
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <div>
        <h2 class="text-base font-bold text-slate-900">Import Data Relawan / SDM dari Excel/CSV</h2>
        <p class="text-xs text-slate-500">Akun hasil import otomatis berstatus <strong>AKTIF</strong> dan wajib ganti password saat login pertama.</p>
      </div>
      <a href="<?= e(route_url('admin_kabkota/sdm_template')) ?>" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">
        Unduh Template (.xlsx)
      </a>
    </div>

    <form method="POST" action="<?= e(route_url('admin_kabkota/sdm_import')) ?>" enctype="multipart/form-data" class="space-y-4">
      <?= csrf_field() ?>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Unit Default (Opsional)</label>
          <select name="default_unit_id" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="0">-- Tanpa Unit Default --</option>
            <?php foreach ($units as $u): ?>
              <option value="<?= (int) $u['id'] ?>"><?= e($u['nama_unit']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Password Awal Default</label>
          <input type="text" name="default_password" value="PmiJateng2026!" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>

      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">File Excel (.xlsx / .xls / .csv)</label>
        <input type="file" name="excel_file" required accept=".xlsx,.xls,.csv"
               class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:bg-red-50 file:text-red-700 file:font-semibold">
        <p class="mt-1.5 text-[11px] text-slate-500">Urutan kolom: <code>nik | nomor_mis | nia | nama_lengkap | no_wa | email | unsur_sdm | gol_darah | instansi_sekolah</code></p>
      </div>

      <button type="submit" class="px-5 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white text-sm font-semibold">
        Proses Import SDM
      </button>
    </form>
  </div>

  <?php if ($report !== null && !empty($report['skipped'])): ?>
    <div class="bg-amber-50 border border-amber-200 rounded-2xl p-5">
      <h3 class="text-xs font-bold text-amber-900 uppercase mb-2">Baris Dilewati (<?= count($report['skipped']) ?>)</h3>
      <ul class="list-disc pl-5 space-y-1 text-xs text-amber-800">
        <?php foreach ($report['skipped'] as $msg): ?>
          <li><?= e($msg) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
