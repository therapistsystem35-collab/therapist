# Physio panel language switch: recon

Branch `work/from-play`, read on 2026-11-20. Read-only. `main` was read from a `git archive` copy, never checked out.

## Verdict

**Blocked by hard rule 3.** The physio panel cannot change language without a backend change.

- The `tl_locale` cookie can already be *written* through existing endpoints. Nothing on the panel routes or `/api` ever *reads* it.
- The panel locale is fixed at deploy time by `APP_LOCALE` (default `en`).
- `SpaController` hard-codes `dir: 'ltr'` for every panel document.

A client-only switch would be faked: the next request or reload goes back to English, and every server-translated API string stays English. Phase 2 is therefore not started. Section 10 lists the smallest backend changes that would unblock it, for you to decide on.

---

## 1. How locale works today, end to end

Supported locales are `en` and `ar` (`app/Support/Localization/PublicLocale.php:16`). The default is `en` (`:13`).

**Sources that exist:**

| Source | Where | Notes |
|---|---|---|
| URL prefix `/{en\|ar}/…` | `routes/site.php:27-29`, `routes/blog.php:34-36`, `SetPublicLocale.php:18-24` | Wins over the cookie and overwrites it. An invalid value returns 404. |
| `?lang=en\|ar` | `BookingPublicPage.php:30-32` | Booking pages only. Wins over the cookie and writes it. |
| `tl_locale` cookie | `PublicLocale.php:11`, read at `:32-43`, written via `cookieAttributes()` `:46-59` | 1 year, path `/`, SameSite Lax, not httpOnly, secure in production. **Encrypted by `EncryptCookies`** (no `except` anywhere; confirmed with `curl -D - localhost:8080/ar/home`, the value is an `eyJpdiI6…` blob). Logout does not clear it. |
| `config('app.locale')` | `config/app.php:93`, `env('APP_LOCALE','en')` | `.env` does not set it, so it is `en`. |

**Sources that do not exist:** a session key, a `users` column (`User.php` fillable and casts have none, and no migration adds one), and Accept-Language on this branch. `main` reads Accept-Language only in `AppointmentLinkController`.

**Which source wins, by route group:**

- **Public site and blog, locale-less URL** (`ResolvePublicLocale.php:30-41`): cookie, then `en`. Then a 302 to `/{locale}/…`.
- **Public site and blog, prefixed URL** (`SetPublicLocale`): the URL wins, then the cookie is rewritten.
- **Booking** (`BookingPublicPage`): `?lang`, then cookie, then `en`.
- **Login and auth documents** (`SpaController::authDocument` `:267-281`): the server always sends `lang: 'en'`. The client then tries to read the cookie (§2).
- **Panel SPA shell** (`routes/panels.php:25-37`, `SpaController::__invoke` `:48-50`): only `APP_LOCALE`. There is no locale middleware, and `ResolvePublicLocale` explicitly skips `*-dashboard` paths (`:47`, `:62-72`).
- **`/api`** (`routes/api.php:121`, `bootstrap/app.php:83-87`): only `APP_LOCALE`. There is no locale middleware.

## 2. Existing language switches

| Surface | Control | Request | Stores | Survives logout | New device |
|---|---|---|---|---|---|
| Public site (React, this branch) | `resources/js/site/components/layout/LocaleSwitcher.tsx:14-42`: ghost `Button` sm + `GlobeIcon`, dropdown | `window.location.assign('/{ar\|en}/…')`, a full GET. URLs from `SiteChromeResource.php:37-45`, which keeps the route and query. | `tl_locale` cookie, set by `SetPublicLocale.php:28-39` | Yes (browser cookie) | No, starts at `en` |
| Public site (`main`, Blade) | `partials/public-locale-switcher.blade.php:18-53`, plain `<a href>` | Same GET `/{locale}/…` | Same cookie | Yes | No |
| Booking pages | `resources/js/spa/shells/BookingLayout.tsx:11-25, 130-141` | Full GET with `?lang=xx`. Form state is kept in sessionStorage across the reload (`DetailsScreen.tsx:113,118`). | Same cookie (`BookingPublicPage.php:38-44`) | Yes | No |
| Login page | None. `AuthLocale.tsx:6-9` only *reads* the cookie. | none | none | n/a | n/a |
| Patient panel (React) | **None** | none | none | n/a | n/a |
| Admin panel (React) | **None**. The admin shell has no top bar (`AdminShell.tsx:18`, `header="none"`). | none | none | n/a | n/a |
| Physio panel (Filament, `main`) | **None**. The user menu has account, settings and logout only (`PhysioPanelProvider.php:72-95`). | none | none | n/a | n/a |
| Patient and Admin Filament panels (`main`) | **None**. No `userMenuItems`, no locale middleware, no plugin (`composer.json` has no language-switch package). | none | none | n/a | n/a |

