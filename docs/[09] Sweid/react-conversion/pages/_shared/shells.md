# Shells — Admin, Physio, Patient

**Phase 0.1 · Source of truth for React `AdminShell`, `PhysioShell`, `PatientShell`.**
Read from code on `play`, 2026-11-01. File paths are repo-relative.

---

## 1. Common to all three panels

### 1.1 Panel config (`app/Providers/Filament/*PanelProvider.php`)

| | Admin | Physio | Patient |
|---|---|---|---|
| URL prefix | `/admin-dashboard` | `/physio-dashboard` | `/patient-dashboard` |
| Brand name (`<title>` suffix) | TheraLink | TheraLink | TheraLink · Patient Portal |
| Primary color | `#3E6AB3` | `#1A6B9E` | `#0EA5E9` |
| Success color | `#639922` | `#639922` | `#639922` |
| Sidebar width (`--sidebar-width`) | 16rem | 16rem | **15rem** |
| Icon-collapsed width | 3rem | 3rem | 3rem |
| Mobile drawer width | 18rem | 18rem | 18rem |
| Sidebar open-state cookie | `admin_sidebar_state` | `sidebar_state` | `patient_sidebar_state` |
| Themes (colored / white / dark) | no | **yes** (`therapist_profiles.panel_theme`) | **yes** (`patients.panel_theme`) |
| Auth middleware | `EnsureUserIsAdmin` | `EnsureUserIsPhysioTherapist` | `EnsureUserIsPatient` |

Shared settings in every panel:
- **Font:** Manrope from local files (`public/css/filament/shared/manrope.css`, `public/fonts/manrope/manrope-latin-wght-normal.woff2`), exposed as CSS var `--font-family`.
- **Logo** `Images/Logo-dashboards.webp`, **favicon** `/favicon.ico`.
- Filament's own topbar, navigation and dark mode are **switched off** (`topbar(false)`, `navigation(false)`, `darkMode(false)`). All chrome is our own laralcn shell, injected through render hooks. Physio and Patient themes are custom, not Filament dark mode.
- **SPA mode:** `->spa()` (Livewire `wire:navigate`). React Router replaces this.
- Middleware on every request: cookies, session, `AssignCspNonce`, `AuthenticateSession`, CSRF, `ApplyContentSecurityPolicy`, `PreventSensitiveResponseCaching`; then `FilamentRedirectToLogin` → role check → `RecordUserLastSeen`.
- **Default avatar:** `App\Core\Filament\TheraLinkUiAvatarsProvider`.

### 1.2 `<head>` and `<body>` order (overridden layout `resources/views/vendor/filament-panels/components/layout/base.blade.php`)

```
<html lang dir class="fi">
<head>
  HEAD_START hooks           ← panel-specific, see each panel
  meta charset / csrf-token / viewport (viewport-fit=cover)
  favicon, <title>{Page title} - {Brand}</title>
  x-cloak styles
  @filamentStyles            ← public/css/filament/filament/app.css (Filament theme, 600 KB)
  font CSS (manrope.css) + :root { --font-family, --sidebar-width, ... }
  @stack('styles')           ← page-level <link>s pushed by page Blades
  STYLES_AFTER hooks         ← panel styles.blade.php + style registry (see css-load-order.md)
  localStorage theme='light' (Filament dark mode disabled)
</head>
<body class="fi-body fi-panel-{admin|physio|patient}">
  BODY_START hooks           ← #tl-css-gate (loading/css-gate)
  LAYOUT_START hook          ← {panel}/laralcn/shell-open (opens wrappers)
    Filament page content (.fi-main ...)
  LAYOUT_END hook            ← {panel}/laralcn/shell-close (closes wrappers)
  Filament Notifications (toasts)
  @filamentScripts, Echo boot
  SCRIPTS_AFTER hooks        ← see scripts.md
  BODY_END hooks             ← Physio global modals
</body>
```

> React: `body` must keep `fi-body fi-panel-{id}` and `html` must keep `fi` + `data-theme`. Lots of CSS is keyed on them.

### 1.3 Shell DOM skeleton (same idea in all three)

