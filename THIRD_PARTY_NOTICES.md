# Third-party notices

- **Metis** (MIT). MARS builds from `resources/metis`. It imports the original Sass entry, icon selectors, sidebar and theme managers, authentication entry, chart modules and chart palette. The avatar is loaded from the original asset through Vite. See `public/licenses/metis.txt`.
- **Bootstrap** (MIT). The package is compiled with Metis variables. See `public/licenses/bootstrap.txt`.
- **Bootstrap Icons 1.13.1** (MIT). Vite bundles the package fonts with the Metis icon selector subset. See `resources/licenses/bootstrap-icons.txt`.
- **Inter Variable** (SIL OFL 1.1). The original Metis Fontsource dependency supplies the bundled font. See `resources/licenses/inter.txt`.
- **Alpine.js 3.17.2** (MIT). Used through the original Metis authentication entry to control UI state.
- **ApexCharts 7.1.0**. The original Metis module supplies the library for the three live dashboard charts. See the packaged vendor terms in `public/licenses/apexcharts.txt`. Production license eligibility for this deployment has not been verified.

The supplied Metis package reports version 3.6.0. Its runtime sources are vendored in resources/metis, with upstream file contents preserved. The MARS mark is application branding. The frontend assets used by active MARS routes are bundled locally.
