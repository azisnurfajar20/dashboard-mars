import { ThemeManager } from '../metis/scripts/utils/theme-manager.js';

class MarsTheme extends ThemeManager {
    getStoredTheme() {
        try {
            const stored = localStorage.getItem('theme') ?? localStorage.getItem('mars-theme');
            return stored === 'light' || stored === 'dark' ? stored : null;
        } catch {
            return null;
        }
    }

    setTheme(theme) {
        // Leave the OS preference active until the user explicitly picks a theme.
        document.documentElement.setAttribute('data-bs-theme', theme);
        this.currentTheme = theme;
        this.updateThemeIcons();
    }
}

export function initTheme() {
    const theme = new MarsTheme();

    for (const button of document.querySelectorAll('[data-theme-toggle]')) {
        const syncButton = () => button.setAttribute('aria-pressed', String(theme.getCurrentTheme() === 'dark'));
        const observer = new MutationObserver(syncButton);
        observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });

        button.addEventListener('click', () => {
            theme.toggleTheme();
            try {
                localStorage.setItem('theme', theme.getCurrentTheme());
            } catch {
                // The choice still works for this page if storage is unavailable.
            }
        });

        syncButton();
        button.hidden = false;
    }
}