None of the existing mechanisms follows the user to a new device, because nothing is stored on the account.

**Login bug found on the way:** the cookie is encrypted, so `AuthLocale.tsx:7-8` compares an encrypted blob with `'ar'`. It can never match, and the login page always falls back to English. `LoginPage.test.tsx:311-318` passes only because it writes a raw `tl_locale=ar` itself. This is out of scope here, but it matters if Phase 2 reads the cookie on the client.

## 3. How the React SPA gets its locale

- **Host document:** `resources/js/documents/document.html`, filled by `app/Core/Spa/SpaDocument.php`. There is no Blade. `<html lang dir>` comes from `SpaDocument::htmlAttributes()` (`:101-113`). The bootstrap JSON `#app-bootstrap` (`:63-67`) becomes `window.__theralinkSpa` in `documents/boot.ts:34,40`.
- **Panels:** `lang = app()->getLocale()` (always `en`), `dir: 'ltr'` hard-coded (`SpaController.php:49-50`). `spaConfig()` (`:287-295`) has no `locale` or `dir` key. Booking does send them (`:215-216`).
- **Boot:** `resources/js/spa/main.tsx:37`, `locale = normalizeLocale(config.locale ?? document.documentElement.lang)`. This is read once. It preloads the groups and renders `<I18nProvider locale dir catalog>` once (`:40-51`).
- **`useT`:** `lib/i18n/I18nProvider.tsx:73-75`. `useLocale()` is at `:77-81`. `t()` and `tChoice()` for non-hook code read a module-global translator set during render (`I18nProvider.tsx:68`, `lib/i18n/t.ts:3-17`). There is no setter (`setLocale` / `changeLanguage`) anywhere.
- **Catalog loading** (`lib/i18n/messages.ts`): `kit.json` for **both** locales is bundled eagerly (`:11`). `portal`, `account`, `physio`, `patient`, `admin` and the others are dynamic `import()` chunks per locale, loaded on demand (`:13-14`, `:35-48`). Generated by `npm run i18n:build`, which runs `php artisan i18n:export` (`I18nExportCommand.php`) from `lang/{en,ar}/*.php` into the git-ignored `resources/js/generated/i18n/`.
- **`lang` and `dir` on `<html>`:** set by the server only. The one client writer is `components/auth/useAuthDocument.ts:21-24`, auth pages, ar only.

## 4. Could the SPA switch live, without a reload?

**No. Even with a backend fix, a full reload is the safe path.** Things that would go stale or break on a live swap:

1. `I18nProvider.tsx:41`: groups are initialised once, and `load` skips groups already present (`:47`). A new locale prop keeps the old strings.
2. `main.tsx` reads the locale once. There is no reactive store.
3. Non-hook `t()` callers (toasts in `lib/api/queryClient.ts:17,24`, `case/session/sessionFormat.ts:5`, …) hold whatever the last render set.
4. Code that reads `document.documentElement.lang` at call time: `canvas/calendar/Calendar.tsx:36`, `appointments/agendaModel.ts:25`, `appointments/periodLabel.ts:5`, `SectionNav.tsx:76`. Tailwind `rtl:` variants need `dir` on an ancestor.
5. FullCalendar options and `scrollTime` are init-only (`Calendar.tsx:85-114,141-148,163`). No `locale` or `direction` is passed today at all, so FullCalendar's built-in text stays English and LTR in either language.
6. Memos keyed on locale with lint disabled: `CaseOverviewTab.tsx:93-94`.
7. The React Query cache has no locale in its keys (`queryKeys.ts`) and no persister. Server-translated payloads such as `CalendarFeedResource.php:45-52` labels, `BookingPortalCopy.php`, and `PhysioCalendarController.php:275` would need a full reset.
8. The axios client (`lib/api/client.ts:10-18`) sends no `Accept-Language` or locale header, and the server reads none.
9. No SSR or prerender affects the SPA (`main.tsx` uses `createRoot`). Prerender is for the public site's error pages only (`renderer/prerender.ts:7-10`). That is not a risk.

