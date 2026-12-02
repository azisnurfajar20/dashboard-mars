# MARS — Metis UI restoration

Status: implementation exercised locally; independent visual QA is separate (SENTINEL `t_eb3b02cb`). Not release approval.

## Root cause and integration

MARS previously used a subset of Metis Sass with app-specific Blade markup. Icon glyphs were SVG/text substitutes where Metis used Bootstrap Icons; the shared layout was fixed to light mode; dashboard chart and block layout were not the original Metis demo. The reference is the read-only `src-modern` directory. Sass now consumes Metis variables, shared layout, card, accessibility, navigation, login, icon subset, and light/dark styles. Inter Variable and Bootstrap Icons are bundled locally. MARS Blade adapts compatible markup and routes to real scoped data; production pages do not load demo scripts or demo records.

## Implementation files

- `package.json`, `package-lock.json`, `THIRD_PARTY_NOTICES.md`, `resources/licenses/`.
- `resources/css/mars.scss`, `resources/js/mars.js`, `resources/js/metis-theme.js`.
- `resources/views/layouts/{admin,auth}.blade.php`, `resources/views/partials/{header,sidebar,theme-toggle}.blade.php`.
- `resources/views/auth/login.blade.php`, `resources/views/dashboard.blade.php`, `resources/views/leads/index.blade.php`, `resources/views/actions/index.blade.php`.

## Evidence and caveats

- Metis original build passed in scratch; MARS Vite production build and Blade compilation passed. ATLAS verified 13 application routes. Selected SQLite in-memory regressions on the integrated tree passed: 29 tests, 303 assertions. Full PHPUnit discovery was not counted as passing: earlier draft tests have duplicate declarations.
- Edge comparison captured the original and MARS at 1440, 768, and 360 px with isolated SQLite. The dashboard on all three matched the reference header height (56 px), sidebar width (240 px) and card radius (8 px); neither page had horizontal overflow in the measured viewports. MARS rendered with `Inter Variable` and the `bootstrap-icons` pseudo-element font.
- Artifacts: `C:/Users/User/AppData/Local/hermes/cache/scratch/mars-metis-before/before-{1440,768,360}.png`; `C:/Users/User/AppData/Local/hermes/cache/scratch/mars-metis-compare/{metis,after}-{1440,768,360}.png`; combined `comparison-1440.png` in the latter directory.
- Visual parity remains incomplete: dashboard has MARS metrics/actions instead of Metis demo controls, and its chart uses a CSS implementation with actual Laravel data rather than ApexCharts. This comparison was dashboard-only; independent QA covers broader pages and interaction. No deployment, schema change, or write to the configured database was performed for this task.
