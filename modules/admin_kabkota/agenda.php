<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['admin_kabkota']);
$kabkotaId = (int) current_kabkota_id();
$adminId   = (int) current_user()['id'];
$pdo       = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = (string) ($_POST['action'] ?? '');

    if ($act === 'create') {
        $judul   = trim((string) ($_POST['judul'] ?? ''));
        $mulai   = trim((string) ($_POST['tanggal_mulai'] ?? date('Y-m-d')));
        $selesai = null_if_empty((string) ($_POST['tanggal_selesai'] ?? ''));
        $waktu   = null_if_empty((string) ($_POST['waktu_mulai'] ?? ''));
        $lokasi  = trim((string) ($_POST['lokasi'] ?? ''));
        $desk    = null_if_empty((string) ($_POST['deskripsi'] ?? ''));

        if ($judul === '' || $mulai === '' || $lokasi === '') {
            flash_set('error', 'Judul agenda, tanggal mulai, dan lokasi wajib diisi.');
        } else {
            $pdo->prepare("
                INSERT INTO agenda_kegiatan (tingkat, kabkota_id, judul, tanggal_mulai, tanggal_selesai, waktu_mulai, lokasi, deskripsi, is_active, created_by)
                VALUES ('KABKOTA', :kab, :jdl, :mulai, :selesai, :waktu, :lok, :desk, 1, :by)
            ")->execute([
                ':kab'     => $kabkotaId,
                ':jdl'     => mb_substr($judul, 0, 200),
                ':mulai'   => $mulai,
                ':selesai' => $selesai,
                ':waktu'   => $waktu !== null ? mb_substr($waktu, 0, 20) : null,
                ':lok'     => mb_substr($lokasi, 0, 160),
                ':desk'    => $desk,
                ':by'      => $adminId,
            ]);
            audit_log('KABKOTA_AGENDA_CREATED', 'agenda_kegiatan', (string) $pdo->lastInsertId(), "Buat agenda wilayah: {$judul}");
            flash_set('success', 'Agenda kegiatan wilayah berhasil diterbitkan ke seluruh user di daerah Anda.');
        }
        redirect(route_url('admin_kabkota/agenda'));
    }

    if ($act === 'toggle') {
        $aid = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE agenda_kegiatan SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id AND tingkat = 'KABKOTA' AND kabkota_id = :kab")
            ->execute([':id' => $aid, ':kab' => $kabkotaId]);
        flash_set('success', 'Status agenda diperbarui.');
        redirect(route_url('admin_kabkota/agenda'));
    }

    if ($act === 'delete') {
        $aid = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM agenda_kegiatan WHERE id = :id AND tingkat = 'KABKOTA' AND kabkota_id = :kab")
            ->execute([':id' => $aid, ':kab' => $kabkotaId]);
        audit_log('KABKOTA_AGENDA_DELETED', 'agenda_kegiatan', (string) $aid, "Hapus agenda #{$aid}");
        flash_set('success', 'Agenda kegiatan dihapus.');
        redirect(route_url('admin_kabkota/agenda'));
    }
}

