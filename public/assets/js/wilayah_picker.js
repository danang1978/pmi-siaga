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
      if (matchedId) await loadKab(matchedId, isInit);
    } catch (e) {
      populate(provEl, [{ id: '33', name: 'JAWA TENGAH' }], '-- Pilih Provinsi --', init.prov || 'JAWA TENGAH');
      populate(kabEl, jatengFallback, '-- Pilih Kab/Kota --', init.kab || '');
    }
  }

  async function loadKab(provId, isInit) {
    populate(kabEl, [], 'Memuat Kab/Kota...');
    populate(kecEl, [], '-- Pilih Kecamatan --');
    populate(desaEl, [], '-- Pilih Desa/Kelurahan --');
    if (!provId) return;
    try {
      const rows = await fetchJson(API + '/regencies/' + provId + '.json');
      const matchedId = populate(kabEl, rows, '-- Pilih Kab/Kota --', isInit ? (init.kab || '') : '');
      if (matchedId) await loadKec(matchedId, isInit);
    } catch (e) {
      populate(kabEl, jatengFallback, '-- Pilih Kab/Kota --', isInit ? (init.kab || '') : '');
    }
  }

  async function loadKec(kabId, isInit) {
    populate(kecEl, [], 'Memuat Kecamatan...');
    populate(desaEl, [], '-- Pilih Desa/Kelurahan --');
    if (!kabId) return;
    try {
      const rows = await fetchJson(API + '/districts/' + kabId + '.json');
      const matchedId = populate(kecEl, rows, '-- Pilih Kecamatan --', isInit ? (init.kec || '') : '');
      if (matchedId) await loadDesa(matchedId, isInit);
    } catch (e) {
      populate(kecEl, [], '-- Pilih Kecamatan --');
    }
  }

  async function loadDesa(kecId, isInit) {
    populate(desaEl, [], 'Memuat Desa/Kelurahan...');
    if (!kecId) return;
    try {
      const rows = await fetchJson(API + '/villages/' + kecId + '.json');
      populate(desaEl, rows, '-- Pilih Desa/Kelurahan --', isInit ? (init.desa || '') : '');
    } catch (e) {
      populate(desaEl, [], '-- Pilih Desa/Kelurahan --');
    }
  }

  provEl.addEventListener('change', function () {
    const id = this.options[this.selectedIndex]?.dataset?.id || '';
    loadKab(id, false);
  });
  kabEl.addEventListener('change', function () {
    const id = this.options[this.selectedIndex]?.dataset?.id || '';
    loadKec(id, false);
  });
  kecEl.addEventListener('change', function () {
    const id = this.options[this.selectedIndex]?.dataset?.id || '';
    loadDesa(id, false);
  });

  loadProv(true);
};
