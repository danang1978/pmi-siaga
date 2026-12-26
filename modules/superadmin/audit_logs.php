<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin']);
$pdo = db();

$q = trim((string) ($_GET['q'] ?? ''));
$where = '1=1';
$params = [];
if ($q !== '') {
    $where = "(a.action LIKE :q1 OR a.details LIKE :q2 OR p.nama_lengkap LIKE :q3)";
    $like = '%' . $q . '%';
    $params = [':q1' => $like, ':q2' => $like, ':q3' => $like];
}

$stmt = $pdo->prepare("
    SELECT a.*, p.nama_lengkap
    FROM audit_logs a
    LEFT JOIN profil_detail p ON p.user_id = a.user_id
    WHERE {$where}
    ORDER BY a.created_at DESC
    LIMIT 200
");
$stmt->execute($params);
$logs = $stmt->fetchAll();

$pageTitle = 'Audit Log Keamanan & Aktivitas';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="bg-white rounded-xl border border-slate-200/90 p-4 mb-5 flex flex-wrap items-center justify-between gap-3">
  <div class="text-xs font-semibold text-slate-600">Menampilkan <?= count($logs) ?> catatan terbaru</div>
  <form method="GET" action="<?= e(url('index.php')) ?>" class="flex gap-2">
    <input type="hidden" name="r" value="superadmin/audit_logs">
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari aksi / detail / aktor..." class="px-3 py-2 rounded-xl border border-slate-300 text-xs">
    <button type="submit" class="px-4 py-2 rounded-xl bg-[#011E41] text-white text-xs font-semibold">Cari</button>
  </form>
</div>

<div class="bg-white rounded-xl border border-slate-200/90 overflow-hidden">
  <div class="overflow-x-auto">
    <table class="w-full text-xs text-left">
      <thead class="bg-[#EEF3F8] text-[#011E41] uppercase tracking-wider border-b border-slate-200">
        <tr>
          <th class="px-4 py-3">Waktu</th>
          <th class="px-4 py-3">Aktor &amp; Role</th>
          <th class="px-4 py-3">Aksi</th>
          <th class="px-4 py-3">Target</th>
          <th class="px-4 py-3">Detail</th>
          <th class="px-4 py-3">IP</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php if (!$logs): ?>
          <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada catatan audit log.</td></tr>
        <?php endif; ?>
        <?php foreach ($logs as $l): ?>
          <tr class="hover:bg-slate-50/70">
            <td class="px-4 py-2.5 font-mono text-slate-500 whitespace-nowrap"><?= e($l['created_at']) ?></td>
            <td class="px-4 py-2.5">
              <div class="font-semibold text-[#011E41]"><?= e($l['nama_lengkap'] ?? 'Sistem') ?></div>
              <div class="text-[10px] font-mono text-slate-500"><?= e($l['role_key'] ?? '-') ?></div>
            </td>
            <td class="px-4 py-2.5 font-mono font-semibold text-[#EE2436]"><?= e($l['action']) ?></td>
            <td class="px-4 py-2.5 font-mono text-slate-600"><?= e(($l['target_type'] ?? '-') . ':' . ($l['target_id'] ?? '-')) ?></td>
            <td class="px-4 py-2.5 text-slate-700"><?= e($l['details'] ?? '-') ?></td>
            <td class="px-4 py-2.5 font-mono text-slate-400"><?= e($l['ip_address'] ?? '-') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