```
div.{p}-laralcn-shell [data-{p}-laralcn-shell] [data-theme]           (data-theme: Physio/Patient)
└ div.{p}-laralcn-shell__provider.group/sidebar-wrapper.flex.w-full    style="--sidebar-width:…"
  ├ <x-laralcn.sidebar side=left collapsible=icon :open>               (Alpine provider: sidebar-provider-data)
  │   ├ sidebar-header        → brand button (logo / icon) + collapse trigger
  │   ├ sidebar.content       → sidebar-nav-groups (collapsible groups + items + badges)
  │   ├ [Physio only] .physio-brief-usage-slot → CaseAgentBriefUsageMeter (Livewire)
  │   ├ sidebar-account-footer → avatar + name + email (link to settings) + Sign out
  │   └ sidebar.rail          → thin click-to-toggle rail
  └ div.{p}-laralcn-shell__inset
      ├ header.{p}-laralcn-shell__header
      │   ├ sidebar.trigger + vertical separator
      │   ├ breadcrumb (from page getBreadcrumbs(), else page title)
      │   ├ panel-page-search  (Admin, Physio)
      │   └ header-end: [Physio: daily-briefing button + theme selector] + avatar dropdown (Sign out [+ Patient: "Profile & appearance"])
      ├ [Patient only] mobile-nav (bottom tab bar)
      └ div.{p}-laralcn-shell__body  → page content
```

### 1.4 Sidebar behavior (`filament/shared/laralcn/sidebar-provider-data.blade.php`)

| Behavior | Detail |
|---|---|
| State | `open` (desktop expanded/collapsed), `openMobile` (drawer), `isMobile` (`max-width: 767px`) |
| Persistence | cookie `{cookieName}={true|false}` (7 days, read server-side for first paint) + localStorage `{cookieName}_desktop_open` |
| Toggle | header trigger, sidebar rail, header-row trigger, keyboard **Ctrl/⌘ + B** |
| Collapsed mode | width shrinks to icon width; labels hidden via `group-data-[collapsible=icon]`; tooltips shown on hover (pure CSS) |
| Mobile | drawer (`openMobile`), body scroll locked (`laralcn-sidebar-mobile-open` class on html + body, `body.style.top`) |
| Tablet default | `tabletCollapseDefault` option (768–1023px collapsed if no stored value) — currently false everywhere |

**Nav groups** (`sidebar-nav-groups.blade.php`): collapsible groups (`<x-laralcn.collapsible>`) when the group has a label and is collapsible; open state persisted in localStorage `laralcn.navGroup.{panelId}.{md5(label)}`; a group containing the active page is forced open. Chevron rotates 90° when open.
Each item: `menu-button` with Heroicon (`size-4`), label, `data-active`, tooltip = label. Special badges:
- URL ends with `/notifications` → `NotificationBadge` (Livewire, unread count).
- URL ends with `/contact-submissions` → `ContactSubmissionBadge` (Admin, unviewed count).
- Item with `data-nav-ghost="upgrading"` → disabled button + "Upgrading" badge (Physio Templates while `TemplateManagementHold::active()`).

**Account footer** (`sidebar-account-footer.blade.php`): avatar (`rounded-lg`, initial fallback), name + email (hidden when collapsed). Links to settings when `settingsUrl` is given (`wire:navigate`). Sign out = POST form to the panel logout URL with `@csrf`, icon `heroicon-o-arrow-right-on-rectangle`.

**Brand button** (`sidebar-brand-button.blade.php`): full logo when expanded, square icon when collapsed. With `lightTheme*` assets, two images each (`--on-dark` / `--on-light`) and CSS picks by theme. Logo intrinsic size 703×497, icon 32×32. Tooltip `TheraLink · {panelLabel}`.

**Breadcrumbs:** from the page's `getBreadcrumbs()` (`url => label`). If empty → single crumb = page title (fallback "Admin" / "Physio" / "Patient"). All crumbs except the last are hidden on mobile.

**Page search** (`filament/shared/panel-page-search.blade.php`, Alpine `panelPageSearch`): index built by `App\Core\Filament\PanelNavigationSearchIndexBuilder` from visible nav items (skips ghost items, new-tab items, URLs with `{`), sorted A→Z. Global shortcut **Ctrl/⌘ + K** (ignored while typing in a field and when collapsed on mobile), Esc closes, ↑/↓ move, Enter navigates, clear button. Listbox ARIA.

**Avatar dropdown** (`<x-laralcn.dropdown-menu align="end">`): Alpine `open`, closes on Esc / outside click.

