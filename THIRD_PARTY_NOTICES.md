# Third-party notices

- **Metis** (MIT): MARS imports selected Sass partials directly from the supplied `src-modern/styles/scss`, including both themes and the generated Bootstrap Icons selector subset. The Blade markup and `resources/js/metis-theme.js` adapt the supplied templates and theme manager without running the demo application. See `public/licenses/metis.txt`.
- **Bootstrap** (MIT): compiled from the npm package, with Metis's Sass variables. See `public/licenses/bootstrap.txt`.
- **Bootstrap Icons 1.13.1** (MIT): Vite bundles the local font files from `bootstrap-icons`; the selector subset is Metis's, not the full Bootstrap Icons stylesheet. See `resources/licenses/bootstrap-icons.txt`.
- **Inter Variable** (SIL OFL 1.1): Vite bundles the local font files from `@fontsource-variable/inter`. See `resources/licenses/inter.txt`.

The MARS shell uses an original MARS mark and does not load demo scripts or assets from a CDN. The original Laravel welcome page and its separate Vite entries are retained. The dashboard retains its data-backed CSS charts: Metis's ApexCharts adapter and companion palette were not integrated because the required ApexCharts license for MARS was not verified.

Building the MARS frontend from source requires the supplied `src-modern` directory at the repository root; it is present in the local workspace but not tracked in the current Git snapshot.
