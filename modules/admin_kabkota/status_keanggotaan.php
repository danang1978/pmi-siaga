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

$allowedStatuses = ['AKTIF', 'CUTI', 'TIDAK_AKTIF_ALUMNI', 'DIBEKUKAN'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $userId    = (int) ($_POST['user_id'] ?? 0);
    $newStatus = trim((string) ($_POST['status_baru'] ?? ''));
    $alasan    = trim((string) ($_POST['alasan'] ?? ''));

    if (!in_array($newStatus, $allowedStatuses, true) || $alasan === '') {
        flash_set('error', 'Pilih status baru yang valid dan isi alasan perubahan.');
        redirect(route_url('admin_kabkota/status_keanggotaan'));
    }

    $chk = $pdo->prepare("SELECT status_keanggotaan FROM users WHERE id = :uid AND kabkota_id = :kab AND role = 'personil' LIMIT 1");
    $chk->execute([':uid' => $userId, ':kab' => $kabkotaId]);
    $cur = $chk->fetch();

    if (!$cur) {
        flash_set('error', 'Personil tidak ditemukan di wilayah Anda.');
        redirect(route_url('admin_kabkota/status_keanggotaan'));
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE users SET status_keanggotaan = :st WHERE id = :uid AND kabkota_id = :kab")
            ->execute([':st' => $newStatus, ':uid' => $userId, ':kab' => $kabkotaId]);
        $pdo->prepare("INSERT INTO log_status_keanggotaan (user_id, status_lama, status_baru, alasan, changed_by) VALUES (:uid, :lama, :baru, :alasan, :by)")
            ->execute([
                ':uid'    => $userId,
                ':lama'   => $cur['status_keanggotaan'],
                ':baru'   => $newStatus,
                ':alasan' => $alasan,
                ':by'     => $adminId,
            ]);
        $pdo->commit();
        flash_set('success', 'Status keanggotaan berhasil diperbarui dan dicatat ke log.');
    } catch (Throwable $e) {
        $pdo->rollBack();
        flash_set('error', 'Gagal memperbarui status: ' . $e->getMessage());
    }
    redirect(route_url('admin_kabkota/status_keanggotaan'));
}

$stmtMembers = $pdo->prepare("
    SELECT u.id, u.nik, u.nomor_mis, u.status_keanggotaan, p.nama_lengkap
    FROM users u
    LEFT JOIN profil_detail p ON p.user_id = u.id
    WHERE u.kabkota_id = :kab AND u.role = 'personil' AND u.status_keanggotaan IN ('AKTIF','CUTI','TIDAK_AKTIF_ALUMNI','DIBEKUKAN')
    ORDER BY p.nama_lengkap ASC
");
$stmtMembers->execute([':kab' => $kabkotaId]);
$members = $stmtMembers->fetchAll();

$stmtLogs = $pdo->prepare("
    SELECT l.*, p.nama_lengkap, u.nik, u.nomor_mis, adm.nama_lengkap AS admin_nama
    FROM log_status_keanggotaan l
    INNER JOIN users u ON u.id = l.user_id
    LEFT JOIN profil_detail p ON p.user_id = u.id
    LEFT JOIN profil_detail adm ON adm.user_id = l.changed_by
    WHERE u.kabkota_id = :kab
    ORDER BY l.created_at DESC
    LIMIT 100
");
$stmtLogs->execute([':kab' => $kabkotaId]);
$logs = $stmtLogs->fetchAll();

$pageTitle = 'Manajemen Status Keanggotaan';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm h-fit">
    <h2 class="text-sm font-bold text-slate-900 mb-4">Ubah Status Keanggotaan</h2>
    <form method="POST" action="<?= e(route_url('admin_kabkota/status_keanggotaan')) ?>" class="space-y-3.5">
      <?= csrf_field() ?>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Pilih Personil</label>
        <select name="user_id" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <option value="">-- Pilih Personil --</option>
          <?php foreach ($members as $m): ?>
            <option value="<?= (int) $m['id'] ?>">
              <?= e($m['nama_lengkap']) ?> (<?= e($m['nomor_mis'] ?: $m['nik']) ?>) — [<?= e($m['status_keanggotaan']) ?>]
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Status Baru</label>
        <select name="status_baru" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <option value="AKTIF">AKTIF (Dapat Ditugaskan)</option>
          <option value="CUTI">CUTI</option>
          <option value="TIDAK_AKTIF_ALUMNI">TIDAK_AKTIF_ALUMNI</option>
          <option value="DIBEKUKAN">DIBEKUKAN</option>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Alasan Perubahan *</label>
        <textarea name="alasan" rows="3" required placeholder="Jelaskan alasan perubahan status..." class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-semibold">Simpan Status &amp; Catat Log</button>
    </form>
  </div>

  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200">
      <h2 class="text-sm font-bold text-slate-900">Riwayat Perubahan Status Keanggotaan</h2>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 text-xs uppercase text-slate-600 border-b border-slate-200">
          <tr>
            <th class="px-4 py-3">Waktu</th>
            <th class="px-4 py-3">Personil</th>
            <th class="px-4 py-3">Perubahan</th>
            <th class="px-4 py-3">Alasan &amp; Oleh</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($logs as $l): ?>
            <tr class="hover:bg-slate-50">
              <td class="px-4 py-3 text-xs text-slate-500 whitespace-nowrap"><?= e($l['created_at']) ?></td>
              <td class="px-4 py-3">
                <div class="font-semibold text-slate-800"><?= e($l['nama_lengkap']) ?></div>
                <div class="text-xs font-mono text-slate-500"><?= e($l['nomor_mis'] ?: $l['nik']) ?></div>
              </td>
              <td class="px-4 py-3 text-xs">
                <span class="text-slate-500"><?= e($l['status_lama'] ?? '-') ?></span>
                &rarr;
                <span class="px-2 py-0.5 rounded-full font-semibold border <?= status_badge_class($l['status_baru']) ?>"><?= e($l['status_baru']) ?></span>
              </td>
              <td class="px-4 py-3 text-xs text-slate-600">
                <div><?= e($l['alasan'] ?? '-') ?></div>
                <div class="text-[11px] text-slate-400">Oleh: <?= e($l['admin_nama'] ?? 'Sistem') ?></div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
