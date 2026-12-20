## 2. Shell

Reference: `main:app/Providers/Filament/AdminPanelProvider.php`, `main:resources/views/filament/admin/laralcn/shell-open.blade.php`, `main:public/css/filament/Admin/admin-panel.css`, `laralcn-sidebar.css`. Branch: `resources/js/spa/shells/AdminShell.tsx`, `app/Core/Spa/SpaShellBuilder.php`, `resources/js/spa/shells/shared/*`.

### 2.1 Panel settings (main)

| Item | Main (Filament) | Branch (React) |
|---|---|---|
| Panel id / path | `admin` / `admin-dashboard` (provider:41-42) | same prefix, `routes/panels.php:39` |
| Login | `login(false)`, central `/login` (:43) | central `/login` (SPA login), `LoginResponse.php:44-45` maps admin to `/admin-dashboard` |
| Brand | "TheraLink", `Images/Logo-dashboards.webp`, height 55px, collapsed `Images/icon.png` | colored/dark themes: `Images/white-logo-dashbaord.png` + `white icon.png`; white theme: `Logo-dashboards.webp` + `black icon.png` (`SpaShellBuilder.php:28-33`) |
| Font | Manrope (`css/filament/shared/manrope.css`) | `--font-sans: "Manrope", "IBM Plex Sans Arabic", …` (`tokens.css:620`) |
| Root font size | no override found (browser 16px; Filament base CSS UNVERIFIED) | no `html{font-size}` rule (16px) |
| Colours | primary `#3E6AB3`, success `#639922`; tokens `--admin-danger #dc2626`, `--admin-muted #6b7280`, `--admin-text #0f172a`, `--admin-border #e5e7eb`, card radius 0.875rem (`admin-panel.css:3-25`) | `--brand-admin #3e6ab3` (`palette.css:10`), `[data-portal=admin] --primary` (`admin.css:11-13`); on the coloured rail primary is white |
| Dark mode | off (`darkMode(false)`); `admin-panel.css` ships unused `.dark` rules | three per-user themes `colored`/`white`/`dark`, column `users.admin_panel_theme`, default `colored` (`PortalTheme.php:15,24,56`), chosen in Settings > Appearance |
| Content background | `#f8fafc` (`admin-panel.css:53`) | `bg-background` (`#ffffff` in coloured theme) |
| Sidebar width | 16rem, icon 3rem, mobile 18rem (`shell-open.blade.php:74`) | `--shell-sidebar-w: 15rem` (`tokens.css:253`; admin does not override, physio sets 16rem at :366), icon 3rem, mobile 18rem |
| Sidebar collapse | `collapsible="icon"`, cookie `admin_sidebar_state`, default open | same cookie (`AppShell.tsx:28`), trigger in brand row |
| Nav groups | People, Library, Content, Business, System, all collapsed by default; state in localStorage `collapsedGroups` | same groups, all collapsed (`SpaShellBuilder.php:238-245`); key `laralcn.navGroup.admin.<md5>` |
| Top bar | custom header: sidebar trigger, breadcrumb (page title, fallback "Admin"), panel page search, avatar dropdown with "Sign out" (shell-open:107-165) | `header="none"`: no top bar, no search, no avatar menu. Breadcrumb trail renders above nested pages only (`AppShell.tsx:241`) |
| Sidebar footer | avatar + name (links to Settings) + email, "Sign out" button | `SidebarAccountFooter.tsx`: name + email link to `/admin-dashboard/settings`, sign-out form to `/admin-dashboard/logout` |
| Mobile | laralcn sheet 18rem | bottom nav `mobile="more"` |
| Maintenance banner | CONTENT_START hook when `MaintenanceModeService::isOn()`: "Maintenance mode is on. Only admins can use TheraLink." | **missing**; branch has no `MaintenanceModeService`, only `MaintenanceModeLoginService` |
| Language switch / theme switch in shell | none | none (PhysioShell has both) |

Render hooks on main: HEAD_START (csp-bootstrap, css-gate-critical, exercise-page-scripts), STYLES_AFTER (`filament.admin.styles` from AdminStyleRegistry), BODY_START (loading css gate), LAYOUT_START/END (laralcn shell open/close), SCRIPTS_AFTER (collapsed-groups, panel-page-search, loading, flag-searchable-select, form-modal, filament-realtime-echo), CONTENT_START (maintenance banner).

Main vs play: play's provider lacks the maintenance banner hook and adds a `web-vitals-rum` script hook; play's AdminStyleRegistry lacks WhatsAppMessages. Everything else is the same.

Unreferenced Blade on main (likely dead, grep not exhaustive): `filament/admin/sidebar-brand.blade.php` ("Console / System administration"), `filament/admin/sidebar-footer.blade.php`.

### 2.2 Navigation (25 items on main, 24 on branch)

Icons on both sides are heroicon names; the branch maps them to lucide-react glyphs through `components/common/icons/registry.ts`, so the shapes differ from main.