$provRows = [];
$rows     = [];
try {
    $provRows = $pdo->query("
        SELECT * FROM agenda_kegiatan
        WHERE tingkat = 'PROVINSI' AND is_active = 1
        ORDER BY tanggal_mulai ASC
    ")->fetchAll();

    $stmt = $pdo->prepare("
        SELECT a.*, pr.nama_lengkap AS pembuat
        FROM agenda_kegiatan a
        LEFT JOIN profil_detail pr ON pr.user_id = a.created_by
        WHERE a.tingkat = 'KABKOTA' AND a.kabkota_id = :kab
        ORDER BY a.is_active DESC, a.tanggal_mulai DESC, a.id DESC
    ");
    $stmt->execute([':kab' => $kabkotaId]);
    $rows = $stmt->fetchAll();
} catch (Throwable $e) {
    flash_set('warning', 'Tabel agenda_kegiatan belum tersedia. Jalankan sync_all_migrations.sql.');
}

$wilayahSumber = current_user()['nama_kabkota'] ?? 'PMI Kab/Kota';
$calendarEvents = [];
foreach ($provRows as $pr) {
    $calendarEvents[] = [
        'uid'             => 'prov-' . (int) $pr['id'],
        'id'              => (int) $pr['id'],
        'tingkat'         => 'PROVINSI',
        'sumber'          => 'PMI Provinsi Jawa Tengah',
        'judul'           => (string) $pr['judul'],
        'tanggal_mulai'   => (string) $pr['tanggal_mulai'],
        'tanggal_selesai' => (string) ($pr['tanggal_selesai'] ?? ''),
        'waktu_mulai'     => (string) ($pr['waktu_mulai'] ?? ''),
        'lokasi'          => (string) $pr['lokasi'],
        'deskripsi'       => (string) ($pr['deskripsi'] ?? ''),
        'is_active'       => true,
        'editable'        => false,
    ];
}
foreach ($rows as $r) {
    $calendarEvents[] = [
        'uid'             => 'kab-' . (int) $r['id'],
        'id'              => (int) $r['id'],
        'tingkat'         => 'KABKOTA',
        'sumber'          => $wilayahSumber,
        'judul'           => (string) $r['judul'],
        'tanggal_mulai'   => (string) $r['tanggal_mulai'],
        'tanggal_selesai' => (string) ($r['tanggal_selesai'] ?? ''),
        'waktu_mulai'     => (string) ($r['waktu_mulai'] ?? ''),
        'lokasi'          => (string) $r['lokasi'],
        'deskripsi'       => (string) ($r['deskripsi'] ?? ''),
        'is_active'       => ((int) $r['is_active']) === 1,
        'editable'        => true,
    ];
}

$canEdit         = true;
$agendaActionUrl = route_url('admin_kabkota/agenda');
$calendarTitle   = 'Kalender Agenda Wilayah & Provinsi';
$listRows        = $rows;

$pageTitle = 'Agenda Kegiatan Wilayah';
require BASE_PATH . '/templates/header_admin.php';
?>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <div class="bg-white rounded-2xl border border-slate-200/90 p-6 h-fit space-y-4">
    <div>
      <h2 class="text-sm font-bold text-[#011E41]">Buat Agenda Kab/Kota</h2>
      <p class="text-xs text-slate-500 mt-0.5">Tampil di bagian Agenda seluruh user di wilayah Kab/Kota Anda.</p>
    </div>
    <form method="POST" action="<?= e(route_url('admin_kabkota/agenda')) ?>" class="space-y-3 text-xs">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Nama Agenda Kegiatan *</label>
        <input type="text" name="judul" required placeholder="Contoh: Bakti Sosial &amp; Apel KSR..." class="w-full px-3 py-2 rounded-xl border border-slate-300">
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="block font-semibold text-[#011E41] mb-1">Tanggal Mulai *</label>
          <input type="date" name="tanggal_mulai" required value="<?= e(date('Y-m-d')) ?>" class="w-full px-2.5 py-2 rounded-xl border border-slate-300">
        </div>
        <div>
          <label class="block font-semibold text-[#011E41] mb-1">Tanggal Selesai</label>
          <input type="date" name="tanggal_selesai" class="w-full px-2.5 py-2 rounded-xl border border-slate-300">
        </div>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="block font-semibold text-[#011E41] mb-1">Jam / Waktu</label>
          <input type="text" name="waktu_mulai" placeholder="08.00 WIB" class="w-full px-3 py-2 rounded-xl border border-slate-300">
        </div>
        <div>
          <label class="block font-semibold text-[#011E41] mb-1">Lokasi *</label>
          <input type="text" name="lokasi" required placeholder="Markas PMI / Aula" class="w-full px-3 py-2 rounded-xl border border-slate-300">
        </div>
      </div>
      <div>
        <label class="block font-semibold text-[#011E41] mb-1">Keterangan (Opsional)</label>
        <textarea name="deskripsi" rows="3" placeholder="Detail singkat agenda..." class="w-full px-3 py-2 rounded-xl border border-slate-300"></textarea>
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white font-bold transition">
        Terbitkan Agenda Wilayah
      </button>
    </form>
  </div>

  <?php require BASE_PATH . '/templates/partials/agenda_calendar_admin.php'; ?>
</div>
<?php require BASE_PATH . '/templates/footer_admin.php'; ?>
