# Status check: work/from-play

Read-only audit. No code, git index, branch, database or VPS was changed. Every result below comes from a command run during this check.

## 1. Repo state

- Branch: `work/from-play`, HEAD `26ceeddc6`.
- Uncommitted files: **none** (`git status --short` is empty, untracked included).
- The session-start snapshot listed about 30 modified or untracked files. They are no longer uncommitted. The top commit, `26ceeddc6` ("Refactor patient case and home components to use Tailwind CSS; update build budget limits…"), was not made in this check.
- Last 5 commits:
  - `26ceeddc6` Refactor patient case and home components to use Tailwind CSS; update build budget limits and adjust architecture tests
  - `7353e2770` Refactor code structure for improved readability and maintainability
  - `75913deb8` refactor(spa): convert the settings skin CSS to utilities
  - `60f99a149` refactor(spa): convert profile picker CSS to utilities
  - `581ac354d` refactor(spa): convert book appointment CSS to utilities

## 2. Filament and Livewire

- `composer.json`, `package.json` and `composer.lock`: **no** Filament or Livewire package.
- PHP code: **one** reference outside guards, `tests/Feature/Public/BlogPublicPagesTest.php:152`, sets Paginator's view to `livewire::tailwind` and asserts no `wire:click` is rendered. It is a leftover string, not a running dependency.
- `tests/Unit/Architecture/FilamentRemovedGuardTest.php` is the guard that keeps `Filament\`, `Livewire\`, `App\Filament` and `App\Livewire` out of PHP source. It exists but **was not run** (see §5).
- Blade views: no `resources/views` in git. No `@livewire` or `wire:` directives in `app/`, `routes/` or `resources/views`.
- Alpine: no `alpinejs`, `x-data` or `Alpine.` in `resources/js`, `resources/views` or `app`.
- Text search across tracked files found 311 files mentioning "filament" or "livewire". Most are docs, comments or CSS class names. I did not classify each hit, so this count is not a usage count.

**Result: no live Filament or Livewire code path found.** Remaining hits are docs, comments and the guard test.

## 3. CSS

Counts are from `git ls-files '*.css'`. "Blocks" counts `{` per file. That is an approximation of rules, not the `StylingSourceGuardTest` ceiling count. The rule source is `.cursor/rules/theralink.mdc`, rule 5: plain CSS is allowed only for token files, `app.css` base, `print.css`, critical CSS in `documents/critical/`, the public site sheets, third-party internals (FullCalendar, SurveyJS), the SurveyJS section header, `@font-face`, `@keyframes`, and `html`/`body` toggles.

### Kept on purpose (per the rule)

| File | Lines | Blocks | Basis |
|---|---|---|---|
| `resources/js/spa/styles/tokens.css` | 1077 | 44 | token file |
| `resources/js/spa/styles/palette.css` | 104 | 1 | token/palette (by name) |
| `resources/js/spa/styles/dark-theme.css` | 161 | 2 | token/theme (by name) |
| `resources/js/spa/styles/patient-tokens.css` | 724 | 17 | token file (by name) |
| `resources/js/spa/styles/chart-palette.css` | 144 | 5 | chart colours |
| `resources/js/spa/styles/appointment-palette.css` | 183 | 4 | palette (by name) |
| `resources/js/spa/styles/panel-theme.css` | 107 | 9 | theme (by name) |
| `resources/js/spa/styles/app.css` | 159 | 21 | `app.css` base |
| `resources/js/spa/styles/print.css` | 52 | 5 | `print.css` |
| `resources/js/documents/critical/css-gate.css` | 140 | 21 | critical CSS |
| `resources/js/documents/critical/physio-theme.css` | 92 | 10 | critical CSS |
| `resources/js/spa/styles/site.css` | 248 | 23 | public site sheet |
| `resources/js/spa/styles/site-chrome.css` | 904 | 123 | public site sheet |
| `resources/js/spa/styles/site/about.css` | 1075 | 167 | public site sheet |
| `resources/js/spa/styles/site/blog.css` | 1135 | 172 | public site sheet |
| `resources/js/spa/styles/site/contact.css` | 622 | 94 | public site sheet |
| `resources/js/spa/styles/site/errors.css` | 99 | 13 | public site sheet |
| `resources/js/spa/styles/site/home.css` | 3593 | 563 | public site sheet |
| `resources/js/spa/styles/site/not-found.css` | 1520 | 273 | public site sheet |
| `resources/js/spa/styles/site/phone-picker.css` | 202 | 30 | public site sheet |
| `resources/js/spa/styles/site/policies.css` | 674 | 105 | public site sheet |
| `resources/js/spa/components/common/canvas/calendar/fullcalendar.css` | 651 | 91 | third-party (FullCalendar) |
| `resources/js/spa/components/common/canvas/survey/survey-font.css` | 10 | 2 | `@font-face` |
| `resources/js/spa/components/common/canvas/survey/surveyjs-physio.css` | 26 | 5 | third-party (SurveyJS). Only the section header is allowed; the other rules here were not checked. |

### Still to convert to Tailwind

| File | Lines | Blocks | Area |
|---|---|---|---|
| `resources/js/spa/pages/auth/login.css` | 162 | 26 | auth |
| `resources/js/spa/styles/auth.css` | 261 | 2 | auth |
| `resources/js/spa/styles/booking-public.css` | 315 | 34 | booking |
| `resources/js/spa/styles/booking.css` | 263 | 2 | booking |
| `resources/js/spa/styles/admin.css` | 220 | 14 | admin |
| `resources/js/spa/styles/physio.css` | 180 | 4 | physio |
| `resources/js/spa/styles/reminders-skin.css` | 111 | 6 | physio reminders |
| `resources/js/spa/styles/patient.css` | 307 | 8 | patient |
| `resources/js/spa/styles/patient-shell.css` | 9 | 1 | patient |
| `resources/js/spa/styles/patient/case-detail.css` | 9 | 1 | patient |
| `resources/js/spa/styles/patient/therapist-detail.css` | 20 | 3 | patient |
| `resources/js/spa/styles/public.css` | 264 | 2 | public portal (the rule says "public site sheets" are kept; this file's role was not confirmed) |

Totals: 12 files, 2,121 lines, about 103 blocks still to convert. The "still to convert" list is based on the file's area and name, not a line-by-line rule check.

## 4. Pages

- Every page route goes through a React host. `SpaController` renders the SPA shell, `SpaDocument::make` and `SitePage::make` are used in 15 places, and the activation and forgot-password screens call `SpaController`.
- `routes/` has no `Route::view`. No Blade views are tracked.
- The non-React web routes are JSON, redirects, webhooks or images: CSRF token, CSP report, web vitals, Whish callbacks (plain `OK` text), the Meta webhook, the avatar image route and the NotFound fallback.

**Result: no web page is still rendered outside React.**

## 5. Checks

| Check | Result |
|---|---|
| `npx tsc --noEmit -p tsconfig.json` | **Pass**, exit 0, 0 errors |
| Architecture tests (`php artisan test tests/Unit/Architecture`) | **Not run.** Host PHP is 8.3.6. `vendor/composer/platform_check.php` requires PHP >= 8.4.1, so Laravel stops at boot. The alternative is the app container (`myproject-app-1`, healthy). That would run tests against the Postgres test database, and you asked that no database be touched, so I did not run it. |
| Vitest (`npx vitest run --config vitest.config.ts`) | **Pass.** 309 of 309 files passed. 2,496 tests passed, 1 skipped, 0 failed. Duration 178 s. |

## 6. Branch position (local refs only)

Counts are `git rev-list --left-right --count work/from-play...<branch>`. Left: commits in `work/from-play` only. Right: commits in the other branch only.

| Compared with | Commits only in work/from-play | Commits only in other branch |
|---|---|---|
| `dev` (`ffc0900e5`) | 571 | 127 |
| `main` (`be1e0274c`) | 571 | 125 |
| `play` (`1d60ebbc2`) | 571 | 156 |
| `booking-appointment` (`1d60ebbc2`) | 571 | 156 |

`play` and `booking-appointment` point at the same commit. **`work/from-play` has diverged** from all four. It is ahead on its own commits and behind on commits that the others have and it does not. A merge or rebase would be needed to bring it up to date. Nothing was merged or rebased.

## 7. Summary

- **React done: yes** for pages. Every web page is served through the React host.
- **Tailwind done: no.** 12 legacy CSS files remain (about 103 blocks, 2,121 lines), covering auth, booking, admin, physio, reminders and patient. The `docs/najdi/audits/react-css-to-tailwind-*.md` track and its memory note say it finished on 2026-11-29. The files say otherwise.
- **Filament and Livewire: gone** from runtime code. The guard test exists but was not run.

### Priority order

1. Run the architecture tests where PHP 8.4 is available, or in the container once you accept that it uses the test database. That covers `FilamentRemovedGuardTest`, `BladeFreeGuardTest` and the CSS ceilings in `StylingSourceGuardTest`.
2. Convert the 12 "still to convert" CSS files to Tailwind, starting with auth and booking (`login.css`, `auth.css`, `booking-public.css`, `booking.css`), since those are the largest and the rule says they are Tailwind-only.
3. Confirm `public.css` is in or out of the "public site sheets" exception, and check the non-SurveyJS rules in `surveyjs-physio.css`.
4. Decide how `work/from-play` will catch up with `dev`/`main`. It is diverged both ways.

### Could not verify

- Architecture tests: not run (PHP version on host, and the database constraint for the container route).
- The CSS "blocks" are `{` counts, not the guard's rule ceilings.
- The "still to convert" list is by name and area. Not every rule was checked against the kept-on-purpose exceptions.
- The 311 Filament/Livewire text hits were not classified individually.
