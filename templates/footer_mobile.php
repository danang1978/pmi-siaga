<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}
?>
  </main>

  <!-- Curved IFRC Navy Bottom Navigation Bar with Floating PMI Red Center Action -->
  <nav class="fixed bottom-0 inset-x-0 max-w-md mx-auto bg-[#011E41] text-white rounded-t-2xl shadow-[0_-4px_18px_rgba(1,30,65,0.22)] z-30 safe-bottom">
    <div class="grid grid-cols-5 h-16 items-center">
      <?php foreach ($bottomNav as $nav):
          $isActive = ($currentRoute === $nav['route'])
              || ($nav['route'] === 'personil/penugasan' && in_array($currentRoute, ['personil/presensi', 'personil/laporan'], true));
          $isCenter = !empty($nav['center']);
      ?>
        <?php if ($isCenter): ?>
          <a href="<?= e(route_url($nav['route'])) ?>"
             class="flex flex-col items-center justify-end pb-1.5 relative group">
            <span class="w-13 h-13 -mt-7 rounded-full bg-[#EE2436] group-hover:bg-[#CC1829] ring-4 ring-[#F4F6F9] shadow-lg flex items-center justify-center text-white transition active:scale-95" style="width:52px;height:52px;">
              <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="<?= e($nav['icon']) ?>"/>
              </svg>
            </span>
            <span class="text-[11px] font-semibold mt-1 <?= $isActive ? 'text-white' : 'text-blue-100/90' ?>"><?= e($nav['label']) ?></span>
          </a>
        <?php else: ?>
          <a href="<?= e(route_url($nav['route'])) ?>"
             class="flex flex-col items-center justify-center gap-1 text-[11px] transition <?= $isActive ? 'text-white font-bold' : 'text-blue-100/75 hover:text-white font-medium' ?>">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="<?= $isActive ? '2.2' : '1.75' ?>">
              <path stroke-linecap="round" stroke-linejoin="round" d="<?= e($nav['icon']) ?>"/>
            </svg>
            <span><?= e($nav['label']) ?></span>
          </a>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
  </nav>
</div>
<script>
if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('<?= e(url('sw.js')) ?>').catch(function () {});
}
<?php if (!empty($flashes)): ?>
document.addEventListener('DOMContentLoaded', function () {
  const flashes = <?= json_encode(array_values($flashes), JSON_UNESCAPED_UNICODE) ?>;
  flashes.forEach((f, i) => {
    const iconMap = { success: 'success', error: 'error', warning: 'warning', info: 'info' };
    setTimeout(() => {
      Swal.fire({
        toast: true,
        position: 'top',
        icon: iconMap[f.type] || 'info',
        title: f.message,
        showConfirmButton: false,
        timer: 3800,
        timerProgressBar: true,
      });
    }, i * 180);
  });
});
<?php endif; ?>
</script>
</body>
</html>
