# React migration — plan A to Z

**Date:** 2026-11-01 (revised: Phase 0 is now code inspection, not screenshots)
**Base branch:** `play` (the old `feat/react-frontend` branch is abandoned; do not merge from it)
**Working branch:** everything in this migration — specs, API, and React pages — is built on the current branch (`work/from-play`). Do not open a new branch or a pull request per page. A page is marked done in the tracker here when its loop is finished.
**Goal:** move every panel, nested page, public page and shell to React while keeping the **same design, structure, colors and positions**. Work page by page; each page is finished and verified before the next one starts.

Related docs in this folder: `1-current inventory-react-stack.md` (what we have), `2-repo-structure-backend-frontend.md` (where code goes), `4-docker-build-deploy.md` (build and deploy).

**Status marks:** ☐ not started · 🟡 in progress · ✅ done

**Verification (until cutover):** Pest tests (unit and feature, including the API tests) plus `npx tsc --noEmit -p tsconfig.json` and `npm run build` (Vite). Do not sign in, click through the app, or run browser / e2e checks (Playwright, side-by-side, screenshots). Those wait until Phase 7.

---

## The golden rule: copy the markup, reuse the CSS

A pixel-identical result does not come from rebuilding the design in React. It comes from:

1. **Reusing the CSS we already have, unchanged.** About 85k lines live in `public/css/**`, plus Filament's compiled theme CSS, `laralcn-tokens.css` and the Tailwind entry. React loads the same files.
2. **Producing the same HTML.** Each React component outputs the same tags and class names as today's Blade output, including Filament's `fi-*` classes where they appear.
3. **Expanding every Blade component when you copy markup.** `<x-form-modal>`, `<x-loading.*>`, `<x-laralcn.*>` and `<x-filament::*>` render much more HTML than the page's `.blade.php` shows. Follow each one to its file (`resources/views/components/**`, or `vendor/filament/*/resources/views/**` for Filament ones). If in doubt, read the Blade view (and the component it renders). Do not open the running app to check it.

Redesign and CSS cleanup wait until everything is in React (Phase 7). If you restyle during migration, you can no longer prove a page looks the same.

---

## Overview

| Phase | What | Result |
|---|---|---|
| 0 | Inspect the code: shared inventory + a full spec per page | One spec file per page (structure, interactions, logic flow, actions, backend calls) |
| 1 | Bedrock: React, styles, API, auth, shells, shared components | Empty shells that look identical to today |
| 2 | Page-by-page loop (the routine for every page) | One finished, verified page per cycle |
| 3 | Patient panel (pilot) | Proves the whole pipeline on 6 pages |
| 4 | Physio panel | Core product moved over |
| 5 | Admin panel | Back office moved over |
| 6 | Auth, booking, public pages, blog | Everything outside the panels moved over |
| 7 | Cutover per panel, then remove Filament and Livewire | React-only frontend |

---

## Phase 0 — Inspect the code and write the specs

No running app and no screenshots needed: everything is read from the code. The result is a documentation folder that tells you, for every page, **what it looks like, what it does, and which backend code does it**. That folder is what you build from in Phase 1–6.

```
docs/[09] Sweid/react-conversion/pages/
  _TEMPLATE.md                 ← copy this for every page (section 0.3)
  _shared/
    shells.md                  ← per panel: layout, sidebar, render hooks, global modals
    css-load-order.md          ← per panel: which CSS files load, in which order
    components.md              ← every shared Blade component → future React component
    scripts.md                 ← global JS behaviors (ui prefs, page search, loaders, realtime)
  patient/   01-profile.md, 02-notifications.md, ...
  physio/    01-notifications.md, ..., 18-case-detail.md, ...
  admin/     ...
  outside/   auth.md, booking-flow.md, ...
```

### 0.1 Shared inventory (once, before any page spec) ✅

Done 2026-11-01: `pages/_shared/shells.md`, `css-load-order.md`, `components.md`, `scripts.md`.

Read and document what every page sits inside:

| File to write | Read from | Capture |
|---|---|---|
| `_shared/shells.md` | `app/Providers/Filament/*PanelProvider.php` (every `renderHook`), `resources/views/filament/{admin,physio,patient}/laralcn/*`, `resources/views/vendor/filament-panels/**`, `content-shell-*.blade.php` | Shell layout tree, sidebar groups and items, user menu, theme bootstrap (Physio: colored / white / dark), global modals (daily briefing, referral gift, expiry notice), badges, toasts |
| `_shared/css-load-order.md` | Panel providers (`->font()`, `STYLES_AFTER` hooks), `PhysioStyleRegistry` and the other panels' registries, `resources/css/filament-panel.css`, `public/css/filament/filament/app.css` | Exact CSS file order per panel; which page loads which CSS bundle |
| `_shared/components.md` | `resources/views/components/**` (`form-modal`, `confirm-modal`, `loading/*`, `ui/*`, `laralcn/*`, inputs, `chart-js-script`, `survey-js-assets`) | Per component: props, slots, Alpine behavior, CSS file, where it is used → future React component name |
| `_shared/scripts.md` | `resources/views/filament/shared/*-scripts.blade.php`, `filament/physio/panel-scripts`, `ui-prefs-script`, `sidebar-store-script`, `resources/js/filament/*` | What each script does, which DOM it touches, what replaces it in React |

### 0.2 How to inspect one page ✅

Done 2026-11-01: full guide in `pages/README.md`, plus the read-only helper `pages/inspect-page.sh` (`source` it, then `inspect_page <PageClass.php>`) that prints the view tree, Livewire children, components, every interaction with file:line, CSS/JS, public methods and backend classes. Summary:

Start at the Page class and follow everything it pulls in:

