<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['admin_kabkota']);
$kabkotaId = current_kabkota_id();
$pdo = db();
$allowedUnsur = ['PMR_MULA','PMR_MADYA','PMR_WIRA','KSR_PT','KSR_MARKAS','TSR','PEGAWAI','PENGURUS'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = (string) ($_POST['action'] ?? '');

    if ($act === 'save') {
        $id    = (int) ($_POST['id'] ?? 0);
        $niu   = null_if_empty(trim((string) ($_POST['nomor_induk_unit'] ?? '')));
        $nama  = trim((string) ($_POST['nama_unit'] ?? ''));
        $unsur = trim((string) ($_POST['jenis_unsur'] ?? ''));

        if ($nama === '' || !in_array($unsur, $allowedUnsur, true)) {
            flash_set('error', 'Nama unit dan jenis unsur wajib diisi.');
            redirect(route_url('admin_kabkota/units'));
        }

        if ($niu === null) {
            $niu = generate_nomor_induk_unit($pdo, $kabkotaId, $unsur, $id);
        } else {
            $niu = mb_substr($niu, 0, 50);
        }

        if ($id > 0) {
            $stmt = $pdo->prepare("UPDATE units SET nomor_induk_unit = :niu, nama_unit = :nama, jenis_unsur = :unsur WHERE id = :id AND kabkota_id = :kab");
            $stmt->execute([':niu' => $niu, ':nama' => $nama, ':unsur' => $unsur, ':id' => $id, ':kab' => $kabkotaId]);
            flash_set('success', "Unit berhasil diperbarui ({$niu}).");
        } else {
            $stmt = $pdo->prepare("INSERT INTO units (kabkota_id, nomor_induk_unit, nama_unit, jenis_unsur) VALUES (:kab, :niu, :nama, :unsur)");
            $stmt->execute([':kab' => $kabkotaId, ':niu' => $niu, ':nama' => $nama, ':unsur' => $unsur]);
            flash_set('success', "Unit baru berhasil ditambahkan ({$niu}).");
        }
        redirect(route_url('admin_kabkota/units'));
    }

    if ($act === 'standardize_all') {
        $stW = $pdo->prepare("SELECT kode_wilayah FROM wilayah_kabkota WHERE id = :kab LIMIT 1");
        $stW->execute([':kab' => $kabkotaId]);
        $digits = preg_replace('/\D+/', '', (string) ($stW->fetchColumn() ?: ''));
        $prov   = strlen($digits) >= 2 ? substr($digits, 0, 2) : '33';
        $kab    = strlen($digits) >= 4 ? substr($digits, 2, 2) : str_pad((string) $kabkotaId, 2, '0', STR_PAD_LEFT);

        $stAll = $pdo->prepare("SELECT id, jenis_unsur FROM units WHERE kabkota_id = :kab ORDER BY jenis_unsur ASC, id ASC");
        $stAll->execute([':kab' => $kabkotaId]);
        $allRows = $stAll->fetchAll();

        $seq = [];
        $upd = $pdo->prepare("UPDATE units SET nomor_induk_unit = :niu WHERE id = :id AND kabkota_id = :kab");
        foreach ($allRows as $row) {
            $uKey = (string) $row['jenis_unsur'];
            $seq[$uKey] = ($seq[$uKey] ?? 0) + 1;
            $code = "{$prov}.{$kab}." . unit_tingkatan_code($uKey) . '.' . str_pad((string) $seq[$uKey], 3, '0', STR_PAD_LEFT);
            $upd->execute([':niu' => $code, ':id' => (int) $row['id'], ':kab' => $kabkotaId]);
        }
        flash_set('success', count($allRows) . ' kode unit berhasil diseragamkan sesuai format Provinsi.Kabupaten.Tingkatan.Urut.');
        redirect(route_url('admin_kabkota/units'));
    }

    if ($act === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM units WHERE id = :id AND kabkota_id = :kab");
        $stmt->execute([':id' => $id, ':kab' => $kabkotaId]);
        flash_set('success', 'Unit dihapus.');
        redirect(route_url('admin_kabkota/units'));
    }
}

