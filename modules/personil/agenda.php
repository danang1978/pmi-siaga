<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['personil']);
$user = current_user();
$pdo  = db();

$rows = [];
try {
    $stmt = $pdo->prepare("
        SELECT a.*, w.nama_kabkota
        FROM agenda_kegiatan a
        LEFT JOIN wilayah_kabkota w ON w.id = a.kabkota_id
        WHERE a.is_active = 1
          AND (a.tingkat = 'PROVINSI' OR a.kabkota_id = :kab)
        ORDER BY a.tanggal_mulai ASC, a.id DESC
    ");
    $stmt->execute([':kab' => (int) ($user['kabkota_id'] ?? 0)]);
    $rows = $stmt->fetchAll();
} catch (Throwable $e) {
    $rows = [];
}

$events = [];
foreach ($rows as $r) {
    $events[] = [
        'id'              => (int) $r['id'],
        'tingkat'         => (string) $r['tingkat'],
        'sumber'          => $r['tingkat'] === 'PROVINSI' ? 'PMI Provinsi Jawa Tengah' : (string) ($r['nama_kabkota'] ?? 'PMI Kab/Kota'),
        'judul'           => (string) $r['judul'],
        'tanggal_mulai'   => (string) $r['tanggal_mulai'],
        'tanggal_selesai' => (string) ($r['tanggal_selesai'] ?? ''),
        'waktu_mulai'     => (string) ($r['waktu_mulai'] ?? ''),
        'lokasi'          => (string) $r['lokasi'],
        'deskripsi'       => (string) ($r['deskripsi'] ?? ''),
    ];
}

$reqDate = trim((string) ($_GET['date'] ?? ''));
$hasDateParam = (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $reqDate);
$todayIso = date('Y-m-d');
$initDate = $hasDateParam ? $reqDate : $todayIso;
$initMode = $hasDateParam ? 'day' : 'month';

$eventsJson = json_encode(
    $events,
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
);

$pageTitle = 'Kalender Agenda';
require BASE_PATH . '/templates/header_mobile.php';
?>
<div class="space-y-4" x-data="agendaMobileCalendar(<?= e($eventsJson) ?>, '<?= e($initDate) ?>', '<?= e($todayIso) ?>', '<?= e($initMode) ?>')">

  <!-- Monthly Calendar Card -->
  <div class="bg-white rounded-2xl border border-slate-200/90 shadow-sm p-4 space-y-3">
    <div class="flex items-center justify-between gap-2">
      <div class="flex items-center gap-1.5">
        <button type="button" @click="prevMonth()"
                class="w-8 h-8 rounded-xl border border-slate-200 hover:bg-slate-50 flex items-center justify-center text-[#011E41] font-bold">
          &lsaquo;
        </button>
        <button type="button" @click="nextMonth()"
                class="w-8 h-8 rounded-xl border border-slate-200 hover:bg-slate-50 flex items-center justify-center text-[#011E41] font-bold">
          &rsaquo;
        </button>
        <h1 class="text-sm font-extrabold text-[#011E41] ml-1" x-text="monthLabel()"></h1>
      </div>
      <button type="button" @click="goToday()"
              class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-[11px] font-bold text-[#011E41]">
        Hari Ini
      </button>
    </div>

    <!-- Legend -->
    <div class="flex items-center gap-4 text-[10px] font-semibold text-slate-600">
      <span class="inline-flex items-center gap-1.5">
        <span class="w-3.5 h-3.5 rounded-full bg-[#EE2436]/20 ring-1 ring-[#EE2436]/40"></span> PMI Provinsi Jateng
      </span>
      <span class="inline-flex items-center gap-1.5">
        <span class="w-3.5 h-3.5 rounded-full bg-[#011E41]/15 ring-1 ring-[#011E41]/30"></span> PMI Kab/Kota
      </span>
    </div>

    <!-- Day Headers -->
    <div class="grid grid-cols-7 text-center text-[10px] font-bold text-slate-400 pt-1">
      <template x-for="d in ['Min','Sen','Sel','Rab','Kam','Jum','Sab']" :key="d">
        <div class="py-1" x-text="d"></div>
      </template>
    </div>

    <!-- Day Cells -->
    <div class="grid grid-cols-7 gap-y-1 text-center">
      <template x-for="(cell, idx) in cells" :key="cell.dateStr + '-' + idx">
        <button type="button"
                @click="selectDate(cell)"
                :class="[
                  cell.dateStr === selectedDate && mode === 'day'
                    ? 'bg-[#011E41] text-white shadow-xs'
                    : (cell.hasProv && cell.hasKab
                        ? 'bg-[#EE2436]/20 text-[#C8102E] ring-2 ring-[#011E41]/45 font-extrabold'
                        : (cell.hasProv
                            ? 'bg-[#EE2436]/20 text-[#C8102E] ring-1 ring-[#EE2436]/35 font-extrabold'
                            : (cell.hasKab
                                ? 'bg-[#011E41]/15 text-[#011E41] ring-1 ring-[#011E41]/30 font-extrabold'
                                : (cell.dateStr === todayIso
                                    ? 'ring-2 ring-[#EE2436] text-[#EE2436] font-extrabold'
                                    : (cell.inMonth ? 'hover:bg-slate-100 text-[#011E41]' : 'text-slate-300')))))
                ]"
                class="w-10 h-10 mx-auto rounded-full flex items-center justify-center text-xs font-bold transition"
                x-text="cell.day">
        </button>
      </template>
    </div>
  </div>

  <!-- Filter Mode Pills -->
  <div class="flex items-center justify-between gap-2">
    <div class="inline-flex rounded-xl bg-white border border-slate-200 p-1 text-[11px] font-bold">
      <button type="button" @click="mode = 'month'"
              :class="mode === 'month' ? 'bg-[#011E41] text-white' : 'text-slate-600'"
              class="px-3 py-1.5 rounded-lg transition">
        Semua Bulan Ini
      </button>
      <button type="button" @click="mode = 'day'"
              :class="mode === 'day' ? 'bg-[#EE2436] text-white' : 'text-slate-600'"
              class="px-3 py-1.5 rounded-lg transition"
              x-text="formatShortId(selectedDate)">
      </button>
    </div>
    <span class="text-[11px] font-semibold text-slate-500" x-text="filteredEvents.length + ' agenda'"></span>
  </div>

  <!-- Filtered Agenda Cards -->
  <div class="space-y-2.5">
    <template x-if="filteredEvents.length === 0">
      <div class="bg-white border border-slate-200 rounded-2xl p-6 text-center text-xs text-slate-500">
        Tidak ada agenda kegiatan pada <span x-text="mode === 'day' ? formatFullId(selectedDate) : monthLabel()"></span>.
      </div>
    </template>

    <template x-for="ev in filteredEvents" :key="ev.id">
      <div class="bg-white border border-slate-200 rounded-2xl p-4 space-y-2 shadow-xs"
           :class="ev.tingkat === 'PROVINSI' ? 'border-l-4 border-l-[#EE2436]' : 'border-l-4 border-l-[#011E41]'">
        <div class="flex items-center justify-between gap-2 text-[10px]">
          <span :class="ev.tingkat === 'PROVINSI' ? 'bg-rose-50 text-[#EE2436]' : 'bg-[#EEF3F8] text-[#011E41]'"
                class="px-2 py-0.5 rounded-full font-extrabold" x-text="ev.sumber"></span>
          <span class="font-bold text-slate-500" x-text="ev.waktu_mulai || ''"></span>
        </div>

        <h3 class="text-xs font-extrabold text-[#011E41] leading-snug" x-text="ev.judul"></h3>

        <div class="text-[11px] font-bold text-[#EE2436]" x-text="formatRangeId(ev.tanggal_mulai, ev.tanggal_selesai)"></div>
        <div class="text-[11px] font-semibold text-slate-600">Lokasi: <span x-text="ev.lokasi"></span></div>
        <p x-show="ev.deskripsi" class="text-[11px] text-slate-500 leading-relaxed whitespace-pre-line" x-text="ev.deskripsi"></p>
      </div>
    </template>
  </div>

</div>

<script>
function agendaMobileCalendar(events, initDate, todayIso, initMode) {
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
  const initParts = initDate.split('-').map(Number);

  return {
    events: events || [],
    todayIso,
    selectedDate: initDate,
    mode: initMode || 'month',
    year: initParts[0],
    month: initParts[1] - 1,

    get cells() {
      const firstOfMonth = new Date(this.year, this.month, 1);
      const startDow = firstOfMonth.getDay();
      const gridStart = new Date(this.year, this.month, 1 - startDow);
      const list = [];
      for (let i = 0; i < 42; i++) {
        const d = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + i);
        const dateStr = toIso(d);
        let hasProv = false;
        let hasKab = false;
        for (const ev of this.events) {
          const end = ev.tanggal_selesai || ev.tanggal_mulai;
          if (ev.tanggal_mulai <= dateStr && dateStr <= end) {
            if (ev.tingkat === 'PROVINSI') hasProv = true;
            else hasKab = true;
          }
        }
        list.push({
          day: d.getDate(),
          dateStr,
          inMonth: d.getMonth() === this.month,
          hasProv,
          hasKab,
        });
      }
      return list;
    },

    get filteredEvents() {
      if (this.mode === 'day') {
        return this.events.filter((ev) => {
          const end = ev.tanggal_selesai || ev.tanggal_mulai;
          return ev.tanggal_mulai <= this.selectedDate && this.selectedDate <= end;
        });
      }
      const mStart = toIso(new Date(this.year, this.month, 1));
      const mEnd = toIso(new Date(this.year, this.month + 1, 0));
      return this.events.filter((ev) => {
        const end = ev.tanggal_selesai || ev.tanggal_mulai;
        return ev.tanggal_mulai <= mEnd && end >= mStart;
      });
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
      this.selectedDate = this.todayIso;
      this.mode = 'day';
    },
    selectDate(cell) {
      if (!cell.inMonth) {
        const p = cell.dateStr.split('-').map(Number);
        this.year = p[0];
        this.month = p[1] - 1;
      }
      this.selectedDate = cell.dateStr;
      this.mode = 'day';
    },
    formatShortId(iso) {
      if (!iso) return 'Tanggal';
      const d = parseLocal(iso);
      return `${d.getDate()} ${MONTHS[d.getMonth()].slice(0, 3)} ${d.getFullYear()}`;
    },
    formatFullId(iso) {
      if (!iso) return '';
      const d = parseLocal(iso);
      return `${d.getDate()} ${MONTHS[d.getMonth()]} ${d.getFullYear()}`;
    },
    formatRangeId(start, end) {
      if (!end || end === start) return this.formatFullId(start);
      return `${this.formatFullId(start)} s.d. ${this.formatFullId(end)}`;
    }
  };
}
</script>
<?php require BASE_PATH . '/templates/footer_mobile.php'; ?>
