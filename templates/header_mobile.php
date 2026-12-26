<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}
$user = current_user();
$currentRoute = (string) ($_GET['r'] ?? '');
$pageTitle = $pageTitle ?? 'SIM-SDM Personil';
$flashes = flash_get();
require_once BASE_PATH . '/helpers/notifikasi.php';
$notifs     = get_user_notifications($user);
$notifCount = count($notifs);

$bottomNav = [
    ['route' => 'personil/dashboard', 'label' => 'Beranda', 'icon' => 'M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z', 'center' => false],
    ['route' => 'personil/berita',    'label' => 'Berita',  'icon' => 'M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z', 'center' => false],
    ['route' => 'personil/penugasan', 'label' => 'Tugas',   'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 'center' => true],
    ['route' => 'personil/mutasi',    'label' => 'Mutasi',  'icon' => 'M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4', 'center' => false],
    ['route' => 'personil/profil',    'label' => 'Profil',  'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z', 'center' => false],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="theme-color" content="#C8102E">
  <title><?= e($pageTitle) ?> — PMI Jateng</title>
  <link rel="manifest" href="<?= e(url('manifest.json')) ?>">
  <link rel="icon" type="image/jpeg" href="<?= e(url('assets/img/logo-siaga-jateng.jpg')) ?>">
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
  <link rel="stylesheet" href="<?= e(url('assets/css/app.css?v=4')) ?>">
</head>
<body class="bg-slate-200/80 text-[#011E41] antialiased">
<div class="max-w-md mx-auto min-h-screen bg-[#F4F6F9] shadow-xl flex flex-col relative pb-24">
  <!-- Curved PMI Red Header -->
  <header class="bg-gradient-to-r from-[#C8102E] to-[#EE2436] text-white rounded-bl-[34px] px-4 py-3.5 sticky top-0 z-20 shadow-md flex items-center justify-between">
    <img src="<?= e(url('assets/img/logo-siaga-jateng.jpg')) ?>" alt="SIAGA JATENG" class="w-11 h-11 rounded-xl object-contain bg-white shadow-sm shrink-0">
    <div class="text-center min-w-0 px-2">
      <div class="text-lg font-extrabold tracking-tight leading-none">
        <span class="text-white">SIAGA</span> <span class="text-rose-100">JATENG</span>
      </div>
      <div class="text-[10px] text-rose-100/90 font-medium truncate mt-0.5"><?= e($pageTitle) ?></div>
    </div>
    <div class="relative shrink-0" x-data="{ notifOpen: false }">
      <button type="button" @click="notifOpen = !notifOpen" @click.away="notifOpen = false"
              class="relative w-9 h-9 rounded-full bg-white/15 hover:bg-white/25 flex items-center justify-center text-white transition"
              aria-label="Notifikasi">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
          <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
        </svg>
        <?php if ($notifCount > 0): ?>
          <span class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-amber-300 text-[#011E41] text-[10px] font-extrabold flex items-center justify-center shadow-xs tabular-nums">
            <?= $notifCount > 99 ? '99+' : $notifCount ?>
          </span>
        <?php endif; ?>
      </button>

      <div x-show="notifOpen" x-transition.origin.top.right style="display:none;"
           class="absolute right-0 mt-2 w-[310px] max-w-[calc(100vw-2rem)] bg-white text-[#011E41] rounded-2xl shadow-xl border border-slate-200 overflow-hidden z-40">
        <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between bg-[#F8FAFC]">
          <div class="text-xs font-extrabold text-[#011E41]">
            Notifikasi <span class="text-[#EE2436]">(<?= $notifCount ?>)</span>
          </div>
          <?php if ($notifCount > 0): ?>
            <form method="POST" action="<?= e(route_url('notifikasi/buka')) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="read_all">
              <input type="hidden" name="back" value="<?= e(route_url($currentRoute ?: 'personil/dashboard')) ?>">
              <button type="submit" class="text-[11px] font-bold text-[#011E41] hover:text-[#EE2436]">
                Tandai dibaca
              </button>
            </form>
          <?php endif; ?>
        </div>

        <div class="max-h-80 overflow-y-auto divide-y divide-slate-100">
          <?php if (!$notifs): ?>
            <div class="p-6 text-center text-xs text-slate-400">
              Tidak ada notifikasi baru.
            </div>
          <?php else: ?>
            <?php foreach ($notifs as $n):
                $dotCls = match ($n['color']) {
                    'red'     => 'bg-[#EE2436]',
                    'amber'   => 'bg-amber-500',
                    'emerald' => 'bg-emerald-500',
                    default   => 'bg-[#011E41]',
                };
                $catCls = match ($n['color']) {
                    'red'     => 'text-[#EE2436]',
                    'amber'   => 'text-amber-700',
                    'emerald' => 'text-emerald-700',
                    default   => 'text-[#011E41]',
                };
            ?>
              <a href="<?= e(route_url('notifikasi/buka', ['key' => $n['key'], 'to' => $n['url']])) ?>"
                 class="flex items-start gap-2.5 px-3.5 py-3 hover:bg-slate-50 transition">
                <span class="w-2 h-2 rounded-full mt-1.5 shrink-0 <?= $dotCls ?>"></span>
                <div class="min-w-0 flex-1">
                  <div class="text-[10px] font-extrabold uppercase <?= $catCls ?>"><?= e($n['category']) ?></div>
                  <div class="text-xs font-bold text-[#011E41] leading-snug line-clamp-2"><?= e($n['title']) ?></div>
                  <div class="text-[11px] text-slate-500 truncate mt-0.5"><?= e($n['subtitle']) ?></div>
                </div>
              </a>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </header>

  <main class="flex-1 px-4 pt-4 pb-2 space-y-5">
