<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}
?>
    </main>
    <footer class="px-6 py-3.5 text-[11px] text-slate-400 border-t border-slate-200/80 bg-white flex flex-wrap justify-between gap-2">
      <span>&copy; <?= date('Y') ?> Palang Merah Indonesia Provinsi Jawa Tengah</span>
      <span class="font-medium text-slate-500">SIM-SDM &amp; Penugasan Relawan</span>
    </footer>
  </div>
</div>
<div id="ui-floating-tip" role="tooltip" aria-hidden="true"></div>
<script>
(function () {
  const tip = document.getElementById('ui-floating-tip');
  if (!tip) return;
  let activeEl = null;

  function showTip(el) {
    const text = el.getAttribute('data-tip');
    if (!text) return;
    activeEl = el;
    tip.textContent = text;
    tip.classList.add('is-visible');
    tip.setAttribute('aria-hidden', 'false');

    const rect = el.getBoundingClientRect();
    const tipW = tip.offsetWidth;
    const tipH = tip.offsetHeight;

    let top = rect.top - tipH - 8;
    if (top < 8) {
      top = rect.bottom + 8;
    }
    let left = rect.left + (rect.width / 2) - (tipW / 2);
    left = Math.max(8, Math.min(left, window.innerWidth - tipW - 8));

    tip.style.top = top + 'px';
    tip.style.left = left + 'px';
  }

  function hideTip() {
    activeEl = null;
    tip.classList.remove('is-visible');
    tip.setAttribute('aria-hidden', 'true');
  }

  document.addEventListener('mouseover', (e) => {
    const target = e.target.closest('.ui-tip[data-tip]');
    if (target) showTip(target);
  });
  document.addEventListener('mouseout', (e) => {
    const target = e.target.closest('.ui-tip[data-tip]');
    if (target && target === activeEl && !target.contains(e.relatedTarget)) hideTip();
  });
  document.addEventListener('focusin', (e) => {
    const target = e.target.closest('.ui-tip[data-tip]');
    if (target) showTip(target);
  });
  document.addEventListener('focusout', (e) => {
    const target = e.target.closest('.ui-tip[data-tip]');
    if (target) hideTip();
  });
  window.addEventListener('scroll', hideTip, true);
})();

// Global SweetAlert2 Confirm & Toast Notifikasi
window.swalConfirm = function (message, opts = {}) {
  return Swal.fire({
    title: opts.title || 'Konfirmasi Tindakan',
    text: message,
    icon: opts.icon || 'warning',
    showCancelButton: true,
    confirmButtonColor: '#EE2436',
    cancelButtonColor: '#64748B',
    confirmButtonText: opts.confirmText || 'Ya, Lanjutkan',
    cancelButtonText: opts.cancelText || 'Batal',
    reverseButtons: true,
  }).then((res) => Boolean(res.isConfirmed));
};

document.addEventListener('submit', function (e) {
  const form = e.target;
  if (!form || !form.matches('form[data-confirm]')) return;
  if (form.dataset.swalConfirmed === '1') {
    delete form.dataset.swalConfirmed;
    return;
  }
  e.preventDefault();
  window.swalConfirm(form.getAttribute('data-confirm')).then((ok) => {
    if (ok) {
      form.dataset.swalConfirmed = '1';
      form.submit();
    }
  });
});

document.addEventListener('click', function (e) {
  const btn = e.target.closest('button[data-confirm], input[type="submit"][data-confirm]');
  if (!btn || !btn.form) return;
  e.preventDefault();
  window.swalConfirm(btn.getAttribute('data-confirm')).then((ok) => {
    if (!ok) return;
    if (btn.name) {
      let hidden = btn.form.querySelector('input[type="hidden"][data-swal-btn="1"]');
      if (!hidden) {
        hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.setAttribute('data-swal-btn', '1');
        btn.form.appendChild(hidden);
      }
      hidden.name = btn.name;
      hidden.value = btn.value;
    }
    btn.form.submit();
  });
});

<?php if (!empty($flashes)): ?>
document.addEventListener('DOMContentLoaded', function () {
  const flashes = <?= json_encode(array_values($flashes), JSON_UNESCAPED_UNICODE) ?>;
  flashes.forEach((f, i) => {
    const iconMap = { success: 'success', error: 'error', warning: 'warning', info: 'info' };
    setTimeout(() => {
      Swal.fire({
        toast: true,
        position: 'top-end',
        icon: iconMap[f.type] || 'info',
        title: f.message,
        showConfirmButton: false,
        timer: 4200,
        timerProgressBar: true,
      });
    }, i * 180);
  });
});
<?php endif; ?>
</script>
</body>
</html>
