window.initNepalAddressPicker = function (prefix = '', preset = {}) {
  const provEl = document.getElementById(prefix + 'province');
  const distEl = document.getElementById(prefix + 'district');
  const munEl = document.getElementById(prefix + 'municipality');
  const wardEl = document.getElementById(prefix + 'ward_no');
  if (!provEl || !distEl || !munEl || !wardEl) return;

  const lang = document.documentElement.lang === 'ne' ? 'ne' : 'en';
  const errEl = document.getElementById(prefix + 'locationError');

  const showError = (msg) => {
    if (!errEl) return;
    if (msg) {
      errEl.textContent = msg;
      errEl.classList.remove('d-none');
    } else {
      errEl.textContent = '';
      errEl.classList.add('d-none');
    }
  };

  const setOptions = (el, items, placeholder, selectedVal = '') => {
    el.innerHTML = `<option value="">${placeholder}</option>`;
    items.forEach(item => {
      const opt = document.createElement('option');
      if (typeof item === 'object') {
        opt.value = item.value;
        opt.textContent = item.label;
        if (item.ward_count !== undefined) opt.dataset.wards = item.ward_count;
      } else {
        opt.value = item;
        opt.textContent = item;
      }
      if (selectedVal && String(opt.value) === String(selectedVal)) {
        opt.selected = true;
      }
      el.appendChild(opt);
    });
  };

  const fetchJson = async (url) => {
    const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
    const data = await res.json().catch(() => null);
    if (!res.ok || !data || !data.ok) {
      throw new Error((data && data.error) ? data.error : 'Could not load demographic locations.');
    }
    return data.data || [];
  };

  const placeholders = {
    prov: lang === 'ne' ? 'प्रदेश छान्नुहोस्' : 'Select Province',
    dist: lang === 'ne' ? 'जिल्ला छान्नुहोस्' : 'Select District',
    mun: lang === 'ne' ? 'नगरपालिका / गाउँपालिका' : 'Select Municipality / VDC',
    ward: lang === 'ne' ? 'वडा' : 'Ward',
    loading: lang === 'ne' ? 'लोड हुँदैछ...' : 'Loading...'
  };

  const loadWards = (selectedWard = '') => {
    const sel = munEl.options[munEl.selectedIndex];
    const maxWards = parseInt(sel?.dataset?.wards || '35', 10) || 35;
    const wards = Array.from({ length: maxWards }, (_, i) => ({
      value: String(i + 1),
      label: (lang === 'ne' ? 'वडा ' : 'Ward ') + (i + 1)
    }));
    setOptions(wardEl, wards, placeholders.ward, selectedWard);
  };

  const loadMunicipalities = async (prov, dist, selectedMun = '', selectedWard = '') => {
    setOptions(munEl, [], placeholders.loading);
    setOptions(wardEl, [], placeholders.ward);
    try {
      showError('');
      const items = await fetchJson(
        'api/locations.php?type=municipalities&lang=' + lang +
        '&province=' + encodeURIComponent(prov) +
        '&district=' + encodeURIComponent(dist)
      );
      setOptions(munEl, items, placeholders.mun, selectedMun);
      if (selectedMun && munEl.value) {
        loadWards(selectedWard);
      }
    } catch (err) {
      setOptions(munEl, [], placeholders.mun);
      showError(err.message);
    }
  };

  const loadDistricts = async (prov, selectedDist = '', selectedMun = '', selectedWard = '') => {
    setOptions(distEl, [], placeholders.loading);
    setOptions(munEl, [], placeholders.mun);
    setOptions(wardEl, [], placeholders.ward);
    try {
      showError('');
      const items = await fetchJson('api/locations.php?type=districts&lang=' + lang + '&province=' + encodeURIComponent(prov));
      setOptions(distEl, items, placeholders.dist, selectedDist);
      if (selectedDist && distEl.value) {
        await loadMunicipalities(prov, distEl.value, selectedMun, selectedWard);
      }
    } catch (err) {
      setOptions(distEl, [], placeholders.dist);
      showError(err.message);
    }
  };

  setOptions(provEl, [], placeholders.loading);
  setOptions(distEl, [], placeholders.dist);
  setOptions(munEl, [], placeholders.mun);
  setOptions(wardEl, [], placeholders.ward);

  fetchJson('api/locations.php?type=provinces&lang=' + lang)
    .then(items => {
      showError('');
      setOptions(provEl, items, placeholders.prov, preset.province || '');
      if (preset.province && provEl.value) {
        return loadDistricts(provEl.value, preset.district || '', preset.municipality || '', preset.ward_no || '');
      }
    })
    .catch(err => {
      setOptions(provEl, [], placeholders.prov);
      showError(err.message);
    });

  provEl.addEventListener('change', () => {
    if (!provEl.value) {
      setOptions(distEl, [], placeholders.dist);
      setOptions(munEl, [], placeholders.mun);
      setOptions(wardEl, [], placeholders.ward);
      return;
    }
    loadDistricts(provEl.value);
  });

  distEl.addEventListener('change', () => {
    if (!provEl.value || !distEl.value) {
      setOptions(munEl, [], placeholders.mun);
      setOptions(wardEl, [], placeholders.ward);
      return;
    }
    loadMunicipalities(provEl.value, distEl.value);
  });

  munEl.addEventListener('change', () => {
    if (!munEl.value) {
      setOptions(wardEl, [], placeholders.ward);
      return;
    }
    loadWards();
  });
};
