<script>
(function () {
    'use strict';

    const MOBILE_BREAKPOINT = 900;
    const SIDEBAR_PREF_KEY = 'admin_sidebar_collapsed_v1';

    const sidebar = document.getElementById('adminSidebar');
    const backdrop = document.getElementById('adminSidebarBackdrop');
    const searchInput = document.getElementById('sidebarSearch');
    const clearSearchBtn = document.getElementById('sidebarSearchClear');
    const emptyMsg = document.getElementById('sidebarEmptyMsg');

    const isMobile = () => window.innerWidth <= MOBILE_BREAKPOINT;

    function syncBackdrop() {
        if (!backdrop) return;
        const isOpenMobile = isMobile() && Boolean(sidebar?.classList.contains('is-open'));
        backdrop.classList.toggle('show', isOpenMobile);
    }

    function setDesktopCollapsed(collapsed, persist = true) {
        document.body.classList.toggle('sidebar-collapsed', collapsed);
        if (persist) {
            try {
                localStorage.setItem(SIDEBAR_PREF_KEY, collapsed ? '1' : '0');
            } catch (e) {
                // ignore storage restriction
            }
        }
        document.querySelectorAll('[data-sidebar-toggle]').forEach(btn => {
            btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        });
    }

    function setMobileOpen(open) {
        if (!sidebar) return;
        sidebar.classList.toggle('is-open', open);
        document.querySelectorAll('[data-sidebar-toggle]').forEach(btn => {
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        syncBackdrop();
    }

    // Restore desktop sidebar state on load
    if (!isMobile()) {
        try {
            const saved = localStorage.getItem(SIDEBAR_PREF_KEY);
            if (saved === '1') {
                setDesktopCollapsed(true, false);
            }
        } catch (e) {
            // ignore storage restriction
        }
    }

    // Sidebar toggle buttons (header & mobile)
    document.querySelectorAll('[data-sidebar-toggle]').forEach(button => {
        button.addEventListener('click', event => {
            event.preventDefault();
            if (!sidebar) return;

            if (isMobile()) {
                const nextState = !sidebar.classList.contains('is-open');
                setMobileOpen(nextState);
            } else {
                const nextCollapsed = !document.body.classList.contains('sidebar-collapsed');
                setDesktopCollapsed(nextCollapsed, true);
            }
        });
    });

    // Submenu accordion toggle (capture phase so conflicting scripts do not block)
    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-submenu-toggle]');
        if (!trigger || (sidebar && !sidebar.contains(trigger))) return;

        event.preventDefault();
        event.stopPropagation();

        const parentLi = trigger.closest('.has-submenu');
        if (!parentLi) return;

        const root = sidebar || document;
        const willOpen = !parentLi.classList.contains('open');

        root.querySelectorAll('.has-submenu.open').forEach(otherLi => {
            if (otherLi !== parentLi && !otherLi.querySelector('.submenu-link.active')) {
                otherLi.classList.remove('open', 'is-selected-group');
                const otherToggle = otherLi.querySelector('[data-submenu-toggle]');
                if (otherToggle) otherToggle.setAttribute('aria-expanded', 'false');
            }
        });

        parentLi.classList.toggle('open', willOpen);
        parentLi.classList.toggle('is-selected-group', willOpen);
        trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    }, true);

    // Live menu search across groups & submenus
    function filterSidebarMenu() {
        if (!searchInput) return;
        const term = searchInput.value.trim().toLowerCase();

        if (clearSearchBtn) {
            clearSearchBtn.style.display = term ? 'block' : 'none';
        }

        const root = sidebar || document;
        const groups = root.querySelectorAll('[data-nav-group]');
        let visibleCount = 0;

        if (groups.length > 0) {
            groups.forEach(groupLi => {
                const subItems = groupLi.querySelectorAll('[data-nav-subitem]');

                if (subItems.length === 0) {
                    const matched = !term || (groupLi.textContent || '').toLowerCase().includes(term);
                    groupLi.style.display = matched ? '' : 'none';
                    if (matched) visibleCount++;
                    return;
                }

                const parentText = (groupLi.querySelector('.nav-parent')?.textContent || '').toLowerCase();
                const parentMatched = term !== '' && parentText.includes(term);
                let anyChildMatched = false;

                subItems.forEach(subLi => {
                    const subMatched = !term || parentMatched || (subLi.textContent || '').toLowerCase().includes(term);
                    subLi.style.display = subMatched ? '' : 'none';
                    if (subMatched) anyChildMatched = true;
                });

                const showGroup = !term || anyChildMatched;
                groupLi.style.display = showGroup ? '' : 'none';

                if (showGroup) {
                    visibleCount++;
                    if (term) {
                        groupLi.classList.add('open');
                    }
                }
            });
        } else {
            root.querySelectorAll('.side-nav > li').forEach(item => {
                if (item.classList.contains('nav-caption')) return;
                const matched = !term || (item.textContent || '').toLowerCase().includes(term);
                item.style.display = matched ? '' : 'none';
                if (matched) {
                    visibleCount++;
                    if (term && item.classList.contains('has-submenu')) {
                        item.classList.add('open');
                    }
                }
            });
        }

        if (emptyMsg) {
            emptyMsg.style.display = (term && visibleCount === 0) ? 'block' : 'none';
        }
    }

    searchInput?.addEventListener('input', filterSidebarMenu);

    clearSearchBtn?.addEventListener('click', () => {
        if (!searchInput) return;
        searchInput.value = '';
        filterSidebarMenu();
        searchInput.focus();
    });

    // Close mobile drawer on outside click or Escape key
    document.addEventListener('click', event => {
        if (!isMobile() || !sidebar?.classList.contains('is-open')) return;
        const clickedInsideSidebar = sidebar.contains(event.target);
        const clickedToggle = Boolean(event.target.closest('[data-sidebar-toggle]'));
        if (!clickedInsideSidebar && !clickedToggle) {
            setMobileOpen(false);
        }
    });

    backdrop?.addEventListener('click', () => setMobileOpen(false));

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && isMobile() && sidebar?.classList.contains('is-open')) {
            setMobileOpen(false);
        }
    });

    window.addEventListener('resize', () => {
        if (!isMobile() && sidebar?.classList.contains('is-open')) {
            sidebar.classList.remove('is-open');
        }
        syncBackdrop();
    });

    syncBackdrop();
})();
</script>
