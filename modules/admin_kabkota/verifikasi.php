<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['admin_kabkota']);
require_once BASE_PATH . '/helpers/whatsapp.php';

$kabkotaId = current_kabkota_id();
$adminId   = (int) current_user()['id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $postAction = (string) ($_POST['post_action'] ?? '');

    if ($postAction === 'verify_diklat' || $postAction === 'verify_penghargaan') {
        $itemId = (int) ($_POST['item_id'] ?? 0);
        $verSt  = (($_POST['verify_status'] ?? '') === 'TERVERIFIKASI') ? 'TERVERIFIKASI' : 'DITOLAK';
        $tbl    = ($postAction === 'verify_diklat') ? 'riwayat_diklat' : 'riwayat_penghargaan';
        try {
            $pdo->prepare("
                UPDATE {$tbl} t
                INNER JOIN users u ON u.id = t.user_id
                SET t.status_verifikasi = :st
                WHERE t.id = :id AND u.kabkota_id = :kab
            ")->execute([':st' => $verSt, ':id' => $itemId, ':kab' => $kabkotaId]);
            audit_log(strtoupper($postAction), $tbl, (string) $itemId, "Verifikasi usulan mandiri: {$verSt}");
            flash_set('success', 'Usulan berhasil diverifikasi (' . $verSt . ').');
        } catch (Throwable $e) {
            flash_set('error', 'Gagal memverifikasi usulan.');
        }
        redirect(route_url('admin_kabkota/verifikasi'));
    }

    $userId   = (int) ($_POST['user_id'] ?? 0);
    $decision = (string) ($_POST['decision'] ?? '');
    $nomorMis = null_if_empty((string) ($_POST['nomor_mis'] ?? ''));
    $nia      = null_if_empty((string) ($_POST['nia'] ?? ''));
    $catatan  = trim((string) ($_POST['catatan'] ?? ''));

    // Pastikan user benar-benar milik Kab/Kota ini
    $chk = $pdo->prepare("
        SELECT u.id, u.no_wa, u.status_keanggotaan, p.nama_lengkap, p.tgl_lahir
        FROM users u
        LEFT JOIN profil_detail p ON p.user_id = u.id
        WHERE u.id = :uid AND u.kabkota_id = :kab AND u.role = 'personil'
        LIMIT 1
    ");
    $chk->execute([':uid' => $userId, ':kab' => $kabkotaId]);
    $target = $chk->fetch();

    if (!$target) {
        flash_set('error', 'Data pendaftar tidak ditemukan di wilayah Anda.');
        redirect(route_url('admin_kabkota/verifikasi'));
    }

    if ($decision === 'approve') {
        if ($nia === null) {
            $nia = generate_nia($pdo, $kabkotaId, $target['tgl_lahir'] ?? null, null, $userId);
        }
        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("
                UPDATE users
                SET status_keanggotaan = 'AKTIF', nomor_mis = :mis, nia = :nia
                WHERE id = :uid AND kabkota_id = :kab
            ");
            $upd->execute([':mis' => $nomorMis, ':nia' => $nia, ':uid' => $userId, ':kab' => $kabkotaId]);

            $pdo->prepare("UPDATE profil_detail SET catatan_verifikasi = NULL WHERE user_id = :uid")->execute([':uid' => $userId]);
            $pdo->prepare("INSERT INTO log_status_keanggotaan (user_id, status_lama, status_baru, alasan, changed_by) VALUES (:uid, :lama, 'AKTIF', :alasan, :by)")
                ->execute([':uid' => $userId, ':lama' => $target['status_keanggotaan'], ':alasan' => 'Disetujui oleh Admin Kab/Kota', ':by' => $adminId]);
            $pdo->commit();

            kirim_wa($target['no_wa'], "[SIM-SDM PMI] Selamat {$target['nama_lengkap']}, pendaftaran Anda telah DISETUJUI & AKTIF. Nomor MIS: " . ($nomorMis ?: '-') . ", NIA: " . ($nia ?: '-') . ". Silakan login ke aplikasi.");
            flash_set('success', 'Pendaftar disetujui dan berstatus AKTIF.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash_set('error', 'Gagal menyetujui (cek duplikasi Nomor MIS/NIA): ' . $e->getMessage());
        }
    } elseif ($decision === 'revise') {
        $pdo->prepare("UPDATE users SET status_keanggotaan = 'REVISI' WHERE id = :uid AND kabkota_id = :kab")
            ->execute([':uid' => $userId, ':kab' => $kabkotaId]);
        $pdo->prepare("UPDATE profil_detail SET catatan_verifikasi = :cat WHERE user_id = :uid")
            ->execute([':cat' => $catatan ?: 'Mohon lengkapi berkas pendaftaran.', ':uid' => $userId]);
        $pdo->prepare("INSERT INTO log_status_keanggotaan (user_id, status_lama, status_baru, alasan, changed_by) VALUES (:uid, :lama, 'REVISI', :alasan, :by)")
            ->execute([':uid' => $userId, ':lama' => $target['status_keanggotaan'], ':alasan' => $catatan, ':by' => $adminId]);

        kirim_wa($target['no_wa'], "[SIM-SDM PMI] Halo {$target['nama_lengkap']}, pendaftaran Anda berstatus REVISI. Catatan Admin: {$catatan}");
        flash_set('warning', 'Pendaftar dikembalikan dengan status REVISI.');
    } elseif ($decision === 'reject') {
        $pdo->prepare("UPDATE users SET status_keanggotaan = 'DITOLAK' WHERE id = :uid AND kabkota_id = :kab")
            ->execute([':uid' => $userId, ':kab' => $kabkotaId]);
        $pdo->prepare("UPDATE profil_detail SET catatan_verifikasi = :cat WHERE user_id = :uid")
            ->execute([':cat' => $catatan ?: 'Pendaftaran ditolak.', ':uid' => $userId]);
        $pdo->prepare("INSERT INTO log_status_keanggotaan (user_id, status_lama, status_baru, alasan, changed_by) VALUES (:uid, :lama, 'DITOLAK', :alasan, :by)")
            ->execute([':uid' => $userId, ':lama' => $target['status_keanggotaan'], ':alasan' => $catatan, ':by' => $adminId]);

        kirim_wa($target['no_wa'], "[SIM-SDM PMI] Mohon maaf {$target['nama_lengkap']}, pendaftaran Anda DITOLAK. Alasan: {$catatan}");
        flash_set('info', 'Pendaftar telah ditolak.');
    }

    redirect(route_url('admin_kabkota/verifikasi'));
}

$misFilter = trim((string) ($_GET['mis_filter'] ?? 'all'));
$where = ["u.kabkota_id = :kab", "u.role = 'personil'", "u.status_keanggotaan IN ('MENUNGGU_VERIFIKASI','REVISI')"];
if ($misFilter === 'has_mis') {
    $where[] = "(u.nomor_mis IS NOT NULL AND u.nomor_mis <> '')";
} elseif ($misFilter === 'no_mis') {
    $where[] = "(u.nomor_mis IS NULL OR u.nomor_mis = '')";
}

$stmt = $pdo->prepare("
    SELECT u.*, p.nama_lengkap, p.instansi_sekolah, p.angkatan_diklat, p.profesi_keahlian, p.file_ktp, p.catatan_verifikasi, un.nama_unit
    FROM users u
    LEFT JOIN profil_detail p ON p.user_id = u.id
    LEFT JOIN units un ON un.id = u.unit_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY u.created_at ASC
");
$stmt->execute([':kab' => $kabkotaId]);
$queue = $stmt->fetchAll();

$pendingDiklat = [];
$pendingAwards = [];
try {
    $sd = $pdo->prepare("
        SELECT d.*, p.nama_lengkap, u.nik
        FROM riwayat_diklat d
        INNER JOIN users u ON u.id = d.user_id
        LEFT JOIN profil_detail p ON p.user_id = u.id
        WHERE u.kabkota_id = :kab AND d.status_verifikasi = 'MENUNGGU_VERIFIKASI'
        ORDER BY d.created_at DESC
    ");
    $sd->execute([':kab' => $kabkotaId]);
    $pendingDiklat = $sd->fetchAll();

    $sa = $pdo->prepare("
        SELECT a.*, p.nama_lengkap, u.nik
        FROM riwayat_penghargaan a
        INNER JOIN users u ON u.id = a.user_id
        LEFT JOIN profil_detail p ON p.user_id = u.id
        WHERE u.kabkota_id = :kab AND a.status_verifikasi = 'MENUNGGU_VERIFIKASI'
        ORDER BY a.created_at DESC
    ");
    $sa->execute([':kab' => $kabkotaId]);
    $pendingAwards = $sa->fetchAll();
} catch (Throwable $e) {
}

$pageTitle = 'Verifikasi Pendaftar & Data Mandiri';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm mb-5 flex flex-wrap items-center justify-between gap-3">
  <div class="text-sm font-semibold text-slate-700">Antrean Verifikasi: <?= count($queue) ?> pendaftar</div>
  <form method="GET" action="<?= e(url('index.php')) ?>" class="flex items-center gap-2">
    <input type="hidden" name="r" value="admin_kabkota/verifikasi">
    <select name="mis_filter" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
      <option value="all" <?= $misFilter === 'all' ? 'selected' : '' ?>>Semua Status MIS</option>
      <option value="has_mis" <?= $misFilter === 'has_mis' ? 'selected' : '' ?>>Sudah Memiliki Nomor MIS</option>
      <option value="no_mis" <?= $misFilter === 'no_mis' ? 'selected' : '' ?>>Belum Memiliki Nomor MIS</option>
    </select>
    <button type="submit" class="px-3.5 py-2 rounded-xl bg-slate-800 text-white text-xs font-semibold">Filter</button>
  </form>
</div>

<div class="space-y-4">
  <?php if (!$queue): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center text-slate-400 text-sm">
      Tidak ada pendaftar yang menunggu verifikasi saat ini.
    </div>
  <?php endif; ?>

  <?php foreach ($queue as $row): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
      <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-4 mb-4">
        <div class="flex items-center gap-4">
          <?php if (!empty($row['foto_profil'])): ?>
            <img src="<?= e(url($row['foto_profil'])) ?>" alt="Foto" class="w-14 h-14 rounded-xl object-cover border border-slate-200">
          <?php else: ?>
            <div class="w-14 h-14 rounded-xl bg-slate-100 flex items-center justify-center text-slate-400 text-xs font-bold">FOTO</div>
          <?php endif; ?>
          <div>
            <div class="flex items-center gap-2">
              <h3 class="text-base font-bold text-slate-900"><?= e($row['nama_lengkap']) ?></h3>
              <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold border <?= status_badge_class($row['status_keanggotaan']) ?>"><?= e($row['status_keanggotaan']) ?></span>
            </div>
            <div class="text-xs text-slate-600 mt-0.5">
              NIK: <span class="font-mono font-semibold"><?= e($row['nik']) ?></span> &bull;
              WA: <span class="font-mono"><?= e($row['no_wa']) ?></span>
            </div>
            <div class="text-xs text-slate-500 mt-0.5">
              <?= e(unsur_label($row['unsur_sdm'])) ?> &bull; <?= e($row['nama_unit'] ?? 'Belum pilih unit') ?> &bull; <?= e($row['instansi_sekolah'] ?? '-') ?>
            </div>
          </div>
        </div>
        <div class="flex items-center gap-2"></div>
      </div>

      <form method="POST" action="<?= e(route_url('admin_kabkota/verifikasi')) ?>" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
        <?= csrf_field() ?>
        <input type="hidden" name="user_id" value="<?= (int) $row['id'] ?>">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Nomor MIS (Validasi/Input)</label>
          <input type="text" name="nomor_mis" value="<?= e($row['nomor_mis'] ?? '') ?>" placeholder="MIS-xxxx-xxxx"
                 class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs font-mono">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">NIA (Opsional)</label>
          <input type="text" name="nia" value="<?= e($row['nia'] ?? '') ?>" placeholder="NIA-..."
                 class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs font-mono">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan (untuk Revisi/Tolak)</label>
          <input type="text" name="catatan" value="<?= e($row['catatan_verifikasi'] ?? '') ?>" placeholder="Alasan revisi / tolak..."
                 class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
        </div>
        <div class="flex gap-2">
          <button type="submit" name="decision" value="approve" class="flex-1 py-2 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">Setujui</button>
          <button type="submit" name="decision" value="revise" class="py-2 px-3 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-semibold">Revisi</button>
          <button type="submit" name="decision" value="reject" class="py-2 px-3 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold" data-confirm="Tolak pendaftar ini?">Tolak</button>
        </div>
      </form>
    </div>
  <?php endforeach; ?>
</div>

<?php if (!empty($pendingDiklat) || !empty($pendingAwards)): ?>
<div class="mt-7 bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
  <div>
    <h2 class="text-sm font-bold text-[#011E41]">Verifikasi Usulan Diklat &amp; Penghargaan Mandiri</h2>
    <p class="text-xs text-slate-500">Data yang diinput mandiri oleh personil wilayah Anda dan menunggu persetujuan Admin.</p>
  </div>

  <?php if (!empty($pendingDiklat)): ?>
  <div class="space-y-2">
    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Usulan Diklat / Pelatihan (<?= count($pendingDiklat) ?>)</h3>
    <div class="divide-y divide-slate-100 border border-slate-200 rounded-xl">
      <?php foreach ($pendingDiklat as $pd): ?>
        <div class="p-3.5 flex flex-wrap items-center justify-between gap-3 text-xs">
          <div>
            <div class="font-bold text-[#011E41]"><?= e($pd['nama_lengkap'] ?: $pd['nik']) ?> &mdash; <?= e($pd['nama_diklat']) ?></div>
            <div class="text-slate-500"><?= e($pd['penyelenggara']) ?> &bull; <?= e($pd['kategori_diklat']) ?><?= !empty($pd['nomor_sertifikat']) ? ' • Sertifikat: ' . e($pd['nomor_sertifikat']) : '' ?></div>
          </div>
          <form method="POST" action="<?= e(route_url('admin_kabkota/verifikasi')) ?>" class="flex items-center gap-1.5">
            <?= csrf_field() ?>
            <input type="hidden" name="post_action" value="verify_diklat">
            <input type="hidden" name="item_id" value="<?= (int) $pd['id'] ?>">
            <button type="submit" name="verify_status" value="TERVERIFIKASI" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold">Setujui</button>
            <button type="submit" name="verify_status" value="DITOLAK" class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-semibold">Tolak</button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php if (!empty($pendingAwards)): ?>
  <div class="space-y-2">
    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Usulan Penghargaan (<?= count($pendingAwards) ?>)</h3>
    <div class="divide-y divide-slate-100 border border-slate-200 rounded-xl">
      <?php foreach ($pendingAwards as $pa): ?>
        <div class="p-3.5 flex flex-wrap items-center justify-between gap-3 text-xs">
          <div>
            <div class="font-bold text-[#011E41]"><?= e($pa['nama_lengkap'] ?: $pa['nik']) ?> &mdash; <?= e($pa['nama_penghargaan']) ?></div>
            <div class="text-slate-500"><?= e($pa['pemberi']) ?> &bull; Tingkat <?= e($pa['tingkat']) ?><?= !empty($pa['nomor_piagam']) ? ' • Piagam: ' . e($pa['nomor_piagam']) : '' ?></div>
          </div>
          <form method="POST" action="<?= e(route_url('admin_kabkota/verifikasi')) ?>" class="flex items-center gap-1.5">
            <?= csrf_field() ?>
            <input type="hidden" name="post_action" value="verify_penghargaan">
            <input type="hidden" name="item_id" value="<?= (int) $pa['id'] ?>">
            <button type="submit" name="verify_status" value="TERVERIFIKASI" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold">Setujui</button>
            <button type="submit" name="verify_status" value="DITOLAK" class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-semibold">Tolak</button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
