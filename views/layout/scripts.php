    <script src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.11.0/browser/overlayscrollbars.browser.es6.min.js" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/js/bootstrap.min.js" crossorigin="anonymous"></script>
    <script src="js/adminlte.js"></script>
    <script>
      // Scrollbar kustom pada sidebar (konfigurasi bawaan AdminLTE; dimatikan di layar kecil)
      document.addEventListener('DOMContentLoaded', function () {
        var wrapper = document.querySelector('.sidebar-wrapper');
        var OS = window.OverlayScrollbarsGlobal;
        if (wrapper && OS && OS.OverlayScrollbars !== undefined && window.innerWidth > 992) {
          OS.OverlayScrollbars(wrapper, {
            scrollbars: { theme: 'os-theme-dark', autoHide: 'leave', clickScroll: true }
          });
        }
      });
    </script>
