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
    $act = (string) ($_POST['action'] ?? '');

    if ($act === 'create_mutasi') {
        $userId        = (int) ($_POST['user_id'] ?? 0);
        $kabTujuanId   = (int) ($_POST['kabkota_tujuan_id'] ?? 0);
        $alasan        = trim((string) ($_POST['alasan'] ?? ''));

        $chk = $pdo->prepare("SELECT id, unit_id, unsur_sdm, status_keanggotaan FROM users WHERE id = :uid AND kabkota_id = :kab AND role = 'personil' LIMIT 1");
        $chk->execute([':uid' => $userId, ':kab' => $kabkotaId]);
        $u = $chk->fetch();

        if (!$u || $kabTujuanId <= 0 || $kabTujuanId === $kabkotaId || $alasan === '') {
            flash_set('error', 'Data pengajuan mutasi tidak valid (tujuan harus berbeda dari wilayah asal).');
            redirect(route_url('admin_kabkota/mutasi'));
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare("
                INSERT INTO riwayat_mutasi (user_id, kabkota_asal_id, unit_asal_id, unsur_asal, kabkota_tujuan_id, alasan, status_mutasi)
                VALUES (:uid, :asal, :uasal, :unsur, :tuj, :alasan, 'PENGAJUAN')
            ")->execute([
                ':uid'    => $userId,
                ':asal'   => $kabkotaId,
                ':uasal'  => $u['unit_id'],
                ':unsur'  => $u['unsur_sdm'],
                ':tuj'    => $kabTujuanId,
                ':alasan' => $alasan,
            ]);
            $pdo->prepare("UPDATE users SET status_keanggotaan = 'PROSES_MUTASI' WHERE id = :uid AND kabkota_id = :kab")
                ->execute([':uid' => $userId, ':kab' => $kabkotaId]);
            $pdo->commit();
            flash_set('success', 'Pengajuan mutasi dibuat. Silakan klik "Lepas Anggota" untuk meneruskan ke Admin Tujuan.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash_set('error', 'Gagal membuat pengajuan mutasi: ' . $e->getMessage());
        }
        redirect(route_url('admin_kabkota/mutasi'));
    }

    if ($act === 'lepas_asal') {
        $mutasiId = (int) ($_POST['mutasi_id'] ?? 0);
        $chk = $pdo->prepare("
            SELECT m.*, u.no_wa, p.nama_lengkap
            FROM riwayat_mutasi m
            INNER JOIN users u ON u.id = m.user_id
            LEFT JOIN profil_detail p ON p.user_id = u.id
            WHERE m.id = :mid AND m.kabkota_asal_id = :kab AND m.status_mutasi = 'PENGAJUAN'
            LIMIT 1
        ");
        $chk->execute([':mid' => $mutasiId, ':kab' => $kabkotaId]);
        $m = $chk->fetch();

        if ($m) {
            $pdo->prepare("UPDATE riwayat_mutasi SET status_mutasi = 'DILEPAS_ASAL', approved_asal_by = :by WHERE id = :mid")
                ->execute([':by' => $adminId, ':mid' => $mutasiId]);

            $admTuj = $pdo->prepare("SELECT no_wa FROM users WHERE role = 'admin_kabkota' AND kabkota_id = :kab AND status_keanggotaan = 'AKTIF'");
            $admTuj->execute([':kab' => (int) $m['kabkota_tujuan_id']]);
            foreach ($admTuj->fetchAll() as $adm) {
                kirim_wa($adm['no_wa'], "[SIM-SDM PMI] Mutasi Masuk: {$m['nama_lengkap']} telah dilepas oleh daerah asal. Silakan proses Terima Anggota di panel Mutasi.");
            }
            flash_set('success', 'Anggota dilepas dari daerah asal dan diteruskan ke antrean Admin Kab/Kota tujuan.');
        }
        redirect(route_url('admin_kabkota/mutasi'));
    }

    if ($act === 'tolak_mutasi') {
        $mutasiId = (int) ($_POST['mutasi_id'] ?? 0);
        $chk = $pdo->prepare("SELECT * FROM riwayat_mutasi WHERE id = :mid AND (kabkota_asal_id = :kab1 OR kabkota_tujuan_id = :kab2) AND status_mutasi IN ('PENGAJUAN','DILEPAS_ASAL') LIMIT 1");
        $chk->execute([':mid' => $mutasiId, ':kab1' => $kabkotaId, ':kab2' => $kabkotaId]);
        $m = $chk->fetch();

        if ($m) {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("UPDATE riwayat_mutasi SET status_mutasi = 'DITOLAK' WHERE id = :mid")->execute([':mid' => $mutasiId]);
                $pdo->prepare("UPDATE users SET status_keanggotaan = 'AKTIF' WHERE id = :uid")->execute([':uid' => (int) $m['user_id']]);
                $pdo->commit();
                flash_set('warning', 'Pengajuan mutasi ditolak dan status personil dikembalikan ke AKTIF di daerah asal.');
            } catch (Throwable $e) {
                $pdo->rollBack();
            }
        }
        redirect(route_url('admin_kabkota/mutasi'));
    }

    if ($act === 'terima_tujuan') {
        $mutasiId    = (int) ($_POST['mutasi_id'] ?? 0);
        $unitTujuan  = (int) ($_POST['unit_tujuan_id'] ?? 0);
        $unsurTujuan = trim((string) ($_POST['unsur_tujuan'] ?? ''));

        $chk = $pdo->prepare("
            SELECT m.*, u.no_wa, u.nomor_mis, u.nik, p.nama_lengkap
            FROM riwayat_mutasi m
            INNER JOIN users u ON u.id = m.user_id
            LEFT JOIN profil_detail p ON p.user_id = u.id
            WHERE m.id = :mid AND m.kabkota_tujuan_id = :kab AND m.status_mutasi = 'DILEPAS_ASAL'
            LIMIT 1
        ");
        $chk->execute([':mid' => $mutasiId, ':kab' => $kabkotaId]);
        $m = $chk->fetch();

        if ($m) {
            $finalUnsur = $unsurTujuan !== '' ? $unsurTujuan : ($m['unsur_tujuan'] ?: $m['unsur_asal']);
            $pdo->beginTransaction();
            try {
                $pdo->prepare("
                    UPDATE riwayat_mutasi
                    SET status_mutasi = 'DITERIMA_TUJUAN', unit_tujuan_id = :unit, unsur_tujuan = :unsur, approved_tujuan_by = :by
                    WHERE id = :mid
                ")->execute([
                    ':unit'  => $unitTujuan > 0 ? $unitTujuan : null,
                    ':unsur' => $finalUnsur,
                    ':by'    => $adminId,
                    ':mid'   => $mutasiId,
                ]);

                // NIK, Nomor MIS, dan riwayat penugasan lama tetap melekat permanen!
                $pdo->prepare("
                    UPDATE users
                    SET kabkota_id = :kab, unit_id = :unit, unsur_sdm = :unsur, status_keanggotaan = 'AKTIF'
                    WHERE id = :uid
                ")->execute([
                    ':kab'   => $kabkotaId,
                    ':unit'  => $unitTujuan > 0 ? $unitTujuan : null,
                    ':unsur' => $finalUnsur,
                    ':uid'   => (int) $m['user_id'],
                ]);

                $pdo->prepare("
                    INSERT INTO log_status_keanggotaan (user_id, status_lama, status_baru, alasan, changed_by)
                    VALUES (:uid, 'PROSES_MUTASI', 'AKTIF', 'Mutasi diterima di Kab/Kota tujuan', :by)
                ")->execute([':uid' => (int) $m['user_id'], ':by' => $adminId]);

                $pdo->commit();
                kirim_wa($m['no_wa'], "[SIM-SDM PMI] Selamat {$m['nama_lengkap']}, mutasi Anda telah DITERIMA oleh PMI Kab/Kota tujuan. NIK & Nomor MIS Anda tetap aktif.");
                flash_set('success', 'Anggota resmi diterima di wilayah Anda dengan status AKTIF.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                flash_set('error', 'Gagal memproses mutasi masuk: ' . $e->getMessage());
            }
        }
        redirect(route_url('admin_kabkota/mutasi'));
    }
}

