(() => {
  const btn = document.getElementById('sidebarToggle');
  if (!btn) return;
  if (localStorage.getItem('trunk_sidebar_collapsed') === '1' && window.innerWidth >= 992) {
    document.body.classList.add('sidebar-collapsed');
  }
  btn.addEventListener('click', () => {
    if (window.innerWidth < 992) {
      document.body.classList.toggle('sidebar-mobile-open');
    } else {
      document.body.classList.toggle('sidebar-collapsed');
      localStorage.setItem('trunk_sidebar_collapsed', document.body.classList.contains('sidebar-collapsed') ? '1' : '0');
    }
  });
})();