1. **Route and access:** Page class `$slug`, panel path, `canAccess()` / `mount()` guards, policy calls, subscription guard, query params (`?section=`, encrypted IDs).
2. **Views:** `view` property → follow every `@include`, `@livewire` / `<livewire:…>`, `<x-…>` component.
3. **Livewire children:** for each component under `app/Filament/**/Livewire`, read its public properties (`#[Locked]` IDs), public methods (each one is a user action) and the Blade it renders.
4. **Interactions:** grep the page's Blade files for `wire:click`, `wire:submit`, `wire:model`, `x-on:` / `@click`, `x-show`, `x-data`, `$dispatch(`, `open-modal`, `x-trap`, `@entangle`, `wire:poll`. Every hit becomes a row in the interactions table.
5. **Backend calls:** from each public method follow `*Rules` → DTO → Action / Service / Repository → Events → Listeners / Jobs / Mail / Notifications.
6. **Data loading:** what `mount()`, computed properties and lazy section loads fetch (which Service / Repository method, cache keys, eager loads).
7. **CSS:** which bundle the style registry gives this page, plus any page-only CSS file.
8. **Completeness check:** the count of `wire:` / `x-on:` / `@click` hits in the page's Blade files must match the number of rows in the interactions + actions tables. A spec is not done until nothing is left unlisted.

### 0.3 The page spec template (`pages/_TEMPLATE.md`) ✅

Done 2026-11-01: `pages/_TEMPLATE.md`. Every page spec has the same sections:

1. **Route and access:** URL, panel, middleware, policy / `authorize()` calls, subscription and tenant guards, query params.
2. **Source files:** Page class, Blade views and partials, Livewire children, Blade components used, CSS files, JS files.
3. **Layout structure:** top-to-bottom tree of regions (header, toolbar, filters, cards, table, side panels), with the root class names and the Blade file each region comes from. Note desktop vs mobile differences.
4. **Interactive elements:** one row per element.

   | # | Trigger (what the user clicks) | Type | What opens or changes | Blade file | Client-only (Alpine) or server (Livewire) |
   |---|---|---|---|---|---|
   | | e.g. "⋮" icon on a row | dropdown | menu: Edit, Archive, Delete | `…/row-actions.blade.php` | Alpine |
   | | e.g. "Add patient" | form modal | create-patient form | `…/create-modal.blade.php` | Alpine open, Livewire submit |

   Types: dropdown · form modal · confirm modal · sheet / drawer · tab · dynamic section (shown or loaded on demand) · accordion / collapsible · filter / search · pagination · inline edit · toggle · upload · export · tooltip / info tip.
5. **Data loaded:** each block of data, where it comes from (Service / Repository method), when (mount, lazy, on tab open), and its cache key.
6. **Actions and backend functions:** one row per user action.

   | UI action | Livewire method | Validation (`*Rules`) | DTO | Action / Service called | Events / side effects | Authorization | Result in UI (toast, close, redirect, refresh) |
   |---|---|---|---|---|---|---|---|
7. **Logic flows:** numbered step-by-step flows for the important journeys (for example: open modal → fill → blur validation → submit → busy button → success toast → list refresh).
8. **States:** loading, true-empty, filtered-empty, validation error, server error, locked (subscription expired / no permission), plus any special state (draft restored, quota reached).
9. **Realtime and polling:** Echo channels, events listened to, `wire:poll`.
10. **Rules and edge cases:** limits (uploads 20 MB, quotas), tenant scoping, encrypted IDs, anything easy to miss.
11. **React mapping:** API endpoints needed (method, path, request, response), shared components reused, new page-specific components, CSS files to import.
12. **Open questions.**

### 0.4 When to write the specs ✅

Done 2026-11-01 for the first panel to be built — **Patient (P0–P6)**: `pages/patient/00-shell.md` … `06-book-appointment.md`. Physio, Admin and outside-page specs are written the same way right before each of those phases starts (Phase 4, 5, 6 step 1).

- Write all **specs of one panel before you start building that panel** (Patient first, then Physio, then Admin, then outside pages). The spec is step 1 of the page loop anyway, and writing a whole panel at once shows the components shared between its pages.
- A spec is reviewed and marked ✅ in the page trackers below (column **Spec**) before its build starts.

---

## Phase 1 — Bedrock (once, before the first page)

### 1.1 Install ✅

Done 2026-11-01. What was actually installed:

```bash
# npm runs inside node:20-bookworm-slim (same image as Dockerfile.prod); the host has no Linux node
npm i react react-dom react-router-dom @tanstack/react-query \
      react-hook-form zod @hookform/resolvers @heroicons/react \
      @fullcalendar/react@^6 laravel-echo pusher-js tailwind-merge clsx
npm i --save-exact chart.js@4.4.1 survey-core@3.0.2 survey-react-ui@3.0.2
npm i -D typescript @types/react @types/react-dom @vitejs/plugin-react@^5
composer require laravel/sanctum --ignore-platform-req=php   # host PHP is 8.5, app image is 8.4
```

Resolved: React 19.3 · React Router 7.18 · TanStack Query 5 · RHF 7 · Zod 4 · Heroicons 2.2 · FullCalendar React 6.1.22 · Echo 2.6 · Pusher 8.6 · TypeScript 7.0 · Sanctum 4.3. Axios was already installed.

Differences from the original plan:
- `@vitejs/plugin-react` pinned to **v5**: v6 needs Vite 8 and we stay on Vite 7.
- `@fullcalendar/react` pinned to **v6**: v7 does not match the FullCalendar 6 core we use.
- Chart.js and SurveyJS pinned **exactly** to the self-hosted versions (4.4.1, 3.0.2).
- **No `survey-creator-react`**: today's template editor is our own Alpine builder and only uses `survey-core` (no Creator files under `public/js/vendor/survey-js/3.0.2/`). Creator also needs a commercial licence.
- Added `tailwind-merge` + `clsx` for the `cn()` helper (`_shared/components.md` §1).
- Sanctum is only installed. Configuring it (`config/sanctum.php`, stateful domains, `routes/api.php`) belongs to 1.4.

### 1.2 Folder structure ✅

