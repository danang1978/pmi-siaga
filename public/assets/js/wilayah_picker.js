/**
 * Cascading Wilayah Indonesia Picker (Provinsi -> Kab/Kota -> Kecamatan -> Desa/Kelurahan)
 * Menggunakan API publik emsifa/api-wilayah-indonesia dengan fallback Jawa Tengah jika offline.
 */
window.initWilayahPicker = function (cfg) {
  const API = 'https://www.emsifa.com/api-wilayah-indonesia/api';
  const provEl = document.getElementById(cfg.provId);
  const kabEl  = document.getElementById(cfg.kabId);
  const kecEl  = document.getElementById(cfg.kecId);
  const desaEl = document.getElementById(cfg.desaId);
  if (!provEl || !kabEl || !kecEl || !desaEl) return;

  const init = cfg.initial || {};
  const formEl = provEl.closest('form');
  let kodeInput = formEl ? formEl.querySelector('input[name="kode_wilayah_desa"]') : null;
  if (formEl && !kodeInput) {
    kodeInput = document.createElement('input');
    kodeInput.type = 'hidden';
    kodeInput.name = 'kode_wilayah_desa';
    formEl.appendChild(kodeInput);
  }

  function syncKodeWilayah() {
    if (!kodeInput) return;
    const dId = desaEl.options[desaEl.selectedIndex]?.dataset?.id || '';
    const kId = kecEl.options[kecEl.selectedIndex]?.dataset?.id || '';
    const bId = kabEl.options[kabEl.selectedIndex]?.dataset?.id || '';
    const pId = provEl.options[provEl.selectedIndex]?.dataset?.id || '';
    kodeInput.value = dId || kId || bId || pId || '';
  }
  const jatengFallback = [
    'KABUPATEN CILACAP','KABUPATEN BANYUMAS','KABUPATEN PURBALINGGA','KABUPATEN BANJARNEGARA',
    'KABUPATEN KEBUMEN','KABUPATEN PURWOREJO','KABUPATEN WONOSOBO','KABUPATEN MAGELANG',
    'KABUPATEN BOYOLALI','KABUPATEN KLATEN','KABUPATEN SUKOHARJO','KABUPATEN WONOGIRI',
    'KABUPATEN KARANGANYAR','KABUPATEN SRAGEN','KABUPATEN GROBOGAN','KABUPATEN BLORA',
    'KABUPATEN REMBANG','KABUPATEN PATI','KABUPATEN KUDUS','KABUPATEN JEPARA',
    'KABUPATEN DEMAK','KABUPATEN SEMARANG','KABUPATEN TEMANGGUNG','KABUPATEN KENDAL',
    'KABUPATEN BATANG','KABUPATEN PEKALONGAN','KABUPATEN PEMALANG','KABUPATEN TEGAL',
    'KABUPATEN BREBES','KOTA MAGELANG','KOTA SURAKARTA','KOTA SALATIGA',
    'KOTA SEMARANG','KOTA PEKALONGAN','KOTA TEGAL'
  ];

  function populate(el, items, placeholder, selectedName) {
    el.innerHTML = '';
    const def = document.createElement('option');
    def.value = '';
    def.textContent = placeholder;
    el.appendChild(def);

    let matchedId = '';
    items.forEach(function (item) {
      const name = typeof item === 'string' ? item : item.name;
      const id   = typeof item === 'string' ? '' : item.id;
      const opt  = document.createElement('option');
      opt.value = name;
      opt.textContent = name;
      if (id) opt.dataset.id = id;
      if (selectedName && name.toUpperCase() === selectedName.toUpperCase()) {
        opt.selected = true;
        matchedId = id;
      }
      el.appendChild(opt);
    });
    return matchedId;
  }

  async function fetchJson(url) {
    const res = await fetch(url);
    if (!res.ok) throw new Error('HTTP ' + res.status);
    return res.json();
  }

  async function loadProv(isInit) {
    try {
      const rows = await fetchJson(API + '/provinces.json');
      const targetProv = isInit ? (init.prov || 'JAWA TENGAH') : '';
      const matchedId = populate(provEl, rows, '-- Pilih Provinsi --', targetProv);
      syncKodeWilayah();
      if (matchedId) await loadKab(matchedId, isInit);
    } catch (e) {
      populate(provEl, [{ id: '33', name: 'JAWA TENGAH' }], '-- Pilih Provinsi --', init.prov || 'JAWA TENGAH');
      populate(kabEl, jatengFallback, '-- Pilih Kab/Kota --', init.kab || '');
      syncKodeWilayah();
    }
  }

  async function loadKab(provId, isInit) {
    populate(kabEl, [], 'Memuat Kab/Kota...');
    populate(kecEl, [], '-- Pilih Kecamatan --');
    populate(desaEl, [], '-- Pilih Desa/Kelurahan --');
    syncKodeWilayah();
    if (!provId) return;
    try {
      const rows = await fetchJson(API + '/regencies/' + provId + '.json');
      const matchedId = populate(kabEl, rows, '-- Pilih Kab/Kota --', isInit ? (init.kab || '') : '');
      syncKodeWilayah();
      if (matchedId) await loadKec(matchedId, isInit);
    } catch (e) {
      populate(kabEl, jatengFallback, '-- Pilih Kab/Kota --', isInit ? (init.kab || '') : '');
      syncKodeWilayah();
    }
  }

  async function loadKec(kabId, isInit) {
    populate(kecEl, [], 'Memuat Kecamatan...');
    populate(desaEl, [], '-- Pilih Desa/Kelurahan --');
    syncKodeWilayah();
    if (!kabId) return;
    try {
      const rows = await fetchJson(API + '/districts/' + kabId + '.json');
      const matchedId = populate(kecEl, rows, '-- Pilih Kecamatan --', isInit ? (init.kec || '') : '');
      syncKodeWilayah();
      if (matchedId) await loadDesa(matchedId, isInit);
    } catch (e) {
      populate(kecEl, [], '-- Pilih Kecamatan --');
      syncKodeWilayah();
    }
  }

  async function loadDesa(kecId, isInit) {
    populate(desaEl, [], 'Memuat Desa/Kelurahan...');
    syncKodeWilayah();
    if (!kecId) return;
    try {
      const rows = await fetchJson(API + '/villages/' + kecId + '.json');
      populate(desaEl, rows, '-- Pilih Desa/Kelurahan --', isInit ? (init.desa || '') : '');
      syncKodeWilayah();
    } catch (e) {
      populate(desaEl, [], '-- Pilih Desa/Kelurahan --');
      syncKodeWilayah();
    }
  }

  provEl.addEventListener('change', function () {
    const id = this.options[this.selectedIndex]?.dataset?.id || '';
    syncKodeWilayah();
    loadKab(id, false);
  });
  kabEl.addEventListener('change', function () {
    const id = this.options[this.selectedIndex]?.dataset?.id || '';
    syncKodeWilayah();
    loadKec(id, false);
  });
  kecEl.addEventListener('change', function () {
    const id = this.options[this.selectedIndex]?.dataset?.id || '';
    syncKodeWilayah();
    loadDesa(id, false);
  });
  desaEl.addEventListener('change', syncKodeWilayah);

  loadProv(true);
};