$stmtKeluar = $pdo->prepare("
    SELECT m.*, p.nama_lengkap, u.nik, u.nomor_mis, wt.nama_kabkota AS nama_tujuan
    FROM riwayat_mutasi m
    INNER JOIN users u ON u.id = m.user_id
    LEFT JOIN profil_detail p ON p.user_id = u.id
    LEFT JOIN wilayah_kabkota wt ON wt.id = m.kabkota_tujuan_id
    WHERE m.kabkota_asal_id = :kab
    ORDER BY m.created_at DESC
");
$stmtKeluar->execute([':kab' => $kabkotaId]);
$mutasiKeluar = $stmtKeluar->fetchAll();

$stmtMasuk = $pdo->prepare("
    SELECT m.*, p.nama_lengkap, u.nik, u.nomor_mis, wa.nama_kabkota AS nama_asal
    FROM riwayat_mutasi m
    INNER JOIN users u ON u.id = m.user_id
    LEFT JOIN profil_detail p ON p.user_id = u.id
    LEFT JOIN wilayah_kabkota wa ON wa.id = m.kabkota_asal_id
    WHERE m.kabkota_tujuan_id = :kab AND m.status_mutasi IN ('DILEPAS_ASAL','DITERIMA_TUJUAN')
    ORDER BY m.created_at DESC
");
$stmtMasuk->execute([':kab' => $kabkotaId]);
$mutasiMasuk = $stmtMasuk->fetchAll();

$stmtAktif = $pdo->prepare("
    SELECT u.id, u.nik, u.nomor_mis, p.nama_lengkap
    FROM users u LEFT JOIN profil_detail p ON p.user_id = u.id
    WHERE u.kabkota_id = :kab AND u.role = 'personil' AND u.status_keanggotaan = 'AKTIF'
    ORDER BY p.nama_lengkap ASC
");
$stmtAktif->execute([':kab' => $kabkotaId]);
$aktifList = $stmtAktif->fetchAll();

$wilayahLain = $pdo->prepare("SELECT id, nama_kabkota FROM wilayah_kabkota WHERE id <> :kab ORDER BY nama_kabkota ASC");
$wilayahLain->execute([':kab' => $kabkotaId]);
$otherRegions = $wilayahLain->fetchAll();

$stmtUnits = $pdo->prepare("SELECT id, nama_unit, jenis_unsur FROM units WHERE kabkota_id = :kab ORDER BY nama_unit ASC");
$stmtUnits->execute([':kab' => $kabkotaId]);
$localUnits = $stmtUnits->fetchAll();

$pageTitle = 'Mutasi Antar Kab/Kota (Dual-Approval)';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm h-fit">
    <h2 class="text-sm font-bold text-slate-900 mb-3">Ajukan Mutasi Keluar (Admin Asal)</h2>
    <form method="POST" action="<?= e(route_url('admin_kabkota/mutasi')) ?>" class="space-y-3">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_mutasi">
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Personil</label>
        <select name="user_id" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <option value="">-- Pilih Personil Aktif --</option>
          <?php foreach ($aktifList as $a): ?>
            <option value="<?= (int) $a['id'] ?>"><?= e($a['nama_lengkap']) ?> (<?= e($a['nomor_mis'] ?: $a['nik']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">PMI Kab/Kota Tujuan</label>
        <select name="kabkota_tujuan_id" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <option value="">-- Pilih Wilayah Tujuan --</option>
          <?php foreach ($otherRegions as $r): ?>
            <option value="<?= (int) $r['id'] ?>"><?= e($r['nama_kabkota']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Alasan Mutasi</label>
        <textarea name="alasan" rows="2" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-semibold">Ajukan Mutasi</button>
    </form>
  </div>

  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200">
      <h2 class="text-sm font-bold text-slate-900">Antrean Mutasi Masuk (Sebagai Daerah Tujuan)</h2>
    </div>
    <div class="divide-y divide-slate-100">
      <?php if (!$mutasiMasuk): ?>
        <div class="p-6 text-center text-xs text-slate-400">Belum ada mutasi masuk dari daerah lain.</div>
      <?php endif; ?>
      <?php foreach ($mutasiMasuk as $mm): ?>
        <div class="p-4 flex flex-col gap-3">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <div class="font-bold text-sm text-slate-900"><?= e($mm['nama_lengkap']) ?> <span class="font-mono text-xs text-slate-500">(MIS: <?= e($mm['nomor_mis'] ?: '-') ?>)</span></div>
              <div class="text-xs text-slate-500">Asal: <?= e($mm['nama_asal']) ?> &bull; Alasan: <?= e($mm['alasan']) ?></div>
            </div>
            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold border <?= status_badge_class($mm['status_mutasi']) ?>"><?= e($mm['status_mutasi']) ?></span>
          </div>
          <?php if ($mm['status_mutasi'] === 'DILEPAS_ASAL'): ?>
            <form method="POST" action="<?= e(route_url('admin_kabkota/mutasi')) ?>" class="grid grid-cols-1 sm:grid-cols-3 gap-2 items-center">
              <?= csrf_field() ?>
              <input type="hidden" name="mutasi_id" value="<?= (int) $mm['id'] ?>">
              <select name="unit_tujuan_id" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
                <option value="0">-- Pilih Unit Penempatan --</option>
                <?php foreach ($localUnits as $lu): ?>
                  <option value="<?= (int) $lu['id'] ?>"><?= e($lu['nama_unit']) ?></option>
                <?php endforeach; ?>
              </select>
              <select name="unsur_tujuan" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
                <option value="">-- Pertahankan Unsur Asal (<?= e($mm['unsur_asal']) ?>) --</option>
                <?php foreach (['PMR_MULA','PMR_MADYA','PMR_WIRA','KSR_PT','KSR_MARKAS','TSR','PEGAWAI','PENGURUS'] as $uo): ?>
                  <option value="<?= $uo ?>"><?= e(unsur_label($uo)) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="flex gap-2">
                <button type="submit" name="action" value="terima_tujuan" class="flex-1 py-2 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">Terima Anggota</button>
                <button type="submit" name="action" value="tolak_mutasi" class="py-2 px-3 rounded-xl bg-rose-600 text-white text-xs font-semibold">Tolak</button>
              </div>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
  <div class="px-5 py-4 border-b border-slate-200">
    <h2 class="text-sm font-bold text-slate-900">Mutasi Keluar (Sebagai Daerah Asal)</h2>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-sm text-left">
      <thead class="bg-slate-50 text-xs uppercase text-slate-600 border-b border-slate-200">
        <tr>
          <th class="px-4 py-3">Personil</th>
          <th class="px-4 py-3">Tujuan</th>
          <th class="px-4 py-3">Alasan</th>
          <th class="px-4 py-3">Status</th>
          <th class="px-4 py-3 text-right">Aksi</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php if (!$mutasiKeluar): ?>
          <tr><td colspan="5" class="px-4 py-6 text-center text-xs text-slate-400">Tidak ada riwayat mutasi keluar.</td></tr>
        <?php endif; ?>
        <?php foreach ($mutasiKeluar as $mk): ?>
          <tr>
            <td class="px-4 py-3">
              <div class="font-semibold text-slate-800"><?= e($mk['nama_lengkap']) ?></div>
              <div class="text-xs font-mono text-slate-500"><?= e($mk['nomor_mis'] ?: $mk['nik']) ?></div>
            </td>
            <td class="px-4 py-3 text-xs font-semibold text-slate-700"><?= e($mk['nama_tujuan']) ?></td>
            <td class="px-4 py-3 text-xs text-slate-600"><?= e($mk['alasan']) ?></td>
            <td class="px-4 py-3">
              <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold border <?= status_badge_class($mk['status_mutasi']) ?>"><?= e($mk['status_mutasi']) ?></span>
            </td>
            <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
              <?php if ($mk['status_mutasi'] === 'PENGAJUAN'): ?>
                <form method="POST" action="<?= e(route_url('admin_kabkota/mutasi')) ?>" class="inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="mutasi_id" value="<?= (int) $mk['id'] ?>">
                  <button type="submit" name="action" value="lepas_asal" class="px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-xs font-semibold">Lepas Anggota</button>
                  <button type="submit" name="action" value="tolak_mutasi" class="px-3 py-1.5 rounded-lg bg-rose-600 text-white text-xs font-semibold">Tolak</button>
                </form>
              <?php else: ?>
                <span class="text-xs text-slate-400">-</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