### 1.5 Global loading / toast chrome
- `#tl-css-gate` FOUC gate (`components/loading/css-gate`, inline `page-loader.css` from `filament/shared/css-gate-critical`): `html.tl-css-pending` hides `.fi-main` until CSS is ready, with a brand-mark loader; safety timeout removes it. `window.tlPageLoader` shows it on navigation (`loading-actions.js`).
- Toasts: Filament `Notification::make()…->send()` (≈252 call sites in `app/Filament` + `app/Livewire`), styled by `shared/filament-toast.css`. React needs a `toast()` that renders the same markup.

---

## 2. Admin shell

Files: `resources/views/filament/admin/laralcn/shell-open.blade.php`, `shell-close.blade.php`.

- Sidebar header label "Admin", default logo (`Images/Logo-dashboards.webp`, icon `Images/icon.png`); no light/dark variants.
- Account footer links to **System Settings** (`SystemSettings::getUrl()`).
- Header: trigger, breadcrumb, page search, avatar dropdown (fallback bg `#3E6AB3`, white text) → Sign out.
- Body wrapper classes: `admin-laralcn-shell__body flex flex-1 flex-col min-h-0`; inset has `bg-background min-h-svh`.

### Admin navigation (all groups start **collapsed**, collapsible)

| Group | Item (sort) | Icon | Access rule |
|---|---|---|---|
| — | Dashboard (1) | squares-2x2 | admin |
| People | Admins (9) | shield-check | `can('viewAny', User)` |
| People | Therapists (10) | user-group | admin |
| People | Patients (11) | heart | admin |
| People | Leads (12) | phone-arrow-up-right | `can('viewAny', TherapistLead)` |
| Library | Templates (12) | clipboard-document-check | admin |
| Library | Exercises (13) | rectangle-stack | admin |
| Library | Library import (14) | arrow-down-tray | admin |
| Content | Blog Posts (10) | newspaper | admin (Filament Resource) |
| Content | Blog Categories (11) | tag | admin (Filament Resource) |
| Business | Analytics (5) | chart-bar-square | `isAdmin()` |
| Business | AI Usage (6) | cpu-chip | `isAdmin()` |
| Business | AI Brief Limits (7) | sparkles | `can('viewAny', CaseAgentBriefLimit)` |
| Business | Subscription Plans (20) | rectangle-stack | admin |
| Business | Billing (21) | banknotes | admin |
| Business | Whish Pay (22) | beaker | `isAdmin()` |
| Business | Company Expenses (23) | receipt-percent | `can('viewAny', CompanyExpense)` |
| System | Storage (31) | circle-stack | admin |
| System | Errors (31) | exclamation-triangle | admin |
| System | Contact Submissions (32) | inbox-stack | admin · **badge** unviewed count |
| System | System Activity (33) | clipboard-document-list | admin |
| System | Notifications (34) | bell | admin · **badge** unread count |
| System | Settings (35) | cog-6-tooth | admin |
| System | Seeds (36) | circle-stack | admin |

Hidden from nav (reached by links): Therapist details, Patient detail, Exercise details, Plan details, Subscription plans view mode.

---

## 3. Physio shell

Files: `resources/views/filament/physio/laralcn/shell-open.blade.php`, `shell-close.blade.php`, `mobile-nav.blade.php`, `theme-bootstrap.blade.php`, `sidebar-store-script.blade.php`.

- Sidebar is wrapped in `@persist('physio-laralcn-sidebar')` (survives navigation without re-rendering). Its Alpine state lives in `Alpine.store('physioSidebar')` via `theralinkPhysioSidebarScope()`, and the inset uses the same store. React: render the sidebar once in the shell layout, outside the routed outlet.
- Sidebar header label "Physio", logos switch by theme: `Images/white-logo-dashbaord.png` (dark/colored) vs `Images/Logo-dashboards.webp` (white theme); icons `Images/white icon.png` vs `Images/black icon.png`.
- **Brief usage meter** slot under the nav: `App\Filament\Physio\Livewire\CaseAgentBriefUsageMeter`.
- Account footer links to **Settings** `?section=account`, only when `$canOpenSettings` (physio, active, and `TherapistSubscriptionGuard::canUsePanelFeatures()` or `isLockedOut()`).
- **Immersive pages** (header hidden, sidebar stays): `Appointments` and `templates/create` (template builder). The template builder also hides sidebar + mobile nav through CSS `:has(.template-builder-page)`.
- Inset gets `data-physio-patient-flow` on `/physio-dashboard/patients` and `/physio-dashboard/patients/*` (CSS hook).
- Header end, in order:
  1. **Daily briefing button** (`heroicon-o-sparkles`) → `Livewire.dispatch('open-daily-briefing')`.
  2. **Theme selector** (`App\Livewire\PhysioThemeSelector`, view `livewire/physio-theme-selector.blade.php`): Alpine dropdown, `role="menu"`, options = `menuitemradio` for colored / white / dark. Applies instantly via `window.theralinkPhysioTheme.setTheme()`, saves via `setTheme()` → `TherapistUiPreferenceService::updatePanelTheme()`. On failure, dispatches `physio-theme-save-failed` and reverts.
  3. Avatar dropdown → Sign out (fallback class `physio-theme-avatar-fallback`).