Hardcoded formatting that ignores the locale either way: `lib/format.ts:5` (en-US), `SubjectiveInfoPage.tsx:106` (en-US), `ExerciseDetailsPage.tsx:396`, and `components/ui/calendar.tsx:42,198`.

## 5. Shell top bar

- **Physio chrome:** `resources/js/spa/shells/PhysioShell.tsx`. The sparkle button is **"Daily briefing"** (`:50-52`): `<Button variant="ghost" size="sm" iconOnly aria-label title onClick={openDailyBriefing} icon={<Icon icon={SparklesIcon} />}>`. It is passed as `headerEnd`. `accountBefore={<ThemeSelector panel="physio" />}` is at `:53`.
- **Header:** `resources/js/spa/shells/shared/AppShell.tsx`.
  - Full header `:160-183`: `flex … gap-2 border-b px-page-gutter py-3`, becoming `md:grid md:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]` when search is shown.
  - End cluster `:178-181`: `<div className="flex shrink-0 items-center justify-end gap-2">{headerEnd}<AccountMenu/></div>`. The new button goes inside the `headerEnd` fragment, after the sparkle.
  - Compact header `:147-159` (used on templates/create, `PhysioShell.tsx:31`) renders **no** `headerEnd`, so the button would not show there.
- **Below 768:** a single non-wrapping flex row. The breadcrumbs truncate. Search stays visible (`PanelPageSearch.tsx:61`, `min-w-0 md:w-72 lg:w-80`). Breakpoints are Tailwind defaults.
- **Height:** about 57px everywhere (py-3 + 32px `icon-sm` button + border). This is derived from the classes, not measured.
- **Icon button:** `components/common/Button.tsx`. With `iconOnly` + `size="sm"` it renders `icon-sm` = `size-8` (32px) (`:54-55`). Children become `sr-only` text (`:116`). The focus ring comes from `ui/button.tsx:7`. The header buttons use `title`, not the `Tooltip` component (`common/Tooltip.tsx:7-18`, which needs a ref-forwarding child). `ToolbarIconButton.tsx:39-82` wraps Tooltip and goes to 44px below `lg`, but it is not used in the header.
- **Touch target:** 32px today. The spec's 44×44 is larger than the sparkle button, and "same size as sparkle" conflicts with it. Resolving that needs a decision, see §9.
- **Icons:** Lucide via a named barrel (`components/common/icons/index.ts`). `GlobeIcon` is exported (`:67`). There is no `LanguagesIcon`. `Icon` takes `mirrored` for directional glyphs.

## 6. Existing language item in the avatar menu or Settings

None, on any branch checked (`work/from-play`, `main`; `dev`, `play`, `booking-appointment` and `feat/react-frontend` by grep).

- `AccountMenu.tsx:24-41` holds the ThemeSelector radio group and Sign out.
- The physio Settings page (`pages/physio/Settings.tsx`, `settings/**`) has no language field. The same is true of the Filament Settings page and profile tabs on `main`.
- The case-brief sheet on `main` has an EN | العربية tab, but that is AI-brief content language held in Alpine state, not the UI language.

Reusable copy already exists in the eager `kit` group: `kit.locale_menu` (Language / اللغة), `kit.locale_en` (English), `kit.locale_ar` (العربية), in `lang/{en,ar}/kit.php:52-54`.

## 7. API support for saving the choice

| Need | Status |
|---|---|
| Write `tl_locale` | **Supported, client side only**: a credentialed `fetch('/ar/home')` gets back a `Set-Cookie` from `SetPublicLocale`. That is an existing endpoint used for a side effect, which is a hack. |
| Panel document renders in the chosen locale | **Not supported without backend change**: there is no locale middleware on `routes/panels.php`, and `dir: 'ltr'` is hard-coded at `SpaController.php:50`. |
| API responses in the chosen locale | **Not supported without backend change**: there is no locale middleware on `/api`, and no header or parameter is read. |
| Save per user (survives a new device) | **Not supported without backend change**: there is no `users` column, and `/api/me` and `PUT /api/physio/settings/profile` (`UpdateOwnProfileRules.php:22-30`) accept no locale. |

Side effect of the same gap: `PatientBookingController.php:101` saves `booking_requests.locale` from `app()->getLocale()`, so it is always `en` on `/api`.

## 8. Tests that pin the top bar or locale bootstrap