```
resources/js/spa/
  main.tsx                 ← entry
  router.tsx               ← all routes, one per Filament page
  shells/
    AdminShell.tsx  PhysioShell.tsx  PatientShell.tsx
    AuthLayout.tsx  PublicLayout.tsx  BookingLayout.tsx
  pages/
    admin/  physio/  physio/patients/  patient/  auth/  booking/  public/
  components/              ← mirrors resources/views/components
    modal/    FormModal, ConfirmModal, SettingsSaveConfirmModal, ...
    loading/  BusyButton, SectionOverlay, TableOverlay, UploadProgress,
              CssGate, StatCardSkeleton, StatGridSkeleton, HeartbeatLoader, LogoLoader
    ui/       EmptyState, Breadcrumb, PaginationFooter, PaginationNumbered,
              InfoTip, CharLimitHint, Icon, TruncatedNotes, AnimatedCover, AdminPageHeader
    laralcn/  Sidebar, Avatar, Button, DropdownMenu, Collapsible, Separator, Skeleton
    form/     FormFieldError, PhoneCountryInput, NationalitySelect,
              TimezoneSelect, FlagSearchableSelect, PracticeTimezoneInput
    charts/   ChartJs.tsx
    calendar/ Calendar.tsx (FullCalendar)
    survey/   SurveyForm.tsx, SurveyCreator.tsx
  lib/
    api/      client.ts (axios + CSRF), queryKeys.ts
    auth/     useMe(), role guards
    theme/    useTheme() (colored, white, dark)
    i18n/     en/ar + RTL switch (public and booking)
    realtime/ echo.ts (Reverb)
    toast/    toast store matching filament-toast.css
  styles/
    admin.css  physio.css  patient.css  public.css   ← import lists, see 1.3
```

`vite.config.js`: add `@vitejs/plugin-react` and the entry `resources/js/spa/main.tsx`. Keep the existing entries until their pages are migrated.

### 1.3 Global styles: same files, same order ✅

Done 2026-11-01. The SPA `<head>` reproduces today's panel `<head>` exactly (`_shared/css-load-order.md` §1):

| # | Layer | SPA file |
|---|---|---|
| 1 | Critical inline CSS | `resources/views/spa/partials/head-styles.blade.php` `@include`s the **same** partials as the HEAD_START hooks: `filament/{physio,patient}/theme-bootstrap`, then `filament/shared/css-gate-critical` |
| 2–3 | Filament colors + theme + Manrope + Filament root vars | `styles/base/{panel}.css` → `base/filament-colors-{panel}.css` (exact `@filamentStyles` output per panel), `public/css/filament/filament/app.css`, `shared/manrope.css`, `base/filament-root.css` |
| 4 | **Page CSS slot** `<meta name="tl-css-slot" content="page">` | filled at runtime by `usePageStyles({ page })` |
| 5 | Panel list | `styles/{admin,physio,patient}.css` — `@import` lines in the order of `filament/{panel}/styles.blade.php`, Tailwind entry included in place (Physio adds `daily-briefing.css` last, as its registry does) |
| 5b | **Bundles slot** `<meta name="tl-css-slot" content="bundles">` | filled by `usePageStyles({ bundles })` from `lib/styles/registry.ts` |

- `resources/css/filament-panel.css` has `@source '../js/spa';`.
- `vite.config.js` builds `styles/base/{panel}.css` and `styles/{panel}.css` as separate inputs; the host view links them on both sides of the page slot.
- `lib/styles/registry.ts` mirrors `PhysioStyleRegistry` / `AdminStyleRegistry` (checked against the PHP output for all 20 Physio and 28 Admin pages). Patient has no registry.
- `styles/public.css` is a placeholder: outside areas each load their own files (Phase 6).

**Page CSS** is **not** imported as a Vite module: route-chunk CSS always lands at the end of `<head>` (wrong cascade position) and stays loaded after leaving the page. Instead each page calls:

```ts
const ready = usePageStyles({
  page: ['css/filament/Physio/Pages/patients.css'],   // the page's @push('styles') files, in order (from its spec)
  bundles: physioBundleStyles('PatientsList'),         // registry bundles
});
```

The hook inserts `<link>`s to the same `/public` files (`?v=` build id) at the two slots and **removes them on unmount**, so only the current page's CSS is loaded, like in Filament. `ready` turns true once they have loaded (use it to hold the page loader).

> ⚠️ **CSS leak check still applies** for anything bundled globally: open each page directly *and* after visiting 2–3 other pages.

**Host view (1.4):** `@include('spa.partials.head-styles', ['panel' => 'physio'])` inside `<head>`, before the `main.tsx` `@vite` tag. Pick `panel` from the URL (`/next/{panel}-dashboard/...`); each role only uses one panel.

### 1.4 Backend plumbing ✅

Done 2026-11-01. Built (Pest: `tests/Feature/Api/SpaBedrockTest.php`, 11 tests):