### Themes (`filament/physio/theme-bootstrap.blade.php`, HEAD_START)
- Stored in `therapist_profiles.panel_theme` ∈ `colored | white | dark` (default `colored`).
- Critical inline `<style>` sets before first paint: `--tl-panel-frame-gradient`, `--tl-panel-sidebar-bg`, `--sidebar`, `--sidebar-border`, `--sidebar-foreground`, plus `html, body.fi-panel-physio` background. Colored = gradient `#4eae92 → #2080be`; white = `#f8fafc`; dark = `#0f172a` with sidebar `#111827`.
- `window.theralinkPhysioTheme` = `{ setTheme, getTheme, syncFromDom }`. Applying a theme sets `html[data-theme]`, `color-scheme`, `[data-physio-laralcn-shell][data-theme]`, swaps the favicon (white theme → `Images/black icon.png`, otherwise `Images/white icon.png`), and fires the DOM event `physio-theme-applied`.

### Physio navigation (groups not collapsed)

| Group | Item (sort) | Icon | Notes |
|---|---|---|---|
| Clinical | Dashboard (10) | home | |
| Clinical | Patients (15) | users | |
| Clinical | Appointments (20) | calendar-days | immersive (no header) |
| Clinical | Exercises (40) | play-circle | |
| Clinical | Templates (50) | rectangle-stack | ghost "Upgrading" item while `TemplateManagementHold::active()` |
| Business | Analytics (60) | chart-bar-square | page class `Analysis` |
| Business | My Income (70) | document-chart-bar | |
| Business | Subscription (80) | credit-card | always reachable (renew page) |
| Account | Notifications (910) | bell | **badge** unread count |
| Account | Settings (920) | cog-6-tooth | reachable while locked out |

**Subscription gating** (`app/Filament/Physio/Concerns/RequiresActiveTherapistSubscription.php`, used by Analysis, Settings, Dashboard, Exercises, Notifications, Appointments, TemplatesList, PatientsList, EditTemplate, IncomeStatement, `PhysioPatientModal`, `AppointmentBookingModal`):
- Hard-locked after post-expiry grace (`TherapistSubscriptionGuard::isLockedOut`) → item hidden from nav **and** page access denied, except pages overriding `accessibleWhenSubscriptionLocked()` (Settings). Subscription page doesn't use the trait.
- Inactive user (`is_active = false`) or not a physio → no access.
- During grace → behaves like active.

Hidden from nav (reached by links): Exercise details, all `patients/*` sub-pages, template editor.

### Physio mobile navigation (`filament/physio/laralcn/mobile-nav.blade.php`, inside the persisted sidebar scope)
- Bottom bar `nav.physio-mobile-nav`: **Home** (Dashboard), **Patients**, **Appointments**, then **More** button.
- **More** opens a native `<dialog id="physio-mobile-more">` (`showModal()`), listing every other visible nav item + **Sign out**. Closes on backdrop click, close button, resize ≥768px, or navigation. "More" shows active when the current page is inside it.

### Physio global modals (BODY_END, every page)

| Component | Opens when | Actions | Backend |
|---|---|---|---|
| `App\Livewire\PhysioReferralGiftModal` (`livewire/physio-referral-gift-modal`) | `TherapistSubscriptionPopupService::shouldShowReferralGift()` | `dismiss()` → `acknowledgeReferralGift()` → dispatch `referral-gift-popup-dismissed` | `app/Domains/Subscriptions/Services/TherapistSubscriptionPopupService.php` |
| `App\Livewire\PhysioExpiryNoticeModal` (`livewire/physio-expiry-notice-modal`) | `resolveExpiryNotice()` returns a notice; deferred until the referral gift is dismissed | `dismiss()` → `acknowledgePlanGracePopup()` → dispatch `expiry-notice-popup-dismissed`; `goToSubscription()` = dismiss + redirect | same service |
| `App\Livewire\PhysioDailyBriefing` (`livewire/physio-daily-briefing`, CSS `Physio/daily-briefing.css`) | auto-opens once per day (`DailyBriefingSeenStore::hasSeenToday`) after any higher-priority popup is dismissed; or manually via the header button (`open-daily-briefing`) | `loadForOpen()` → `GetDailyBriefingAction::execute($user)` | listens `referral-gift-popup-dismissed`, `expiry-notice-popup-dismissed` |

