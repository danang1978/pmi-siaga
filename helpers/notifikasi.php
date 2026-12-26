<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

function get_read_notif_keys(int $userId): array
{
    $keys = [];
    if (!empty($_SESSION['read_notif_keys']) && is_array($_SESSION['read_notif_keys'])) {
        $keys = $_SESSION['read_notif_keys'];
    }
    try {
        $st = db()->prepare("SELECT notif_key FROM notifikasi_dibaca WHERE user_id = :uid");
        $st->execute([':uid' => $userId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $k) {
            $keys[(string) $k] = true;
        }
    } catch (Throwable $e) {
        // Fallback ke session jika tabel belum dimigrasi
    }
    return $keys;
}

function mark_notification_read(int $userId, string $notifKey): void
{
    $notifKey = mb_substr(trim($notifKey), 0, 100);
    if ($notifKey === '' || $userId <= 0) {
        return;
    }
    if (!isset($_SESSION['read_notif_keys']) || !is_array($_SESSION['read_notif_keys'])) {
        $_SESSION['read_notif_keys'] = [];
    }
    $_SESSION['read_notif_keys'][$notifKey] = true;

    try {
        db()->prepare("INSERT IGNORE INTO notifikasi_dibaca (user_id, notif_key) VALUES (:uid, :k)")
            ->execute([':uid' => $userId, ':k' => $notifKey]);
    } catch (Throwable $e) {
        // Abaikan jika tabel belum dimigrasi
    }
}

function get_user_notifications(?array $user): array
{
    if (!$user || empty($user['id'])) {
        return [];
    }

    $pdo       = db();
    $userId    = (int) $user['id'];
    $role      = (string) ($user['role'] ?? 'personil');
    $kabkotaId = (int) ($user['kabkota_id'] ?? 0);
    $readKeys  = get_read_notif_keys($userId);
    $items     = [];

    $push = static function (string $key, string $cat, string $color, string $title, string $sub, string $url, string $ts) use (&$items, $readKeys): void {
        if (isset($readKeys[$key])) {
            return;
        }
        $items[] = [
            'key'      => $key,
            'category' => $cat,
            'color'    => $color,
            'title'    => $title,
            'subtitle' => $sub,
            'url'      => $url,
            'ts'       => $ts,
        ];
    };

    if ($role === 'personil') {
        try {
            $st = $pdo->prepare("
                SELECT id, prioritas, judul, tanggal_mulai, created_at
                FROM pengumuman
                WHERE is_active = 1
                  AND tanggal_mulai <= CURDATE()
                  AND (tanggal_selesai IS NULL OR tanggal_selesai >= CURDATE())
                  AND (tingkat = 'PROVINSI' OR kabkota_id = :kab)
                ORDER BY created_at DESC LIMIT 8
            ");
            $st->execute([':kab' => $kabkotaId]);
            foreach ($st->fetchAll() as $r) {
                $clr = $r['prioritas'] === 'DARURAT' ? 'red' : ($r['prioritas'] === 'PENTING' ? 'amber' : 'navy');
                $push('pengumuman_' . $r['id'], 'Pengumuman (' . $r['prioritas'] . ')', $clr, $r['judul'], format_tanggal_id($r['tanggal_mulai']), route_url('personil/pengumuman', ['id' => $r['id']]), (string) $r['created_at']);
            }
        } catch (Throwable $e) {
        }

        try {
            $st = $pdo->prepare("
                SELECT id, judul, tanggal_mulai, lokasi, created_at
                FROM agenda_kegiatan
                WHERE is_active = 1
                  AND COALESCE(tanggal_selesai, tanggal_mulai) >= CURDATE()
                  AND (tingkat = 'PROVINSI' OR kabkota_id = :kab)
                ORDER BY tanggal_mulai ASC LIMIT 6
            ");
            $st->execute([':kab' => $kabkotaId]);
            foreach ($st->fetchAll() as $r) {
                $push('agenda_' . $r['id'], 'Agenda Kegiatan', 'navy', $r['judul'], format_tanggal_id($r['tanggal_mulai']) . ' • ' . $r['lokasi'], route_url('personil/agenda', ['date' => $r['tanggal_mulai']]), (string) $r['created_at']);
            }
        } catch (Throwable $e) {
        }

        try {
            $st = $pdo->prepare("
                SELECT p.id, p.judul_kegiatan, p.nomor_surat, p.tanggal_mulai, p.created_at
                FROM penugasan_personil pp
                INNER JOIN penugasan p ON p.id = pp.penugasan_id
                WHERE pp.user_id = :uid AND p.status_st = 'TERBIT'
                ORDER BY p.id DESC LIMIT 6
            ");
            $st->execute([':uid' => $userId]);
            foreach ($st->fetchAll() as $r) {
                $push('tugas_' . $r['id'], 'Surat Tugas Baru', 'red', $r['judul_kegiatan'], $r['nomor_surat'] . ' • ' . format_tanggal_id($r['tanggal_mulai']), route_url('personil/penugasan'), (string) $r['created_at']);
            }
        } catch (Throwable $e) {
        }

        try {
            $st = $pdo->prepare("
                SELECT id, judul, kategori, created_at
                FROM literasi_bacaan
                WHERE is_active = 1 AND (tingkat = 'PROVINSI' OR kabkota_id = :kab)
                ORDER BY id DESC LIMIT 5
            ");
            $st->execute([':kab' => $kabkotaId]);
            foreach ($st->fetchAll() as $r) {
                $push('literasi_' . $r['id'], 'Literasi Digital', 'emerald', $r['judul'], 'Klik untuk membaca Flipbook', route_url('literasi/baca', ['id' => $r['id']]), (string) $r['created_at']);
            }
        } catch (Throwable $e) {
        }
    } elseif ($role === 'admin_kabkota') {
        try {
            $st = $pdo->prepare("
                SELECT u.id, p.nama_lengkap, u.unsur_sdm, u.created_at
                FROM users u LEFT JOIN profil_detail p ON p.user_id = u.id
                WHERE u.kabkota_id = :kab AND u.role = 'personil' AND u.status_keanggotaan = 'MENUNGGU_VERIFIKASI'
                ORDER BY u.id DESC LIMIT 6
            ");
            $st->execute([':kab' => $kabkotaId]);
            foreach ($st->fetchAll() as $r) {
                $push('verif_sdm_' . $r['id'], 'Verifikasi Pendaftar', 'amber', $r['nama_lengkap'] ?: 'Calon Relawan', unsur_label($r['unsur_sdm']), route_url('admin_kabkota/verifikasi'), (string) $r['created_at']);
            }
        } catch (Throwable $e) {
        }

        try {
            $st = $pdo->prepare("
                SELECT m.id, m.status_mutasi, p.nama_lengkap, m.updated_at
                FROM riwayat_mutasi m
                LEFT JOIN profil_detail p ON p.user_id = m.user_id
                WHERE (m.kabkota_asal_id = :k1 AND m.status_mutasi = 'PENGAJUAN')
                   OR (m.kabkota_tujuan_id = :k2 AND m.status_mutasi = 'DILEPAS_ASAL')
                ORDER BY m.id DESC LIMIT 5
            ");
            $st->execute([':k1' => $kabkotaId, ':k2' => $kabkotaId]);
            foreach ($st->fetchAll() as $r) {
                $sub = $r['status_mutasi'] === 'PENGAJUAN' ? 'Pengajuan mutasi keluar' : 'Menunggu penerimaan mutasi masuk';
                $push('mutasi_' . $r['id'] . '_' . $r['status_mutasi'], 'Mutasi Anggota', 'navy', $r['nama_lengkap'] ?: 'Relawan', $sub, route_url('admin_kabkota/mutasi'), (string) $r['updated_at']);
            }
        } catch (Throwable $e) {
        }

        try {
            $st = $pdo->prepare("
                SELECT id, judul, created_at FROM berita_kegiatan
                WHERE kabkota_id = :kab AND status_berita = 'MENUNGGU_VERIFIKASI'
                ORDER BY id DESC LIMIT 5
            ");
            $st->execute([':kab' => $kabkotaId]);
            foreach ($st->fetchAll() as $r) {
                $push('verif_berita_' . $r['id'], 'Verifikasi Berita', 'amber', $r['judul'], 'Menunggu persetujuan terbit', route_url('admin_kabkota/berita'), (string) $r['created_at']);
            }
        } catch (Throwable $e) {
        }

        try {
            $st = $pdo->prepare("
                SELECT lp.id, p.judul_kegiatan, lp.created_at
                FROM laporan_tugas lp
                INNER JOIN penugasan_personil pp ON pp.id = lp.penugasan_personil_id
                INNER JOIN penugasan p ON p.id = pp.penugasan_id
                WHERE p.kabkota_id = :kab AND lp.status_laporan = 'MENUNGGU_VERIFIKASI'
                ORDER BY lp.id DESC LIMIT 5
            ");
            $st->execute([':kab' => $kabkotaId]);
            foreach ($st->fetchAll() as $r) {
                $push('verif_laporan_' . $r['id'], 'Verifikasi Laporan', 'navy', $r['judul_kegiatan'], 'Laporan tugas menunggu verifikasi', route_url('admin_kabkota/laporan'), (string) $r['created_at']);
            }
        } catch (Throwable $e) {
        }

        try {
            $st = $pdo->query("
                SELECT id, judul, prioritas, created_at FROM pengumuman
                WHERE tingkat = 'PROVINSI' AND is_active = 1
                  AND tanggal_mulai <= CURDATE()
                  AND (tanggal_selesai IS NULL OR tanggal_selesai >= CURDATE())
                ORDER BY id DESC LIMIT 4
            ");
            foreach ($st->fetchAll() as $r) {
                $push('pengumuman_prov_' . $r['id'], 'Pengumuman Provinsi', 'red', $r['judul'], 'Dari PMI Provinsi Jawa Tengah', route_url('admin_kabkota/pengumuman'), (string) $r['created_at']);
            }
        } catch (Throwable $e) {
        }
    } elseif (in_array($role, ['admin_prov', 'pimpinan'], true)) {
        try {
            $st = $pdo->query("SELECT id, judul, created_at FROM berita_kegiatan WHERE status_berita = 'MENUNGGU_VERIFIKASI' ORDER BY id DESC LIMIT 6");
            foreach ($st->fetchAll() as $r) {
                $push('prov_berita_' . $r['id'], 'Verifikasi Berita', 'amber', $r['judul'], 'Menunggu moderasi terbit', route_url('admin_prov/berita'), (string) $r['created_at']);
            }
        } catch (Throwable $e) {
        }

        try {
            $st = $pdo->query("SELECT id, judul_kegiatan, nomor_surat, created_at FROM penugasan WHERE tingkat = 'PROVINSI' AND status_st = 'MENUNGGU_APPROVAL' ORDER BY id DESC LIMIT 5");
            foreach ($st->fetchAll() as $r) {
                $push('prov_st_' . $r['id'], 'Approval ST Provinsi', 'red', $r['judul_kegiatan'], $r['nomor_surat'], route_url('admin_prov/penugasan'), (string) $r['created_at']);
            }
        } catch (Throwable $e) {
        }
    } elseif ($role === 'kepala_markas') {
        try {
            if ($kabkotaId > 0) {
                $st = $pdo->prepare("SELECT id, judul_kegiatan, nomor_surat, created_at FROM penugasan WHERE tingkat = 'KABKOTA' AND kabkota_id = :kab AND status_st = 'MENUNGGU_APPROVAL' ORDER BY id DESC LIMIT 10");
                $st->execute([':kab' => $kabkotaId]);
            } else {
                $st = $pdo->query("SELECT id, judul_kegiatan, nomor_surat, created_at FROM penugasan WHERE tingkat = 'PROVINSI' AND status_st = 'MENUNGGU_APPROVAL' ORDER BY id DESC LIMIT 10");
            }
            foreach ($st->fetchAll() as $r) {
                $push('km_st_' . $r['id'], 'Approval Kepala Markas', 'red', $r['judul_kegiatan'], $r['nomor_surat'] . ' menunggu tanda tangan', route_url('kepala_markas/dashboard'), (string) $r['created_at']);
            }
        } catch (Throwable $e) {
        }
    } elseif ($role === 'superadmin') {
        try {
            $st = $pdo->query("SELECT id, judul, kategori, created_at FROM laporan_developer WHERE status = 'BARU' ORDER BY id DESC LIMIT 8");
            foreach ($st->fetchAll() as $r) {
                $push('dev_fb_' . $r['id'], 'Laporan Developer (' . $r['kategori'] . ')', 'red', $r['judul'], 'Masukan/kendala baru dari pengguna', route_url('superadmin/feedback'), (string) $r['created_at']);
            }
        } catch (Throwable $e) {
        }

        try {
            $st = $pdo->query("SELECT id, judul, created_at FROM berita_kegiatan WHERE status_berita = 'MENUNGGU_VERIFIKASI' ORDER BY id DESC LIMIT 5");
            foreach ($st->fetchAll() as $r) {
                $push('prov_berita_' . $r['id'], 'Verifikasi Berita', 'amber', $r['judul'], 'Menunggu moderasi terbit', route_url('admin_prov/berita'), (string) $r['created_at']);
            }
        } catch (Throwable $e) {
        }
    }

    usort($items, static fn (array $a, array $b): int => strcmp($b['ts'], $a['ts']));
    return array_slice($items, 0, 15);
}

function mark_all_notifications_read(?array $user): void
{
    if (!$user || empty($user['id'])) {
        return;
    }
    $userId = (int) $user['id'];
    foreach (get_user_notifications($user) as $n) {
        mark_notification_read($userId, (string) $n['key']);
    }
}
