<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

$calendarEventsJson = json_encode(
    $calendarEvents ?? [],
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
);
$todayIso = date('Y-m-d');
$canEditFlag = !empty($canEdit);
$listRows = $listRows ?? [];
?>
<div class="<?= $canEditFlag ? 'lg:col-span-2' : 'lg:col-span-3' ?> bg-white rounded-2xl border border-slate-200/90 p-5 space-y-4"
     x-data="agendaCalendarAdmin(<?= e($calendarEventsJson) ?>, '<?= e($todayIso) ?>', <?= $canEditFlag ? 'true' : 'false' ?>)">

  <!-- Header Toolbar -->
  <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-slate-100">
    <div>
      <h2 class="text-sm font-bold text-[#011E41]"><?= e($calendarTitle ?? 'Kalender Agenda Kegiatan') ?></h2>
      <div class="flex flex-wrap items-center gap-3 mt-1 text-[11px] text-slate-600">
        <span class="inline-flex items-center gap-1.5">
          <span class="w-2.5 h-2.5 rounded-full bg-[#EE2436]"></span> PMI Provinsi
        </span>
        <span class="inline-flex items-center gap-1.5">
          <span class="w-2.5 h-2.5 rounded-full bg-[#011E41]"></span> PMI Kab/Kota
        </span>
        <span class="inline-flex items-center gap-1.5">
          <span class="w-2.5 h-2.5 rounded-full bg-slate-300"></span> Nonaktif
        </span>
      </div>
    </div>

    <div class="inline-flex rounded-xl bg-slate-100 p-1 text-xs font-semibold">
      <button type="button" @click="view = 'calendar'"
              :class="view === 'calendar' ? 'bg-white text-[#011E41] shadow-xs' : 'text-slate-600 hover:text-[#011E41]'"
              class="px-3 py-1.5 rounded-lg transition">
        Kalender
      </button>
      <button type="button" @click="view = 'list'"
              :class="view === 'list' ? 'bg-white text-[#011E41] shadow-xs' : 'text-slate-600 hover:text-[#011E41]'"
              class="px-3 py-1.5 rounded-lg transition">
        Daftar (<?= count($listRows) ?>)
      </button>
    </div>
  </div>

  <!-- Calendar View -->
  <div x-show="view === 'calendar'" class="space-y-3">
    <!-- Month Nav -->
    <div class="flex items-center justify-between gap-2">
      <div class="flex items-center gap-1.5">
        <button type="button" @click="prevMonth()"
                class="w-8 h-8 rounded-lg border border-slate-200 hover:bg-slate-50 flex items-center justify-center text-[#011E41] font-bold"
                title="Bulan Sebelumnya">&lsaquo;</button>
        <button type="button" @click="nextMonth()"
                class="w-8 h-8 rounded-lg border border-slate-200 hover:bg-slate-50 flex items-center justify-center text-[#011E41] font-bold"
                title="Bulan Berikutnya">&rsaquo;</button>
        <h3 class="text-sm font-extrabold text-[#011E41] ml-1.5" x-text="monthLabel()"></h3>
      </div>
      <div class="flex items-center gap-2">
        <?php if ($canEditFlag): ?>
          <span class="hidden sm:inline text-[11px] text-slate-400">Klik tanggal untuk buat agenda</span>
        <?php endif; ?>
        <button type="button" @click="goToday()"
                class="px-3 py-1.5 rounded-lg border border-slate-200 hover:bg-slate-50 text-xs font-semibold text-[#011E41]">
          Hari Ini
        </button>
      </div>
    </div>

    <!-- Weekday Headers -->
    <div class="grid grid-cols-7 border-t border-l border-slate-200 rounded-t-xl overflow-hidden bg-slate-50 text-center">
      <template x-for="dayName in ['Min','Sen','Sel','Rab','Kam','Jum','Sab']" :key="dayName">
        <div class="py-2 text-[11px] font-bold text-slate-600 border-r border-b border-slate-200" x-text="dayName"></div>
      </template>
    </div>

    <!-- Calendar Grid -->
    <div class="grid grid-cols-7 border-l border-slate-200 rounded-b-xl overflow-hidden -mt-3">
      <template x-for="(cell, idx) in cells" :key="cell.dateStr + '-' + idx">
        <div @click="if (canEdit && cell.inMonth) pickDateForCreate(cell.dateStr)"
             :class="[
               cell.inMonth ? 'bg-white' : 'bg-slate-50/70 text-slate-400',
               canEdit && cell.inMonth ? 'cursor-pointer hover:bg-rose-50/30' : ''
             ]"
             class="min-h-[96px] p-1.5 border-r border-b border-slate-200 flex flex-col gap-1 transition">
          <div class="flex items-center justify-between">
            <span class="text-[10px] text-slate-400" x-text="cell.events.length ? cell.events.length + ' agenda' : ''" x-show="cell.events.length > 0"></span>
            <span class="ml-auto w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold"
                  :class="cell.dateStr === todayIso ? 'bg-[#EE2436] text-white' : (cell.inMonth ? 'text-[#011E41]' : 'text-slate-400')"
                  x-text="cell.day"></span>
          </div>

          <div class="space-y-1">
            <template x-for="ev in cell.events.slice(0, 3)" :key="ev.uid + '-' + cell.dateStr">
              <button type="button"
                      @click.stop="openEvent(ev)"
                      :class="!ev.is_active ? 'bg-slate-200 text-slate-600 line-through' : (ev.tingkat === 'PROVINSI' ? 'bg-[#EE2436] text-white hover:bg-[#CC1829]' : 'bg-[#011E41] text-white hover:bg-[#022b5c]')"
                      class="w-full text-left text-[10px] font-semibold px-1.5 py-0.5 rounded truncate block transition"
                      :title="ev.judul">
                <span x-text="ev.waktu_mulai ? ev.waktu_mulai + ' · ' + ev.judul : ev.judul"></span>
              </button>
            </template>
            <button type="button"
                    x-show="cell.events.length > 3"
                    @click.stop="openDayModal(cell)"
                    class="w-full text-left text-[10px] font-bold text-[#011E41] hover:text-[#EE2436] px-1">
              +<span x-text="cell.events.length - 3"></span> lainnya
            </button>
          </div>
        </div>
      </template>
    </div>
  </div>

  <!-- List View -->
  <div x-show="view === 'list'" style="display:none;" class="space-y-3">
    <?php if (!$listRows): ?>
      <div class="py-8 text-center text-xs text-slate-400">Belum ada agenda kegiatan.</div>
    <?php endif; ?>
    <?php foreach ($listRows as $r): ?>
      <div class="p-4 rounded-xl border border-slate-200 <?= $r['is_active'] ? 'bg-white' : 'bg-slate-50 opacity-70' ?> space-y-1.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2 text-[11px]">
            <span class="px-2 py-0.5 rounded-full font-bold <?= $r['is_active'] ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' ?>">
              <?= $r['is_active'] ? 'AKTIF' : 'NONAKTIF' ?>
            </span>
            <span class="font-bold text-[#EE2436]"><?= e(format_tanggal_id($r['tanggal_mulai'])) ?><?= !empty($r['tanggal_selesai']) ? ' s.d. ' . e(format_tanggal_id($r['tanggal_selesai'])) : '' ?></span>
            <?php if (!empty($r['waktu_mulai'])): ?><span class="text-slate-500">&bull; <?= e($r['waktu_mulai']) ?></span><?php endif; ?>
          </div>
          <?php if ($canEditFlag): ?>
          <div class="flex items-center gap-1.5">
            <form method="POST" action="<?= e($agendaActionUrl) ?>" class="inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button type="submit" class="px-2.5 py-1 rounded-lg border border-slate-300 text-[11px] font-semibold text-[#011E41] hover:bg-slate-100">
                <?= $r['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>
              </button>
            </form>
            <form method="POST" action="<?= e($agendaActionUrl) ?>" class="inline" data-confirm="Hapus agenda ini?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-50 text-[#EE2436] hover:bg-[#EE2436] hover:text-white text-[11px] font-semibold">Hapus</button>
            </form>
          </div>
          <?php endif; ?>
        </div>
        <h3 class="text-sm font-bold text-[#011E41]"><?= e($r['judul']) ?></h3>
        <div class="text-xs font-semibold text-slate-600">Lokasi: <?= e($r['lokasi']) ?></div>
        <?php if (!empty($r['deskripsi'])): ?><p class="text-xs text-slate-500"><?= nl2br(e($r['deskripsi'])) ?></p><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Day Events List Modal (when > 3 events on a single day) -->
  <div x-show="dayModalCell" x-transition.opacity style="display:none;"
       class="fixed inset-0 z-50 bg-[#011E41]/60 backdrop-blur-[1px] flex items-center justify-center p-4"
       @click.self="dayModalCell = null">
    <div class="bg-white rounded-2xl max-w-md w-full p-5 shadow-xl space-y-3" x-if="dayModalCell">
      <div class="flex items-center justify-between border-b border-slate-100 pb-2">
        <h4 class="text-sm font-extrabold text-[#011E41]" x-text="'Agenda ' + formatIsoId(dayModalCell.dateStr)"></h4>
        <button type="button" @click="dayModalCell = null" class="text-slate-400 hover:text-[#011E41] text-lg leading-none">&times;</button>
      </div>
      <div class="space-y-2 max-h-72 overflow-y-auto">
        <template x-for="ev in dayModalCell.events" :key="'dm-' + ev.uid">
          <button type="button" @click="openEvent(ev); dayModalCell = null;"
                  class="w-full text-left p-2.5 rounded-xl border border-slate-200 hover:bg-slate-50 space-y-0.5">
            <div class="flex items-center gap-2 text-[10px] font-bold">
              <span :class="ev.tingkat === 'PROVINSI' ? 'text-[#EE2436]' : 'text-[#011E41]'" x-text="ev.sumber"></span>
              <span class="text-slate-400" x-show="ev.waktu_mulai" x-text="'• ' + ev.waktu_mulai"></span>
            </div>
            <div class="text-xs font-bold text-[#011E41]" x-text="ev.judul"></div>
            <div class="text-[11px] text-slate-500" x-text="ev.lokasi"></div>
          </button>
        </template>
      </div>
    </div>
  </div>

  <!-- Event Detail Modal -->
  <div x-show="selectedEvent" x-transition.opacity style="display:none;"
       class="fixed inset-0 z-50 bg-[#011E41]/60 backdrop-blur-[1px] flex items-center justify-center p-4"
       @click.self="selectedEvent = null">
    <div class="bg-white rounded-2xl max-w-lg w-full p-5 shadow-xl space-y-3" x-if="selectedEvent">
      <div class="flex items-start justify-between gap-2">
        <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-bold">
          <span :class="selectedEvent.tingkat === 'PROVINSI' ? 'bg-[#EE2436] text-white' : 'bg-[#011E41] text-white'"
                class="px-2 py-0.5 rounded-full" x-text="selectedEvent.sumber"></span>
          <span :class="selectedEvent.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600'"
                class="px-2 py-0.5 rounded-full" x-text="selectedEvent.is_active ? 'AKTIF' : 'NONAKTIF'"></span>
        </div>
        <button type="button" @click="selectedEvent = null" class="text-slate-400 hover:text-[#011E41] text-xl leading-none">&times;</button>
      </div>

      <h3 class="text-base font-extrabold text-[#011E41]" x-text="selectedEvent.judul"></h3>

      <div class="bg-slate-50 rounded-xl p-3 space-y-1.5 text-xs text-slate-700">
        <div><span class="font-semibold text-slate-500">Tanggal:</span> <span class="font-bold text-[#EE2436]" x-text="formatRangeId(selectedEvent.tanggal_mulai, selectedEvent.tanggal_selesai)"></span></div>
        <div x-show="selectedEvent.waktu_mulai"><span class="font-semibold text-slate-500">Waktu:</span> <span x-text="selectedEvent.waktu_mulai"></span></div>
        <div><span class="font-semibold text-slate-500">Lokasi:</span> <span class="font-semibold" x-text="selectedEvent.lokasi"></span></div>
      </div>

      <p x-show="selectedEvent.deskripsi" class="text-xs text-slate-600 leading-relaxed whitespace-pre-line" x-text="selectedEvent.deskripsi"></p>

      <div x-show="selectedEvent.editable" class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
        <form method="POST" action="<?= e($agendaActionUrl) ?>" class="inline">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="toggle">
          <input type="hidden" name="id" :value="selectedEvent.id">
          <button type="submit" class="px-3 py-1.5 rounded-xl border border-slate-300 text-xs font-semibold text-[#011E41] hover:bg-slate-50"
                  x-text="selectedEvent.is_active ? 'Nonaktifkan' : 'Aktifkan'"></button>
        </form>
        <form method="POST" action="<?= e($agendaActionUrl) ?>" class="inline" @submit.prevent="confirmDelete($event)">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" :value="selectedEvent.id">
          <button type="submit" class="px-3 py-1.5 rounded-xl bg-[#EE2436] hover:bg-[#CC1829] text-white text-xs font-semibold">Hapus Agenda</button>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
function agendaCalendarAdmin(events, todayIso, canEdit) {
  const MONTHS = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
  const parseLocal = (iso) => {
    const p = (iso || '').split('-').map(Number);
    return new Date(p[0], p[1] - 1, p[2]);
  };
  const toIso = (d) => {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
  };
  const todayParts = todayIso.split('-').map(Number);

  return {
    view: 'calendar',
    events: events || [],
    todayIso,
    canEdit,
    year: todayParts[0],
    month: todayParts[1] - 1,
    selectedEvent: null,
    dayModalCell: null,

    get cells() {
      const firstOfMonth = new Date(this.year, this.month, 1);
      const startDow = firstOfMonth.getDay();
      const gridStart = new Date(this.year, this.month, 1 - startDow);
      const list = [];
      for (let i = 0; i < 42; i++) {
        const d = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + i);
        const dateStr = toIso(d);
        const dayEvents = this.events.filter((ev) => {
          const end = ev.tanggal_selesai || ev.tanggal_mulai;
          return ev.tanggal_mulai <= dateStr && dateStr <= end;
        });
        list.push({
          day: d.getDate(),
          dateStr,
          inMonth: d.getMonth() === this.month,
          events: dayEvents,
        });
      }
      return list;
    },

    monthLabel() {
      return `${MONTHS[this.month]} ${this.year}`;
    },
    prevMonth() {
      if (this.month === 0) { this.month = 11; this.year--; } else { this.month--; }
    },
    nextMonth() {
      if (this.month === 11) { this.month = 0; this.year++; } else { this.month++; }
    },
    goToday() {
      const p = this.todayIso.split('-').map(Number);
      this.year = p[0];
      this.month = p[1] - 1;
    },
    pickDateForCreate(dateStr) {
      const input = document.querySelector('input[name="tanggal_mulai"]');
      const titleInput = document.querySelector('input[name="judul"]');
      if (input) {
        input.value = dateStr;
        input.dispatchEvent(new Event('change'));
      }
      if (titleInput) {
        titleInput.focus();
        titleInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    },
    openEvent(ev) {
      this.selectedEvent = ev;
    },
    openDayModal(cell) {
      this.dayModalCell = cell;
    },
    formatIsoId(iso) {
      if (!iso) return '';
      const d = parseLocal(iso);
      return `${d.getDate()} ${MONTHS[d.getMonth()]} ${d.getFullYear()}`;
    },
    formatRangeId(start, end) {
      if (!end || end === start) return this.formatIsoId(start);
      return `${this.formatIsoId(start)} s.d. ${this.formatIsoId(end)}`;
    },
    confirmDelete(e) {
      const form = e.target;
      if (typeof Swal !== 'undefined') {
        Swal.fire({
          title: 'Hapus Agenda?',
          text: 'Agenda yang dihapus tidak dapat dikembalikan.',
          icon: 'warning',
          showCancelButton: true,
          confirmButtonColor: '#EE2436',
          cancelButtonColor: '#64748b',
          confirmButtonText: 'Ya, Hapus',
          cancelButtonText: 'Batal'
        }).then((res) => { if (res.isConfirmed) form.submit(); });
      } else if (confirm('Hapus agenda ini?')) {
        form.submit();
      }
    }
  };
}
</script>