**Priority:** referral gift → expiry notice → daily briefing. Never two at once.
The daily briefing renders as a right-side sheet: date title, "Welcome back", today's appointments, "Needs attention" patients, footer "Got it".

---

## 4. Patient shell

Files: `resources/views/filament/patient/laralcn/shell-open.blade.php`, `shell-close.blade.php`, `mobile-nav.blade.php`, `theme-bootstrap.blade.php`.

- Not persisted (no `@persist`). The provider `x-data` is inline from `sidebar-provider-data` with cookie `patient_sidebar_state`; the provider has `x-cloak`.
- Sidebar header label "Patient", same light/dark logo pairs as Physio. No page search, no usage meter.
- Account footer links to **Profile**.
- Header: trigger, separator, **mobile brand link** `a.pt-mobile-brand` ("TheraLink · Your treatment portal"), breadcrumb (`.pt-header-breadcrumb`; the label "Patient" is shown as **"Your treatment"**), avatar dropdown with **"Profile & appearance"** link (`a.pt-account-link`) + Sign out.
- While on `/patient-dashboard/therapist/*` or `/patient-dashboard/case/*`, the Home (dashboard) nav item is forced active.
- **Mobile nav** (`filament/patient/laralcn/mobile-nav.blade.php`): bottom bar `nav.pt-mobile-nav` with every visible nav item. The home item is labelled **"Treatment"**; the notifications item carries a `NotificationBadge`. Rendered inside the inset, after the header.
- Themes: same mechanism as Physio (`filament/patient/theme-bootstrap.blade.php`), stored on `patients.panel_theme`, applied to `[data-patient-laralcn-shell]`. The selector (`App\Livewire\PatientThemeSelector`) is on the Profile page, not in the header. Save failure → `patient-theme-save-failed`.

### Patient navigation (no groups)

| Item (sort) | Label | Icon |
|---|---|---|
| Reports (1) | **Home** | home |
| Notifications (5) | Notifications | bell · **badge** |
| Profile (5) | Profile | user-circle |

Hidden from nav: Case detail (`case/{id}`), Therapist detail (`therapist/{id}`), Book appointment.

Extra authenticated routes (PDF, used from pages): `/view/case/{injuryId}`, `/view/session/{sessionId}` (inline PDF), `/exports/case/{id}`, `/exports/session/{id}`, `/exports/{exportRequest}/download` (throttle `pdf-exports`).

---

## 5. Shell-level Livewire components → React

| Livewire | Where | Data / events | React |
|---|---|---|---|
| `App\Livewire\NotificationBadge` | Notifications nav item (all panels), patient mobile nav | `NotificationService::unreadCount()`; listens `refresh-sidebar`, `notification-inbox-unread` (count from Echo) | `<NavBadge>` + query `GET unread count` + Echo update |
| `App\Livewire\ContactSubmissionBadge` | Admin Contact Submissions item | `ContactSubmissionAdminService::getUnviewedCount()`; listens `refresh-sidebar` | `<NavBadge>` |
| `App\Filament\Physio\Livewire\CaseAgentBriefUsageMeter` | Physio sidebar | AI brief quota usage | `<BriefUsageMeter>` |
| `App\Livewire\PhysioThemeSelector` | Physio header | `setTheme()` | `<ThemeSelector>` + `useTheme()` |
| `App\Livewire\ExportAutoDownload` | every panel (`filament-realtime-echo`) | listens `export-ready-auto-download` | export-ready handler in `lib/realtime` |
| Physio global modals | Physio BODY_END | section 3 | `<GlobalPopups>` with the same priority |

---

## 6. Dead views (do not port)

Not referenced anywhere: `filament/patient/sidebar-footer.blade.php`, `filament/admin/sidebar-footer.blade.php`, `filament/admin/sidebar-brand.blade.php`, `components/layouts/app.blade.php`.
