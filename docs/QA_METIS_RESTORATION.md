# Independent QA — MARS Metis restoration

**Task:** `t_eb3b02cb` · **Agent:** SENTINEL · **Status:** Verification completed; one confirmed accessibility failure. This is not release approval.

## Snapshot and method

- Integrated local `main` working tree after ATLAS and NOVA, based on `bc4aab8111d44453ee217cbfe45f26a60561b7d9`. The commit alone does not identify the tested files; this was not a clean release candidate.
- Built MARS with installed dependencies (Node 22.12.0, npm 10.9.0, Vite 8.4.0) into scratch. The generated manifest and JS/CSS included local Inter Variable and Bootstrap Icons assets. The optional `fontaine` warning did not stop the build. `public/hot` was absent; the test served the new build, not `public/build` from the repository. `git diff --check` and `node --check` for both MARS JS entry/theme files passed.
- Rendered the coordinator's existing original Metis scratch build afresh in Edge headless 158.0.0.0 alongside MARS, on separate loopback ports. The supplied `src-modern` was read-only. External page network traffic was blocked by the harness. The MARS app used a uniquely created SQLite file, scratch storage, and synthetic staff/no-role accounts, leads and tasks. The harness bypassed `.env`, checked the resolved database and array mail, and used a fresh Edge profile. No demo records were inserted into the application database. No application files, drafts, Git index, or release artifacts were changed.

## Screenshot and style results

24 new matched light-mode viewport captures (1440×900, 768×900, 360×900, DPR 1); two additional MARS dark-mode captures. `users.html` and `orders.html` are structural comparisons, not equivalent workflows or data.

| MARS | Original Metis | Result |
| --- | --- | --- |
| `/login` | `login.html` | Matched auth layout pattern, palette and icon font; MARS uses local branding, Indonesian copy and only the supported sign-in flow. Dark login contrast fails below. |
| `/dashboard` | `index.html` | Matched shell geometry and card shape, not pixel parity: MARS has six operational metrics, scoped filters and activity. Its CSS bars use live application data; no Metis ApexCharts line/donut charts or demo controls. |
| `/leads` | `users.html` | Shared shell, cards and table treatment. Lead filters and columns differ by design; the 360px sample showed all three columns wrapping within the page. |
| `/actions` | `orders.html` | Shared shell and card treatment; MARS follow-up task cards replace the Metis orders workflow. Visible 360px cards and buttons did not overlap. |

- Measured root scroll widths did not exceed viewport widths on any captured page. Admin header was 56px, sidebar box 240px, and first card radius 8px in both apps. Main content began at x=240 on desktop and x=0 at 768/360 (sidebar off-canvas by default). These are viewport and fixture checks, not an exhaustive responsive audit.
- MARS loaded `Inter Variable` on all captures; visible `.bi::before` glyphs resolved to the loaded `bootstrap-icons` family. Metis declared `Inter` first in its body stack, but no Inter font face was recorded as loaded in the offline reference; do not infer identical rendered type metrics. Light root tokens matched (`#fafafa` / `#18181b`); MARS dark dashboard tokens were `#09090b` / `#f4f4f5`.
- CDP recorded no page console warnings/errors, JS exceptions, HTTP 4xx/5xx or failed page requests during the measured captures/checks. The separate direct no-role access check intentionally returned 403.

## Findings and interaction checks

**QA-METIS-01 — Dark login supporting text fails WCAG 2.2 AA 1.4.3.** At 360px, `.auth-heading p` (14px) and `.auth-legal` (12px) both compute to `#71717a` on the actual `#18181b` auth surface: **3.67:1**, below **4.5:1** for normal text. The root background token is not the actual text background. Reproduce with a fresh preference, emulate dark or toggle the theme on `/login`, then inspect the two elements. See `mars-login-dark-360.png` and `metrics.json` (`contrast`). Routed to NOVA as `t_32140c74`; retest both themes and all three sizes. No implementation edit was made in this task.

Six other Edge checks passed:

- Space reveals the password; Enter hides it. Focus remains on the toggle and the accessible label switches between the two actions.
- With no stored preference, switching the emulated OS scheme updates the theme and `aria-pressed` without writing a preference. An explicit light selection overrides a dark scheme and persists across reload.
- At 360px, Enter opens navigation and focuses Dasbor; Escape closes it and returns focus to the toggle. Tab from the last link closes it without stealing focus from the next content link.
- Staff dashboard/tasks excluded the out-of-scope synthetic lead, its task, and private note; lead name/priority filters showed the intended lead. The no-role account got a dashboard shell without operational data and HTTP 403 from `/leads`.
- A separate 1440px dark dashboard capture confirmed active dark styling.

## Regression evidence and release gates

PHP 8.5.11 / PHPUnit 12.5.45. Forced `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, empty `DB_URL`, and a scratch config-cache path. `php vendor/bin/phpunit --do-not-cache-result` with the following explicit paths passed **29 tests / 303 assertions**:

- `tests/Feature/DashboardOperationalTest.php`, `tests/Feature/MarsCoreTest.php`, `tests/Feature/MarsAuthTest.php`, `tests/Feature/MarsUiTest.php`
- `tests/Feature/MarsCoreSetupTest.php`, `tests/Feature/MarsDatabaseSeederTest.php`, `tests/Feature/ExampleTest.php`, `tests/Unit/ExampleTest.php`

`php vendor/bin/phpunit --do-not-cache-result --list-tests` exited **255**: duplicate `Tests\Feature\MarsMetricTest` first collides in `tests/Unit/DashboardMetricsTest.php:8` and `tests/Feature/MarsDashboardTest.php:8`; `tests/Feature/MarsMetricTest.php:8` and `tests/Feature/MarsScopedFiltersTest.php:8` also declare it. Full suite **not runnable** as-is. No drafts were edited. The index still contains 130 staged paths under `storage/framework/atlas-dashboard-boost`; `DashboardController.php` is untracked and `routes/web.php` has an unstaged change. `src-modern/` is untracked; approve source provisioning before claiming clean-checkout build reproducibility. Release-candidate verification is separate (`t_7f5526e3`) and requires ORION to identify a clean candidate and decide how the duplicate drafts are to be handled. Clean dependency install, MySQL, other browser engines, screen-reader behavior, full theme/accessibility coverage and hosting were not verified. No commit or deployment.

## Evidence paths

- New captures and machine-readable results: `C:/Users/User/AppData/Local/hermes/profiles/sentinel/cache/scratch/metis-t_eb3b02cb/run-58wJMF/evidence/`. The naming pattern is `{metis,mars}-{login,dashboard,leads,actions}-{1440,768,360}.png`, plus `mars-login-dark-360.png`, `mars-dashboard-dark-1440.png`, and `metrics.json`.
- Evidence archive (PNG files and JSON only, no DB/profile): `C:/Users/User/AppData/Local/hermes/profiles/sentinel/cache/scratch/metis-t_eb3b02cb/metis-qa-screenshots.tar.gz`. Local scratch paths may expire; archive is included in the Kanban handoff.
- Original Metis rendered from `C:/Users/User/AppData/Local/hermes/cache/scratch/mars-metis-reference/dist-modern`. Historical pre-restoration MARS baseline supplied by coordinator: `C:/Users/User/AppData/Local/hermes/cache/scratch/mars-metis-before/before-{1440,768,360}.png`. These historical files were not counted as new evidence.
