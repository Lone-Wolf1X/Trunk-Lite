window.initNepalAddressPicker = function (prefix = '') {
  const provEl = document.getElementById(prefix + 'province');
  const distEl = document.getElementById(prefix + 'district');
  const munEl = document.getElementById(prefix + 'municipality');
  const wardEl = document.getElementById(prefix + 'ward_no');
  if (!provEl || !distEl || !munEl || !wardEl) return;

  const lang = document.documentElement.lang === 'ne' ? 'ne' : 'en';

  const setOptions = (el, items, placeholder) => {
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
      el.appendChild(opt);
    });
  };

  fetch('api/locations.php?type=provinces&lang=' + lang)
    .then(r => r.json())
    .then(res => {
      if (res.ok) setOptions(provEl, res.data, lang === 'ne' ? 'प्रदेश छान्नुहोस्' : 'Select Province');
    });

  provEl.addEventListener('change', () => {
    setOptions(distEl, [], lang === 'ne' ? 'जिल्ला छान्नुहोस्' : 'Select District');
    setOptions(munEl, [], lang === 'ne' ? 'नगरपालिका / गाउँपालिका' : 'Select Municipality / VDC');
    setOptions(wardEl, [], lang === 'ne' ? 'वडा' : 'Ward');
    if (!provEl.value) return;
    fetch('api/locations.php?type=districts&lang=' + lang + '&province=' + encodeURIComponent(provEl.value))
      .then(r => r.json())
      .then(res => {
        if (res.ok) setOptions(distEl, res.data, lang === 'ne' ? 'जिल्ला छान्नुहोस्' : 'Select District');
      });
  });

  distEl.addEventListener('change', () => {
    setOptions(munEl, [], lang === 'ne' ? 'नगरपालिका / गाउँपालिका' : 'Select Municipality / VDC');
    setOptions(wardEl, [], lang === 'ne' ? 'वडा' : 'Ward');
    if (!provEl.value || !distEl.value) return;
    fetch('api/locations.php?type=municipalities&lang=' + lang + '&province=' + encodeURIComponent(provEl.value) + '&district=' + encodeURIComponent(distEl.value))
      .then(r => r.json())
      .then(res => {
        if (res.ok) setOptions(munEl, res.data, lang === 'ne' ? 'नगरपालिका / गाउँपालिका' : 'Select Municipality / VDC');
      });
  });

  munEl.addEventListener('change', () => {
    const sel = munEl.options[munEl.selectedIndex];
    const maxWards = parseInt(sel?.dataset?.wards || '35', 10) || 35;
    const wards = Array.from({ length: maxWards }, (_, i) => ({ value: String(i + 1), label: (lang === 'ne' ? 'वडा ' : 'Ward ') + (i + 1) }));
    setOptions(wardEl, wards, lang === 'ne' ? 'वडा' : 'Ward');
  });
};
