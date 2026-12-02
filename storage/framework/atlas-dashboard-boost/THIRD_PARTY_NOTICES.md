# Third-party notices

- **Metis** (MIT): selected Sass partials under `resources/css/metis` are unmodified copies from `src-modern/styles/scss` in the supplied `metis-v1.0.0` directory (the source package metadata identifies itself as `metis-admin-dashboard` 3.6.0). MARS adapts the template markup in Blade and imports only the partials needed by its Phase 0 shell. See `public/licenses/metis.txt`.
- **Bootstrap** (MIT): compiled from the npm package, with Metis's Sass variables. See `public/licenses/bootstrap.txt`.

The MARS shell uses the Metis font stack with local system fallbacks, an original MARS mark, and inline UI SVGs. It does not load Metis demo scripts, fonts, or assets from a CDN. The original Laravel welcome page and its separate Vite entries are retained.
