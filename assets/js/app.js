/* Shared UI interaction handlers for Scentory Essence */
(function () {
    'use strict';

    function openModalById(id) {
        if (!id) return;
        var el = document.getElementById(id);
        if (!el) return;
        if (el.classList.contains('modal-overlay') || el.classList.contains('modal')) {
            el.classList.add('active');
        } else {
            el.style.display = 'block';
        }
    }

    function closeModalById(id) {
        if (!id) return;
        var el = document.getElementById(id);
        if (!el) return;
        el.classList.remove('active', 'show');
        if (!el.classList.contains('modal-overlay') && !el.classList.contains('modal')) {
            el.style.display = 'none';
        }
    }

    window.scentoryOpenModal = openModalById;
    window.scentoryCloseModal = closeModalById;

    // 1. Confirmation handler for forms with [data-confirm]
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.tagName !== 'FORM') return;
        var msg = form.getAttribute('data-confirm');
        if (msg && !window.confirm(msg)) {
            e.preventDefault();
            e.stopImmediatePropagation();
            return false;
        }
    }, true);

    // 2. Confirmation handler for clickable elements with [data-confirm] (non-form)
    document.addEventListener('click', function (e) {
        var confirmEl = e.target.closest ? e.target.closest('[data-confirm]:not(form)') : null;
        if (confirmEl) {
            var msg = confirmEl.getAttribute('data-confirm');
            if (msg && !window.confirm(msg)) {
                e.preventDefault();
                e.stopImmediatePropagation();
                return false;
            }
        }

        // 3. Modal open/close & print actions
        var openBtn = e.target.closest ? e.target.closest('[data-action="open-modal"]') : null;
        if (openBtn) {
            e.preventDefault();
            openModalById(openBtn.getAttribute('data-target'));
            return;
        }

        var closeBtn = e.target.closest ? e.target.closest('[data-action="close-modal"]') : null;
        if (closeBtn) {
            e.preventDefault();
            closeModalById(closeBtn.getAttribute('data-target'));
            return;
        }

        var printBtn = e.target.closest ? e.target.closest('[data-action="print"]') : null;
        if (printBtn) {
            e.preventDefault();
            window.print();
            return;
        }

        // Close modal when clicking backdrop directly
        if (e.target.classList && (e.target.classList.contains('modal-overlay') || e.target.classList.contains('modal'))) {
            e.target.classList.remove('active', 'show');
        }
    });

    // 4. Auto-submit select/input with [data-autosubmit]
    document.addEventListener('change', function (e) {
        var el = e.target;
        if (el && el.hasAttribute && el.hasAttribute('data-autosubmit') && el.form) {
            el.form.submit();
        }
    });

    // 5. Escape closes active modals
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.modal-overlay.active, .modal.active, .modal.show').forEach(function (m) {
                m.classList.remove('active', 'show');
            });
        }
    });

    // 6. Sidebar scroll persistence & mobile toggle (shared for Admin & Reseller)
    var SIDEBAR_SCROLL_KEY = 'scentory-sidebar-scroll';
    var SIDEBAR_NAV_FLAG_KEY = 'scentory-sidebar-from-nav';

    function saveSidebarScroll(sidebar, fromNavClick) {
        if (!sidebar) return;
        try {
            sessionStorage.setItem(SIDEBAR_SCROLL_KEY, String(sidebar.scrollTop));
            if (fromNavClick) {
                sessionStorage.setItem(SIDEBAR_NAV_FLAG_KEY, '1');
            }
        } catch (err) {}
    }

    function clearSidebarScroll() {
        try {
            sessionStorage.removeItem(SIDEBAR_SCROLL_KEY);
            sessionStorage.removeItem(SIDEBAR_NAV_FLAG_KEY);
        } catch (err) {}
    }

    function initSidebar() {
        var sidebar = document.getElementById('sidebar');
        if (!sidebar) return;

        // Re-apply saved scroll after full DOM/CSS layout, and ensure active link is visible on non-sidebar navigation
        try {
            var saved = sessionStorage.getItem(SIDEBAR_SCROLL_KEY);
            var fromNav = sessionStorage.getItem(SIDEBAR_NAV_FLAG_KEY) === '1';
            sessionStorage.removeItem(SIDEBAR_NAV_FLAG_KEY);

            if (saved !== null) {
                var pos = parseInt(saved, 10);
                if (!isNaN(pos) && pos >= 0) {
                    sidebar.scrollTop = pos;
                }
            }

            if (!fromNav) {
                var activeLink = sidebar.querySelector('.nav-link.active');
                if (activeLink) {
                    var top = activeLink.offsetTop;
                    var bottom = top + activeLink.offsetHeight;
                    if (top < sidebar.scrollTop || bottom > sidebar.scrollTop + sidebar.clientHeight) {
                        activeLink.scrollIntoView({ block: 'nearest' });
                        saveSidebarScroll(sidebar, false);
                    }
                }
            }
        } catch (err) {}

        sidebar.addEventListener('scroll', function () {
            saveSidebarScroll(sidebar, false);
        }, { passive: true });

        sidebar.addEventListener('click', function (e) {
            var link = e.target.closest ? e.target.closest('a.nav-link') : null;
            if (!link) return;
            var href = link.getAttribute('href') || '';
            if (href.indexOf('logout.php') !== -1) {
                clearSidebarScroll();
                return;
            }
            saveSidebarScroll(sidebar, true);
        });

        window.addEventListener('pagehide', function () {
            saveSidebarScroll(sidebar, false);
        });

        // Mobile sidebar drawer toggle
        var toggleBtn = document.getElementById('sidebarToggle');
        if (toggleBtn && !toggleBtn.getAttribute('data-sidebar-bound')) {
            toggleBtn.setAttribute('data-sidebar-bound', '1');
            toggleBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                sidebar.classList.toggle('open');
            });
            document.addEventListener('click', function (e) {
                if (sidebar.classList.contains('open') && !sidebar.contains(e.target) && !toggleBtn.contains(e.target)) {
                    sidebar.classList.remove('open');
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSidebar);
    } else {
        initSidebar();
    }
})();
