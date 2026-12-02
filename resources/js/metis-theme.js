// Adapted from Metis src-modern/scripts/utils/theme-manager.js (MIT).
// Persist explicit choices only, so the default continues to follow the OS.
export function initTheme() {
    const root = document.documentElement;
    const system = window.matchMedia('(prefers-color-scheme: dark)');
    const buttons = document.querySelectorAll('[data-theme-toggle]');
    const key = 'mars-theme';
    let preference;
    try {
        const stored = localStorage.getItem(key);
        if (stored === 'light' || stored === 'dark') preference = stored;
    } catch {
        // Storage can be blocked; the toggle still works for this page.
    }

    function apply() {
        const theme = preference ?? (system.matches ? 'dark' : 'light');
        root.setAttribute('data-bs-theme', theme);
        for (const button of buttons) {
            button.setAttribute('aria-pressed', String(theme === 'dark'));
            button.querySelector('.theme-icon-light').classList.toggle('d-none', theme === 'dark');
            button.querySelector('.theme-icon-dark').classList.toggle('d-none', theme === 'light');
        }
    }

    apply();
    system.addEventListener('change', apply);
    for (const button of buttons) {
        button.addEventListener('click', () => {
            preference = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
            try {
                localStorage.setItem(key, preference);
            } catch {
                // Keep the in-page choice even when storage is blocked.
            }
            apply();
        });
        button.hidden = false;
    }
}
