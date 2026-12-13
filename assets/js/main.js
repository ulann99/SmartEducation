/**
 * Global Admin / Super Admin Layout & Responsive Drawer Script
 * SMART EDUCATION PAREPARE
 */
document.addEventListener('DOMContentLoaded', function () {
    const sidebar = document.getElementById('appSidebar') || document.querySelector('.app-sidebar');
    const toggleBtn = document.getElementById('sidebarToggle');
    const closeBtn = document.getElementById('sidebarCloseBtn');
    const overlay = document.getElementById('sidebarOverlay');

    if (!sidebar) {
        return;
    }

    function openSidebar() {
        sidebar.classList.add('show');
        if (overlay) {
            overlay.classList.add('show');
        }
        if (toggleBtn) {
            toggleBtn.setAttribute('aria-expanded', 'true');
        }
        if (window.innerWidth <= 991) {
            document.body.style.overflow = 'hidden';
        }
    }

    function closeSidebar() {
        const wasOpen = sidebar.classList.contains('show');
        sidebar.classList.remove('show');
        if (overlay) {
            overlay.classList.remove('show');
        }
        if (toggleBtn) {
            toggleBtn.setAttribute('aria-expanded', 'false');
        }
        if (wasOpen && !document.querySelector('.modal.show')) {
            document.body.style.overflow = '';
        }
    }

    document.addEventListener('hidden.bs.modal', function () {
        if (!document.querySelector('.modal.show') && !sidebar.classList.contains('show')) {
            document.body.classList.remove('modal-open');
            document.body.style.overflow = '';
            document.body.style.paddingRight = '';
        }
    });

    if (toggleBtn) {
        toggleBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (sidebar.classList.contains('show')) {
                closeSidebar();
            } else {
                openSidebar();
            }
        });
    }

    if (closeBtn) {
        closeBtn.addEventListener('click', function (e) {
            e.preventDefault();
            closeSidebar();
        });
    }

    if (overlay) {
        overlay.addEventListener('click', function () {
            closeSidebar();
        });
    }

    sidebar.querySelectorAll('a.sidebar-link').forEach(function (link) {
        link.addEventListener('click', function () {
            if (window.innerWidth <= 991) {
                closeSidebar();
            }
        });
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && sidebar.classList.contains('show')) {
            closeSidebar();
        }
    });

    window.addEventListener('resize', function () {
        if (window.innerWidth > 991) {
            closeSidebar();
        }
    });
});