| Group | Item | Sort | Icon | URL | Badge | Branch |
|---|---|---|---|---|---|---|
| none | Dashboard | 1 | squares-2x2 | `/admin-dashboard` | none | same |
| People | Admins | 9 | shield-check | `/admins` | none | same |
| People | Therapists | 10 | user-group | `/therapists` | none | same |
| People | Patients | 11 | heart | `/patients` | none | same |
| People | Leads | 12 | phone-arrow-up-right | `/leads` | none | same |
| Library | Templates | 12 | clipboard-document-check | `/templates` | none | same |
| Library | Exercises | 13 | rectangle-stack | `/exercises` | none | same |
| Library | Library import | 14 | arrow-down-tray | `/exercise-library-import` | none | same |
| Content | Blog Posts | 10 | newspaper | `/blog-posts` | none | same |
| Content | Blog Categories | 11 | tag | `/blog-categories` | none | same |
| Business | Analytics | 5 | chart-bar-square | `/analytics` | none | same |
| Business | AI Usage | 6 | cpu-chip | `/ai-usage` | none | same |
| Business | AI Brief Limits | 7 | sparkles | `/ai-brief-limits` | none | same |
| Business | Subscription Plans | 20 | rectangle-stack | `/subscription-plans` | none | same |
| Business | Billing | 21 | banknotes | `/billing` | none | same |
| Business | Whish Pay | 22 | beaker | `/whish-pay` | none | same |
| Business | Company Expenses | 23 | receipt-percent | `/company-expenses` | none | same |
| System | Errors | 31 | exclamation-triangle | `/system-errors` | none | same |
| System | Storage | 31 | circle-stack | `/storage` | none | same |
| System | Contact Submissions | 32 | inbox-stack | `/contact-submissions` | live unviewed count (Livewire badge) | server count in shell payload |
| System | System Activity | 33 | clipboard-document-list | `/system-activity` | none | same |
| System | **WhatsApp Messages** | 33 | chat-bubble-left-right | `/whatsapp-messages` | none | **missing: no page, no route, no nav item** |
| System | Notifications | 34 | bell | `/notifications` | live unread count | same (server count) |
| System | Settings | 35 | cog-6-tooth | `/settings` | none | same |
| System | Seeds | 36 | circle-stack | `/seeds` | none | same |

Hidden pages (no nav item): ExerciseDetails, PatientDetail, PlanDetails, SubscriptionPlansViewMode, TherapistDetails, plus blog create/edit pages. There is no LogBull or other custom NavigationItem in main's provider, so the "LogBull logs link" from the brief does not exist on main.

Two icons are reused for different items: `rectangle-stack` (Exercises and Subscription Plans) and `circle-stack` (Storage and Seeds). Errors and Storage share sort 31; Leads and Templates share sort 12 but sit in different groups.

## 12. Auth and SPA mount (branch)

| Step | Where | Behaviour |
|---|---|---|
| Route group | `routes/panels.php:25-29,39` | `PanelRedirectToLogin:admin` + `EnsureUserIsAdmin`, prefix `admin-dashboard` |
| Guest | `PanelRedirectToLogin.php:26-44` | redirect `/login`; GET stores intended URL; idle-expiry flash via shadow `AuthSession` row |
| Wrong role | `PanelRedirectToLogin.php:65-86` | sent to their own panel home (`LoginResponse::redirectPathForUser`), else 403 |
| Suspended admin | `PanelRedirectToLogin.php:111-138` | `/login` with message |
| Role check | `EnsureUserIsAdmin.php:22-31` | 403 + warning log |
| API | `routes/api.php:132-134` | `api/admin/*` behind `EnsureUserIsAdmin` (and the api auth group above it) |
| Last seen | `bootstrap/app.php:93,103` | `RecordUserLastSeen` global (main had it in the admin authMiddleware) |
| Session | `config/session.php:35` | `SESSION_LIFETIME` default 120 min, `expire_on_close` false |
| Maintenance | `MaintenanceModeLoginService.php:15-27`, `FortifyServiceProvider.php:85-91`, `LoginResponse.php:97-113` | while on, only `config('maintenance.super_admin_emails')` can log in; login page shows notice; no in-panel banner |
| Logout | `routes/panels.php:47` | POST `/admin-dashboard/logout` → Fortify `destroy` |
| SPA document | `SpaController.php:40-65` | panel from route default; `portal: admin`, `theme: PortalTheme::for('admin', user)`, entries `styles/admin.css` + `main.tsx` |
| Router | `resources/js/spa/router.tsx:86-131` | `AdminShell` under `/admin-dashboard`, children 94-126; `guards.tsx:18` |
| Locale / dir | `ApplyLocaleFromCookie.php:28-34`, `ResolvePublicLocale.php:62-72` | admins always get `PublicLocale::DEFAULT` (en) and LTR, whatever `tl_locale` says. Main's equivalent UNVERIFIED |

Main's maintenance banner text ("Only admins can use TheraLink") conflicts with the branch login gate (only listed super admin emails can log in). Which one is the intended rule is an open question.

## 13. Strings

- Main has **no** `lang/*/admin.php`. Admin copy is hard coded in about 126 Blade views and about 210 `->label()`/`__()` calls across 40 PHP files.
- The branch already moved admin copy into `lang/en/admin.php` (36 groups, 1,756 leaves), exported to `resources/js/generated/i18n/en/admin.json` by `php artisan i18n:export` (`I18nExportCommand.php` → `TranslationJsonExporter`).
- **Arabic keys are required.** The exporter throws "Lang groups differ" if `lang/ar/admin.php` is missing (`TranslationJsonExporter.php:100-101`), and `tests/Feature/I18n/I18nExportCommandTest.php:73-93` ("en and ar have the same keys in every group") fails on any admin key missing from `ar`.
- Today's practice: `lang/ar/admin.php` is a key-for-key **English mirror** (same keys, English values), so no Arabic is written. 38 lines in it do contain Arabic (toasts in billing, blog categories, blog posts, case briefs, exercise import, patients, settings, Whish Pay; e.g. `:330`, `:377-382`, `:471-479`, `:901-908`, `:1479-1484`, `:1767`). Admins never see them because the admin locale is always `en`, so they are dead text.
- Nav labels are PHP literals in `SpaShellBuilder.php:277-300` (not in the lang file), same as main. The account footer uses the shared `portal` group.
