import '../css/mars.scss';

const menu = document.getElementById('mars-navigation');
const toggle = document.querySelector('[aria-controls="mars-navigation"]');

if (menu && toggle) {
    const mobile = window.matchMedia('(max-width: 991.98px)');
    const firstLink = menu.querySelector('a[href]');
    const isOpen = () => toggle.getAttribute('aria-expanded') === 'true';
    const isInDisclosure = target => menu.contains(target) || toggle.contains(target);

    function setOpen(open, restoreFocus = false) {
        toggle.setAttribute('aria-expanded', String(open));
        menu.classList.toggle('show', open);
        if (open) firstLink?.focus();
        if (restoreFocus) toggle.focus();
    }

    function syncViewport() {
        if (mobile.matches) {
            toggle.hidden = false;
            setOpen(false, menu.contains(document.activeElement));
        } else {
            if (document.activeElement === toggle) firstLink?.focus();
            toggle.hidden = true;
            setOpen(false);
        }
    }

    toggle.addEventListener('click', () => setOpen(!isOpen()));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isOpen()) {
            event.preventDefault();
            setOpen(false, true);
        }
    });
    document.addEventListener('focusin', (event) => {
        if (isOpen() && !isInDisclosure(event.target)) setOpen(false);
    });
    document.addEventListener('focusout', (event) => {
        if (!isOpen() || !isInDisclosure(event.target) || event.relatedTarget !== null) return;

        // Tab can leave the document without a matching focusin. Let native focus settle first.
        window.setTimeout(() => {
            if (isOpen() && (!document.hasFocus() || !isInDisclosure(document.activeElement))) setOpen(false);
        }, 0);
    });
    document.addEventListener('click', (event) => {
        if (isOpen() && !isInDisclosure(event.target)) {
            setOpen(false, menu.contains(document.activeElement));
        }
    });
    mobile.addEventListener('change', syncViewport);
    document.documentElement.classList.add('mars-nav-enhanced');
    syncViewport();
}