$editRow = null;
if (isset($_GET['edit'])) {
    $s = $pdo->prepare("SELECT * FROM units WHERE id = :id AND kabkota_id = :kab");
    $s->execute([':id' => (int) $_GET['edit'], ':kab' => $kabkotaId]);
    $editRow = $s->fetch();
}

$stmtList = $pdo->prepare("SELECT * FROM units WHERE kabkota_id = :kab ORDER BY jenis_unsur ASC, id ASC");
$stmtList->execute([':kab' => $kabkotaId]);
$units = $stmtList->fetchAll();

$stW = $pdo->prepare("SELECT kode_wilayah FROM wilayah_kabkota WHERE id = :kab LIMIT 1");
$stW->execute([':kab' => $kabkotaId]);
$digits = preg_replace('/\D+/', '', (string) ($stW->fetchColumn() ?: ''));
$provCode = strlen($digits) >= 2 ? substr($digits, 0, 2) : '33';
$kabCode  = strlen($digits) >= 4 ? substr($digits, 2, 2) : str_pad((string) $kabkotaId, 2, '0', STR_PAD_LEFT);

$pageTitle = 'Kelola Unit & Markas';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="bg-[#EEF3F8] border border-[#011E41]/20 rounded-2xl p-4 mb-6 space-y-3">
  <div class="flex flex-wrap items-center justify-between gap-2">
    <div>
      <h2 class="text-xs font-extrabold uppercase tracking-wider text-[#011E41]">Panduan Format Pengkodean Unit (PP.KK.TT.NNN)</h2>
      <p class="text-[11px] text-slate-600 mt-0.5">
        <strong class="font-mono text-[#011E41]">PP</strong> = Kode Provinsi (<span class="font-mono"><?= e($provCode) ?></span>) &bull;
        <strong class="font-mono text-[#011E41]">KK</strong> = Kode Kab/Kota (<span class="font-mono"><?= e($kabCode) ?></span>) &bull;
        <strong class="font-mono text-[#011E41]">TT</strong> = Kode Tingkatan (2 digit) &bull;
        <strong class="font-mono text-[#011E41]">NNN</strong> = Nomor Urut (3 digit)
      </p>
    </div>
    <span class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-[11px] font-semibold text-[#011E41]">
      Contoh Wilayah Anda: <strong class="font-mono text-[#EE2436]"><?= e("{$provCode}.{$kabCode}.04.001") ?></strong>
    </span>
  </div>
  <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-2 text-[11px]">
    <?php
    $kodeInfo = [
        '01' => 'PMR Mula',
        '02' => 'PMR Madya',
        '03' => 'PMR Wira',
        '04' => 'KSR Markas',
        '05' => 'KSR Kampus/PT',
        '06' => 'TSR',
        '07' => 'Pegawai',
        '08' => 'Pengurus',
    ];
    foreach ($kodeInfo as $kd => $lbl):
    ?>
      <div class="bg-white rounded-xl border border-slate-200 px-2.5 py-1.5 flex items-center gap-1.5">
        <span class="px-1.5 py-0.5 rounded bg-[#011E41] text-white font-mono font-bold text-[10px]"><?= e($kd) ?></span>
        <span class="font-semibold text-[#011E41] truncate"><?= e($lbl) ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm h-fit">
    <h2 class="text-sm font-bold text-slate-900 mb-4"><?= $editRow ? 'Edit Unit' : 'Tambah Unit Baru' ?></h2>
    <form method="POST" action="<?= e(route_url('admin_kabkota/units')) ?>" class="space-y-3">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int) ($editRow['id'] ?? 0) ?>">
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Nomor Induk Unit</label>
        <input type="text" name="nomor_induk_unit" maxlength="50" value="<?= e($editRow['nomor_induk_unit'] ?? '') ?>" placeholder="Kosongkan untuk otomatis"
               class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm font-mono">
        <p class="text-[11px] text-slate-500 mt-1">
          Format angka: <span id="niuPreview" class="font-mono font-bold text-[#011E41]"><?= e("{$provCode}.{$kabCode}.01.001") ?></span>
          <span class="block text-[10px] text-slate-400 mt-0.5">01:PMR Mula, 02:Madya, 03:Wira, 04:KSR Markas, 05:KSR Kampus, 06:TSR, 07:Pegawai, 08:Pengurus</span>
        </p>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Unit / Sekolah / Kampus</label>
        <input type="text" name="nama_unit" required value="<?= e($editRow['nama_unit'] ?? '') ?>" placeholder="Contoh: KSR Markas..."
               class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Jenis Unsur</label>
        <select id="unit_jenis_unsur" name="jenis_unsur" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <?php foreach ($allowedUnsur as $u): ?>
            <option value="<?= $u ?>" <?= ($editRow['jenis_unsur'] ?? '') === $u ? 'selected' : '' ?>><?= e(unsur_label($u)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="flex gap-2 pt-2">
        <button type="submit" class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-semibold">Simpan</button>
        <?php if ($editRow): ?>
          <a href="<?= e(route_url('admin_kabkota/units')) ?>" class="px-4 py-2 rounded-xl border border-slate-300 text-xs font-semibold text-slate-600">Batal</a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
      <h2 class="text-sm font-bold text-slate-900">Daftar Unit Wilayah (<?= count($units) ?>)</h2>
      <?php if ($units): ?>
        <form method="POST" action="<?= e(route_url('admin_kabkota/units')) ?>" data-confirm="Seragamkan seluruh kode unit wilayah Anda ke format Provinsi.Kabupaten.Tingkatan.Urut?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="standardize_all">
          <button type="submit" class="px-3 py-1.5 rounded-xl border border-[#011E41]/25 bg-[#EEF3F8] hover:bg-[#011E41] text-[#011E41] hover:text-white text-xs font-semibold transition">
            Seragamkan Semua Kode Unit
          </button>
        </form>
      <?php endif; ?>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 text-xs uppercase text-slate-600 border-b border-slate-200">
          <tr>
            <th class="px-4 py-3">Nomor Induk Unit</th>
            <th class="px-4 py-3">Nama Unit</th>
            <th class="px-4 py-3">Unsur</th>
            <th class="px-4 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($units as $u): ?>
            <tr class="hover:bg-slate-50">
              <td class="px-4 py-3 font-mono text-xs text-slate-700"><?= e($u['nomor_induk_unit'] ?: '-') ?></td>
              <td class="px-4 py-3 font-semibold text-slate-800"><?= e($u['nama_unit']) ?></td>
              <td class="px-4 py-3 text-xs font-medium text-slate-600"><?= e(unsur_label($u['jenis_unsur'])) ?></td>
              <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                <a href="<?= e(route_url('admin_kabkota/units', ['edit' => $u['id']])) ?>" class="text-xs font-semibold text-sky-600 hover:underline">Edit</a>
                <form method="POST" action="<?= e(route_url('admin_kabkota/units')) ?>" class="inline" data-confirm="Hapus unit ini?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                  <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline">Hapus</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<script>
(function () {
  const unsurEl = document.getElementById('unit_jenis_unsur');
  const prevEl  = document.getElementById('niuPreview');
  if (!unsurEl || !prevEl) return;
  const map = {
    PMR_MULA: '01', PMR_MADYA: '02', PMR_WIRA: '03',
    KSR_MARKAS: '04', KSR_PT: '05', TSR: '06',
    PEGAWAI: '07', PENGURUS: '08'
  };
  const updatePrev = () => {
    const t = map[unsurEl.value] || '99';
    prevEl.textContent = '<?= e($provCode) ?>.<?= e($kabCode) ?>.' + t + '.001';
  };
  unsurEl.addEventListener('change', updatePrev);
  updatePrev();
})();
</script>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