- `shells/PhysioShell.test.tsx:94-141`: the Daily briefing button, the full header containing Search, Daily briefing and Account menu, the theme living in the account menu (`:120` asserts there is no "Colored" in `[data-shell-header]`), and sign out.
- `shells/shared/AppShell.test.tsx:23-94`: full and compact header controls, the shared `px-page-gutter`, and sidebar `data-side="right"` under `locale: 'ar'`.
- `shells/PatientShell.test.tsx`, `shells/AdminShell.test.tsx:31` (no header), `shells/physio/GlobalPopups.test.tsx`.
- `lib/i18n/I18nProvider.test.tsx:39-54`: ar gives `rtl`, unknown gives `en`/`ltr`. `lib/i18n/messages.test.ts`.
- `pages/auth/LoginPage.test.tsx:311-318`: raw-cookie Arabic login. This masks the bug in §2.
- PHP: `tests/Unit/Core/Spa/SpaDocumentTest.php:65` asserts `<html lang="en" dir="ltr" data-portal="physio" …>`. This test would change with any backend fix.
- PHP guards: `TranslationSourceGuardTest.php` (every `t()` key exists in en and ar, same key sets), `SpaIconImportGuardTest.php` (named barrel exports, no hand SVG), `LogicalDirectionClassGuardTest.php`, `ShellSidebarGuardTest.php`.
- Public and booking cookie tests: `PublicBookingFlowTest.php:40-54`, `BlogArabicToggleTest.php:52`. There is no panel locale test.
- No `tests/Browser` directory in this checkout.

## 9. Risks and open questions

1. **Arabic physio copy is not complete.** `lang/ar/physio.php` has 2480 keys. 641 are identical to English and 1843 contain Arabic script. `resources/lang-parts/ar/physio/shell.php` has 44 of 111 keys in Arabic, and the sparkle label `daily_briefing` is still "Daily briefing". The `portal` and `kit` groups were not measured. Switching to Arabic today would show a mixed UI.
2. **RTL has never run end to end in the panel.** The server sends `dir="ltr"`, so the existing "Arabic layout" has been seen only in unit tests that pass `locale: 'ar'`, never in a real document. Expect findings: FullCalendar LTR and English, en-US formatters, SectionNav reading `[dir]`.
3. **"Same size as sparkle" conflicts with the 44×44 touch target.** The sparkle is 32px. Pick one: 32px to match, or 44px below `lg` like `ToolbarIconButton`.
4. **Compact header** (templates/create) has no `headerEnd`, so the switch would be missing there. Adding it changes the shell layout, which rule 5 forbids.
5. **Unsaved-changes warning:** there is no shared guard. `useBlocker` (MedicalHistory, CaseDetail via `caseUnsaved.ts`) only catches router navigation. A reload-based switch triggers only the browser's native `beforeunload` prompt, and only on MedicalHistory, CaseDetail and TemplateEditor. Running the in-app dialog before a reload needs a small new hook in the SPA.
6. **Encrypted cookie:** any client-side read of `tl_locale` is impossible as things stand. The login page already shows this bug.
7. **Cross-surface coupling:** if the panel follows `tl_locale`, then switching on the public site also switches the panel, and the reverse. That matches "the same rule as the rest of the system", but confirm it is wanted.

## 10. Options to unblock (needs your decision, nothing done)

Smallest change first:

- **A. Cookie only (same mechanism as public and booking).**
  1. A middleware on the panel groups in `routes/panels.php` and on the `/api` group that calls `App::setLocale(PublicLocale::fromCookie($request))`.
  2. `SpaController.php:50` uses `dir` from the locale instead of `'ltr'`.
  3. Optional: a tiny `PUT /locale` (or reuse of the `?lang=` pattern on panel GETs) that queues `tl_locale`, instead of the `fetch('/ar/home')` side effect.

  The switch then does a full reload of the current URL. It survives refresh and logout, and is shared with the public site and login. It does **not** follow the therapist to a new device.
- **B. A + per-user column.** Add `users.locale` (migration), make it writable through the existing `PUT /api/physio/settings/profile` rules, and have the middleware use the user's locale, then the cookie, then the default. This survives a new device. It is a larger backend change and touches the frozen model, migration and request rules.
- Fix `AuthLocale.tsx` either way: read the locale from the server document instead of `document.cookie`, or exclude `tl_locale` from encryption.

Recommendation: **A**. It is the existing mechanism, a two-file backend change plus `SpaDocumentTest`. The frontend part of Phase 2 stays as specified, using the reload path.
