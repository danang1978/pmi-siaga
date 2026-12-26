<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin']);
$pdo = db();

$totalUsers   = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$totalRoles   = (int) $pdo->query("SELECT COUNT(*) FROM rbac_roles")->fetchColumn();
$totalPerms   = (int) $pdo->query("SELECT COUNT(*) FROM rbac_permissions")->fetchColumn();
$totalWilayah = (int) $pdo->query("SELECT COUNT(*) FROM wilayah_kabkota")->fetchColumn();
$totalUnits   = (int) $pdo->query("SELECT COUNT(*) FROM units")->fetchColumn();
$totalSt      = (int) $pdo->query("SELECT COUNT(*) FROM penugasan")->fetchColumn();

$roleCounts = $pdo->query("
    SELECT r.role_key, r.nama_role, r.deskripsi, COUNT(u.id) AS total_akun
    FROM rbac_roles r
    LEFT JOIN users u ON u.role = r.role_key
    GROUP BY r.role_key, r.nama_role, r.deskripsi
    ORDER BY FIELD(r.role_key, 'superadmin','admin_prov','pimpinan','admin_kabkota','personil')
")->fetchAll();

$recentLogs = $pdo->query("
    SELECT a.*, p.nama_lengkap
    FROM audit_logs a
    LEFT JOIN profil_detail p ON p.user_id = a.user_id
    ORDER BY a.created_at DESC
    LIMIT 10
")->fetchAll();

$pageTitle = 'Dashboard Superadmin & RBAC';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
  <a href="<?= e(route_url('superadmin/users')) ?>" class="bg-white rounded-xl border border-slate-200/90 p-5 hover:border-slate-300 transition">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Pengguna</span>
      <span class="w-2 h-2 rounded-full bg-[#011E41]"></span>
    </div>
    <div class="mt-2.5 text-3xl font-extrabold text-[#011E41] tabular-nums"><?= $totalUsers ?></div>
    <div class="mt-1 text-xs text-slate-500">Kelola pengguna global &rarr;</div>
  </a>

  <a href="<?= e(route_url('superadmin/rbac')) ?>" class="bg-white rounded-xl border border-slate-200/90 p-5 hover:border-slate-300 transition">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Role &amp; Permission</span>
      <span class="w-2 h-2 rounded-full bg-[#EE2436]"></span>
    </div>
    <div class="mt-2.5 text-3xl font-extrabold text-[#011E41] tabular-nums"><?= $totalRoles ?> <span class="text-sm font-semibold text-slate-400">/ <?= $totalPerms ?> izin</span></div>
    <div class="mt-1 text-xs text-[#EE2436] font-medium">Atur matriks RBAC &rarr;</div>
  </a>

  <div class="bg-white rounded-xl border border-slate-200/90 p-5">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Wilayah &amp; Unit</span>
      <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
    </div>
    <div class="mt-2.5 text-3xl font-extrabold text-[#011E41] tabular-nums"><?= $totalWilayah ?> <span class="text-sm font-semibold text-slate-400">/ <?= $totalUnits ?> unit</span></div>
    <div class="mt-1 text-xs text-slate-500">Kab/Kota &amp; markas aktif</div>
  </div>

  <div class="bg-white rounded-xl border border-slate-200/90 p-5">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Surat Tugas</span>
      <span class="w-2 h-2 rounded-full bg-sky-500"></span>
    </div>
    <div class="mt-2.5 text-3xl font-extrabold text-[#011E41] tabular-nums"><?= $totalSt ?></div>
    <div class="mt-1 text-xs text-slate-500">Provinsi &amp; Kab/Kota</div>
  </div>
</div>

<?php
$scopeKabkotaId = null;
$sdmRoute = 'admin_prov/sdm';
require BASE_PATH . '/templates/partials/sdm_unsur_summary.php';
?>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
  <div class="bg-white rounded-xl border border-slate-200/90 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
      <h2 class="text-sm font-bold text-[#011E41]">Distribusi Role Sistem</h2>
      <a href="<?= e(route_url('superadmin/rbac')) ?>" class="text-xs font-semibold text-[#EE2436] hover:underline">Matriks RBAC &rarr;</a>
    </div>
    <div class="divide-y divide-slate-100">
      <?php foreach ($roleCounts as $rc): ?>
        <div class="px-5 py-3.5 flex items-center justify-between gap-4">
          <div class="min-w-0">
            <div class="flex items-center gap-2">
              <span class="font-semibold text-sm text-[#011E41]"><?= e($rc['nama_role']) ?></span>
              <span class="px-2 py-0.5 rounded bg-[#EEF3F8] text-[#011E41] font-mono text-[10px] font-semibold"><?= e($rc['role_key']) ?></span>
            </div>
            <p class="text-xs text-slate-500 truncate mt-0.5"><?= e($rc['deskripsi'] ?? '') ?></p>
          </div>
          <div class="text-lg font-extrabold text-[#011E41] tabular-nums shrink-0"><?= (int) $rc['total_akun'] ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="bg-white rounded-xl border border-slate-200/90 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
      <h2 class="text-sm font-bold text-[#011E41]">Aktivitas &amp; Audit Log Terbaru</h2>
      <a href="<?= e(route_url('superadmin/audit_logs')) ?>" class="text-xs font-semibold text-[#EE2436] hover:underline">Semua Log &rarr;</a>
    </div>
    <div class="divide-y divide-slate-100">
      <?php if (!$recentLogs): ?>
        <div class="p-8 text-center text-xs text-slate-400">Belum ada aktivitas tercatat di audit log.</div>
      <?php endif; ?>
      <?php foreach ($recentLogs as $log): ?>
        <div class="px-5 py-3 text-xs flex items-start justify-between gap-3">
          <div class="min-w-0">
            <div class="font-semibold text-[#011E41]"><?= e($log['action']) ?></div>
            <div class="text-slate-500 truncate"><?= e($log['nama_lengkap'] ?? 'Sistem') ?> &bull; <?= e($log['details'] ?? '-') ?></div>
          </div>
          <span class="font-mono text-[11px] text-slate-400 shrink-0"><?= e(substr((string) $log['created_at'], 0, 16)) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
