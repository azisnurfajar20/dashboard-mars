import '@fontsource-variable/inter';
import '../metis/styles/scss/main.scss';
import { Collapse, Dropdown, Tooltip } from 'bootstrap';
import { SidebarManager } from '../metis/scripts/components/sidebar.js';
import { initTheme } from './metis-theme.js';
import './marketing-copy.js';

// Register the original template image for Vite::asset in the Blade navbar.
import.meta.glob('../metis/assets/images/avatar-placeholder.svg', {
    eager: true,
    query: '?url',
});

initTheme();

class MarsSidebar extends SidebarManager {
    syncAria() {
        super.syncAria();
        this.sidebar.inert = this.isMobile && !this.sidebar.classList.contains('show');
    }

    openMobile() {
        super.openMobile();
        this.sidebar.querySelector('a[href]')?.focus();
    }

    closeMobile() {
        const focusedInside = this.sidebar.contains(document.activeElement);
        super.closeMobile();
        if (focusedInside) this.toggleButton.focus();
    }
}

if (document.getElementById('admin-sidebar')) {
    new MarsSidebar();
}

document.querySelectorAll('.sidebar-nav .collapse').forEach(element => new Collapse(element, { toggle: false }));
document.querySelectorAll('[data-bs-toggle="dropdown"]').forEach(element => new Dropdown(element));
document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(element => new Tooltip(element));

const fullscreen = document.querySelector('[data-fullscreen-toggle]');
if (fullscreen && document.fullscreenEnabled) {
    fullscreen.classList.add('d-lg-inline-block');
    fullscreen.addEventListener('click', () => {
        const change = document.fullscreenElement
            ? document.exitFullscreen()
            : document.documentElement.requestFullscreen();
        change.catch(() => {});
    });
}

const search = document.querySelector('[data-search-input]');
if (search) {
    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey
            && event.code === 'KeyK' && search.getClientRects().length > 0) {
            event.preventDefault();
            search.focus();
        }
    });
}

if (document.body.dataset.page === 'dashboard') {
    import('./mars-dashboard.js');
}

if (document.body.dataset.page?.startsWith('monitoring')) {
    import('./mars-monitoring.js');
}