| Item | Where |
|---|---|
| Sanctum stateful API (`statefulApi()`, guard `web`, no tokens) + `api` group: no-store, soft-deleted reject, last seen | `bootstrap/app.php`, `config/sanctum.php` |
| `/next/{admin,physio,patient}-dashboard/{path?}`: one route per panel with that panel's role middleware (not one catch-all), behind `REACT_PREVIEW` (404 before `auth`) | `routes/web.php`, `app/Http/Controllers/Spa/SpaController.php`, `app/Http/Middleware/EnsureReactPreviewEnabled.php`, `config/theralink.php` |
| Host view: `html.fi`, `body.fi-body.fi-panel-{panel}`, same HEAD_START order (csp-bootstrap → theme-bootstrap → css-gate-critical), csrf meta, nonce, `window.__theralinkSpa = {panel, basename, echo}` | `resources/views/spa.blade.php` |
| `routes/api.php`: `auth:sanctum` + `throttle:api` (`THERALINK_API_RATE_LIMIT`, default 300/min); `/api/me`; groups `/api/{admin,physio,patient}` with the panel middleware | `routes/api.php`, `AppServiceProvider` |
| First endpoints: `GET /api/me` (`MeResource`: panel, theme, inbox channel, physio subscription state, no raw id); `GET /api/{panel}/notifications/unread-count` (sidebar badge) | `app/Http/Controllers/Api/MeController.php`, `Api/Shared/NotificationUnreadCountController.php`, `app/Http/Resources/MeResource.php` |
| JSON instead of redirects: inactive physio/patient → 401 JSON; locked-out physio → 403 JSON (already there) | `EnsureUserIsPhysioTherapist`, `EnsureUserIsPatient` |
| Locked-out allowlist extended to `next/physio-dashboard/{subscription,settings}` and `api/physio/{subscription,settings}` | `TherapistSubscriptionGuard::isAllowlistedWhenLockedOut` |
| `next/*` and `api/*` get `no-store` | `PreventSensitiveResponseCaching` |
| Client: `useMe()`, `<RequirePanel>`, Echo from server config (`listenInbox`, `joinOnline`), `spaConfig()` | `resources/js/spa/lib/{auth,realtime}/*`, `lib/spaConfig.ts` |

Notes: Echo config comes from the server at runtime (`config('filament.broadcasting.echo')`), so no `VITE_REVERB_*` build variables. Broadcast auth stays the existing web route `/broadcasting/auth`. `.env.example` documents `REACT_PREVIEW` and `SANCTUM_STATEFUL_DOMAINS`.
Access to `/next` (flag, production block, email allowlist): see 1.5.

Original plan:

1. **Auth:** Sanctum in stateful SPA mode on the same domain. The session cookie is shared, so someone logged in through today's Blade login can open React pages immediately. Login can stay Blade until Phase 6.
2. **SPA host route:** one Blade view (`spa.blade.php`) containing `<div id="root">`, Vite tags, CSP nonce and theme bootstrap. Route: `Route::get('/next/{any?}', SpaController::class)->where('any', '.*')`.
3. **API routes:** `routes/api.php`, grouped `/api/admin`, `/api/physio`, `/api/patient`, each with `auth:sanctum` and the same role middleware as the panels (`EnsureUserIsPhysioTherapist`, subscription guard, ...).
4. **Controllers:** `app/Http/Controllers/Api/{Admin,Physio,Patient}/`. They stay thin: authorize → `*Rules` validation → DTO → existing Action → `JsonResource`. The spec's "Actions and backend functions" table tells you exactly which Action each endpoint calls.
5. **JSON shape:** `JsonResource` classes in `app/Http/Resources/`. Laravel's default 422 response for validation errors, with field names identical to today's so error messages land on the same fields.
6. **IDs:** keep `EncryptedId` in URLs and API parameters.
7. **Realtime:** Echo client pointed at Reverb, same channels as `filament-realtime.js` and `routes/channels.php`.
8. **Exports, PDFs, mail and print views stay Blade on the server.** They are not part of the frontend. React only calls the export endpoints and downloads the file.

### 1.5 `/next` preview mode (old and new side by side) ✅

Done 2026-11-01 (Pest: `tests/Feature/Api/SpaBedrockTest.php`, 13 tests). How it works:

| Rule | Implementation |
|---|---|
| URLs mirror Filament | `/next/{admin,physio,patient}-dashboard/{path?}` (one route per panel, panel role middleware). Router `basename` comes from the server (`window.__theralinkSpa.basename`), so cutover needs no rebuild of the router |
| Pages not migrated yet | `lib/navigation/migratedPages.ts` lists migrated path patterns. `<PanelLink to="/physio-dashboard/…">` / `panelHref()` stay in React only for listed pages; everything else is a plain link to the Filament URL. Shell sidebars must use `<PanelLink>` |
| `/next` URL of a page not in React | Renders inside the shell as `<NotMigrated>` (empty state + "Open the current page" → Filament URL). Keeps the shell visible for the 1.6 check |
| Who sees it | `REACT_PREVIEW=true` **and** `APP_ENV` ≠ production (always 404 in production, before `auth`). Instead of "admins only" (an admin cannot pass the Physio/Patient role middleware): optional `REACT_PREVIEW_EMAILS` (comma-separated) limits it to the team's test accounts; others get 404. Documented in `.env.example` and `.env.staging.example` |
| Dev showcase | `/next/_components` (Phase 1.7) has a server route only when `APP_ENV=local` |

**Page loop addition:** when a page is done (Phase 2 step 9), add its route in `router.tsx` **and** its pattern in `migratedPages.ts`.

**Cutover (Phase 7) per panel:** set the SPA basename to `""` (`SpaController`), serve the panel prefix (`/physio-dashboard/{path?}`) with `SpaController` + the same middleware, remove the panel's `PanelProvider`, then drop the `/next` routes once every panel is cut over.

Original plan:


- React Router `basename="/next"`. React URLs mirror today's paths exactly: `/next/physio-dashboard/patients` ↔ `/physio-dashboard/patients`.
- This is how each page is "embedded" for checking: open the old URL and the `/next` URL side by side (two tabs or a split window) on the same data.
- Pages not migrated yet: the React sidebar links to the **old Filament URL**, so navigation always works.
- Protect `/next` with an env flag (`REACT_PREVIEW=true`) and allow admins only on staging. Production users never see it until cutover.
- At cutover, change `basename` to `""`, point the panel paths to the SPA, and unregister that Filament panel.

### 1.6 Shells (build before any page) ✅

