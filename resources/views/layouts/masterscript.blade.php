<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>

<script src="https://code.jquery.com/ui/1.12.1/jquery-ui.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>

<script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>

<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script src="https://unpkg.com/xlsx/dist/xlsx.full.min.js"></script>

<script>
    window.showLoader = function() {
        var el = document.getElementById("main_loading_screen");
        if (el) el.style.display = "flex";
    };

    window.hideLoader = function() {
        var el = document.getElementById("main_loading_screen");
        if (el) el.style.display = "none";
    };

    window.addEventListener("DOMContentLoaded", function() {
        window.hideLoader();
        if (window.jQuery) {
            $(document).ajaxStart(window.showLoader).ajaxStop(window.hideLoader);
        }

        var toggleBtn = document.getElementById('sidebarToggleBtn');
        var closeBtn = document.getElementById('sidebarCloseBtn');
        var overlay = document.getElementById('mobileMenuOverlay');
        var sidebar = document.querySelector('.left-side-bar');

        function toggleSidebar(forceClose) {
            if (!sidebar) return;
            if (forceClose === true) {
                sidebar.classList.remove('open');
                if (overlay) overlay.classList.remove('show');
            } else {
                sidebar.classList.toggle('open');
                if (overlay) overlay.classList.toggle('show');
            }
        }

        if (toggleBtn) toggleBtn.addEventListener('click', function() { toggleSidebar(); });
        if (closeBtn) closeBtn.addEventListener('click', function() { toggleSidebar(true); });
        if (overlay) overlay.addEventListener('click', function() { toggleSidebar(true); });
    });
</script>