Done 2026-11-01. `AdminShell`, `PhysioShell` and `PatientShell` render the same shell tree as `filament/{panel}/laralcn/shell-open.blade.php` (sidebar, header, `fi-main`, Physio `physio-page-shell`), fed by `GET /api/{panel}/shell`. Shared pieces: `ShellFrame` (css-gate timings, title, realtime, RUM, toasts), `Sidebar` (cookie + Ctrl/⌘+B + mobile drawer), `useUiPrefs` (same Physio keys), `useTheme` (colored / white / dark + favicon via the existing theme bootstrap), `AccountMenu`, `PanelPageSearch`, `NotificationBadge` / `ContactSubmissionBadge`, Physio `BriefUsageMeter`, `PhysioMobileNav`, `PatientMobileNav`, and `GlobalPopups` (referral gift → expiry notice → daily briefing). Physio also binds the first-letter capitalize listener. `SpaController` passes the web-vitals config the shell's `bootRum()` loads.

Browser side-by-side (desktop, mobile, three Physio themes) is deferred to Phase 7. Shell work is checked with the shell API tests, `tsc`, and the Vite build.

Built from `_shared/shells.md`. Each shell recreates everything the PanelProvider render hooks inject today:

| Today (Filament render hook) | React equivalent |
|---|---|
| `laralcn.shell-open/close`, custom sidebar (`topbar(false)`, `navigation(false)`) | `<Sidebar>` with the same groups (Clinical / Business / Account), collapse state and mobile drawer |
| `sidebar-store-script`, `collapsed-groups-script`, `ui-prefs-script` | `useUiPrefs()` hook, saved the same way |
| `theme-bootstrap` + `PhysioThemeSelector` | `useTheme()`: colored, white or dark; `html[data-theme]`; favicon swap |
| `content-shell-start/end` | `<ContentShell>` wrapper |
| `css-gate` / `tlPageLoader` | `<CssGate>` + route-change loader |
| User menu (Account Settings, Sign out) | `<UserMenu>` |
| `panel-page-search-scripts` | `<PanelPageSearch>` |
| `daily-briefing-mount`, `referral-gift-mount`, `expiry-notice-mount` | Global modals mounted in `PhysioShell` |
| `NotificationBadge`, `ContactSubmissionBadge` (Livewire) | Badge components + Echo listener |
| `filament-realtime-echo` | `lib/realtime` |
| `web-vitals-rum` | Same beacon to `/rum/web-vitals` |
| `filament-toast.css` notifications | `toast()` producing the same markup |

**Shell done** = the shell tree matches `shell-open.blade.php` (sidebar, header, frame), covered by the shell API tests. The visual side-by-side waits until Phase 7.

### 1.7 Shared components (build before pages) ✅

Done 2026-11-01 in `resources/js/spa/components/**` (+ `lib/cn.ts`, `lib/overlay.ts`, `lib/phone.ts`, `lib/format.ts`). Verified: `tsc --noEmit` clean, `vite build` green, markup compared with the Blade structure, phone formatting/E.164 logic tested against the original `flag-searchable-select.js` (identical results). Browser checks of focus trap, Esc, and upload progress wait until Phase 7.
Notes: the laralcn `Sidebar` belongs to the shells (1.6); `SurveyCreator` is not a shared component (the template designer is a custom builder, ported with F20); input option lists (countries, nationalities, timezones) must come from an API lookup endpoint (`PhoneCountryHelper::options()`, `NationalityHelper::options()`, `TherapistTimezone::comboboxOptions()`).

Built from `_shared/components.md`, with the same markup, classes and behavior as the Blade versions:

- **Modals (Pattern A):** `FormModal`, `ConfirmModal`, focus trap, Esc/overlay close, "validation failure keeps the modal open", draft-restored notice.
- **Loading:** every case in the loading table of `.cursor/rules/theralink.mdc` (busy button, table overlay, section overlay, upload progress, skeletons).
- **Empty state:** true-empty vs filtered-empty copy, no CTA while filters are active.
- **Form inputs:** phone with country, nationality, timezone, flag select, field error with the same a11y attributes as `FormFieldA11y`.
- **Pagination, breadcrumb, info tip, char limit hint, icons** (Heroicons, same names and sizes).
- **Wrappers:** Chart.js 4.4.1, FullCalendar 6, SurveyJS.

Optional but useful: a dev-only `/next/_components` page that shows every shared component with its states.

### 1.8 Checks ✅

1. **API tests:** ✅ the bedrock pattern is `tests/Feature/Api/SpaBedrockTest.php` and `SpaShellTest.php` (auth, wrong role, validation, response shape). Every later endpoint follows the same pattern, including "other therapist → 403".
2. **Typecheck:** ✅ `npx tsc --noEmit -p tsconfig.json` in `.github/workflows/tests.yml`, next to the asset build.
3. **Browser / e2e:** skipped until Phase 7. No side-by-side, no Playwright, no signing in to click through `/next`.

### 1.9 Update the rules ✅

`.cursor/rules/theralink.mdc` currently says "No React/Vue". Add a **React SPA** section covering this folder layout, "copy expanded Blade markup, reuse CSS", the Pattern A modal component, loading components, and "API controllers stay thin → Action". The Blade-only guard tests (`InlineStylesGuardTest`, `EmptyStateComponentGuardTest`, ...) stay until their Blade views are deleted.

---

## Phase 2 — The page loop (repeat for every page)

For each page, in order:

1. **Spec:** write (or reread) `pages/<panel>/<page>.md` following Phase 0.2–0.3. Mark **Spec ✅** in the tracker.
2. **API:** build the endpoint(s), resource(s) and Pest tests from the spec's "Actions and backend functions" and "Data loaded" tables, reusing the same Actions, `*Rules` and Policies.
3. **Markup:** copy the page's Blade markup into JSX with every Blade component expanded (golden rule 3): `class` → `className`, `for` → `htmlFor`, drop `wire:*` / `x-*` attributes and replace them with React state and handlers. Swap repeated blocks for shared components.
4. **CSS:** import the page's CSS bundle (from the spec's "Source files").
5. **Interactions:** implement every row of the spec's interactions table (dropdowns, modals, sheets, tabs, dynamic sections, filters, pagination, uploads, exports).
6. **States:** every state in the spec (loading, empty, filtered-empty, validation errors, locked, ...).
7. **Tests:** `php artisan test --testsuite=Unit`, plus the page's Feature tests (auth, wrong role → 403, validation, response shape, and the flows in the spec). No browser and no e2e.
8. **Vite:** `npx tsc --noEmit -p tsconfig.json` and `npm run build` both succeed.
9. **Mark it done** in the tracker on this branch (`work/from-play`). No new branch and no pull request.

One page (or one page plus its nested pages) at a time, committed on this branch when a commit is asked for. Do not open a PR into `play` as part of the page loop.

**Definition of done for a page:** spec ✅, unit suite green, the page's Feature tests green, `tsc` clean, Vite build green. Browser side-by-side and e2e are not part of this loop; they happen in Phase 7.

**When the old page comes out.** Finishing a page in this loop does not take down its Blade or Filament page. The React copy is the `/next` preview. The real URL keeps serving the old page.

- **Auth** (login, two-factor, forgot password, reset, and the other `resources/views/auth/*` screens) is one flow. They stay on Blade until every one of them is done in React. Then those URLs switch together, and the old auth views are removed.
- **Portal pages** stay on Filament until every page in that panel is done. Patient switches first (`/patient-dashboard` serves React, and that panel's Filament pages come out), then Physio, then Admin. Filament and Livewire stay installed until all three panels have switched.

---

## Phase 3 — Patient panel (pilot)

Smallest panel, separate shell. It proves auth, API, shell, theme, modals, charts and the page loop end to end before the big panels.

| # | Page | URL (`/patient-dashboard/...`) | Source | Spec | Build |
|---|---|---|---|---|---|
| P0 | Patient shell | — | `PatientPanelProvider` | ✅ `pages/patient/00-shell.md` | ✅ Phase 1.6 `PatientShell` on `work/from-play` |
| P1 | Profile | `profile` | `Patient/Pages/Profile` | ✅ `01-profile.md` | ✅ (`/patient-dashboard/profile`) |
| P2 | Notifications (shared with F1, A2) | `notifications` | `Patient/Pages/Notifications` | ✅ `02-notifications.md` | ✅ (`/patient-dashboard/notifications`) |
| P3 | Home ("Your treatment") | `/` (panel root) | `Patient/Pages/Reports` | ✅ `03-home-reports.md` | ✅ (`/patient-dashboard`) |
| P4 | Therapist detail | `therapist/{id}` | `Patient/Pages/TherapistDetail` | ✅ `04-therapist-detail.md` | ✅ (`/patient-dashboard/therapist/{id}`) |
| P5 | Case detail | `case/{id}` | `Patient/Pages/CaseDetail` | ✅ `05-case-detail.md` | ✅ (`/patient-dashboard/case/{id}`) |
| P6 | Book appointment | `book-appointment` | `Patient/Pages/BookAppointment` | ✅ `06-book-appointment.md` | ✅ (`/patient-dashboard/book-appointment`) |

Patient panel cut over: `/patient-dashboard` serves the React app (basename `""`). `/next/patient-dashboard` redirects there. Report PDFs and export downloads stay server routes. Physio and Admin still use the `/next` preview. The Filament package stays until those panels are cut over.

After the pilot, **stop and review**: adjust the bedrock (components, spec template, API conventions) before starting Physio.

---

## Phase 4 — Physio panel

Ordered from simple to hardest so shared components mature before the clinical pages.

| # | Page | URL (`/physio-dashboard/...`) | Source | Spec | Build |
|---|---|---|---|---|---|
| F0 | Physio shell + 3 themes + global modals (daily briefing, referral gift, expiry notice) | — | `PhysioPanelProvider` | ✅ `pages/physio/00-shell.md` | ✅ React shell |
| F1 | Notifications | `notifications` | `Physio/Pages/Notifications` | ✅ `pages/physio/01-notifications.md` | ✅ React page |
| F2 | Subscription | `subscription` | `Physio/Pages/Subscription` + `SubscriptionHistoryTable` | ✅ `pages/physio/02-subscription.md` | ✅ React page |
| F3 | Settings (all tabs: profile, security, booking, locations, reminders, categories, exercise library) | `settings` | `Physio/Pages/Settings` + `PhysioSettings*Tab` | ✅ `pages/physio/03-settings.md` | ✅ React page |
| F4 | Exercises | `exercises` | `Physio/Pages/Exercises` | ✅ `pages/physio/04-exercises.md` | ✅ React page |
| F5 | Exercise details | `exercises/details` | `Physio/Pages/ExerciseDetails` | ✅ `pages/physio/05-exercise-details.md` | ✅ React page |
| F6 | Templates list | `templates` | `Physio/Pages/TemplatesList` | ✅ `pages/physio/06-templates.md` | ✅ React page |
| F7 | Patients list + patient modal | `patients` | `PatientsList` + `PhysioPatientModal` | ✅ `pages/physio/07-patients.md` | ✅ React page |
| F8 | Patient profile | `patients/profile` | `Patients/Pages/PatientProfile` | ✅ `pages/physio/08-patient-profile.md` | ✅ React page |
| F9 | Medical history (surgical, medications, general, rehab sections) | `patients/medical-history` | `PatientMedicalHistory` + section islands | ☐ | ☐ |
| F10 | Subjective info | `patients/subjective-info` | `PatientSubjectiveInfo` + subjective sections | ✅ `pages/physio/10-subjective-info.md` | ✅ React page |
| F11 | Patient cases | `patients/cases` | `PatientCases` | ✅ `pages/physio/11-patient-cases.md` | ✅ React page |
| F12 | Case documents + global documents modal | `patients/case-documents` | `PatientCaseDocuments` | ✅ `pages/physio/12-case-documents.md` | ✅ React page |
| F13 | Appointments chain | `patients/appointments` | `PatientAppointmentsChain` | ✅ `pages/physio/13-appointments-chain.md` | ✅ React page |
| F14 | Appointments calendar + booking modal + booking requests sheet | `appointments` | `Appointments` + `AppointmentBookingModal`, `BookingRequestsSheet` | ✅ `pages/physio/14-appointments.md` | ✅ React page |
| F15 | Income statement | `income-statement` | `Finance/IncomeStatement` + transactions table | ✅ `pages/physio/15-income-statement.md` | ✅ React page |
| F16 | Analysis (charts, exports) | `analysis` | `Analysis` | ✅ `pages/physio/16-analysis.md` | ✅ React page |
| F17 | Dashboard | `/` | `Dashboard` | ✅ `pages/physio/17-dashboard.md` | ✅ React page |
| F18 | Case detail (pain map, field modals, AI brief sheet, usage meter) | `patients/case` | `PatientCaseDetail` + `CaseSessionPanel`, `PatientCaseFieldModals`, `CaseAgentBriefSheet` | ☐ | ☐ |
| F19 | Session detail (treatment, exercises log, templates, payment) | `patients/session` | `PatientSessionDetail` + `Session*` islands | ☐ | ☐ |
| F20 | Template editor (SurveyJS creator) | `templates/create` | `Templates/EditTemplate` | ☐ | ☐ |

---

## Phase 5 — Admin panel

| # | Page | URL (`/admin-dashboard/...`) | Source | Spec | Build |
|---|---|---|---|---|---|
| A0 | Admin shell | — | `AdminPanelProvider` | ✅ `pages/_shared/shells.md` | ✅ React shell |
| A1 | Dashboard | `/` | `Dashboard` | ✅ `pages/admin/01-dashboard.md` | ✅ React shell |
| A2 | Notifications | `notifications` | `Notifications` | ✅ `pages/admin/02-notifications.md` | ✅ React page |
| A3 | Admins | `admins` | `Admins` | ✅ `pages/admin/03-admins.md` | ✅ React page |
| A4 | Therapists | `therapists` | `Therapist/Therapists` + `AdminTherapistCreateModal` | ✅ `pages/admin/04-therapists.md` | ✅ React page |
| A5 | Therapist details (profile, subscription, activity, quota tabs) | `therapist-details` | `Therapist/TherapistDetails` + tab islands | ✅ `pages/admin/05-therapist-details.md` | ✅ React page |
| A6 | Patients | `patients` | `Patients` + `AdminPatientModal` | ✅ `pages/admin/06-patients.md` | ✅ React page |
| A7 | Patient detail | `patient-detail` | `PatientDetail` | ✅ `pages/admin/07-patient-detail.md` | ✅ React page |
| A8 | Exercises | `exercises` | `Exercises` | ✅ `pages/admin/08-exercises.md` | ✅ React page |
| A9 | Exercise details | `exercise-details` | `ExerciseDetails` | ✅ `pages/admin/09-exercise-details.md` | ✅ React page |
| A10 | Exercise library import | `exercise-library-import` | `ExerciseLibraryImport` | ✅ `pages/admin/10-exercise-library-import.md` | ✅ React page |
| A11 | Templates | `templates` | `Templates` | ✅ | ✅ |
| A12 | Subscription plans + view mode | `subscription-plans`, `subscription-plans/view-mode` | `SubscriptionPlans*` | ✅ | ✅ |
| A13 | Plan details | `plan-details` | `PlanDetails` | ✅ | ✅ |
| A14 | Billing + payments table | `billing` | `Billing` + `AdminPaymentsTable` | ✅ | ✅ |
| A15 | Whish Pay | `whish-pay` | `WhishPay` | ✅ | ✅ |
| A16 | Company expenses | `company-expenses` | `CompanyExpenses` | ✅ | ✅ |
| A17 | Analytics | `analytics` | `Analytics` | ✅ | ✅ |
| A18 | AI usage | `ai-usage` | `AiUsage` | ✅ | ✅ |
| A19 | AI brief limits | `ai-brief-limits` | `CaseBriefLimits` | ✅ | ✅ |
| A20 | Leads | `leads` | `Leads` | ✅ | ✅ |
| A21 | Contact submissions | `contact-submissions` | `ContactSubmissions` | ✅ `pages/admin/21-contact-submissions.md` | ✅ React page |
| A22 | Storage | `storage` | `Storage/StoragePage` | ✅ `pages/admin/22-storage.md` | ✅ React page |
| A23 | System activity | `system-activity` | `SystemActivity` | ✅ `pages/admin/23-system-activity.md` | ✅ React page |
| A24 | System errors | `system-errors` | `SystemErrors` | ✅ `pages/admin/24-system-errors.md` | ✅ React page |
| A25 | System settings | `settings` | `SystemSettings` | ✅ `pages/admin/25-system-settings.md` | ✅ React page |
| A26 | Seeds | `seeds` | `Seeds` | ✅ `pages/admin/26-seeds.md` | ✅ React page |
| A27 | Blog posts (list, create, edit) | `blog-posts/...` | `BlogPostResource` | ✅ `pages/admin/27-blog-posts.md` | ✅ React page |
| A28 | Blog categories (list, create, edit) | `blog-categories/...` | `BlogCategoryResource` | ✅ `pages/admin/28-blog-categories.md` | ✅ React page |

> Blog admin is the only place using Filament **Resources** (auto-generated forms and tables). Its markup comes from Filament's vendor views, so its spec must list the generated form fields and table columns from `BlogPostResource` / `BlogCategoryResource`.

---

## Phase 6 — Outside the panels

| # | Area | Source | Notes | Spec | Build |
|---|---|---|---|---|---|
| X1 | Auth: login, 2FA challenge, forgot password, OTP, reset, confirm password, verify email, activate (+ expired/consumed) | `resources/views/auth/*`, `login.css` | Fortify returns JSON when the request expects JSON; keep `login.css` as-is. Login is done on `work/from-play` (`/next/login`). The other screens are at `/next/…` and post to the same routes | ✅ `pages/outside/01-login.md`, `02-auth-screens.md` | ✅ |
| X2 | Public booking flow: landing → type → location → time → details → code → review → done (+ closed, taken, inactive, notice) | `resources/views/booking/*`, `booking-public.css/js` | en/ar + RTL; Turnstile widget. JSON is opt-in; Blade `/book/{slug}` stays | ✅ `pages/outside/03-booking.md` | ✅ |
| X3 | Booking manage: show, cancel confirm, gone, limited | `booking/manage*` | Token URLs. JSON is opt-in; Blade `/booking/{token}` stays | ✅ `pages/outside/04-booking-manage.md` | ✅ |
| X4 | Appointment links (map/contact) | `appointment-links/show` | | ✅ `pages/outside/04-appointment-links.md` | ✅ |
| X5 | Exercise share `/e/{token}` | `public/exercise-share`, `public-exercise-share.css` | | ✅ `pages/outside/05-exercise-share.md` | ✅ |
| X6 | Error pages | `resources/views/errors/*`, `errors.css` | | ✅ `pages/outside/06-errors.md` | ✅ |
| X7 | Marketing: home, about, contact, policies (en/ar) | `resources/views/public/*`, `public/css/filament/public/*` | Decision A: stays Blade. No `/next` host | ✅ `pages/outside/07-marketing.md` | ✅ stays Blade |
| X8 | Blog: index, category, article, preview | `public/blog/*`, `layouts/blog` | Decision A: stays Blade. No `/next` host | ✅ `pages/outside/08-blog.md` | ✅ stays Blade |

**SEO decision for X7–X8: A.** A plain React SPA sends Google an empty `<div id="root">`. Home, blog, JSON-LD, `sitemap.xml`, `llms.txt` and the per-locale meta tags depend on server-rendered HTML, so marketing and the blog stay Blade. They are not app pages, and they already match the design. Option B (React plus build-time prerendering) was not taken.

Stays Blade in every case: mail (`resources/views/mail`), PDF and Excel exports (`resources/views/exports`), print views. They are server output, not frontend.

---

## Phase 7 — Cutover and cleanup

The page-by-page walk for every portal and every page outside the panels is `5-phase-7-checklist.md`. Patient is first, on `/patient-dashboard` (already cut over). Physio and Admin stay on `/next` until their own cutover. CSS cleanup stays last.

Per panel (Patient → Physio → Admin), once every row in its table is ✅:

1. This is the first time browser and e2e checks run. Walk every page of the panel against its spec (desktop and mobile, Colored / White / Dark where that panel has them, each modal and tab open), then the CSS leak check. Use `5-phase-7-checklist.md`.
2. Deploy to staging, set `basename=""`, and point the panel path (`/physio-dashboard/*`) at the SPA. Remove the panel's `PanelProvider` from `bootstrap/providers.php`.
3. Smoke test on staging: login per role, deep-link hard refresh, exports, realtime notifications, uploads (20 MB limit), 2FA.
4. Promote to `dev` → `main` through the normal flow (`docs/[12] Instructions/git-and-deploy-flow.md`). Keep the previous image tag ready for rollback.

After all panels and Phase 6:

5. Delete `app/Filament`, `app/Livewire`, panel Blade views, `config/filament.php` and `config/livewire.php`. Remove `filament/filament` and Livewire from `composer.json` and the `filament:upgrade` script.
6. Delete the Filament-only guard tests and Browser tests; keep the Pest API tests.
7. Update `Dockerfile.prod` (drop the Filament vendor checks), the nginx SPA fallback, and the build budget (see `4-docker-build-deploy.md`).
8. **Only now** clean up CSS: remove unused `fi-*` rules and merge per-page CSS, checking pages side by side after each step.

---

## Risks to watch

| Risk | Mitigation |
|---|---|
| Copying page Blade without expanding components → missing markup | Golden rule 3: follow every `<x-…>` / Filament component to its view |
| An interaction or action nobody listed | Completeness check in Phase 0.2 step 8: every `wire:` / `x-on:` / `@click` hit is in the spec |
| CSS leaking between SPA routes | Page CSS is loaded and removed with `usePageStyles`. The visual leak check waits until Phase 7. |
| Tenant scoping or policy skipped in a new endpoint | Every endpoint gets a Pest "other therapist → 403" test |
| CSP blocks something in React | SPA host view uses the same CSP + nonce; watch the console during checks |
| Long double-maintenance (fix in Blade *and* React) | Freeze UI features on migrated pages; ship new UI features only in React |
| Arabic/RTL breaking on public and booking pages | Check `ar` side by side for every public and booking page |

---

## Bedrock checklist (copy into the first PRs)

- [x] ✅ Phase 0.1 shared inventory: `shells.md`, `css-load-order.md`, `components.md`, `scripts.md`
- [x] ✅ Phase 0.2 inspection guide + `inspect-page.sh` helper
- [x] ✅ Phase 0.3 `pages/_TEMPLATE.md`
- [x] ✅ Phase 0.4 Patient panel specs (P0–P6) written and reviewed
- [x] ✅ React + TS + Vite plugin installed; `resources/js/spa` structure created
- [x] ✅ Global CSS import lists per panel (from `css-load-order.md`); Tailwind `@source` includes the SPA
- [x] ✅ Sanctum SPA auth; `/next` host route with CSP nonce + theme bootstrap; `REACT_PREVIEW` flag
- [x] ✅ `routes/api.php` with role groups; first Resource + Pest test pattern
- [x] ✅ Axios client (CSRF), TanStack Query, Echo/Reverb, toast; i18n/RTL is a stub until Phase 6
- [x] ✅ Shells: Patient, Physio (3 themes), Admin (markup + shell API). Browser side-by-side is Phase 7, not a bedrock gate.
- [x] ✅ Shared components (modals, loading, empty state, inputs, pagination, charts, calendar, survey)
- [x] ✅ `tsc --noEmit` in CI; rules file updated with the React section
