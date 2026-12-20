# Admin panel UI/UX: Phase 1 recon

Branch `work/from-play`, Nov 21, 2026. This is the read-only recon for `claude/admin-ui-ux-polish` (Phase 3 of the admin React conversion). No code was changed.

**How it was done**
- **Code:** read with static search. Every claim has a `file:line`.
- **Rendered screens:** every admin page against the dev DB through Playwright, at 375, 768 and 1440, in English and with an Arabic `tl_locale` cookie. All non-GET `/api` requests were blocked, so no data changed.
- **Login:** a fresh admin session was minted in tinker. Only a Redis session was written.
- **Screenshots and DOM metrics:** `docs/najdi/audits/admin-ui-ux-screens/before/`. That folder is gitignored by its own `.gitignore`, so the images stay out of commits. Delete them after Phase 2 verification.

## Summary

1. **One root cause for the Arabic and RTL leaks** (section 1). On the document request, the server's admin-to-English override never sees the admin user. It runs before the session starts, so the admin gets the cookie locale. The SPA then seeds its locale, direction, numerals, sidebar side and string bundles from that value.
   - **Fix:** a single lock in `resources/js/documents/boot.ts` for `portal === 'admin'`. It removes every Arabic string, the Arabic-Indic digits and the mirrored shell, and needs no backend change.
   - **Left over:** about 11 bare `.toLocaleString()` calls, and the server-formatted labels.
2. **The Arabic strings come from the shared `kit` and `portal` lang groups, not from physio** (section 2). Physio is never loaded on the admin. That is why `physio.exercises.exercise_actions` renders as a raw key.
3. **Every off-scale value comes from shared components that Physio and Patient also use** (section 3): the 12.48px label, the 32px icon buttons, the 18px switches, the 18px empty-state titles and the 4px checkbox radius. The admin pages themselves contain no raw style classes. So every fix in Phase 2 is an admin variant or an admin-scoped token, never an in-place restyle.
4. **Most dates, money and storage strings are built by the server** (section 4). One date format is only possible where the payload carries a raw value. The rest are listed as *needs backend*.
5. **The 768 layout breaks on almost every list page** (section 6). The expanded sidebar leaves about 450px, and tables clip names and row actions with no scroll cue. This shell-level problem was not in the original findings.
6. **Nine actions change data with one click and no confirm** (section 7):
   - the therapist account switch (on the list and on the detail page);
   - the patient account switch;
   - the blog category checkbox;
   - the expense category deactivate button;
   - resend activation;
   - the live Whish checkout;
   - the password changes;
   - the export queueing.

   Seeds, Clear all and Wipe all have a confirm, but no typed word.
7. **About 200 test assertions pin copy and controls that will change** (section 8). They are updated page by page, and every change is listed.

Contents:
1. Locale lock
2. Arabic strings and shared components
3. Component inventory
4. Formatters
5. Status values
6. ui-review per page
7. Destructive actions
8. Tests that pin markup
9. Risks and open questions
10. Therapist Details design spec


## 1. Why the admin shell follows the locale cookie

There are two separate causes.

1. **Server.** The document's `lang`/`dir` and the SPA's `spa.locale`/`spa.dir` come from `app()->getLocale()`. The admin override in `ApplyLocaleFromCookie` never sees the admin user on the web document request, so the cookie wins.
2. **Client.** The sidebar side and every formatter read the React `I18nProvider`'s locale, dir and numerals, which are seeded from the server. Some formatters also read `document.documentElement.lang` at call time. Changing `dir` on `<html>` by hand changes none of them.

**Reproduced (Nov 21):** `curl` of `/admin-dashboard` with a real admin session:
- with `tl_locale=ar`, the server returns `<html lang="ar" dir="rtl" data-portal="admin">`;
- without the cookie, it returns `lang="en" dir="ltr"`.

So the server-side admin override does not take effect on the document request.

### 1.1 Where `lang` and `dir` are set

**Server**
- `app/Http/Middleware/ApplyLocaleFromCookie.php:28-34`: `$user = $request->user() ?? $request->user('sanctum')`. Admins get `PublicLocale::DEFAULT` (line 33). Everyone else gets the cookie (line 31).
- `app/Support/Localization/PublicLocale.php:13` sets DEFAULT to `en`. `:32-43` holds `fromCookie`, which reads `tl_locale`.
- `bootstrap/app.php:75-79` puts the middleware in the priority list right after `EncryptCookies`. It is also appended to the web group at `:96-98`.
- `app/Http/Controllers/Spa/SpaController.php:50-66` sets `lang` (`:51`) and `dir` (`:52`) from `app()->getLocale()`, and `spa.locale`/`spa.dir` at `:60-61`.
- `app/Core/Render/Support/LocaleDirection.php:9-12` maps `ar` to `rtl`.
- `app/Core/Spa/SpaDocument.php:54-68` builds the `app-bootstrap` JSON. `htmlAttributes` (`:100-112`) emits `lang`, `dir`, `data-portal` and `data-theme`.
- `resources/js/documents/document.html:2` holds `<html <!--app-html-attrs-->>`, and `:6` holds `<script id="app-bootstrap">`.

**Likely server root cause** (inferred from code, matches the curl result):
- The priority list puts `ApplyLocaleFromCookie` after `EncryptCookies` but **before `StartSession`**. `SortedMiddleware` enforces that order.
- `SessionGuard::user()` then reads a session that has not started yet and returns null. Only a remember-me cookie would resolve the user.
- So the admin falls into the "guest" branch and gets the cookie locale.
- Therapists and patients go through the same path. For them the cookie is the intended locale, so nobody noticed.
- `tests/Feature/I18n/PanelLocaleTest.php:76-77` uses `actingAs`, which skips this path, so the test passes.
- The note in `docs/najdi/audits/admin-panel-react-recon.md:204` says the admin is forced to `en`. It is stale.

**Client**
- `resources/js/documents/boot.ts:33-40` reads `#app-bootstrap` and `portal`, then sets `window.__theralinkSpa = data.spa`. It never touches `<html lang/dir>`.
- `resources/js/spa/lib/spaConfig.ts:58-59` declares `locale` and `dir`. The accessor is at `:69-78`.
- `resources/js/spa/main.tsx:37`: `locale = normalizeLocale(config.locale ?? document.documentElement.lang)`.
- `main.tsx:45` passes `dir={config.dir}` and `numerals` to `I18nProvider`. Numerals are `latn` only for physio, so the admin gets the default `arab`.
- `resources/js/spa/lib/i18n/I18nProvider.tsx`:
  - `:35` sets the numerals default to `arab`;
  - `:66` sets `dir ?? directionOf(locale)`;
  - `:74-75` push the translator and numerals into the module state in `t.ts`.
- `resources/js/spa/components/auth/useAuthDocument.ts:21-24` writes `<html lang/dir>`. It runs on the login page only and is the one client-side precedent.

### 1.2 Where admin strings resolve

- Pages call the module-level `t()` from `resources/js/spa/lib/i18n/t.ts:26-32`. It reads the translator set at `I18nProvider.tsx:74`.
- `lib/i18n/messages.ts:16-23` (`documentGroups`) loads `portal` and `account`, plus `admin` for the admin panel. `kit` loads eagerly (`:11`). The admin loads no physio group, so the shared chrome strings come from `kit`, `portal` and `account`, which all have Arabic.
- The locale is chosen at `main.tsx:37` from `config.locale`. The bundle path `generated/i18n/${locale}/${group}.json` is built at `messages.ts:25-27`.
- Sources are `lang/en/admin.php` and `lang/ar/admin.php`; `resources/lang-parts` is physio only. Bundles are produced by `php artisan i18n:export` (`app/Console/Commands/I18nExportCommand.php`) into `resources/js/generated/i18n`, which is gitignored.
- **Digits:** `lib/i18n/translator.ts:70-82` (`isNumeric` and `makeReplacements`) turns numeric replacement values into Arabic-Indic digits when the locale is `ar` and numerals are `arab`. This produces "٥٦ active": `Dashboard.tsx:192` passes `"56"` into `t()`.

### 1.3 Where formatters take their locale

| Formatter | file:line | Locale source |
|---|---|---|
| `intlLocale` and its date helpers (`formatDay`, `formatDayMonthYear`, `formatMonthDay`, `formatMonthYear`, `formatClockLabel`, server-label helpers, `formatPercent`) | `lib/dates/format.ts:26-32`, callers `:44-180` | Locale passed in. `en` gives `en-US`; `ar` gives `ar-u-nu-arab` or `ar-u-nu-latn` from the active numerals. |
| `formatNumber` (pagination footer) | `lib/format.ts:8-11`, used at `components/common/Pagination.tsx:117-137` | `document.documentElement.lang` at call time |
| `formatCount` | `components/common/RecordTable.tsx:376-378` | `useLocale()` (`:405`) |
| `useCount` | `components/common/FilesBrowser.tsx:14-16` | `useLocale()` |
| Chart locale and RTL tooltip | `components/common/canvas/charts/ChartJs.tsx:30-42, :71` | `useLocale()` |
| Calendar | `components/ui/calendar.tsx:32-51` | `useLocale()` plus date-fns `ar` |
| DatePicker | `components/common/DatePicker.tsx:68, :103` | `formatDay` in `ar`, otherwise date-fns `PP` |
| Document-lang readers (physio paths, same trap) | `components/common/appointments/agendaModel.ts:28`, `canvas/calendar/Calendar.tsx:41`, `pages/physio/appointments/periodLabel.ts:7` | `document.documentElement.lang` |
| Admin hard-coded `en-US` | `pages/admin/analyticsFormat.ts:5-16`, `Dashboard.tsx:55-57`, `SystemActivity.tsx:480`, `AiUsage.tsx:22`, `Leads`, `Storage`, `CaseBriefLimits`, `CompanyExpenses`, `ContactSubmissions`, `TherapistPlanFields.tsx:72`, `lib/format/statementAmount.ts:13` | Fixed `en-US` |
| Admin bare `.toLocaleString()` | `Billing.tsx:124-133`, `Patients.tsx:286-289`, `Therapists.tsx:120-122`, `TherapistDetails.tsx:148`, `therapistDetails/QuotaPanel.tsx:78-109`, `PlanDetails.tsx:152`, `PlanFormFields.tsx:58-100`, `SubscriptionPlans.tsx:110,169`, `SubscriptionPlansViewMode.tsx:82-84`, `ExerciseLibraryImport.tsx:189`, `shared/exercises/ExercisesPage.tsx:183-226` | **Browser default locale.** The lock does not cover these. |

There is no client relative-time formatter: no `Intl.RelativeTimeFormat` and no `formatDistance`. "1 month ago" and "seconds ago 7" are server-formatted strings, for example `lib/api/admin/patients.ts:113`.

### 1.4 Why the sidebar follows the locale and not `dir`

- `components/common/layout/Sidebar.tsx:137-143`: `const { dir } = useLocale(); <SidebarRoot side={dir === 'rtl' ? 'right' : 'left'}>`. This reads the provider's dir, which comes from `config.dir`, not from `document.dir`.
- `components/ui/sidebar.tsx`: `:151` is the default `side="left"`, `:210` is `data-side`, and `:228-235` place it with `right-0` or `left-0`.
- Tailwind `rtl:` utilities, by contrast, do follow `<html dir>` (`Sidebar.tsx:204`, `RecordTable.tsx:164-166`). That is why a manual `dir="ltr"` gives a half-fixed screen: the table un-mirrors, but the sidebar stays on the right and overlays the content.
- The sidebar nav labels are English literals from the server (`app/Core/Spa/SpaShellBuilder.php:241-285`). The leaks are in the shell chrome (logout, "More", pagination), not in the nav items.

### 1.5 Single lock point

Lock it in **`resources/js/documents/boot.ts`**, right after `portal` is read (`:35`) and before `window.__theralinkSpa = data.spa` (`:40`). When `portal === 'admin'`:
- set `data.spa.locale = 'en'` and `data.spa.dir = 'ltr'`;
- set `document.documentElement.lang = 'en'` and `.dir = 'ltr'`.

Why here:
- It is the inline head script, so it runs before paint and before the bundle.
- Every reader follows it with no change at the call site: `spaConfig()`, `main.tsx:37/45`, the provider locale and dir, the `messages.ts` bundle choice (en), `intlLocale` (`en-US`), `formatNumber`, the html-lang readers, `Sidebar.tsx:138` and the `rtl:` utilities.
- Arabic-Indic digits stop, because `translator.ts:79` only converts for `ar`.
- Physio and Patient never take that branch.

The lock does **not** cover:
1. **Bare `.toLocaleString()` calls** (table above). They read the browser locale and are replaced by the shared formatters in Part B.11.
2. **Server-formatted strings in API payloads**, such as relative times and labels. Rendered Arabic in them is not fixed by the SPA lock. The proper server fix is to run `ApplyLocaleFromCookie` after `StartSession` in `bootstrap/app.php:75-79`. That is backend and frozen: listed under *needs backend* in section 9.

## 2. Arabic strings and shared components that reach the admin

### Groups the admin loads (root cause for items 1 and 4)

Paths: S = resources/js/spa, L = lang

| Group | Loaded on /admin-dashboard | Arabic in source | Where it is read on admin |
|---|---|---|---|
| kit (lang/{en,ar}/kit.php) | Always: eager entry bundle, `kitCatalog` at resources/js/spa/lib/i18n/messages.ts:11, 29-33 and I18nProvider.tsx:46 | Yes: lang/ar/kit.php | components/common and components/ui (the shared kit) |
| portal (lang/{en,ar}/portal.php) | Always: messages.ts:17 | Yes: lang/ar/portal.php | shells/shared, pages/shared/NotificationsPage.tsx, pages/shared/exercises |
| account | Always: messages.ts:17 | Yes | No admin-reached `account.*` key found |
| admin | Yes: messages.ts:18-19 | English mirror: lang/ar/admin.php (e.g. :870 `'exercises' => 'Exercises'`) | pages/admin |
| physio | NO. messages.ts:18 adds it only for panel physio or patient. Pinned by resources/js/spa/lib/i18n/messages.test.ts:7 (`['portal','account','admin']`). No admin page calls `useTranslationGroups` (only booking/BookingFlow.tsx:105 and _dev/SiteKit.tsx:52 do). | Yes | Not loaded, so physio.* renders the raw key, not Arabic |
| common | Does not exist (no common.* key anywhere in spa). The "common" group in the request is `kit`. | - | - |

Correction to the premise: the Arabic leaks come from `kit` and `portal`, which every page loads. `physio` is not loaded on admin at all.

### 1. Leaks

| Leak | Component file:line | Key | Lang file:line (en / ar) |
|---|---|---|---|
| Sidebar "تسجيل الخروج" (logout) | resources/js/spa/shells/shared/SidebarAccountFooter.tsx:29 (rendered by AppShell.tsx:181; AdminShell.tsx:24) | portal.shells_shared_sidebar_account_footer.sign_out | lang/en/portal.php:105 / lang/ar/portal.php:106 |
| Mobile nav "المزيد" (tab button) | resources/js/spa/shells/shared/MobileNav.tsx:81 (AppShell.tsx:254, admin passes mobile="more") | portal.shells_shared_mobile_nav.more | en portal.php:97 / ar portal.php:98 |
| Mobile "more" drawer title | MobileNav.tsx:115 (non-physio drawer) | portal.shells_shared_mobile_nav.more | en 97 / ar 98 |
| Mobile drawer sign-out (same mechanism) | MobileNav.tsx:133 | portal.shells_shared_mobile_nav.sign_out | en portal.php:98 / ar portal.php:99 |
| Pagination "السابق" / "التالي" | resources/js/spa/components/common/Pagination.tsx:109 (StepButton). aria-labels at :89, :104 | kit.pagination.previous / kit.pagination.next (aria: kit.pagination.go_previous / go_next) | en lang/en/kit.php:56-57 (aria 58-59) / ar lang/ar/kit.php:56-57 (aria 58-59) |
| Pagination "عرض ١–١٠ من ١٨" | Pagination.tsx:117 (Summary, also :232) | kit.app.common_pagination.showing and kit.app.common_pagination.of | en kit.php:99-100 / ar kit.php:99-100 |
| Pagination "صفحة 1 من 2" | Pagination.tsx:137 (PageOf), :233, :236 | kit.app.common_pagination.page and kit.app.common_pagination.of_2 | en kit.php:101-102 / ar kit.php:101-102 |
| Visible "…" in the pager | Not translated text. Ellipsis pager item at Pagination.tsx:178, :197 (ui/pagination.tsx:104-116); the " · " separator is at Pagination.tsx:233. The only key is sr-only. | kit.app.ui_pagination.more_pages (sr-only) | en kit.php:133 / ar kit.php:133 |
| Row menu "مزيد من الإجراءات لـ :name" | resources/js/spa/components/common/RowActions.tsx:129 | kit.row_actions.more_for | en kit.php:247 / ar kit.php:247 |
| Dialog "إغلاق" (X button, sr-only) | resources/js/spa/components/ui/dialog.tsx:78 (used by modal/FormModal.tsx:2) | kit.app.ui_dialog.close | en kit.php:125 / ar kit.php:125 |
| Dialog "إغلاق" (close button) | resources/js/spa/components/common/modal/FormModal.tsx:277 (ModalCloseButton), :280 | kit.close | en kit.php:19 / ar kit.php:19 |
| Confirm dialog "إغلاق" | resources/js/spa/components/common/modal/ConfirmModal.tsx:102 | kit.close | en 19 / ar 19 |
| Drawer "إغلاق" (also sheet sr-only, ui/sheet.tsx:81 key kit.app.ui_sheet.close, en/ar kit.php:136) | resources/js/spa/components/common/Drawer.tsx:81 | kit.close | en 19 / ar 19 |
| Dialog "إلغاء" (cancel) | ConfirmModal.tsx:60 (default, rendered :112) | kit.cancel | en kit.php:20 / ar kit.php:20 |
| Form dialog "إلغاء" | modal/FormModal.tsx:171 (default, rendered :300-328) | kit.cancel | en 20 / ar 20 |
| Sticky save bar "إلغاء" | resources/js/spa/components/common/StickySaveBar.tsx:42 (admin: BlogCategories, BlogPostForm) | kit.cancel | en 20 / ar 20 |
| "إظهار كلمة المرور" (show password) | resources/js/spa/components/common/PasswordInput.tsx:65 (also hide :65, generate :54, :61) | kit.password.show | en kit.php:251 / ar kit.php:251 (hide 252, generate 253) |
| Plan card "الحالية" (current) | resources/js/spa/components/common/PricingCard.tsx:45 (admin: SubscriptionPlans.tsx:18, SubscriptionPlansViewMode.tsx:10) | kit.current | en kit.php:39 / ar kit.php:39 |
| Plan card "(غير مشمول)" (not included) | PricingCard.tsx:63 (sr-only). Same family in ComparisonTable.tsx:29 and :37 (sr-only) | kit.not_included (ComparisonTable uses kit.included / kit.excluded) | en kit.php:42 / ar kit.php:42 (included 40, excluded 41) |
| AI Usage tabs "أسبوعي / شهري / سنوي / مخصص" | PeriodPicker.tsx:16-18 (DEFAULT_PERIODS, used because admin AiUsage.tsx:180 passes no `options`; DateRangeFilter.tsx:49-52). "مخصص" from PeriodPicker.tsx:29 | kit.period_picker.weekly, .monthly, .yearly, .custom | en kit.php:151-154 / ar kit.php:151-154 |
| System Activity "مخصص" | PeriodPicker.tsx:29 (withCustom). SystemActivity.tsx:39-44 DATE_PRESETS has no custom entry, so the kit one is added; DateRangeFilter at SystemActivity.tsx:229 | kit.period_picker.custom | en kit.php:154 / ar kit.php:154 |
| Notifications page chrome (whole page at /admin-dashboard/notifications, router.tsx:126) | resources/js/spa/pages/shared/NotificationsPage.tsx: tabs :57-68; title :87, :218-221; subtitle :213; broadcast :227; search :239; type/period :244-258; custom range :272-278; empty-period alert :281; action buttons :293-302; security alerts :315-316; select-all :330-331; empty states :348-350; dialogs :364-401; detail modal :405-434; row labels :469-471 | portal.notifications_page.* (all, unread, system, activity, today, this_week, this_month, all_time, custom, notifications, subtitle_admin, ...) and portal.pages_shared_notifications_page.* (broadcast, search_notifications, type, period, from, to, clear_range, mark_read, delete, cancel, mark_all_as_read, security_alerts, select_all_notifications, no_notifications_yet, close, download, ...) | en lang/en/portal.php:55-90 and 117-155 / ar lang/ar/portal.php:56-91 and 118-156. Examples: en 57 broadcast, en 73 security_alerts, en 143 subtitle_admin; ar 58 broadcast, ar 74 security_alerts, ar 144 subtitle_admin |
| Exercises header menu raw key | resources/js/spa/pages/shared/exercises/ExercisesPage.tsx:168 (aria-label and text; admin via pages/admin/Exercises.tsx:4 `panel="admin"`) | physio.exercises.exercise_actions | en resources/lang-parts/en/physio/exercises.php:73 (spliced by lang/en/physio.php:13) / ar resources/lang-parts/ar/physio/exercises.php:73 (spliced by lang/ar/physio.php:14). Raw because physio is not loaded (see item 4). |

### 2. Shared components the admin reaches that call a non-admin group

Admin-reached means imported by pages/admin/*, by AdminShell and AppShell, or transitively by those. The list is by the importing path.

| Component file:line | Keys (group) | Reached via |
|---|---|---|
| shells/shared/SidebarAccountFooter.tsx:29 | portal.shells_shared_sidebar_account_footer.sign_out | AppShell.tsx:181 |
| shells/shared/MobileNav.tsx:63, 81, 115, 133 (88 and 107 are physio-only) | portal.shells_shared_mobile_nav.mobile_navigation, .more, .sign_out | AppShell.tsx:254 (admin mobile="more") |
| shells/shared/SidebarBrandHeader.tsx:30, 35 | portal.shared_sidebar_brand_header.thera_link_panel_label (title), portal.shells_shared_sidebar_brand_header.theralink (alt) | AppShell.tsx:174 |
| shells/shared/SidebarNavGroups.tsx:76 (ghost items only). :65 is a hardcoded tooltip, see item 5 | portal.shells_shared_sidebar_nav_groups.upgrading | AppShell.tsx:177 |
| components/common/layout/Sidebar.tsx:253 | kit.toggle_sidebar (en/ar kit.php:50) | SidebarBrandHeader toggle |
| components/ui/sidebar.tsx:195-196, 274, 286, 289 | kit.app.ui_sidebar.sidebar, .displays_the_mobile_sidebar, .toggle_sidebar (kit.php:139-141) | via layout/Sidebar.tsx |
| components/common/loading/ContentLoader.tsx:47 | kit.loading_ellipsis (kit.php:8) | AppShell.tsx:251 |
| components/common/loading/CssGate.tsx:33 | kit.loading_ellipsis | ShellFrame.tsx:4 |
| components/common/Breadcrumb.tsx and components/ui/breadcrumb.tsx:9, :97 | kit.app.ui_breadcrumb.breadcrumb (kit.php:121), .more (kit.php:122) | PageBreadcrumb.tsx, AppShell.tsx:247 |
| components/common/Pagination.tsx (lines in item 1) and components/ui/pagination.tsx:17, 76, 82, 93, 98, 116 | kit.pagination.*, kit.app.common_pagination.*, kit.app.ui_pagination.* | DataTable.tsx:199-233; admin ExerciseDetailsPage.tsx:379; NotificationsPage.tsx:357 |
| components/common/RowActions.tsx:129 | kit.row_actions.more_for | Admins, Billing, BlogPosts, CaseBriefLimits, CompanyExpenses, ContactSubmissions, Leads, Patients, PatientDetail, PlanDetails, Storage, SystemActivity, SystemErrors, Therapists, therapistDetails/QuotaPanel |
| components/common/DataTable.tsx:312, 361, 376 | kit.data_table.select_all (kit.php:63), kit.data_table.select_row (kit.php:64), kit.nothing_to_show (kit.php:35) | every admin list |
| components/common/FilterBar.tsx:128, 155, 168, 176, 189 | kit.filter_bar.more_filters (kit.php:181), .filters (182), .apply (179), .clear (180) | AiUsage, Analytics, Billing, BlogPosts, CaseBriefLimits, CompanyExpenses, Patients, Storage, SubscriptionPlans, Therapists, SystemErrors, SystemActivity, others |
| components/common/FilterSelect.tsx:40, 96 | kit.filter (kit.php:34) | every FilterSelect importer |
| components/common/DateRangeFilter.tsx:56, 61, 66, 69 (and PeriodPicker.tsx:45 `kit.app.common_period_picker.period`, kit.php:105) | kit.date_range.from (185), .to (186), .apply (187), .clear (188) | AiUsage, Analytics, CompanyExpenses, ContactSubmissions, SystemActivity, therapistDetails/ActivityPanel |
| components/common/PeriodPicker.tsx:16-18, 29 | kit.period_picker.* (kit.php:151-154) | DateRangeFilter.tsx:49 |
| components/common/SegmentedControl.tsx:44 | kit.view (kit.php:33) | SystemSettings, SubscriptionPlansViewMode, PeriodPicker |
| components/common/Tabs.tsx:215, 282 | kit.sections (kit.php:32) | Analytics.tsx:36, TherapistDetails.tsx:16 |
| components/common/List.tsx:50 | kit.unread (kit.php:37) | DataTable.tsx:9 and other list importers |
| components/common/Combobox.tsx:89-90 | kit.no_results (kit.php:26), kit.searching (kit.php:27) | Analytics, Patients, BroadcastModal, SystemActivity |
| components/common/Button.tsx:103 (and ui/spinner.tsx:10, kit.app.ui_spinner.loading kit.php:144) | kit.loading_ellipsis (kit.php:8) | every page |
| components/common/Label.tsx:18 | kit.optional (kit.php:30) | Field.tsx:5 (every admin form) |
| components/common/DatePicker.tsx:69, 132 | kit.pick_date (kit.php:44), kit.app.common_date_picker.clear (kit.php:96) | CompanyExpenses, Leads, PatientDetail, Patients, PlanDetails, TherapistAccountFields |
| components/common/FlagSearchableSelect.tsx:22, 31 | kit.select (kit.php:29), kit.search (kit.php:28) | NationalitySelect.tsx:2, PhoneCountryInput.tsx:2 |
| components/common/PhoneCountryInput.tsx:70 | kit.phone_lebanese_digits (kit.php:43) | Admins, Leads, Patients, SystemSettings, TherapistAccountFields |
| components/common/NationalitySelect.tsx:24 | kit.select_nationality (kit.php:45) | PatientDetail.tsx:5 |
| components/common/PageSkeleton.tsx:20 | kit.loading (kit.php:7) | QueryBoundary.tsx:3 and admin pages |
| components/common/ErrorState.tsx:47, 49, 61 | kit.error_state.* (kit.php:78-88) | ShellFrame, admin pages |
| components/common/PasswordInput.tsx:54, 61, 65 | kit.password.generate (kit.php:253), kit.password.hide (252), kit.password.show (251) | Admins, PatientDetail, Patients, SystemSettings, TherapistAccountFields |
| components/common/PricingCard.tsx:45, 63 | kit.current (39), kit.not_included (42) | SubscriptionPlans, SubscriptionPlansViewMode |
| components/common/ComparisonTable.tsx:29, 37 | kit.included (40), kit.excluded (41) | SubscriptionPlans.tsx:6 |
| components/common/StickySaveBar.tsx:35, 38, 42, 55 | kit.sticky_save_bar.unsaved (265), .label (263), .save (264); kit.cancel (20) | BlogCategories, BlogPostForm |
| components/common/modal/ConfirmModal.tsx:59-61, 102 | kit.confirm (18), kit.cancel (20), kit.working (17), kit.close (19) | most admin pages |
| components/common/modal/FormModal.tsx:171-172, 263, 267, 277, 280, 346-358 | kit.cancel, kit.loading_ellipsis (8), kit.app.common_modal_form_modal.about_this_form (108), kit.form_guidance (25), kit.close, kit.unsaved_title (21), .unsaved_body (22), .keep_editing (23), .discard (24) | most admin pages |
| components/ui/dialog.tsx:78, 116 | kit.app.ui_dialog.close (kit.php:125) | modal/FormModal.tsx:2 |
| components/ui/sheet.tsx:81 | kit.app.ui_sheet.close (kit.php:136) | Drawer.tsx:2 (Dashboard, MobileNav) |
| components/common/Drawer.tsx:81 | kit.close | Dashboard.tsx:27, MobileNav.tsx |
| components/common/modal/SettingsSaveConfirmModal.tsx:29, 39, 44-45, 48, 52, 56-57 | kit.modal_settings_save_confirm_modal.* (kit.php:159-166), kit.app.common_modal_settings_save_confirm_modal.* (kit.php:110-119) | SystemSettings.tsx:13 |
| components/common/FileField.tsx:49-50 | kit.choose_file (kit.php:15), kit.uploading (kit.php:13) | BlogPostForm.tsx:6 |
| components/common/FileList? (not imported by admin code) | kit.file_list.remove_name (kit.php:148) | not reached |
| components/common/canvas/form-builder/FormBuilder.tsx:125-181, QuestionCard.tsx:101-309, ChoiceOptionsEditor.tsx:70-150 | kit.form_builder.* (kit.php:202-245); QuestionCard.tsx:301 uses kit.form_builder.more_n (kit.php:240), same text as the row menu | admin Templates: pages/shared/templates/TemplatesPage.tsx:36, AdminTemplateModal.tsx:10 |
| pages/shared/exercises/ExercisesPage.tsx:106 | kit.request_failed.load (kit.php:90) | pages/admin/Exercises.tsx |
| pages/shared/exercises/ExercisesPage.tsx:168 | physio.exercises.exercise_actions | (item 4) |
| components/common/ExerciseCoverPlaceholder.tsx:10 | portal.pages_shared_exercises_exercise_cover.no_cover_image (en portal.php:16 / ar portal.php:17) | ExercisesPage.tsx:37 |
| pages/shared/exercises/ExerciseAttachments.tsx:47, 48, 50, 54, 70, 71, 73, 74, 79, 81, 96, 102, 104, 108 | portal.pages_shared_exercises_exercise_attachments.* (en portal.php:18-37 / ar portal.php:19-38) | admin ExerciseDetailsPage.tsx:291 |
| pages/shared/exercises/ExerciseDetailsPage.tsx:385, 400, 418 | physio.exercise_details.sessions (en lang-parts/en/physio/exercises.php:26 / ar :26), .saving (en :56 / ar :56), .deleting (en :59 / ar :59) | admin ExerciseDetails.tsx:1 (see item 3) |
| pages/shared/NotificationsPage.tsx (all lines in item 1) | portal.notifications_page.*, portal.pages_shared_notifications_page.* | router.tsx:126 (admin) |

Not reached by admin, checked and excluded: ExerciseSelectBar.tsx, ExerciseCard.tsx, ExerciseGrid.tsx, FeatureLock.tsx, the appointments components, shells/shared/ThemeSelector.tsx (physio.shell_physio_shell.theme at :102), PanelPageSearch.tsx and CommandPalette.tsx (showSearch is off for admin), AccountMenu.tsx (header="none"), components/common/exercises/*.

### 3. Other admin pages or components with physio.* or common.* keys

- No file under pages/admin/** calls t() with a physio., portal., kit. or account. key directly. There are no common.* keys anywhere under resources/js/spa.
- Shared exercises page, reached through admin Exercises.tsx and ExerciseDetails.tsx:
  - ExercisesPage.tsx:168 `physio.exercises.exercise_actions`, shown in both admin and physio.
  - ExerciseDetailsPage.tsx:385 `physio.exercise_details.sessions` is the Pagination label. It shows when pagination.last_page > 1 (admin).
  - ExerciseDetailsPage.tsx:400 `physio.exercise_details.saving` is the busyLabel of the edit FormModal.
  - ExerciseDetailsPage.tsx:418 `physio.exercise_details.deleting` is the busyLabel of the delete ConfirmModal.
  - Every other physio.* in this file sits in a physio-only branch (`admin ? … : …`, `physioColumns` :144-153, `physioData` block :253-289, filters :324-351, :361-366, :429). Admin does not reach them.
- ExerciseFormFields.tsx:212, 223, 228 (physio.exercise_form.*) are in PhysioStatusFields, which the panel === 'admin' ternary at :149 bypasses. Not reached.
- TemplatesPage.tsx physio.templates.* (lines 169-364) are in PhysioTemplates. Admin uses AdminTemplates (:127-165, admin.templates.*). Not reached.
- ExerciseDetailFields.tsx:54 portal.pages_shared_exercises_exercise_detail_fields.* only applies when !admin (copy() calls at :67, :72, :82, :97). Not reached.
- lib/api/shared/exercises.ts:141-142 is admin-conditional. lib/api/physio/exercises.ts:137-278 physio toasts run only from physio branches (not visible on admin).

### 4. Why physio.exercises.exercise_actions renders raw

It is not missing from the bundles. It is a group-loading gap.

- Key used: resources/js/spa/pages/shared/exercises/ExercisesPage.tsx:168. Admin page: resources/js/spa/pages/admin/Exercises.tsx:4.
- Admin groups: resources/js/spa/lib/i18n/messages.ts:16-23 returns ['portal','account','admin'] for panel 'admin'. `physio` is pushed only for physio or patient (:18). main.tsx:40 preloads these groups. No later load happens on admin pages.
- Lookup miss: resources/js/spa/lib/i18n/translator.ts:146-147 returns the key when the group is not in the catalog. t.ts:27 delegates to it.
- Key present in source: resources/lang-parts/en/physio/exercises.php:73 ('Exercise actions') and resources/lang-parts/ar/physio/exercises.php:73 ('إجراءات التمرين'). Both are spliced into lang/{en,ar}/physio.php (en :13, ar :14).
- Key absent from admin group: no `exercise_actions` in lang/en/admin.php or lang/ar/admin.php.
- Generated bundle is stale: resources/js/generated/i18n/ar/physio.json:777 still says "Exercise actions", but the source says 'إجراءات التمرين'. The build is git-ignored (messages.ts:6), so rerun `npm run i18n:build`. This does not affect admin, which never loads physio.
- The physio page works because it loads physio: PhysioExercisesPage.tsx:258 uses the same key.
- Fix options for the team (not applied): add an `admin.exercises.exercise_actions` key, or preload physio on the admin panel (that would not be Arabic-free either).

### 5. Hardcoded string literals in admin-reached code

Arabic: none. A U+0600-U+06FF search over pages/admin, shells and components finds only regex or comment hits (components/common/casepage/caseText.ts, FileTypeMark.tsx:40, canvas/calendar/Calendar.tsx:93) and the physio-only digit map in shells/physio/GlobalPopups.tsx:97-109.

English:
- resources/js/spa/pages/admin/Analytics.tsx:57-63 PRESETS ('7 days', 'Custom', ...), used by the DateRangeFilter at :253.
- Analytics.tsx:64-70 WHATSAPP_OPTIONS ('All', 'Clinic reminder', ...), used by the Switcher at :684.
- Analytics.tsx:71-79 TOP_OPTIONS ('Sessions', 'WhatsApp sent', ...), used by the Switcher at :728.
- Analytics.tsx:348 `vs` prefix; :350 'No history yet'; :406 'Not enough data' (visible card text).
- resources/js/spa/pages/admin/analyticsFormat.ts:27-29 `vs ` prefix (card comparisons).
- resources/js/spa/shells/shared/SidebarNavGroups.tsx:65 'Upgrading' used as the tooltip for ghost items (the visible badge uses t() at :76).
- resources/js/spa/components/common/Pagination.tsx:147 and :209 default `label = 'records'`. Shown in the summary (:118, :232) when a caller omits label. DataTable.tsx:208 and :225 pass pagination.label, which may be undefined.
- Not display text: pages/admin/BlogPostForm.tsx:63 status 'Draft' (value), TherapistAccountFields.tsx:83 `value="Physical Therapist"` (the visible label is t()).
- No JSX text or label/title/placeholder attribute with an English literal was found in pages/admin (grep).

## 3. Component inventory

Scope: the 60-odd non-test files under resources/js/spa/pages/admin/ (including therapistDetails/), the admin shell, and the shared components they reach. Test files are excluded. "Used by" lists admin page basenames (subfolder shown when not top level). Counts are JSX tag occurrences from grep unless stated.

Key fact: no admin page file contains a raw font-size, font-weight, radius, height, colour or `text-[...]` class. Every visual spec below comes from a shared component, so duplication lives in components/ and pages/admin/ (page-local helpers), not in per-page classes.

### 3.1 Stat card / KPI tile / inline stat text

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| StatCard (variant default, accent on 2 pages) | resources/js/spa/components/common/StatCard.tsx:114 (default branch :288-318) | AiUsage, Analytics (KpiRow :356, RevenueSection :409, :495-498, :706-707), Dashboard :181-248 and :275, Patients :286-289, TherapistDetails :148-149, Therapists :120-122, therapistDetails/ActivityPanel :52-54. 37 uses in 7 files. | gap-0 p-4 card; accent adds border-s-4 + tone border. Label text-label text-muted-foreground (12.48px). Value text-2xl font-semibold tracking-tight (24px). Delta text-sm font-medium in tone colour. Hint text-xs text-muted-foreground (12px). Icon tile size-10 rounded-md with tone bg-primary/10 text-primary (or success/warning/destructive). Variants split/plain/insight/finance: 0 uses. |
| StatGrid | StatCard.tsx:327 | same 7 files | grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] gap-4. strip variant unused. |
| SummaryStrip | resources/js/spa/components/common/SummaryStrip.tsx:21 | Billing :119, CaseBriefLimits :105, CompanyExpenses :158, ContactSubmissions :155, Leads :151, Storage :84 | dl flex flex-wrap items-baseline gap-x-3 gap-y-1 text-sm; items separated by a middle dot; label muted; value strong font-semibold text-foreground (14px). Skeleton while loading. |
| INLINE: Cash collected / Refunded tiles | resources/js/spa/pages/admin/Analytics.tsx:448-458 | Analytics | grid grid-cols-2 gap-3 of Stack > Text caption muted + Text strong base (16px) + caption. No border, no icon. 2 tiles. |
| INLINE: MRR bridge rows (BridgeRow) | Analytics.tsx:376-384; used :437-441 | Analytics | flex items-center justify-between gap-2 dt/dd rows; dd coloured success, danger or muted. |
| INLINE: MRR bridge dl and MRR-now dl | Analytics.tsx:435-446 | Analytics | Raw dl flex flex-col gap-2; second dl at :444. |
| INLINE: summary dl (no patient found) | resources/js/spa/pages/admin/Patients.tsx:594-604 | Patients (FormModal) | dl flex flex-col gap-1; rows flex gap-2, dt Text muted, dd plain. Not DescriptionList. |
| INLINE: storage usage row | resources/js/spa/pages/admin/therapistDetails/QuotaPanel.tsx:64-73 | therapistDetails/QuotaPanel | flex items-center gap-4: label Text + strong percent over Meter, then Badge. |
| INLINE: export progress | resources/js/spa/pages/admin/TherapistDetails.tsx:54 (ExportProgress), body :73-78 | TherapistDetails | Card with Text strong % + Meter. |
| INLINE: import progress row | resources/js/spa/pages/admin/ExerciseLibraryImport.tsx:92-103 | ExerciseLibraryImport | flex flex-col gap-2; Text medium label + Text muted with strong percent; Meter below. |
| INLINE: name/percent row | resources/js/spa/pages/admin/Storage.tsx:59 | Storage | flex items-baseline justify-between gap-2 above Meter. |
| INLINE: hint and label spans | resources/js/spa/pages/admin/Dashboard.tsx:199-204, :235-238, :279-281 | Dashboard | Spans passed as StatCard hint/label (online count + View button; expiring + Badge; attention label + Badge). |

Inline sites in this category: 9.

### 3.2 Badge / pill / status chip

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| Badge (tones used: neutral, success, warning, danger, info; dot and appearance="record" unused) | resources/js/spa/components/common/Badge.tsx:34 over resources/js/spa/components/ui/badge.tsx:6 | 23 files, 40 uses: AiUsage, Analytics, Billing, BlogPostForm, BlogPosts, BroadcastModal, CaseBriefLimits, CompanyExpenses, ContactSubmissions, Dashboard, Leads, PatientDetail, Patients, PlanDetails, Storage, SubscriptionPlans, SubscriptionPlansViewMode, SystemActivity, TherapistDetails, Therapists, WhishPay, therapistDetails/QuotaPanel, therapistDetails/SubscriptionPanel | inline-flex w-fit shrink-0 items-center gap-1 overflow-hidden rounded-full border border-transparent px-2 py-0.5 text-xs font-medium whitespace-nowrap (about 20px tall, 12px text, 999px radius). neutral border-border/60 bg-muted text-foreground; success border-success/20 bg-success/10 text-success-soft-foreground; warning border-warning/20 bg-warning/10 text-warning-soft-foreground; danger border-destructive/20 bg-destructive/10 text-destructive-soft-foreground; info border-info/20 bg-info/10 text-info-soft-foreground. Tone maps feeding it: statusTone resources/js/spa/lib/admin/statusTone.ts:14; subTone resources/js/spa/pages/admin/therapistDetails/shared.ts:10; PORTAL_BADGE resources/js/spa/pages/admin/PatientDetail.tsx:47-51. |
| INLINE: selected-user chips | resources/js/spa/pages/admin/BroadcastModal.tsx:172-189 | BroadcastModal | ul flex flex-wrap gap-2 > li flex items-center gap-2 > Badge neutral + sm ghost iconOnly remove button. |
| INLINE: yes/no flag | resources/js/spa/pages/admin/WhishPay.tsx:20-22 | WhishPay (:124-125) | Local Flag wrapper around Badge success/neutral. |

Defined but unused in admin: StatePill components/common/StatePill.tsx:20; StatusDot components/common/StatusDot.tsx:16; Pill.tsx :34, :50, :63, :92; FilterPill components/common/FilterPill.tsx:10; ToggleChip components/common/ToggleChip.tsx:17.

Inline sites: 2.

### 3.3 Button (variants and sizes)

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| Button (variants used: primary, secondary, ghost, danger; sizes used: md, sm) | resources/js/spa/components/common/Button.tsx:87 (VARIANT map :17-27, uiSize :45-59) over resources/js/spa/components/ui/button.tsx:6 | 91 tags (Button, ButtonLink, ButtonAnchor) in 27 files. Explicit secondary 44, primary 29, ghost 8, danger 7; implicit primary 3 (e.g. Seeds :33). | Base inline-flex shrink-0 items-center justify-center gap-2 rounded-md text-sm font-medium whitespace-nowrap (10px radius). md = h-9 px-4 py-2 (36px). sm = h-8 gap-1.5 rounded-md px-3 (32px). primary bg-primary text-primary-foreground hover:bg-primary/90. secondary (ui outline) border bg-background shadow-xs hover:bg-accent. ghost hover:bg-accent. danger (ui destructive) bg-destructive text-destructive-foreground hover:bg-destructive/90. Busy: Spinner + busyLabel. |
| ButtonLink (PanelLink styled as Button) | Button.tsx:159 | BlogCategories :111, :133; BlogPosts :92, :151; SubscriptionPlans :47, :115 | Same classes via buttonVariants. |
| ButtonAnchor (plain a, no router) | Button.tsx:149 | BlogPosts :91; PatientDetail :94 | Same classes; data-slot="button". |

Defined but unused in admin: variants warning, violet, soft, tinted, outlined, link; sizes record, section; TextButton Button.tsx:122; DangerOutlineButton components/common/settings/DangerOutlineButton.tsx:8; SoftButton components/common/SoftButton.tsx:47 (physio FormModal frame only).

Inline sites: 0 raw button elements in admin pages.

### 3.4 Icon button

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| Button iconOnly at sm (bare glyph, 32px square) | Button.tsx:34-35 (ICON_ONLY_CLASS), :54-55; direct: Therapists :82-91 (copy email), BroadcastModal :177-185 (chip remove); shared: FormModal.tsx:279 close and :255-263 help toggle; ConfirmModal.tsx:101 close; RowActions.tsx:128, :155-161 | Therapists, BroadcastModal; shared via FormModal, ConfirmModal, RowActions | border-0 bg-transparent shadow-none text-muted-foreground hover:text-foreground, svg size-5 stroke 1.5; box size-8. |
| Button iconOnly at md (bare glyph, 36px square) | Button.tsx:54-55 | Drawer close components/common/Drawer.tsx:80 (Dashboard); PasswordInput show/hide and generate components/common/PasswordInput.tsx:51-66 (Admins, Patients, PatientDetail, SystemSettings, TherapistAccountFields) | Same glyph class; box size-9. |
| INLINE: boxed icon-only, not iconOnly | resources/js/spa/pages/admin/CompanyExpenses.tsx:292-293 | CompanyExpenses | Edit ghost sm and deactivate danger sm. Both are boxed h-8 px-2.5 squares. The danger one is a solid red box with only an eye-off glyph. |
| INLINE: text plus icon in numeric cell | resources/js/spa/pages/admin/Billing.tsx:95-97 | Billing | ghost sm Button with pencil icon and amount as label. |
| InfoTip trigger (icon-only) | resources/js/spa/components/common/InfoTip.tsx:22-27 | Analytics (:414) | inline-flex size-5 rounded-full text-muted-foreground; max-lg:size-6. |

Defined but unused in admin: ToolbarIconButton components/common/ToolbarIconButton.tsx:39; IconCircleButton components/common/IconCircleButton.tsx:8; ModalCloseButton components/common/modal/ModalCloseButton.tsx:8 (physio); ModalKebabMenu components/common/modal/ModalKebabMenu.tsx:6.

Inline sites: 4 (Therapists :82, BroadcastModal :177, CompanyExpenses :292-293).

### 3.5 Toggle / switch

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| Switch (default size, always with label) | resources/js/spa/components/common/Switch.tsx:5 over resources/js/spa/components/ui/switch.tsx:7 | 20 uses in 10 files: BlogCategories :216, BlogPostForm :439, PatientDetail :92, Patients :558, PlanDetails :114, :300, :303, PlanFormFields :73, :93, :96, SystemSettings :159-195 (7, incl. 2 disabled), TherapistDetails :140, TherapistPlanFields :119, Therapists :104 (table cell) | rounded-full h-[1.15rem] w-8 (18.4 x 32px). Checked bg-primary; unchecked bg-input. Thumb size-4 rounded-full bg-background. Focus ring-[3px] ring-ring/50. Label inline-flex items-center gap-2 text-sm text-foreground. |
| Checkbox used as on/off (row active control) | resources/js/spa/pages/admin/BlogCategories.tsx:76 | BlogCategories | Same concept as the Switch used in Therapists :104 and PlanDetails :114. Inconsistent. |
| Disabled placeholder switches | resources/js/spa/pages/admin/SystemSettings.tsx:189, :195 | SystemSettings | disabled, onChange={() => undefined} ("coming soon"). |

Defined but unused in admin: ToggleChip components/common/ToggleChip.tsx:17 (and ui/toggle.tsx); SettingsSwitchRow components/common/settings/SettingsRows.tsx:8; BookingSwitch components/common/booking-settings/BookingControls.tsx:39.

Inline sites: 3.

### 3.6 Checkbox

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| Checkbox (default size; label text-sm) | resources/js/spa/components/common/Checkbox.tsx:37 over resources/js/spa/components/ui/checkbox.tsx:6 | 11 uses in 8 files: Analytics :288, BlogCategories :76, CompanyExpenses :309, Leads :160, Patients :431, :521, :522, PlanDetails :307, PlanFormFields :79, :103, SubscriptionPlans :221 | size-4 shrink-0 rounded-[4px] border border-input shadow-xs. Checked bg-primary border-primary text-primary-foreground. Check icon size-3.5. Label text-sm text-foreground (labelSize default). |

Defined but unused in admin: size="md" (size-5 rounded-[5px] border-2), labelSize="field", DataTable row selection (no selection prop used in admin).

Inline sites: 0.

### 3.7 Tabs

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| Tabs (default: segmented row, active panel only) | resources/js/spa/components/common/Tabs.tsx:189 (default branch :246-263) over resources/js/spa/components/ui/tabs.tsx:27, :66 | Analytics :300, TherapistDetails :152 | Wrapper mb-6 flex flex-wrap items-center justify-between gap-2. List inline-flex w-fit rounded-lg bg-muted p-[3px] h-9. Trigger h-[calc(100%-1px)] rounded-md px-2 py-1 text-sm font-medium text-foreground/60. Active bg-background text-foreground shadow-sm. Panel flex-1 outline-none. |
| SectionNav (default: vertical card nav beside content) | resources/js/spa/components/common/SectionNav.tsx:35 (default branch :128-152) | SystemSettings :147 | Nav rounded-xl border border-border bg-card p-2 shadow-xs md:sticky md:top-4. Item rounded-xl px-4 py-3 text-base font-medium. Current bg-primary/10 font-semibold text-primary. |
| SegmentedControl used as a tab switch | see 3.8 | SubscriptionPlansViewMode :37, SystemSettings :331 | See 3.8. |

Defined but unused in admin: Tabs appearance record and underline (Tabs.tsx:227, :219); SectionNav appearance rail (SectionNav.tsx:69-126); TabLinks Tabs.tsx:280; TabPanelFade components/common/TabPanelFade.tsx:22.

Inline sites: 0.

### 3.8 Period chips / segmented control

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| SegmentedControl, default variant (solid primary on-state), via PeriodPicker and DateRangeFilter | resources/js/spa/components/common/SegmentedControl.tsx:17 (default :71-94, track :60-66), PeriodPicker.tsx:32, DateRangeFilter.tsx:33 | DateRangeFilter in 6 files: AiUsage, Analytics :250, CompanyExpenses, ContactSubmissions, SystemActivity :229, therapistDetails/ActivityPanel. Direct: SubscriptionPlansViewMode :37 (billing period), SystemSettings :331 (theme). | Track flex-wrap rounded-lg border border-border bg-background p-1; gap 4px. Option h-8 min-w-8 rounded-md px-3 text-sm font-medium. On bg-primary text-primary-foreground. Custom range: two DatePicker w-44, Apply (secondary h-9), Clear (ghost h-9). |
| Analytics Switcher (native select in card header) | resources/js/spa/pages/admin/Analytics.tsx:171-179 | Analytics :684 (WhatsApp template group), :728 (top-therapists measure) | Select h-9. |

Defined but unused in admin: PeriodRangeToolbar components/common/PeriodRangeToolbar.tsx:32 (tint pills). Its doc calls it the Analytics toolbar, but Analytics uses DateRangeFilter. Also SegmentedControl variant tint, track, size compact (SegmentedControl.tsx:17); SegmentedChoice components/common/SegmentedChoice.tsx:62; FilterChips components/common/FilterSelect.tsx:84.

Inline sites: 1 (Analytics Switcher, a local helper).

### 3.9 Filter bar (search + selects)

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| FilterBar (immediate mode, inline filters only) | resources/js/spa/components/common/FilterBar.tsx:119 over components/common/layout/Toolbar.tsx:10 | 17 files: AiUsage, Analytics :258, Billing, BlogCategories, BlogPosts, CaseBriefLimits, CompanyExpenses, ContactSubmissions, Leads, Patients :292, PlanDetails, Storage, SubscriptionPlans, SystemActivity :216, SystemErrors, Therapists, therapistDetails/SubscriptionPanel | Toolbar flex flex-wrap items-end gap-3. Search slot w-full sm:w-72. Filters flex flex-wrap items-end gap-2; input groups sm:w-64. Actions sm:ms-auto. Clear = ghost h-9, shown when active. Admin uses none of: more popover, onApply, moreIconOnly, collapseOnMobile, touch. |
| SearchInput | resources/js/spa/components/common/SearchInput.tsx:19 over components/ui/input-group.tsx:11 | Via FilterBar search (SystemActivity :217, 300 ms debounce); direct in Patients :296, :299 (inside local LabelledFilter) | InputGroup h-9 rounded-md border border-input shadow-xs. Addon icon size-4 text-muted-foreground. Input h-9 px-3 text-base md:text-sm rounded-md. |
| FilterSelect (native select, label above) | resources/js/spa/components/common/FilterSelect.tsx:18 over components/ui/native-select.tsx:5 | 15 files: AiUsage, Analytics :261, Billing, BlogPosts, CaseBriefLimits, CompanyExpenses, ContactSubmissions, ExerciseLibraryImport :128, Leads, Patients :301-313, PlanDetails, SubscriptionPlans, SystemActivity :220, :243, Therapists, therapistDetails/SubscriptionPanel | Select h-9 min-w-44 rounded-md border border-input px-3 text-sm shadow-xs; compact min-w-32 with sr-only label. Active data-[active] border-primary bg-primary/12. Label text-label text-muted-foreground (12.48px). |
| Combobox (typeahead filter) | resources/js/spa/components/common/Combobox.tsx:62 (trigger :138) | Analytics :268; SystemActivity :36 (via OptionFilter and ActorFilter); imports in BroadcastModal :23 and Patients :6 | Trigger = ui Button outline h-9, w-full justify-between px-3 font-normal. Popover w-(--radix-popover-trigger-width) min-w-64 p-0. |
| DateRangeFilter | resources/js/spa/components/common/DateRangeFilter.tsx:33 | AiUsage, Analytics :250, CompanyExpenses, ContactSubmissions, SystemActivity :229, therapistDetails/ActivityPanel | See 3.8. |
| INLINE: LabelledFilter wrapper | resources/js/spa/pages/admin/Patients.tsx:145 | Patients :295, :298 | Local label-over-control wrapper. Duplicates Field/FilterSelect labelling. |
| INLINE: OptionFilter and ActorFilter | resources/js/spa/pages/admin/SystemActivity.tsx:373, :401 | SystemActivity :226-228 | Local wrappers around Combobox. |

Inline sites: 3. Analytics also hand-builds a Checkbox and a "Clear therapist" Button beside the Combobox (Analytics.tsx:284-288).

### 3.10 Data table

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| DataTable (framed, with mobile list below md) | resources/js/spa/components/common/DataTable.tsx:236 (Pager :196-234, HEADER_TONE :166-170, rowClass :186-194, framed wrapper :395-403, empty fallback :376) | 20 uses in 18 files: Admins, AiUsage, Billing, BlogCategories, BlogPosts, CaseBriefLimits, CompanyExpenses, ContactSubmissions, Dashboard :129 (in Drawer), Leads, Patients :333, PlanDetails :164, :208, Storage, SystemActivity :263, SystemErrors, Therapists :167, therapistDetails/QuotaPanel, therapistDetails/SubscriptionPanel :152, :191. mobile prop in 11 files. | Wrapper grid gap-3. Frame relative overflow-hidden rounded-md border. Table text-sm. Header h-10 px-2 font-medium text-foreground on bg-muted/40. Cells p-2 align-middle whitespace-nowrap. Row border-b hover:bg-transparent; clickable rows get cursor-pointer focus-visible:bg-muted. Mobile list rounded-lg border bg-card. Empty fallback px-4 py-6 with text-sm text-muted-foreground. |
| TableFrame + hand-built table | resources/js/spa/components/common/TableFrame.tsx:16 (FRAME classes :4-10) | Analytics: :463-491 (plan mix), :503-527 (cohorts), :731-757 (top), :766-792 (attention) | Frame w-full min-w-0 overflow-x-auto rounded-md border border-border. Cell and header styling via arbitrary [&_th] / [&_td] selectors, duplicating DataTable. |
| INLINE: raw table (sr-only and unframed) | resources/js/spa/pages/admin/Analytics.tsx:830 (sr-only); resources/js/spa/pages/admin/SystemActivity.tsx:318-325 (changes diff inside FormModal) | Analytics; SystemActivity | No wrapper. SystemActivity table is styled only by FormModal body selectors (FormModal.tsx:33-36). |

Defined but unused in admin: Table components/common/Table.tsx:13; RecordTable components/common/RecordTable.tsx:207 (record pages).

Inline sites: 6 raw table elements (Analytics :464, :504, :732, :767, :830; SystemActivity :318).

### 3.11 Pagination

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| Pagination footer (cursor, DataTable pagination mode cursor, look default) | resources/js/spa/components/common/Pagination.tsx:209 (FooterPager); StepButton :77-113 | 14 files: Admins :123, AiUsage :259, Billing :185, BlogPosts :145, CaseBriefLimits :138, CompanyExpenses :204, ContactSubmissions :197, Leads :177, Patients :352, PlanDetails :167, Storage :110, SystemErrors :104, therapistDetails/QuotaPanel :122, therapistDetails/SubscriptionPanel :158, :197 | Row w-full flex-wrap justify-between gap-3. Summary text-sm text-muted-foreground with strong text-foreground ("Showing a-b of N, page x of y"). Step buttons Button outline size sm gap-1 (h-8); label hidden below sm. |
| Pagination numbered | Pagination.tsx:140 (NumberedPager) | Therapists :174 (page / lastPage / onPage) | Page buttons size icon-sm (size-8): current outline, others ghost. Ellipsis size-9 (components/ui/pagination.tsx). No summary. |
| INLINE: cursor nav | resources/js/spa/pages/admin/SystemActivity.tsx:281-294 | SystemActivity | nav flex flex-wrap items-center justify-between gap-3; p aria-live; two Button variant secondary (default h-9, not sm) for Previous and Next. Rebuilds the footer pager at a different height. |

Defined but unused in admin: Pagination align center with summary (Pagination.tsx:69), look filament.

Inline sites: 1.

### 3.12 Empty state

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| EmptyState (default and size compact) | resources/js/spa/components/common/EmptyState.tsx:40 over components/ui/empty.tsx | 39 uses in 23 files: Admins, AiUsage (4), Analytics (2), Billing, BlogCategories, BlogPosts, CaseBriefLimits, CompanyExpenses, ContactSubmissions, Dashboard (5), Leads, PatientDetail, Patients, PlanDetails (3), Storage, SubscriptionPlans (3), SubscriptionPlansViewMode, SystemActivity (2), SystemErrors, Therapists, WhishPay (2), therapistDetails/QuotaPanel, therapistDetails/SubscriptionPanel (3) | Root flex min-w-0 flex-1 flex-col items-center justify-center gap-6 rounded-lg border-dashed p-6 text-center md:p-12; compact gap-4 p-4 md:p-6; role="status". Icon tile size-10 rounded-lg bg-muted (glyph size-6). Title text-lg font-medium tracking-tight (18px) in h3. Description text-sm/relaxed text-muted-foreground (14px). Action row flex w-full max-w-sm flex-col items-center gap-4 text-sm. |
| ErrorState (adjacent) | components/common/ErrorState.tsx:35 | AiUsage, Analytics, BlogPostForm, BroadcastModal, Dashboard, ExerciseLibraryImport, Patients, SystemSettings, TherapistPlanFields, therapistDetails/ActivityPanel, therapistDetails/EditModal | Not counted in the variant total. |
| DataTable plain-text fallback | DataTable.tsx:376 | every DataTable | px-4 py-6 wrapper with text-center text-sm text-muted-foreground p. |
| INLINE: "not found" text blocks | resources/js/spa/pages/admin/TherapistDetails.tsx:107; resources/js/spa/pages/admin/PatientDetail.tsx:77 | TherapistDetails, PatientDetail | Page with a bare Text; no empty-state block. |

Defined but unused in admin: EmptyState appearance physio (EmptyState.tsx:23-38), addAction (:84-95).

Inline sites: 2.

### 3.13 Page header

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| PageHeader | resources/js/spa/components/common/layout/PageHeader.tsx:25 | 23 files: AiUsage, Admins, Analytics, Billing, BlogCategories, BlogPostForm, BlogPosts, CaseBriefLimits, CompanyExpenses, ContactSubmissions, Dashboard, ExerciseLibraryImport, Leads, Patients, PlanDetails, Seeds, Storage, SubscriptionPlans, SubscriptionPlansViewMode, SystemActivity, SystemErrors, Therapists, WhishPay | flex flex-wrap items-start justify-between gap-4. h1 text-page-title font-semibold text-foreground (20px / 28px line, tokens.css:646). Subtitle mt-1 text-sm text-muted-foreground (14px). Actions flex flex-wrap items-center gap-2. |
| Page (wrapper) | resources/js/spa/components/common/layout/Page.tsx:7 | 25 files | flex min-w-0 flex-1 flex-col gap-6. srTitle renders an sr-only h1. |
| BackLink | resources/js/spa/components/common/layout/EntityHeader.tsx:21 | BlogCategories, BlogPostForm, PlanDetails (via EntityHeader back), SubscriptionPlansViewMode | ButtonLink ghost sm with ChevronLeft. |
| INLINE: section heading helper | resources/js/spa/pages/admin/Dashboard.tsx:72-78 (SectionTitle; used :179, :272, :298, :340) | Dashboard | Text as h2 size base weight semibold (16px). |
| INLINE: section heading helper | resources/js/spa/pages/admin/Analytics.tsx:159-169 (SectionHeading) | Analytics (8 sections) | flex flex-wrap items-center justify-between gap-2; Text h2 base semibold + Text muted description. |
| INLINE: raw headings | resources/js/spa/pages/admin/SubscriptionPlans.tsx:126, :158 (h2); SystemActivity.tsx:258 (h2 in a flex row), :317 (h3); CompanyExpenses.tsx:273, :282 (h3) | SubscriptionPlans, SystemActivity, CompanyExpenses | Bare h2/h3 with no classes. |
| Page srTitle only (no visible header) | resources/js/spa/pages/admin/SystemSettings.tsx:142 | SystemSettings | No PageHeader; h1 is sr-only. |

Defined but unused in admin: PageIdentityHeader components/common/layout/PageIdentityHeader.tsx:11 (physio record pages).

Inline sites: 8 (2 helpers, 6 raw headings).

### 3.14 Detail header (Therapist Details, Patient Detail, Plan Details, Exercise Details)

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| EntityHeader (back link + DetailHeader), stacked mode | components/common/layout/EntityHeader.tsx:32 over components/common/layout/DetailHeader.tsx:4 | PatientDetail :84-98 (back to patients; Avatar; meta "file · discipline"; active/disabled badge; Switch + ButtonAnchor secondary); PlanDetails :132-143 (back; meta; active/inactive badge; Edit and Delete secondary with icons; no avatar); Exercise Details via pages/admin/ExerciseDetails.tsx:4 to pages/shared/exercises/ExerciseDetailsPage.tsx:16 | Wrapper grid gap-3. Header flex flex-wrap gap-4 items-start. h1 text-page-title font-semibold (20px). Meta text-sm text-muted-foreground. Badges and actions each flex flex-wrap items-center gap-2. |
| EntityHeader, inline mode | DetailHeader.tsx:21 (inline flag) | TherapistDetails :118-143 (Avatar tone auto; meta email; 2 badges; Edit, Resend, Export secondary buttons; Switch) | Header items-center; name, meta and badges on one wrapping row. |

Defined but unused in admin: PageIdentityHeader (physio: 44px initials circle size-11, h1 text-base).

Inline sites: 0.

### 3.15 Dialog / modal / drawer / confirm dialog

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| FormModal (default frame; sizes used: md default, narrow, wide) | resources/js/spa/components/common/modal/FormModal.tsx:142 (SIZE :112-125, body :29-37, content :237-239, header :246, footer :292) | 31 uses in 19 files: Admins (create, edit), Billing :201 (narrow), BlogPostForm, BroadcastModal, CaseBriefLimits, CompanyExpenses, ContactSubmissions :214 (wide), ExerciseLibraryImport, Leads, PatientDetail :196, Patients (footerCancel :501), PlanDetails, SubscriptionPlans, SystemActivity :297 (details), SystemErrors, therapistDetails/EditModal, therapistDetails/QuotaPanel, therapistDetails/SubscriptionPanel, TherapistCreateModal | Content flex flex-col overflow-hidden bg-background p-0 max-h-[90vh] rounded-lg shadow-overlay; md sm:max-w-lg, narrow sm:max-w-md, wide sm:max-w-4xl. Header flex items-start justify-between gap-3 border-b px-5 py-4; title text-base font-semibold; subtitle mt-1 text-sm. Body flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-5 py-4. Footer flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-border bg-muted/40 px-5 py-4: Cancel secondary h-9, submit primary h-9. |
| ConfirmModal (variants used: default, alert x3, danger x6) | components/common/modal/ConfirmModal.tsx:40 (isAlert :63, confirmVariant :65, footer :111) over components/ui/alert-dialog.tsx | 23 uses in 17 files: BlogCategories, BlogPostForm, BroadcastModal, CaseBriefLimits, CompanyExpenses (:250 alert), ContactSubmissions (:269 danger), ExerciseLibraryImport (:187 alert), Leads (:226 danger), PatientDetail (:230 danger), Patients (:376, :412 danger; :394 alert), PlanDetails, Seeds, SystemErrors, SystemSettings, Therapists (:201 danger), TherapistDetails (export), therapistDetails/QuotaPanel | Content flex max-h-[90vh] flex-col overflow-hidden rounded-lg bg-background shadow-overlay sm:max-w-lg. Header border-b border-border px-5 py-4; title text-base font-semibold. Body overflow-y-auto px-5 py-4 text-sm. Footer as FormModal. Cancel = AlertDialogCancel (outline). Confirm = Button primary (confirm) or destructive (danger/alert). alert and danger render identically (ConfirmModal.tsx:63, :65). |
| SettingsSaveConfirmModal | components/common/modal/SettingsSaveConfirmModal.tsx:22 | SystemSettings :260 | Confirm before saving settings. |
| Drawer (right, md; FilterBar and MobileNav also use it) | components/common/Drawer.tsx:33 (SIZE :21-25) | Dashboard :128 (online accounts with DataTable) | Sheet w-full sm:max-w-md. Header flex-row items-start gap-3 border-b px-4 py-3; title text-base font-semibold. Body min-h-0 flex-1 overflow-y-auto p-4. Close ghost iconOnly (size-9). |

Defined but unused in admin: raw ui/dialog and ui/sheet (only reached through the above); Popover components/common/Popover.tsx:12; DetailSheet components/common/modal/DetailSheet.tsx:37; PhysioModalForm components/common/modal/PhysioModalForm.tsx:22.

Page-local modal components (13, not shared): BroadcastModal (BroadcastModal.tsx:63); TherapistCreateModal (TherapistCreateModal.tsx:57); therapistDetails/EditModal (EditModal.tsx:10); QuotaModal (therapistDetails/QuotaPanel.tsx:150); PlanModal (therapistDetails/SubscriptionPanel.tsx:226); DaysModal (SubscriptionPanel.tsx:262); GiftModal (SubscriptionPanel.tsx:283); PlanModal (SubscriptionPlans.tsx:187); AddonModal (SubscriptionPlans.tsx:204); EditPlanModal (PlanDetails.tsx:265); DiscountModal (PlanDetails.tsx:273); ViewModal (PlanDetails.tsx:314); AddPatientModal (Patients.tsx:448).

Inline sites: 0 hand-built dialog shells; 13 page-local modal bodies.

### 3.16 Row action menu

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| RowActions (ghost; inline primary plus ⋯ menu) | components/common/RowActions.tsx:89 (menu :123-137, ghost branch :150-167) | 16 files: Admins, Billing, BlogCategories, BlogPosts, CaseBriefLimits, CompanyExpenses, ContactSubmissions, Leads, PatientDetail :140, Patients, PlanDetails :122, Storage, SystemActivity, SystemErrors, Therapists :62, therapistDetails/QuotaPanel | Wrapper flex items-center justify-end gap-1. Inline primary: Button ghost sm iconOnly (size-8, bare glyph; named "<label>: <row>") or ButtonLink when to is set. ⋯ trigger ghost sm iconOnly EllipsisVertical. Menu min-w-56 rounded-md text-sm shadow-card (components/common/DropdownMenu.tsx:58); items rounded-sm py-1.5 ps-8 text-sm; destructive items last after a separator. |
| DropdownMenu (+ Item :67, LinkItem :99, Separator :139) | components/common/DropdownMenu.tsx:39 | via RowActions (16 files) | As above. |

Defined but unused in admin: RowActions variant outlined (RowActions.tsx:139-148, OUTLINED :59-60); ModalKebabMenu.

Inline sites: 0.

### 3.17 Section card

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| Card (default; title, subtitle, headerActions, actions) | components/common/Card.tsx:25 (classes :58, header :60, title :67) over components/ui/card.tsx | Analytics :433, BlogPostForm :410, PatientDetail :102, :130, :153, :175, PlanDetails :145, TherapistDetails :73, WhishPay :119, :146, therapistDetails/ActivityPanel, ProfilePanel, QuotaPanel :62, :85, SubscriptionPanel | gap-0 py-0 shadow-card rounded-lg border bg-card. Header px-4 py-3 border-b. Title text-section-title leading-snug (16px) inside h2. Subtitle text-sm text-muted-foreground. Content px-4 py-3. Footer flex-wrap gap-2 border-t px-4 py-3. |
| ChartCard (wraps Card, actions beside title) | components/common/ChartCard.tsx:5 | AiUsage, Analytics (PanelChart :145) | As Card. |
| CollapsibleCard | components/common/CollapsibleCard.tsx:12 | BlogPostForm :268, :353 | overflow-hidden rounded-lg border bg-card. Header bg-subtle px-4 py-3. Title text-[15px] font-semibold uppercase (arbitrary 15px, :50). Chevron tile size-[30px] rounded-[9px] (arbitrary, :56). |
| SettingsSection (title and description beside fields, section rule) | components/common/SettingsSection.tsx:4 (frame :19-23) | BroadcastModal, ContactSubmissions, ExerciseLibraryImport :105, :116, :122, SystemSettings | grid gap-4 border-b border-border py-6 md:grid-cols-3 md:gap-6. Title h2 text-section-title font-semibold. Description text-sm text-muted-foreground. |
| FormSection (in-form titled group, 1 or 2 columns) | components/common/FormSection.tsx:16 | Admins, BlogCategories, BlogPostForm, CompanyExpenses, Leads, Patients, PlanDetails, PlanFormFields, TherapistAccountFields, TherapistPlanFields, therapistDetails/SubscriptionPanel | flex flex-col gap-3. Title h3 text-sm font-semibold text-foreground. Description text-label text-muted-foreground (12.48px). Body Stack gap-3 or Grid (2 cols from sm). |
| Subsection | components/common/Subsection.tsx:7 | WhishPay :47, :63, :65 | flex flex-col gap-2; title h3 text-sm font-semibold. |
| INLINE: section wrappers (not cards) | Dashboard :177, :271, :297, :339 (section flex flex-col gap-3); Analytics :308, :389, :538, :580, :626, :658, :681, :725 (section flex flex-col gap-4 or gap-6) | Dashboard, Analytics | Unbordered sections with an inline heading helper (see 3.13). |

Defined but unused in admin: SectionCard components/common/SectionCard.tsx:67; SectionLabel components/common/SectionLabel.tsx:14; SettingsSectionPair (SettingsSection.tsx:37).

Inline sites: 12 section wrappers.

### 3.18 Avatar / name cell

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| IdentityCell (avatar + name + muted subtitle; optional link) | components/common/IdentityCell.tsx:25 | 11 files: Admins, Billing, CaseBriefLimits, CompanyExpenses, ContactSubmissions, Leads, Patients, PlanDetails, Storage, SystemActivity, Therapists :73 (linked) | flex min-w-0 items-center gap-3. Name truncate font-medium text-foreground (or PanelLink underline on hover). Subtitle truncate text-label text-muted-foreground (12.48px). Avatar default size. |
| Avatar (direct) | components/common/Avatar.tsx:26 over components/ui/avatar.tsx:7 | PatientDetail :86, TherapistDetails :120 (both in EntityHeader) | size-8 rounded-full (32px; size md = size-10, unused). Fallback bg-muted text-sm; tone auto bg-primary/15 font-semibold text-primary (or success, warning, destructive tints chosen by letter hash, Avatar.tsx:8-13). |

Inline sites: 0 hand-built avatars. Name-plus-badge spans in table cells (Dashboard :136-139) are not counted.

### 3.19 Definition list

| Implementation | Defined at | Used by | Spec |
|---|---|---|---|
| DescriptionList (1, 2 and 3 columns used) | components/common/DescriptionList.tsx:26 (dt :31, dd :32) | 12 files: Billing :205, BlogPostForm, ContactSubmissions, PatientDetail :110, :177, PlanDetails :146, SystemActivity :305, SystemErrors, WhishPay :27, :121, therapistDetails/ActivityPanel, ProfilePanel, QuotaPanel :74, :91, SubscriptionPanel | dl grid gap-4 grid-cols-1 / 2 / 3. dt truncate text-label text-muted-foreground (12.48px). dd m-0 mt-1 text-sm font-medium truncate (break-words with wrap). |
| SummaryStrip (dl) | SummaryStrip.tsx:21 | 6 files (see 3.1) | See 3.1. |
| BoxList / BoxRow (bordered row list) | components/common/BoxList.tsx:7 (BoxList), :39 (BoxRow); VARIANT_CLASS :24-28 | Dashboard :307-323, :343-347; SubscriptionPanel :110-147 | ul flex flex-col gap-2; row flex justify-between text-sm rounded-md border border-border px-3 py-2; muted bg-muted/50 p-3. |
| INLINE: raw dl | Analytics :435, :444; BridgeRow :376; Patients :594 | Analytics, Patients | See 3.1. |

Defined but unused in admin: DetailSheet components/common/modal/DetailSheet.tsx:37; SettingsFacts components/common/settings/SettingsRows.tsx:33; LabelledRowCard components/common/LabelledRowCard.tsx:13; InfoGroup components/common/InfoGroup.tsx:45; CountLine components/common/CountLine.tsx:15.

Inline sites: 4.

### 3.20 Page-local helpers (duplicate candidates)

| Helper | Defined at | Duplicates |
|---|---|---|
| SectionTitle | pages/admin/Dashboard.tsx:72 | SectionHeading, Card title |
| SectionHeading | pages/admin/Analytics.tsx:159 | SectionTitle |
| KpiRow | pages/admin/Analytics.tsx:341 | StatGrid + StatCard map (also Dashboard Metrics) |
| BridgeRow | pages/admin/Analytics.tsx:376 | DescriptionList row |
| PanelChart | pages/admin/Analytics.tsx:123 | ChartCard + EmptyState + Text |
| Sparkline / AnalyticsChart | pages/admin/Analytics.tsx:117, :107 | ChartFrame (components/common/canvas/charts/parts.tsx:20) |
| Switcher | pages/admin/Analytics.tsx:171 | Select |
| LabelledFilter | pages/admin/Patients.tsx:145 | Field label |
| OptionFilter, ActorFilter | pages/admin/SystemActivity.tsx:373, :401 | FilterSelect, Combobox |
| PlanModal (two copies) | pages/admin/SubscriptionPlans.tsx:187; pages/admin/therapistDetails/SubscriptionPanel.tsx:226 | one shared plan modal |
| EditPlanModal, DiscountModal, ViewModal | pages/admin/PlanDetails.tsx:265, :273, :314 | PlanFormFields |
| NameFields, PasswordFields | pages/admin/Admins.tsx:192, :259 | TherapistAccountFields |
| ExpenseFields | pages/admin/CompanyExpenses.tsx:321 | FormSection + Field |
| ExportProgress | pages/admin/TherapistDetails.tsx:54 | Card + Meter |
| Flag | pages/admin/WhishPay.tsx:20 | Badge yes/no |
| Counter | pages/admin/BlogPostForm.tsx:80 | Text |
| ThemeToggle | pages/admin/SystemSettings.tsx:316 | SegmentedControl |
| WhatsAppStats, Heatmap | pages/admin/Analytics.tsx:703, :806 | DataTable / TableFrame |
| ChartPlaceholder | pages/admin/AiUsage.tsx:39 | ChartCard placeholder |

### 3.21 Font sizes

Raw font-size, font-weight or text-[...] classes in admin page files: 0.

Effective sizes reaching admin through shared components (10 distinct px values):

| Size | Source | Where it lands |
|---|---|---|
| 20px / 28px | text-page-title (styles/tokens.css:646) | PageHeader and DetailHeader h1 |
| 24px | text-2xl | StatCard value |
| 18px | text-lg (components/ui/empty.tsx:64) | EmptyState title |
| 16px | text-base; text-section-title (tokens.css:648) | Dialog, Drawer and Card titles; Text base; SectionNav items; Input and Textarea below md |
| 14px | text-sm (default body) | Button, Tabs, Select, Switch and Checkbox labels, table cells and headers, dd, dropdown items, Avatar fallback, EmptyState description |
| 13px | arbitrary text-[0.8125rem] (components/common/Breadcrumb.tsx:38) | Nested admin pages via shells/shared/AppShell.tsx:247 and shells/shared/PageBreadcrumb.tsx:18. Duplicates --text-small (tokens.css:636). |
| 12.8px | arbitrary text-[0.8rem] (components/ui/calendar.tsx:114, :123) | DatePicker popover weekday and caption labels (DateRangeFilter custom range, Field date inputs) |
| 12.48px | text-label token (tokens.css:640, line-height 1.1rem) | Label (components/common/Label.tsx:16, every form label), DescriptionList dt, StatCard label, IdentityCell subtitle, FilterSelect label, FormSection description, Field hint, Text size label |
| 12px | text-xs | Badge (ui/badge.tsx:7), Text size caption, StatCard hint, Tooltip, InfoTip bubble |
| 11.68px | text-error token (tokens.css:642) | FormFieldError (components/common/FormFieldError.tsx:20), every field error |
| 15px | arbitrary text-[15px] (components/common/CollapsibleCard.tsx:50) | BlogPostForm only |

Flagged: 12.48px is text-label (0.78rem). It is used on every form label and definition-list label. There is no literal 12.48px in the admin tree; the value comes from the token. Arbitrary sizes reachable from admin: 4 sites (Breadcrumb.tsx:38, ui/calendar.tsx:114, ui/calendar.tsx:123, CollapsibleCard.tsx:50).

### 3.22 Radii

Raw rounded-* classes in admin page files: 0. Arbitrary radii in admin files: 0.

Effective radii reaching admin (7 distinct values):

| Radius | Token or class | Where |
|---|---|---|
| 999px | rounded-full | Badge, Avatar, Switch (track and thumb), InfoTip trigger |
| 16px | rounded-xl (--radius-xl) | SectionNav default nav and items |
| 12px | rounded-lg (--radius-lg = --radius 0.75rem, tokens.css:99, :629) | Card, Dialog and AlertDialog, Alert, Empty and its icon tile, List frame, Tabs list, SegmentedControl track, Popover |
| 10px | rounded-md (--radius-md, tokens.css:628) | Button, Input, NativeSelect, InputGroup, DataTable frame, TableFrame, BoxRow, Tabs trigger, SegmentedControl option, StatCard icon tile, DropdownMenu content |
| 9px | arbitrary rounded-[9px] (CollapsibleCard.tsx:56) | BlogPostForm only |
| 8px | rounded-sm (--radius-sm, tokens.css:627) | DropdownMenu items (ui/dropdown-menu.tsx:92, :128, :211) |
| 4px | arbitrary rounded-[4px] (ui/checkbox.tsx:14) | Checkbox |

Off-scale: 9px and 4px are arbitrary; 9px exists only in CollapsibleCard.

### 3.23 Button heights in use

| Height | Class | Where | Count |
|---|---|---|---|
| 36px | h-9 (Button md) | Button without size, including FilterBar Apply and Clear, FormModal and ConfirmModal footers, Combobox and DatePicker triggers | 74 of 91 Button tags |
| 36px | h-9 (inputs) | Input, NativeSelect, InputGroup (SearchInput), Tabs list | not counted |
| 32px | h-8 (Button sm) | Explicit size sm Button and ButtonLink, including 2 square icon-only buttons | 17 tags |
| 32px | h-8 (shared, not Button) | DataTable pager step buttons (14 files), BackLink, SegmentedControl options | shared |
| 32px square | size-8 (icon-sm) | iconOnly sm: Therapists :82, BroadcastModal :177, RowActions inline and ⋯, FormModal close, ConfirmModal close; numbered pager page buttons | 2 direct, plus shared |
| 36px square | size-9 (icon, md iconOnly) | Drawer close, PasswordInput toggles | shared |
| 32px, non-square | h-8 px-2.5 boxed sm | CompanyExpenses :292-293 | 2 |
| 36px | h-9 (SystemActivity Prev and Next) | SystemActivity :290-291 (default size, not sm) | 2 |
| 18.4px | h-[1.15rem] | Switch track | 20 |
| 16px | size-4 | Checkbox | 11 |
| 32px / 40px | Avatar size-8 / size-10 | IdentityCell and EntityHeader avatars | shared |

No 44px touch targets (min-h-11, touch prop) are used in admin.

### 3.24 Tokens, styles and Tailwind config

- No tailwind.config.* exists in the project. The glob finds only vendor, node_modules, .worktrees, .merge-play and .claude copies. Tailwind v4 is CSS-first: @import 'tailwindcss' at resources/js/spa/styles/app.css:49; @theme inline at resources/js/spa/styles/tokens.css:456; @theme at tokens.css:623; further @theme blocks in styles/appointment-palette.css:134, :180, styles/print.css:15, styles/booking-public.css:54, styles/site.css:119.
- resources/js/spa/styles/admin.css:1-30 sets the admin brand: --primary: var(--brand-admin) (:12), dark (:17), colored rail (:22-23), avatar fallback deep (:28). Source colours in styles/palette.css: --brand-admin #3e6ab3 (:10), --brand-admin-deep #355a99 (:12), --dark-primary-physio #2a7ac0 (:39).
- Themes: styles/panel-theme.css (colored, white, dark) and styles/dark-theme.css.
- Type tokens (styles/tokens.css:634-649): --text-label 0.78rem / 1.1rem (the 12.48px value); --text-error 0.73rem; --text-small 0.8125rem; --text-caption 0.6875rem; --text-page-title 1.25rem; --text-section-title 1rem. Font family Manrope (tokens.css:625).
- Radius tokens (tokens.css:627-631): sm 8px, md 10px, lg 12px, xl 16px, modal 20px.
- Shell: resources/js/spa/shells/AdminShell.tsx:13-41 = ShellFrame + AppShell with header="none" and mobile="more". Maintenance Alert at AdminShell.tsx:30. Sidebar badges at shells/shared/SidebarNavGroups.tsx:76 and shells/shared/NavBadges.tsx:21, :30 (Badge). Mobile "More" is a bottom Drawer at shells/shared/MobileNav.tsx:115. Account menu uses DropdownMenu and Avatar (shells/shared/AccountMenu.tsx:31-40). Nested pages get PageBreadcrumb (AppShell.tsx:247).
- Shared pages behind admin wrappers: pages/admin/Exercises.tsx:4 to pages/shared/exercises/ExercisesPage.tsx (DropdownMenu, MediaCard, FilterBar, SummaryStrip, Tooltip); pages/admin/ExerciseDetails.tsx:4 to pages/shared/exercises/ExerciseDetailsPage.tsx (EntityHeader, DataTable, DescriptionList, Pagination); pages/admin/Templates.tsx:4 to pages/shared/templates/TemplatesPage.tsx (Card, DescriptionList, DropdownMenu, SearchInput, IconTile).

### 3.25 Other findings

- ConfirmModal variant "alert" and variant "danger" render identically (components/common/modal/ConfirmModal.tsx:63, :65).
- Active flags use Switch in some rows (Therapists :104, PlanDetails :114) and Checkbox in others (BlogCategories :76, CompanyExpenses :309).
- Analytics PRESETS (pages/admin/Analytics.tsx:57-63), WHATSAPP_OPTIONS (:64-70) and TOP_OPTIONS (:71-79) hold hard-coded English labels, not i18n keys. SystemActivity DATE_PRESETS (pages/admin/SystemActivity.tsx:39-44) uses t().
- The Analytics page uses DateRangeFilter; PeriodRangeToolbar, documented as the Analytics toolbar, is unused.
- SystemSettings has no visible page heading (pages/admin/SystemSettings.tsx:142, Page srTitle).
- The SystemActivity cursor nav uses 36px buttons, while the shared footer pager uses 32px.

### 3.26 Summary

| Category | Variants today | Target |
|---|---|---|
| Stat card / KPI / inline stat | StatCard (default, accent); SummaryStrip; 9 inline sites | 1 (StatCard) |
| Badge / pill / status chip | Badge (5 tones used); 2 inline chip/flag sites; 3 tone maps | 1 (Badge) |
| Button | 4 variants x 2 sizes (md h-9, sm h-8) + iconOnly; 3 components (Button, ButtonLink, ButtonAnchor) | 1 (Button) |
| Icon button | 5 forms (bare sm 32px, bare md 36px, boxed icon-only x2, InfoTip circle, PasswordInput bare md); 4 inline sites | 1 (Button iconOnly) |
| Toggle / switch | Switch (default); Checkbox used as toggle (BlogCategories :76); 2 disabled placeholders | 1 (Switch) |
| Checkbox | 1 (default size, text-sm label) | 1 (Checkbox) |
| Tabs | Tabs (default); SectionNav (default); SegmentedControl as tabs | 1 (Tabs) |
| Period chips / segmented | SegmentedControl default (via PeriodPicker and 2 direct); Analytics Switcher (native select); PeriodRangeToolbar (unused) | 1 (SegmentedControl) |
| Filter bar | FilterBar (immediate); SearchInput; FilterSelect; Combobox; DateRangeFilter; 3 local wrappers | 1 (FilterBar) |
| Data table | DataTable (framed, mobile list); TableFrame + hand-built table (4 + sr-only); 2 raw tables outside a frame (Analytics :830, SystemActivity :318) | 1 (DataTable) |
| Pagination | Footer pager (14 files); numbered pager (Therapists); inline Prev/Next nav (SystemActivity) | 1 (Pagination) |
| Empty state | EmptyState (default, compact); DataTable text fallback; 2 inline "not found" text blocks | 1 (EmptyState) |
| Page header | PageHeader (23 files); Page srTitle-only (SystemSettings); 2 section-heading helpers; 6 raw h2/h3 | 1 (PageHeader) |
| Detail header | EntityHeader (stacked and inline) on 3 admin pages and the shared exercise details page | 1 (EntityHeader) |
| Dialog / modal / drawer / confirm | FormModal (md, narrow, wide); ConfirmModal (confirm, danger, alert, where alert = danger); SettingsSaveConfirmModal; Drawer (1 use); 13 page-local modal components | 1 (FormModal) |
| Row action menu | RowActions (ghost) + DropdownMenu; outlined unused | 1 (RowActions) |
| Section card | Card (+ ChartCard, CollapsibleCard, SettingsSection, FormSection, Subsection); 12 inline section wrappers | 1 (Card) |
| Avatar / name cell | IdentityCell (11 files); Avatar direct (2 sites); inline name spans | 1 (IdentityCell) |
| Definition list | DescriptionList (1, 2, 3 cols); SummaryStrip; BoxList/BoxRow; 4 inline dl sites | 1 (DescriptionList) |

Total inline one-off sites across the 19 categories: 55 (excluding page-local modal bodies and the helpers in 3.20).

## 4. Formatters

Paths are absolute. `P/` below means `resources/js/spa/pages/admin/`. `S/` means `app/` (server formatters that produce the strings the SPA prints raw). Output marked RAW is an API string printed with no SPA formatting.

| Page | file:line | Kind | Helper | Output |
|---|---|---|---|---|
| Dashboard | resources/js/spa/pages/admin/Dashboard.tsx:55-57 | count | local `Intl.NumberFormat('en-US')` (`formatNumber`, used at 184, 191-192, 197, 211, 233, 246-247, 284) | "1,234"; Latin digits even in Arabic |
| Dashboard | P/Dashboard.tsx:192, 247 | count in hint | formatNumber inside `t()` | "1,234 active · 2 disabled"; "120 activation · 3 reminders" |
| Dashboard | P/Dashboard.tsx:201-202 | count (presence) | formatNumber + t() copy | "Live · 3 therapists · 1 patients · 2 admins" (copy has no singular) |
| Dashboard | P/Dashboard.tsx:217 | money, compact | RAW `monthly_revenue.current_label` (S/Domains/Subscriptions/Support/AdminDashboardMetricFormatter.php:25-38) | "$1.2k" (≥1,000, 1 dp), "$360" (whole), "$360.50" (fraction) |
| Dashboard | P/Dashboard.tsx:218 | percent change | RAW `change_label` (S/Domains/Subscriptions/Services/AdminBillingService.php:70 `sprintf('%+.1f%%')`) | "+12.5%", "-100.0%"; tone success if change_positive, else danger |
| Dashboard | P/Dashboard.tsx:220 | money, hint | template `vs. ${prior_label} prior month` (copy keys `admin.dashboard.vs`, `prior_month`) | "vs. $360 prior month" / "No prior-month data yet" |
| Dashboard | P/Dashboard.tsx:226-227 | storage | RAW `storage_labels.total` / `.average` (S/Core/Support/ByteFormatter.php:35-55 `compact`) | "220.2 KB", "1.5 GB", "0 B"; hint "220.2 KB avg · Across 3 therapists" |
| Dashboard | P/Dashboard.tsx:314 | relative time | RAW `item.time` (S/Domains/Analytics/Admin/Support/AdminDashboardActivityPresenter.php:28 `diffForHumans`) | "3 hours ago" (Carbon, English) or "Just now" |
| Dashboard | P/Dashboard.tsx:320 | meta text | RAW `item.meta` (server joins with " · ") | "Ada · 2,000 MB quota" (server number_format) |
| Dashboard | P/Dashboard.tsx:145 | role | RAW/t() | "Admin" / "Therapist" |
| Analytics | P/Analytics.tsx:294 | summary text | RAW `meta.summary` + `meta.cache.label` joined " · " (S/Http/Resources/Admin/Analytics/AnalyticsMetaResource.php:60-65 uses 'M j, Y') | "Nov 1, 2026 to Nov 30, 2026 compared with ..." |
| Analytics | P/Analytics.tsx:348 | count + change | formatCount(previous) (en-US, 0 dp) + RAW change.label | "↑ +12.5% vs 1,100"; previous 8.4 prints "vs 8" |
| Analytics | P/Analytics.tsx:359 | count/decimal + suffix | `formatCount(v, isInteger ? 0 : 1)` + RAW suffix | "1,234", "12.5", suffix as sent |
| Analytics | P/Analytics.tsx:364-365 | caption | RAW `card.secondary.text` | server text |
| Analytics | P/Analytics.tsx:393-394 | currency list | RAW `other_currencies.join(', ')` | "Shown in USD · also billed in EUR, GBP" |
| Analytics | P/Analytics.tsx:405 | money signed | analyticsFormat.formatMoney(change.absolute, cur, true) | "+$40" |
| Analytics | P/Analytics.tsx:406 | comparison | analyticsFormat.formatPrevious; fallback literal 'Not enough data' (English, not t()) | "vs $900", "vs 8.0%", "vs 15" |
| Analytics | P/Analytics.tsx:417 | money / percent / count | analyticsFormat.formatRevenueCard | "$2,500", "+$2,500", "−$40", "12.3%", "1,200"; null money/percent "—", null count "0" |
| Analytics | P/Analytics.tsx:436-445 | money bridge | formatMoney (signed on gains, minus on losses) | "$1,200" (start, MRR now); "+$300" gain; "−$120" loss |
| Analytics | P/Analytics.tsx:437-441 | count noun | analyticsFormat.people() | "1 therapist" / "3 therapists" |
| Analytics | P/Analytics.tsx:451-452 | money + change | formatMoney(cash.amount); RAW cash.change.label + t('vs') + money(previous) | "$1,240"; "+12.5% vs $1,100" |
| Analytics | P/Analytics.tsx:456 | money | formatMoney(cash.refunded) | "$0"; tone danger when > 0 |
| Analytics | P/Analytics.tsx:479-480 | count / money | formatCount(therapists); formatMoney(row.mrr) | "12"; "$360" |
| Analytics | P/Analytics.tsx:484 | percent | `formatCount(share, 1)%` | "45.5%" |
| Analytics | P/Analytics.tsx:495-498 | percent / hint | `formatCount(x, 1)%`, "—" if null; hint uses raw JS numbers; median via people() | "104.2%"; "3 of 10 who were paying at the start"; "14 days to pay" |
| Analytics | P/Analytics.tsx:516, 521 | count / percent | formatCount(size); `formatCount(percent, 0)%`; raw counts in title | "12"; "67%"; title "2 of 3 still paying" |
| Analytics | P/Analytics.tsx:509 | header | t('month') + index | "Month 0", "Month 1" |
| Analytics | P/Analytics.tsx:556, 599 | count · percent | `formatCount(value) · formatCount(percent,1)%` | "120 · 60.0%" |
| Analytics | P/Analytics.tsx:563 | count | formatCount(cancelled) + t() | "3 cancelled in this period" |
| Analytics | P/Analytics.tsx:607 | date | RAW `tracking_started_on` (S/.../AdminUsageAnalyticsService.php uses 'M j, Y') | "Nov 1, 2026" |
| Analytics | P/Analytics.tsx:637 | noun | hard-coded English 'days active' / 'therapists active' | n/a |
| Analytics | P/Analytics.tsx:651 | summary | RAW `usage.summary` + t() with RAW `tracking_started_on` | server text |
| Analytics | P/Analytics.tsx:668 | text | RAW `heatmap.busiest` (S/.../AdminSessionAnalyticsService.php:152 sprintf + number_format) | "Busiest: Tue at 10:00 with 14 sessions." |
| Analytics | P/Analytics.tsx:688 | date | RAW `delivery_started_on` | "Nov 1, 2026" |
| Analytics | P/Analytics.tsx:706 | percent + ratio | `formatCount(success_rate,1)%`; hint `formatCount(total-failed) of formatCount(total)` | "98.5%"; "47 of 48" |
| Analytics | P/Analytics.tsx:707 | count | formatCount(failed) | "2" |
| Analytics | P/Analytics.tsx:750 | count/decimal | `formatCount(Number(value), int ? 0 : 1)` | "1,200", "12.5" |
| Analytics | P/Analytics.tsx:786 | date or literal | RAW `row.last_seen ?? 'Never'` (S/.../AdminTherapistAnalyticsService.php:191 'M j, Y') | "Nov 5, 2026" / "Never" |
| Analytics | P/Analytics.tsx:787 | date | RAW `row.ends_at ?? '—'` ('M j, Y') | "Dec 31, 2026" |
| Analytics | P/Analytics.tsx:795 | count | t() with formatCount(total) | "Showing 8 of 1,234" |
| Analytics | P/Analytics.tsx:819 | day label | `String(row.day).slice(0, 3)` | "Mon" |
| Analytics | P/Analytics.tsx:821 | title | template `${row.day} HH:00, ${formatCount(value)} ${noun}` | "Monday 09:00, 3 sessions" / "1 session" |
| Analytics | P/Analytics.tsx:835 | hour label | `String(hour).padStart(2,'0')` + ':00' | "09:00" |
| Analytics | P/Analytics.tsx:843-844 | count | RAW `cell.value` in sr-only table (no grouping) | "1234" |
| Analytics | P/Analytics.tsx:57-79 | labels (not formatters) | hard-coded English presets and option labels ('7 days', 'Custom', 'Clinic reminder', 'Sessions', ...) | English in Arabic UI |
| Analytics charts | P/analyticsCharts.ts:103 | count | formatCount(total) donut centre (caption t 'subscribed') | "240" / "subscribed" |
| Analytics charts | P/analyticsCharts.ts:120 | count + percent | `${label}: ${formatCount(v)} (${percent.toFixed(1)}%)` | "Paying: 120 (60.0%)" |
| Analytics charts | P/analyticsCharts.ts:158-161, 195-198, 209, 217 | money | formatMoney (en-US symbol map, signed legend, ticks) | tooltip "New: +$40"; footer "Net change: +$40"; ticks "$0", "−$500", "$1,000" |
| Analytics charts | P/analyticsCharts.ts:269, 395, 462, 486 | count | formatCount in tooltips/footers | "Sent: 12" / "Failed: 0" / "not tracked"; footer "Total: 42" |
| Analytics charts | P/analyticsCharts.ts:285-292 | count · percent | funnelText: formatCount + `toFixed(0)%` (narrow) or `toFixed(1)` via t() "of previous" and "of <first>" | narrow "1,234  ·  45%"; wide "1,234  ·  45.0% of previous  ·  85.0% of leads" |
| Analytics charts | P/analyticsCharts.ts:343-346 | label + count | template `Week of ${label}` (server label); `formatCount + t('active_therapists')` (no singular) | "Week of Nov 3"; "1 active therapists" (no plural handling) |
| Analytics charts | P/analyticsCharts.ts:420-421 | count | t() histogram_one / histogram_many with formatCount | "12 therapists have <bucket> <unit>" |
| Analytics charts | P/analyticsCharts.ts:511-512 | hour | `${label}:00`; t() hour_one / hour_many | "09:00"; "1 hour" / "5 hours" |
| Analytics charts | P/analyticsCharts.ts:534-535 | count | t() days_active_count / therapists_active_summed | "3 days active"; "3 therapists active (summed over dates)" |
| analyticsFormat | P/analyticsFormat.ts:5-7 | count | `toLocaleString('en-US', {min,max fraction digits})` (formatCount) | "1,234", "3.46" (2 dp); always Latin digits |
| analyticsFormat | P/analyticsFormat.ts:9-17 | money | formatMoney: symbols USD $, EUR €, GBP £, else `${n} ${CODE}`; whole if ≥1,000 or integer; minus is U+2212; signed adds "+" | "$12.50", "$12", "€1,235", "−£40", "+$40", "$0", "500 LBP", "—" |
| analyticsFormat | P/analyticsFormat.ts:19-23 | percent / money / count | formatRevenueCard | "12.3%", "1,200", "0" for null |
| analyticsFormat | P/analyticsFormat.ts:25-30 | comparison | formatPrevious | "vs $900", "vs 8.0%", "vs 15" |
| analyticsFormat | P/analyticsFormat.ts:32-34 | count noun | people() | "1 therapist", "1,200 therapists" |
| Billing | P/Billing.tsx:96 | money (with currency) | RAW `row.amount` = S/Domains/Subscriptions/Support/PaymentTableRowFormatter.php:60 `PlatformMoney::format(amount, currency)` | "$360 USD", "$49.50 USD" |
| Billing | P/Billing.tsx:123 | money total | RAW `stats.total_paid_formatted` (PaymentPageResource.php:45, PlatformMoney 'USD') | "$1,234 USD" |
| Billing | P/Billing.tsx:124-126 | count | `.toLocaleString()` with NO locale (browser default, not app language) | "1,234" on an en-US browser |
| Billing | P/Billing.tsx:132-133 | count + English literal | `${meta.total.toLocaleString()} payments` (literal "payments", not t()); t() with toLocaleString() | "1,234 payments" |
| Billing | P/Billing.tsx:105 | date | RAW `billing_date` (PaymentTableRowFormatter.php:65 'Y-m-d'), no render fn | "2026-10-03" / "—" |
| Billing | P/Billing.tsx:184 | mobile text | template `${amount} · ${status_label}` | "$360 USD · Paid" |
| Billing | P/Billing.tsx:214-216 | currency | hard-coded aria-hidden "$" prefix + `currency || 'USD'` | "$ [360.00] USD" |
| Billing | P/Billing.tsx:59 (edit prefill) | number | RAW `amount_raw` (PaymentTableRowFormatter.php:61 number_format 2 dp, no separators) | "360.00" |
| Storage | P/Storage.tsx:51 | count | `row.file_count.toLocaleString('en-US')` | "1,234" |
| Storage | P/Storage.tsx:52 | storage | RAW `used_label` (StorageOverviewResource.php:61 ByteFormatter::compact) | "0 B", "512 B", "220.2 KB", "1.5 MB", "2.0 GB" (always 1 dp past bytes) |
| Storage | P/Storage.tsx:53 | storage (quota) | RAW `quota_label` (StorageOverviewResource.php:62: ≥1,024 MB → round(GB,1) + " GB", else "N MB") | "5 GB", "1.5 GB", "512 MB" |
| Storage | P/Storage.tsx:60, 63 | percent | `${used_percent}%` RAW float, no rounding | "87.5%" as sent |
| Storage | P/Storage.tsx:88 | storage | RAW `total_used_label` (default '0 B'); label count via t() | "1.2 GB"; "Total used (across 3 therapists)" |
| Storage | P/Storage.tsx:89-90 | count | `String(n)`, no grouping | "1234" |
| Storage | P/Storage.tsx:109 | mobile text | template with RAW labels + `file_count.toLocaleString('en-US')` | "220.2 KB / 5 GB · 4% · Normal · 1,234 files" |
| SystemErrors | P/SystemErrors.tsx:66, 126 | date-time | RAW `datetime_full` (S/Http/Resources/Admin/System/SystemErrorRowResource.php:40 'Y-m-d H:i:s') | "2026-11-21 19:53:46" |
| SystemErrors | P/SystemErrors.tsx:67, 127-128 | text | RAW `user` ("System" if none), `url`, `url_preview` (Str::limit 48) | server strings |
| SystemErrors | P/SystemErrors.tsx:69, 103 | text | RAW `preview` (whitespace collapsed, Str::limit 120) | server text |
| SystemErrors | P/SystemErrors.tsx:133 | pre | RAW `message_stack_trace` | raw trace |
| SystemActivity | P/SystemActivity.tsx:167 | count | local `formatCount` = `Intl.NumberFormat('en-US')` (L480-482) | "1", "1,234" |
| SystemActivity | P/SystemActivity.tsx:176 | relative | RAW `time_ago` in `<time>` (S/Http/Resources/Admin/System/SystemActivityRowResource.php:37 diffForHumans); title `${timestamp} ${timezone}` | "3 hours ago" |
| SystemActivity | P/SystemActivity.tsx:177 | date-time | RAW `time_exact` (SystemActivityRowResource.php:38 'M j, g:i A') | "Nov 21, 7:53 PM" |
| SystemActivity | P/SystemActivity.tsx:180 | literal | t('time_not_recorded') when timestamp is '-' | "Time not recorded" |
| SystemActivity | P/SystemActivity.tsx:271 | mobile | RAW `time_ago ?? timestamp` | "3 hours ago" |
| SystemActivity | P/SystemActivity.tsx:284 | count | formatCount in pager | "Showing 1 to 100 events" |
| SystemActivity | P/SystemActivity.tsx:304 | date-time | RAW `timestamp` in details modal (S/Core/Audit/Services/SystemActivityAdminService.php:257 'Y-m-d H:i') | "2026-11-21 19:53" |
| SystemActivity | P/SystemActivity.tsx:322 | text | RAW change before/after | server text |
| SystemActivity | P/SystemActivity.tsx:246 | count | String(option) | "100", "200", "500" |
| Therapists | P/Therapists.tsx:120-122 | count | `(stats.x ?? 0).toLocaleString()` (no locale) | "1,234" |
| Therapists | P/Therapists.tsx:75, 81 | RAW | `phone_display` (server PhoneDisplayFormatter), `email` | server strings |
| Therapists | P/Therapists.tsx:98 | label | RAW `subscription.label` (AdminTherapistSubscriptionBadge.php: plan name ucfirst, else 'Active'/'Expired', or 'None') | "Pro", "Active", "None" |
| TherapistDetails | P/TherapistDetails.tsx:65 | duration | `Math.max(1, ceil(eta_seconds/60))` in t() | "— ~3 min remaining" / "— Estimating…" |
| TherapistDetails | P/TherapistDetails.tsx:75 | percent | `${percent}%` RAW export progress | "42%" |
| TherapistDetails | P/TherapistDetails.tsx:125, 127, 149 | RAW | `account_status`, "plan · status", `subscription_plan` | "Active", "Pro · Active", "None" |
| TherapistDetails | P/TherapistDetails.tsx:148 | count | `total_patients.toLocaleString()` (no locale) | "1,234" |
| ProfilePanel | P/therapistDetails/ProfilePanel.tsx:26 | phone | RAW `phone_display` | server string |
| ProfilePanel | P/therapistDetails/ProfilePanel.tsx:27 | date | RAW `registration_date` (TherapistAdminDetailService.php:123 'Y-m-d' or 'N/A'); '—' only if empty | "2026-11-21" / "N/A" |
| ProfilePanel | P/therapistDetails/ProfilePanel.tsx:28 | date-time | RAW `last_login_at` (TherapistAdminDetailService.php:124 'M j, Y · g:i A') | "Nov 21, 2026 · 7:53 PM" / "—" |
| ActivityPanel | P/therapistDetails/ActivityPanel.tsx:21 | label | RAW `period_label` | server text |
| ActivityPanel | P/therapistDetails/ActivityPanel.tsx:52-54 | count | raw JS number passed to StatCard (no locale, no grouping) | "1234" |
| SubscriptionPanel | P/therapistDetails/SubscriptionPanel.tsx:68 | duration | RAW `duration` (SubscriptionTableRowFormatter::formatDuration) | "1 month", "12 months", "—" |
| SubscriptionPanel | P/therapistDetails/SubscriptionPanel.tsx:69 | money (no currency) | RAW `total_price` (PlatformMoney, no code) | "$50", "$49.50" |
| SubscriptionPanel | P/therapistDetails/SubscriptionPanel.tsx:73, 79 | date-time | RAW `created_at` (SubscriptionTableRowFormatter.php:118 'Y-m-d' + NBSP + 'H:i') | "2026-11-21 19:53" (NBSP) |
| SubscriptionPanel | P/therapistDetails/SubscriptionPanel.tsx:77 | days | t('plus_days') = "+:days" | "+30" |
| SubscriptionPanel | P/therapistDetails/SubscriptionPanel.tsx:85-93 | days left | SPA t(): 'Expired' / 'Ends today' / '1 day left' / 'N days left' | "45 days left" |
| SubscriptionPanel | P/therapistDetails/SubscriptionPanel.tsx:103 | date | RAW `renewal_date` (TherapistAdminDetailService.php:133 'Y-m-d' or 'N/A') | "2026-12-31" / "N/A" |
| SubscriptionPanel | P/therapistDetails/SubscriptionPanel.tsx:120 | date-time | RAW `subscription_ends_at` (TherapistAdminDetailService.php:214 'M j, Y · H:i') | "Dec 31, 2026 · 23:59" |
| SubscriptionPanel | P/therapistDetails/SubscriptionPanel.tsx:123-124 | relative | RAW `subscription_ends_at_human` (diffForHumans) inside t('ends_when' / 'expired_when') | "Ends 3 days from now" (Carbon English) |
| SubscriptionPanel | P/therapistDetails/SubscriptionPanel.tsx:106 | label | RAW `subscription_status` | "Active", "Expired", "Cancelled", "None" |
| QuotaPanel | P/therapistDetails/QuotaPanel.tsx:43 | count | RAW `amount` (QuotaLimitRowFormatter.php:41 '+'.amount) | "+10" |
| QuotaPanel | P/therapistDetails/QuotaPanel.tsx:45, 121 | date-time | RAW `created_at` (QuotaLimitRowFormatter.php:68 'Y-m-d' + NBSP + 'H:i') | "2026-11-21 19:53" |
| QuotaPanel | P/therapistDetails/QuotaPanel.tsx:67, 77, 79 | storage | RAW `used_label`, `quota_label`, `remaining_label` | "220.2 KB", "5 GB", "—" |
| QuotaPanel | P/therapistDetails/QuotaPanel.tsx:68 | percent | `${used_percent}%` RAW | "87.5%" |
| QuotaPanel | P/therapistDetails/QuotaPanel.tsx:78, 109 | count | `.toLocaleString()` (no locale) | "1,234" |
| QuotaPanel | P/therapistDetails/QuotaPanel.tsx:98 | label | RAW `patient_limit_breakdown` (TherapistUsageFormatter: number_format + ' + ' ) | "1,000 + 20" / "Unlimited" |
| QuotaPanel | P/therapistDetails/QuotaPanel.tsx:102-103 | count | t('plan_extra_total') with toLocaleString() | "Plan 1,000 + extra 20 = 1,020 total" |
| QuotaPanel | P/therapistDetails/QuotaPanel.tsx:110 | count | RAW `remaining_patients_label` (number_format or "—") | "1,234" |
| Patients | P/Patients.tsx:286-289 | count | `(stats.x ?? 0).toLocaleString()` (no locale) | "1,234" |
| Patients | P/Patients.tsx:241, 346 | RAW | `phone_display` (+ t 'guardian' tag) | server string |
| Patients | P/Patients.tsx:252 | label | RAW `case_status` (AdminPatientListStatus.php:38 'Open'/'Closed') | "Open" |
| PatientDetail | P/PatientDetail.tsx:88 | text | `${file_no} · ${discipline}` | "P-102 · Physiotherapy" |
| PatientDetail | P/PatientDetail.tsx:115 | date | RAW `date_of_birth` (AdminPatientDetailResource.php:70 'M d, Y'), '—' if null | "Mar 05, 2026" |
| PatientDetail | P/PatientDetail.tsx:116 | age | RAW `age` (string) | server text |
| PatientDetail | P/PatientDetail.tsx:118 | phone | RAW `phone_display` | server string |
| PatientDetail | P/PatientDetail.tsx:166 | date | RAW `first_visit` (AdminPatientDetailResource.php:98 'M d, Y') | "Nov 05, 2026" |
| PatientDetail | P/PatientDetail.tsx:184 | date | RAW `created_on` ('M d, Y') | "Nov 05, 2026" |
| PatientDetail | P/PatientDetail.tsx:185 | date-time | RAW `last_login_at` (AdminPatientDetailResource.php:81 'M j, Y · g:i A') | "Nov 21, 2026 · 7:53 PM" (note 'M j' here vs 'M d' above) |
| PatientDetail | P/PatientDetail.tsx:268 | relative | RAW `portal.last_sent` (diffForHumans) inside t('last_sent') | "… 2 hours ago" |
| PatientDetail | P/PatientDetail.tsx:257 | label | `capitalize(relationship)` (English-only) | "Mother" |
| Leads | P/Leads.tsx:60 | count + copy | summaryOf: `total.toLocaleString('en-US')` + hard-coded English 'lead'/'leads', 'matching “…”', 'with active filters' (sr-only) | "3 leads matching “x” with active filters" |
| Leads | P/Leads.tsx:151 | count | `total.toLocaleString('en-US')` | "1,234" |
| Leads | P/Leads.tsx:115, 121, 131 | RAW | `source_label`, `status_label`, `notes_preview` | server strings |
| Leads | P/Leads.tsx:126 | date | RAW `follow_up_label` (TherapistLeadRowResource.php:43 DisplayDate 'M j, Y') | "Nov 5, 2026" |
| Leads | P/Leads.tsx:176 | mobile | template `${phone_display} · ${status_label}` | server strings |
| ContactSubmissions | P/ContactSubmissions.tsx:155 | count | `total.toLocaleString('en-US')` | "1,234" |
| ContactSubmissions | P/ContactSubmissions.tsx:224 | date-time | RAW `submitted_at` in `<time>` after t('submitted') (ContactSubmissionRowPresenter.php:49 'Y-m-d H:i') | "Submitted 2026-11-21 19:53" |
| ContactSubmissions | P/ContactSubmissions.tsx:231, 247-248 | RAW | `phone`, `ip_address`, `user_agent` | server strings |
| BlogPosts | P/BlogPosts.tsx:74 | date | RAW `published_at` (BlogPostRowResource.php:38 DisplayDate 'M j, Y') or '—' | "Nov 5, 2026" |
| BlogPosts | P/BlogPosts.tsx:75 | relative + exact | RAW `updated_at` (diffForHumans) in span; title RAW `updated_exact` (BlogPostRowResource.php:40 'M j, Y H:i') | "2 hours ago"; title "Nov 21, 2026 19:53" |
| BlogPosts | P/BlogPosts.tsx:68 | label | RAW `locale` | "en" / "ar" |
| BlogPostForm | P/BlogPostForm.tsx:77, 80-87, 290, 294 | count / words | wordCount = whitespace split; Counter: t('counter_words' / 'counter_characters') with raw JS count and range | "120 words · aim for 40 to 60"; "250 characters · aim for up to 300" |
| BlogPostForm | P/BlogPostForm.tsx:128-129, 369 | duration | readingTime = max(1, ceil(words/200)) + t('min_read') | "3 min read" |
| BlogPostForm | P/BlogPostForm.tsx:373-374 | date-time | RAW `published_at` / `content_updated_at` (BlogPostFormResource.php:63-64 'M j, Y · H:i'); fallback copy | "Nov 21, 2026 · 19:53" |
| BlogPostForm | P/BlogPostForm.tsx:258 | size (static copy) | t('jpeg_png_or_webp_up_to_8_mb_and_6000_pixels') | "Up to 8 MB and 6000 pixels on the longest side" |
| BlogPostForm | P/BlogPostForm.tsx:477 | size (static copy) | t('maximum_200_kb_images_are_not_imported') | "Maximum 200 KB" |
| BlogCategories | P/BlogCategories.tsx:72 | count | `String(row.posts_count)` | "12" |
| BlogCategories | P/BlogCategories.tsx:87 | number | RAW `sort_order` | "3" |
| BlogCategories | P/BlogCategories.tsx:138 | count copy | t(... posts_count, value) | "This category is used by 3 posts." |
| CompanyExpenses | P/CompanyExpenses.tsx:135 | money (2 dp) | RAW `amount_label` (CompanyExpenseResource.php:39 CurrencyFormatter::format 'USD') | "$1,234.50", "$360.00" |
| CompanyExpenses | P/CompanyExpenses.tsx:136 | date | RAW `paid_at_label` (DisplayDate 'M j, Y') or '—' | "Nov 5, 2026" |
| CompanyExpenses | P/CompanyExpenses.tsx:158 | count | `(meta.total ?? 0).toLocaleString('en-US')` | "1,234" |
| CompanyExpenses | P/CompanyExpenses.tsx:341 | money input | RAW `amount` (number_format 2 dp, '.' decimal, no separators) prefilled on edit | "360.00" |
| WhishPay | P/WhishPay.tsx:32 | money | RAW `amount_label` (WhishIntentDetailResource.php:31 CurrencyFormatter + ' ' + code) | "$50.00 USD" |
| WhishPay | P/WhishPay.tsx:30, 129 | RAW | `status`, `currency` | server strings |
| WhishPay | P/WhishPay.tsx:55-57, 155 | RAW | event `type`, `at`; intent `summary` (WhishIntentRowResource.php:30 purpose · CurrencyFormatter · status) | "2026-11-21 19:53"; "subscription · $50.00 USD · pending" |
| AiUsage | P/AiUsage.tsx:22 (used at 163-165, 218-223, 251) | count | `Number(v).toLocaleString('en-US')` | "1,234" |
| AiUsage | P/AiUsage.tsx:153 | date-time | RAW `created_at` in `<time>` (AiUsageAdminService.php:226 'M j, g:i A'); title RAW `created_at_full` | "Nov 21, 7:53 PM" |
| AiUsage | P/AiUsage.tsx:166 | duration | RAW `duration_label` (AiUsageAdminService.php:306-313: number_format(ms/1000,1)+'s', else "Nms") | "1.2s", "850ms" |
| AiUsage | P/AiUsage.tsx:215 | label | RAW `cache.label` (AiUsageResource.php:69-71) | "Metrics cached for 5 minutes" |
| AiUsage | P/AiUsage.tsx:174 | label | RAW `period_label` (monthly or "YYYY-MM-DD to YYYY-MM-DD") | "2026-11-01 to 2026-11-21" |
| AiUsage | P/AiUsage.tsx:218-219 | delta | RAW `request_trend` / `token_trend` (AiUsageAdminService.php:295-303 number_format, '+' only when positive) | "+12 vs prior period"; "0 vs prior period"; "-3 vs prior period" |
| AiUsage | P/AiUsage.tsx:222 | count | t('count_failed', count) | "3 failed" |
| CaseBriefLimits | P/CaseBriefLimits.tsx:81 | count | template with RAW JS numbers (no grouping) | "1234 / 500" |
| CaseBriefLimits | P/CaseBriefLimits.tsx:105, 107 | count | `toLocaleString('en-US')` | "1,234" |
| CaseBriefLimits | P/CaseBriefLimits.tsx:137 | mobile | template with raw numbers + RAW status_label | "12 / 40 · Active" |
| CaseBriefLimits | P/CaseBriefLimits.tsx:182 | count copy | t(... min_limit) raw | "cannot be below the value … 12" |
| PlanDetails | P/PlanDetails.tsx:96 | money (no code) | RAW `total_price` (SubscriptionTableRowFormatter via PlatformMoney) | "$50", "$49.50" |
| PlanDetails | P/PlanDetails.tsx:97, 233, 250 | date-time | RAW `created_at` ('Y-m-d' + NBSP + 'H:i'); `cancelled_at` (PlanSubscriptionRowResource.php:38 'Y-m-d H:i' or '—') | "2026-11-21 19:53" |
| PlanDetails | P/PlanDetails.tsx:116, 248 | date | RAW `expiry_date` (PlanDiscountRowResource.php:41 'Y-m-d' or 'No expiry') | "2026-12-31" / "No expiry" |
| PlanDetails | P/PlanDetails.tsx:150 | money (no code) | RAW `price_label` (SubscriptionPlanLabels::money → PlatformMoney) | "$360" |
| PlanDetails | P/PlanDetails.tsx:152 | count | `max_patients.toLocaleString()` (no locale) | "1,200" |
| PlanDetails | P/PlanDetails.tsx:153 | storage | RAW `storage_label` (SubscriptionPlanPricing::formatStorage: GB int or 1 dp, else MB) | "5 GB", "512 MB" |
| PlanDetails | P/PlanDetails.tsx:154, 249 | RAW | `billing_periods` ("1 month, 12 months" or "None selected") | server string |
| PlanDetails | P/PlanDetails.tsx:110, 246 | RAW | discount `value` ("10%" or "$5") | server string |
| PlanFormFields | P/PlanFormFields.tsx:58 | money hint | `limits.price_lt.toLocaleString()` (no locale, no currency sign) | "… 1,000" in hint copy |
| PlanFormFields | P/PlanFormFields.tsx:66, 100 | count hint | `max_storage_gb_max.toLocaleString()`, `desc_max.toLocaleString()` | "1,000" |
| PlanFormFields | P/PlanFormFields.tsx:63, 106 | count hint | raw limits | "999" |
| SubscriptionPlans | P/SubscriptionPlans.tsx:105 | money | RAW `price_label` (PlatformMoney) | "$360" |
| SubscriptionPlans | P/SubscriptionPlans.tsx:110, 169 | count | `max_patients.toLocaleString()` (no locale); t('up_to') | "Up to 1,200" |
| SubscriptionPlans | P/SubscriptionPlans.tsx:111 | storage | RAW `storage_label` / t('total_storage') | "5 GB total storage" |
| SubscriptionPlans | P/SubscriptionPlans.tsx:143 | money + t | t('price_per_month', {price: RAW price_label}) (':price / month') | "$12 / month" |
| SubscriptionPlansViewMode | P/SubscriptionPlansViewMode.tsx:52-53, 66, 71 | money | RAW `discounted_total_label` / `base_total_label` / `monthly_price_label` | "$324" (struck base), "$27 / month" |
| SubscriptionPlansViewMode | P/SubscriptionPlansViewMode.tsx:80 | RAW | `discount.label · expiry_label` | server text |
| SubscriptionPlansViewMode | P/SubscriptionPlansViewMode.tsx:82 | count | `plan.max_patients.toLocaleString()` (no locale) | "1,200" |
| SubscriptionPlansViewMode | P/SubscriptionPlansViewMode.tsx:83-85 | storage | RAW `max_storage_label`; t('total_storage') | "5 GB" |
| TherapistPlanFields | P/TherapistPlanFields.tsx:72 | money | `item.price.toLocaleString('en-US', {maximumFractionDigits: 0})` inside t('plan_option') ":name — $:price / mo" | "Pro — $50 / mo" (49.50 shows "$50") |
| TherapistPlanFields | P/TherapistPlanFields.tsx:35, 89 | duration | monthsLabel: t('1_month') / t('n_months') | "1 month", "12 months" |
| TherapistPlanFields | P/TherapistPlanFields.tsx:39, 92 | days | t('n_days') | "30 days" |
| TherapistPlanFields | P/TherapistPlanFields.tsx:40, 125 | duration sentence | durationLabel in t('subscription_access_will_last_from_now') | "access will last from now … 30 days" |
| TherapistPlanFields | P/TherapistPlanFields.tsx:116-117 | RAW | discount `desc` and `durations_label` (TherapistPlanOptionResource.php:80 "10% off · valid until 2026-12-31") | server text |
| PlanFormFields/ExerciseLibraryImport | P/ExerciseLibraryImport.tsx:97 | percent | RAW `progress.percent` + '%' | "42%" |
| ExerciseLibraryImport | P/ExerciseLibraryImport.tsx:189 | count | `(wipe.count ?? 0).toLocaleString()` (no locale) | "1,234" |
| BroadcastModal | P/BroadcastModal.tsx:239, 263 | count + plural | tChoice(count) | "3 therapists" (Arabic digits in ar) |
| BroadcastModal | P/BroadcastModal.tsx:176 | label | RAW `user.role` | "admin" / "therapist" |
| Admins | P/Admins.tsx:95 | date | RAW `created_at` or '—' (format not traced in server) | server string |
| Admins | P/Admins.tsx:171 | phone (out of kinds) | lib/phone formatTelInputDisplay | phone |
| Shared Pagination | resources/js/spa/components/common/Pagination.tsx:117-118, 137, 167, 232 | count | lib/format.ts:8-11 formatNumber (`toLocaleString(intlLocale(document lang))`): Intl en-US in English, Arabic digits in Arabic | "Showing 1–100 of 1,234 therapists" |
| Shared DatePicker | resources/js/spa/components/common/DatePicker.tsx:103 | date | date-fns `format(selected, 'PP')` in English; lib/dates formatDay in Arabic; stored value yyyy-MM-dd | "Nov 21, 2026" / "٢١ نوفمبر ٢٠٢٦" |
| Shared NavBadges | resources/js/spa/shells/shared/NavBadges.tsx:21, 30 | count | raw integer in a danger Badge, hidden at 0 | "3" |
| AdminShell | resources/js/spa/shells/AdminShell.tsx | none | no formatting (maintenance alert only) | n/a |

**Distinct formats by kind (what the admin actually prints)**

- Calendar date: "Nov 5, 2026" (server 'M j, Y', most RAW dates); "Nov 05, 2026" (server 'M d, Y', patient DOB, created_on, first_visit); "2026-11-21" (server 'Y-m-d': billing_date, registration_date, renewal_date); "Nov 21, 2026" (DatePicker, en) / "٢١ نوفمبر ٢٠٢٦" (DatePicker, ar).
- Date-time: "2026-11-21 19:53:46" (system errors, 'Y-m-d H:i:s'); "2026-11-21 19:53" ('Y-m-d H:i': system activity timestamp, contact submitted_at, plan/discount/subscription cancelled_at); "2026-11-21 19:53" with a non-breaking space ('Y-m-d' + NBSP + 'H:i': subscription, validity and quota created_at); "Dec 31, 2026 · 23:59" ('M j, Y · H:i': subscription end, blog published/updated content); "Nov 21, 2026 · 7:53 PM" ('M j, Y · g:i A': last login, therapist and patient); "Nov 21, 2026 19:53" (blog updated_exact, 'M j, Y H:i'); "Nov 21, 7:53 PM" ('M j, g:i A': activity time_exact, AI created_at).
- Relative time: "3 hours ago" / "3 days from now" (Carbon diffForHumans, English, server-side). Fallbacks in the SPA: "Just now" (dashboard), "Never" (analytics last seen), "—", "N/A" (server registration/renewal).
- Clock: "09:00" (SPA hour labels); "Mon" (heatmap day label, 3-letter slice); "3 min read" (blog reading time, SPA).
- Money: "$360" (PlatformMoney without code; plan price, plan total, add-on, discount); "$49.50" (PlatformMoney/analyticsFormat, cents only under 1,000); "$360 USD" (billing amount and total paid: PlatformMoney with currency code); "$360.00" / "$1,234.50" (CurrencyFormatter, always 2 dp: company expenses, Whish); "$1.2k" (dashboard revenue, compact); "+$40" / "−$40" (analytics signed, U+2212 minus); "€1,235", "£" (analytics symbol map only); "500 LBP" (analytics fallback); "—" for null. Edit inputs use raw "360.00". The Therapist plan picker drops cents ("$50" for 49.50).
- Percent: "12.3%" (analyticsFormat, 1 dp); "60.0%" (donut and funnel toFixed(1)); "45%" (funnel narrow, cohort cells); "+12.5%" / "-100.0%" (server signed change labels; the dashboard uses sprintf %+.1f, AnalyticsBuckets uses '+' only when positive); "87.5%" (storage used_percent, raw, unrounded).
- Storage size: "0 B", "512 B", "220.2 KB", "1.5 MB", "2.0 GB" (ByteFormatter::compact, always 1 dp past bytes); quota "5 GB", "1.5 GB", "512 MB" (server). The SPA itself formats no bytes.
- Duration: "1.2s" / "850ms" (AI); "~3 min remaining" (export ETA, SPA ceil); "1 month", "12 months", "N days" (plan and subscription, server); "14 days to pay" (SPA people()).
- Count: "1,234" via Intl.NumberFormat('en-US') or toLocaleString('en-US') (Dashboard, SystemActivity, AiUsage, Leads, Contact, CaseBrief, CompanyExpenses, Storage, Analytics); "1,234" via bare toLocaleString() (Billing, Therapists, TherapistDetails, Patients, QuotaPanel, PlanDetails, PlanFormFields, Plans, ExerciseLibraryImport): depends on the browser locale, not the app language; raw "1234" (Storage counts, BlogCategories posts_count, CaseBrief used/limit, Analytics retention hints, ActivityPanel StatCards); decimals "12.5", "3.46".
- Plurals: "1 therapist" / "3 therapists" (people(), tChoice); "1 active therapists" (analytics tooltip has no singular); "1 hour" / "5 hours".
- Digits by language: Analytics, Dashboard and the bare en-US helpers always print Latin digits; Pagination (lib/format) and t() plain numerals print Arabic digits in Arabic; a comma-grouped string from formatNumber stays Latin inside t(); server strings are always Latin.
- Not used in admin: lib/format.ts formatNumber is imported only by the shared Pagination; lib/dates/format.ts is used only by DatePicker; lib/format/statementAmount.ts is physio.

## 5. Status values

| Status | Page | file:line | Control | Colour | Label |
|---|---|---|---|---|---|
| Urgent (expired subscriptions card) | Dashboard | resources/js/spa/pages/admin/Dashboard.tsx:264, 281 | Badge + StatCard edge | danger | admin.dashboard.urgent "Urgent" |
| Review (payment alerts card) | Dashboard | P/Dashboard.tsx:265 | Badge + StatCard edge | warning | admin.dashboard.review "Review" |
| Monitor (high storage users card) | Dashboard | P/Dashboard.tsx:266 | Badge + StatCard edge | neutral | admin.dashboard.monitor "Monitor" |
| New (pending activations card) | Dashboard | P/Dashboard.tsx:267 | Badge + StatCard edge | success | admin.dashboard.new "New" |
| Action (expiring 7 days card) | Dashboard | P/Dashboard.tsx:237 | Badge + StatCard tone | warning | admin.dashboard.action "Action" |
| Recent activity badge | Dashboard | P/Dashboard.tsx:315 | Badge via statusTone(server badge_variant) | success / warning / danger / neutral by event | server badge_label (AdminDashboardActivityPresenter.php:40-192) |
| Revenue change up / down | Dashboard | P/Dashboard.tsx:218-219 | Coloured StatCard delta | success (change_positive) / danger / neutral (no prior) | server change_label; "No prior-month data yet" |
| Live / Connecting | Dashboard | P/Dashboard.tsx:201 | Text | none | admin.dashboard.live / connecting |
| Subscription donut: Paying | Analytics | P/Analytics.tsx:546-572; server S/Domains/Analytics/Admin/Services/AdminSubscriptionAnalyticsService.php:52 | Donut slice + legend RowButton | teal (--chart-teal) | server "Paying" |
| Subscription donut: Complimentary | Analytics | same, :53 | Donut + legend | teal-soft | server "Complimentary" |
| Subscription donut: Trial | Analytics | same, :54 | Donut + legend | slate | server "Trial" |
| Subscription donut: In grace | Analytics | same, :55 | Donut + legend | amber | server "In grace" |
| Subscription donut: Expiring (0 to 30 days) | Analytics | same, :56 | Donut + legend | amber-soft | server "Expiring (0 to 30 days)" |
| Engagement segment: Power | Analytics | P/Analytics.tsx:593-600; server S/.../AdminTherapistAnalyticsService.php:305-306 | Legend swatch (no badge) | teal | server "Power" |
| Engagement segment: Active | Analytics | same | Legend swatch | teal-soft | server "Active" |
| Engagement segment: At risk | Analytics | same | Legend swatch | amber | server "At risk" |
| Engagement segment: Dormant | Analytics | same | Legend swatch | slate-soft | server "Dormant" |
| Attention: expiring_inactive | Analytics | P/Analytics.tsx:91-96, 783 | Badge | warning | server reason_label "Expiring in 7 days and inactive" (S/.../AdminAnalyticsDefinitions.php:77) |
| Attention: in_grace | Analytics | same | Badge | warning | "In grace" |
| Attention: paying_inactive | Analytics | same | Badge | warning | "Paying but inactive" |
| Attention: reminders_failing | Analytics | same | Badge | danger | "Reminders failing" |
| Attention: trial_no_patient, account_not_claimed, no_patient, no_appointment | Analytics | same | Badge | neutral | "Trial with no patient", "Account not claimed", "No patient yet", "No appointment yet" |
| Revenue bridge gain / loss / zero | Analytics | P/Analytics.tsx:376-384 | Coloured text | success / danger / muted | t labels (New, Expansion, Reactivation, Contraction, Churn) |
| Refunded (cash card) | Analytics | P/Analytics.tsx:456 | Coloured amount | danger when > 0 | admin.analytics.refunded "Refunded" |
| WhatsApp failed | Analytics | P/Analytics.tsx:707 | StatCard tone | danger when > 0, else neutral | admin.analytics.failed "Failed" |
| KPI change up / down | Analytics | P/Analytics.tsx:348, 352 | Coloured StatCard delta | success / danger / neutral | server "↑ / ↓" + change label |
| Paid | Billing | P/Billing.tsx:103, 146 | Badge (statusTone success) + filter | success | admin.billing.paid "Paid" |
| Pending | Billing | same, :147 | Badge + filter | warning | admin.billing.pending "Pending" |
| Overdue | Billing | same, :149 | Badge + filter | warning | admin.billing.overdue "Overdue" |
| Failed | Billing | same, :148 | Badge + filter | danger | admin.billing.failed "Failed" |
| Refunded | Billing | same, :150 | Badge (gray → neutral) + filter | neutral | admin.billing.refunded "Refunded" |
| Storage normal | Storage | P/Storage.tsx:20-24, 70; meter :63 | Badge + Meter | success / success | admin.storage.status_normal "Normal" |
| Storage warning (≥80%) | Storage | same | Badge + Meter | warning / warning | admin.storage.status_warning "Warning" |
| Storage full (≥95%) | Storage | same | Badge + Meter | danger / danger | admin.storage.status_full "Full" |
| Storage summary near limit / at limit | Storage | P/Storage.tsx:89-90 | Plain text value | none | admin.storage.near_limit "Near limit (Utilization above 80%)"; at_limit "At limit (Utilization above 95%)" |
| Storage normal (therapist detail) | Therapist details | P/therapistDetails/QuotaPanel.tsx:57, 70, 72 | Badge + Meter | Badge success / Meter primary (not success) | admin.storage.status_normal |
| Storage warning / full (therapist detail) | Therapist details | same | Badge + Meter | warning / danger (Meter too) | status_warning / status_full |
| Subscription plan badge (active) | Therapists | P/Therapists.tsx:98 | Badge (server variant) | success | plan name, or "Active" (AdminTherapistSubscriptionBadge.php:21-33) |
| Subscription expired (no plan name) | Therapists | same | Badge | danger | "Expired" |
| Subscription none | Therapists | same | Badge | neutral | "None" |
| Account On / Off | Therapists | P/Therapists.tsx:101-106 | Switch | default | admin.therapists.on / off |
| Status filter Active / Suspended | Therapists | P/Therapists.tsx:133-135 | FilterSelect | none | admin.therapists.active / suspended (no 'inactive' option) |
| Expiring soon (30 days) | Therapists | P/Therapists.tsx:122 | StatCard tone | warning | admin.therapists.expiring_soon |
| Account Active (header) | Therapist details | P/TherapistDetails.tsx:125 | Badge + Switch (:140) | success | server account_status "Active"; switch label admin.therapist_details.active |
| Account Suspended (header) | Therapist details | P/TherapistDetails.tsx:125, 140 | Badge + Switch | danger | server "Suspended"; switch label "Inactive" |
| Plan with status Active (header) | Therapist details | P/TherapistDetails.tsx:127 | Badge (subTone) | success | "Plan · Active" |
| Plan Expired / Cancelled (header) | Therapist details | same | Badge (subTone) | danger | "Plan · Expired" / "Plan · Cancelled" |
| None / Trial (header) | Therapist details | same; P/therapistDetails/shared.ts:10-14 | Badge (subTone) | neutral | "None"; 'Trial' branch never sent by server |
| Subscription status (panel) | Therapist details | P/therapistDetails/SubscriptionPanel.tsx:106 | Badge (subTone) | success / danger / neutral | server subscription_status |
| Ends: Expired | Therapist details | P/therapistDetails/SubscriptionPanel.tsx:83, 111 | Badge | danger | admin.therapist_details.expired "Expired" |
| Ends: expiring (≤7 days) | Therapist details | same | Badge | warning | "Ends today" / "1 day left" / "N days left" |
| Ends: active (>7 days) | Therapist details | same | Badge | success | "N days left" |
| Ends: none | Therapist details | P/therapistDetails/SubscriptionPanel.tsx:113-116 | Text (no badge) | none | admin.therapist_details.no_active_subscription |
| History row Active | Therapist details | P/therapistDetails/SubscriptionPanel.tsx:71, 219-224 | Badge (local statusTone) | success | server "Active" |
| History row Cancelled | Therapist details | same | Badge | danger | server "Cancelled" |
| History row Expired (variant gray) | Therapist details | same | Badge (local override gray → danger) | danger | server "Expired" |
| History filter Active / Cancelled | Therapist details | P/therapistDetails/SubscriptionPanel.tsx:176-180 | FilterSelect | none | admin.therapist_details.active / cancelled (no Expired option) |
| Added days "+N" | Therapist details | P/therapistDetails/SubscriptionPanel.tsx:77 | Badge | info | "+30" |
| Case Open | Patients | P/Patients.tsx:252; server S/Domains/Patients/Presenters/AdminPatientListStatus.php:39 | Badge | warning | server "Open" |
| Case Closed | Patients | same | Badge | neutral | server "Closed" |
| Account Active | Patients | P/Patients.tsx:253 | Badge | success | admin.patients.active "Active" |
| Account Disabled | Patients | same | Badge | neutral | admin.patients.disabled "Disabled" |
| Case / account filters | Patients | P/Patients.tsx:301-322 | FilterSelect | none | admin.patients.open / closed / active / disabled |
| Account Active (header badge) | Patient details | P/PatientDetail.tsx:89 | Badge | success | admin.patient_detail.active "Active" |
| Account Active (status row) | Patient details | P/PatientDetail.tsx:180 | Badge (repeat) | success | "Active" |
| Account active toggle | Patient details | P/PatientDetail.tsx:92 | Switch | default | admin.patient_detail.account_active "Account active" |
| Account Disabled | Patient details | P/PatientDetail.tsx:89, 180 | Badge (x2) | neutral | admin.patient_detail.disabled |
| Portal Active | Patient details | P/PatientDetail.tsx:47-48, 182 | Badge | success | admin.patient_detail.portal_active "Active" |
| Portal Awaiting first login | Patient details | P/PatientDetail.tsx:49 | Badge | warning | portal_awaiting_first_login "Awaiting first login" |
| Portal Activation pending | Patient details | P/PatientDetail.tsx:50 | Badge | warning | portal_activation_pending "Activation pending" |
| Portal Not activated | Patient details | P/PatientDetail.tsx:51 | Badge | neutral | portal_not_activated "Not activated" |
| Lead: Not contacted | Leads | P/Leads.tsx:121; server S/Domains/PublicIntake/TherapistLeads/Enums/TherapistLeadStatus.php:19 | Badge (muted → fallback neutral) | neutral | server "Not contacted" |
| Lead: Contacted | Leads | same | Badge | info | "Contacted" |
| Lead: Interested | Leads | same | Badge | success | "Interested" |
| Lead: Follow up later | Leads | same | Badge | warning | "Follow up later" |
| Lead: Not interested | Leads | same | Badge | danger | "Not interested" |
| Lead: Subscribed | Leads | same | Badge | primary | "Subscribed" |
| Lead follow-up overdue | Leads | P/Leads.tsx:126 | Badge | danger | date label (server) |
| Lead follow-up not overdue | Leads | same | Badge | neutral | date label |
| Overdue only | Leads | P/Leads.tsx:160 | Checkbox | none | admin.leads.overdue_only |
| Enquiry: Request access / Waiting list | Contact submissions | P/ContactSubmissions.tsx:134, 222; server S/.../ContactEnquiryTypeBadgeVariant.php:23, 29 | Badge | primary | server enquiry_type label |
| Enquiry: Plans and pricing | Contact submissions | same, :24 | Badge | success | server label |
| Enquiry: Account help | Contact submissions | same, :25 | Badge | warning | server label |
| Enquiry: Product question | Contact submissions | same, :26 | Badge | info | server label |
| Enquiry: Privacy or security | Contact submissions | same, :27 | Badge | danger | server label |
| Enquiry: Feedback / Other | Contact submissions | same, :28, :30 | Badge | neutral (Other maps to 'muted' → neutral) | server label |
| Published | Blog posts | P/BlogPosts.tsx:18-19, 73; P/BlogPostForm.tsx:368 | Badge | success | admin.blog_posts.published "Published" |
| Draft | Blog posts | same | Badge | neutral | admin.blog_posts.draft "Draft" |
| Status filter Draft / Published | Blog posts | P/BlogPosts.tsx:105-111 | FilterSelect | none | values draft / published |
| Locale | Blog posts | P/BlogPosts.tsx:68 | Badge | neutral | raw "en" / "ar" |
| Category active | Blog categories | P/BlogCategories.tsx:76 | Checkbox (aria only, toggles at once) | none | aria "Active {name}" |
| Category active (form) | Blog categories | P/BlogCategories.tsx:215-216 | Switch | default | admin.blog_categories.on / off with field label "Active" |
| Category inactive | Blog categories | P/BlogCategories.tsx:76 | Checkbox unchecked | none | (hidden on blog) |
| Expense category active | Company expenses | P/CompanyExpenses.tsx:64, 292-293 | Edit (ghost) and Deactivate (danger variant) buttons | danger on Deactivate | admin.company_expenses.deactivate_name |
| Expense category inactive | Company expenses | P/CompanyExpenses.tsx:288, 296 | Badge + Reactivate (ghost) | neutral | admin.company_expenses.inactive "Inactive" |
| Brief access Active | Case brief limits | P/CaseBriefLimits.tsx:85; server S/Core/AgenticAi/Enums/CaseAgentBriefLimitStatus.php:15 | Badge (menu: Deactivate) | success | server "Active" |
| Brief access Inactive | Case brief limits | same, :16 | Badge (menu: Activate) | neutral | server "Inactive" |
| Brief status filter | Case brief limits | P/CaseBriefLimits.tsx:118-119 | FilterSelect | none | admin.case_brief_limits.active / inactive |
| AI request Success | AI usage | P/AiUsage.tsx:160; server S/Core/AgenticAi/Services/AiUsageAdminService.php:234 | Badge | success | server "Success" |
| AI request Failed | AI usage | same | Badge | danger | server "Failed" |
| AI trend up | AI usage | P/AiUsage.tsx:24-28, 218-219 | StatCard delta | success | server "+12 vs prior period" |
| AI trend zero | AI usage | same | StatCard delta | neutral | "0 vs prior period" |
| AI trend down | AI usage | same | StatCard delta | danger | "-3 vs prior period" |
| AI status filter | AI usage | P/AiUsage.tsx:194-198 | FilterSelect | none | admin.ai_usage.success / failed |
| Whish flag on | Whish Pay | P/WhishPay.tsx:21, 124-125 | Badge | success | admin.whish_pay.yes "Yes" |
| Whish flag off | Whish Pay | same | Badge | neutral | admin.whish_pay.no "No" |
| Whish flash error / success / other | Whish Pay | P/WhishPay.tsx:113 | Alert | danger / success / neutral | server flash message |
| Whish intent status | Whish Pay | P/WhishPay.tsx:30 | Text (no badge) | none | raw status |
| Plan Active | Subscription plans | P/SubscriptionPlans.tsx:98, 102; P/SubscriptionPlans.tsx:66-68 | Card ring + "Current" Badge + "Active" Badge + status filter | ring primary; Current success; Active success | kit.current "Current"; admin.subscription_plans.active |
| Plan Inactive | Subscription plans | P/SubscriptionPlans.tsx:102 | Badge | neutral | admin.subscription_plans.inactive "Inactive" |
| Add-on Active / Inactive | Subscription plans | P/SubscriptionPlans.tsx:140 | Badge | success / neutral | same labels |
| Comparison status row | Subscription plans | P/SubscriptionPlans.tsx:164, 166 | Text values + first active plan column highlight | highlight bg-primary/8 | "Active" / "Inactive" |
| Plan active (form) | Subscription plans | P/PlanFormFields.tsx:103 | Checkbox | none | admin.subscription_plans.plan_active_label |
| Feature toggles / billing periods | Subscription plans | P/PlanFormFields.tsx:73, 93, 96 | Switch | default | admin.subscription_plans.on / off |
| Offered / Not offered (per period) | Subscription plans | P/SubscriptionPlans.tsx:108-109 | Feature list check + title tooltip | none | admin.subscription_plans.offered / not_offered |
| Active (view mode) | Subscription plans view | P/SubscriptionPlansViewMode.tsx:60 | Badge | success (every shown plan) | admin.subscription_plans_view_mode.active |
| Not offered (view mode period) | Subscription plans view | P/SubscriptionPlansViewMode.tsx:50 | Text | none | admin.subscription_plans_view_mode.not_offered |
| Plan header Active / Inactive | Plan details | P/PlanDetails.tsx:136 | Badge | success / neutral | admin.plan_details.active / inactive |
| Plan status text | Plan details | P/PlanDetails.tsx:151 | Text (no badge) | none | "Active" / "Inactive" |
| Discount on / off | Plan details | P/PlanDetails.tsx:114 | Switch with confirm dialog | default | admin.plan_details.on / off |
| Discount blocked (expired or plan has active discount) | Plan details | P/PlanDetails.tsx:81-84, 175, 179 | Disabled Add, text, confirm blocked | none | admin.plan_details.block_expired / block_active_exists |
| Discount status filter | Plan details | P/PlanDetails.tsx:193-196 | FilterSelect | none | all / active / inactive |
| Discount status (view) | Plan details | P/PlanDetails.tsx:247 | Text | none | server status_label 'Active' / 'Inactive' (PlanDiscountRowResource.php:39) |
| System error types (csp.violation, exception.uncaught) | System errors | P/SystemErrors.tsx:66-69 | none (type only inside message text) | none | not shown as badge; severity 'warning' is server-only (S/Core/Security/Jobs/LogCspViolationJob.php:33) |
| Activity action | System activity | P/SystemActivity.tsx:301, 366 | Badge | neutral (all) | server action_label |
| Activity category | System activity | P/SystemActivity.tsx:415-443 | Icon only (CircleAlert, ShieldCheck, Download, Bell, UserPlus, SquarePen, ClipboardList) | none | category not labelled |
| Maintenance mode on | Admin shell | resources/js/spa/shells/AdminShell.tsx:24, 28-41 | Alert banner | warning | admin.shell.maintenance_mode_is_on |
| Maintenance mode switch | System settings | P/SystemSettings.tsx:158-159 | Switch | default | admin.system_settings.on / off |
| Plans purchasing | System settings | P/SystemSettings.tsx:161-162 | Switch | default | on / off |
| Waiting list on homepage | System settings | P/SystemSettings.tsx:164-165 | Switch | default | on / off |
| WhatsApp reminders | System settings | P/SystemSettings.tsx:167-168 | Switch | default | on / off |
| Expiry reminders | System settings | P/SystemSettings.tsx:191-192 | Switch | default | on / off |
| Payment reminders (not built) | System settings | P/SystemSettings.tsx:188-189 | Disabled Switch | none | admin.system_settings.coming_soon "Coming soon" |
| Verification updates (not built) | System settings | P/SystemSettings.tsx:194-195 | Disabled Switch | none | "Coming soon" |
| Contact submissions count | Shell nav | resources/js/spa/shells/shared/NavBadges.tsx:21, 30 | Badge (count, hidden at 0) | danger | raw count |
| Exercise status filter | Exercise library import | P/ExerciseLibraryImport.tsx:133-134 | FilterSelect | none | admin.exercise_library_import.active / inactive |
| Broadcast user role | Broadcast modal | P/BroadcastModal.tsx:176 | Badge | neutral | raw user.role |
| Therapist discount included / not | Therapist create / assign | P/TherapistPlanFields.tsx:119 | Switch | default | admin.therapist_create_modal.included / not_included |

**Colour legend (ui/badge.tsx and Meter/StatCard tones)**
- success: bg-success/10, text-success-soft-foreground. warning: bg-warning/10, text-warning-soft-foreground. danger (destructive): bg-destructive/10, text-destructive-soft-foreground. info: bg-info/10. primary: bg-primary/10, text-primary-ink. neutral (secondary): bg-muted, text-foreground, border-border/60. outline: transparent with border (documented for "Not activated" in Badge.tsx:8 but not used there).
- Meter tones: success bg-success/20 fill bg-success; warning and danger analogous; primary uses the default primary fill.

**Flags: the same status shown with two colours or controls, and copy/logic mismatches**

1. Therapist account state: header Badge "Suspended" in danger (TherapistDetails.tsx:125) plus a Switch labelled "Inactive" (:140). The list shows only a Switch "On/Off" (Therapists.tsx:104) and filters on "Suspended". Patients, case-brief access and plans call the same state "Disabled" or "Inactive" in neutral. So an inactive account is danger for therapists and neutral for everything else.
2. Patient account state on one page three times: badge (PatientDetail.tsx:89), Switch "Account active" (:92), and status row badge (:180).
3. Plan active state is shown as a list badge, a Current badge plus Active badge (both success, SubscriptionPlans.tsx:98-102), a checkbox in the form (PlanFormFields.tsx:103), a text "Active" (PlanDetails.tsx:151), a header badge (PlanDetails.tsx:136) and a text row in the comparison table.
4. Blog category active: Checkbox in the list (BlogCategories.tsx:76) versus a Switch labelled "On/Off" in the form (:216).
5. Storage "normal": Storage Meter is success green (Storage.tsx:63) but QuotaPanel Meter is primary (QuotaPanel.tsx:70), while both badges are success.
6. Storage labels differ between row and summary: row "Warning" and "Full" (Storage.tsx:70) versus summary "Near limit" and "At limit" (:89-90). Copy says "above 80%" and "above 95%", but server uses >= 80 and >= 95 (StorageOverviewResource.php:65).
7. "Refunded" is neutral in Billing (gray → neutral, Billing.tsx:150) but danger text in the Analytics cash card (Analytics.tsx:456).
8. The server variant 'gray' means Expired in subscription rows and Refunded in payments. SubscriptionPanel.tsx:219-224 maps it to danger (a local override, with a comment), while lib/admin/statusTone.ts:9 maps it to neutral, so Billing Refunded uses the shared map.
9. "Overdue" is warning on Billing (Billing.tsx:149) and danger on Leads follow-up (Leads.tsx:126). The Dashboard "Urgent" card (expired subscriptions) is danger.
10. Four "expiring" windows with different colours: Dashboard counts 2–7 days in a warning card (SubscriptionExpiryNotificationWindow.php:49-55, copy "2–7 days"); TherapistDetails shows ≤7 days (including today and tomorrow) as warning (TherapistAdminDetailService.php:205-209); the Therapists "expiring soon" stat is 0–30 days in warning (TherapistRepository.php:211-219); the Analytics donut slice is 0–30 days amber-soft (AdminSubscriptionAnalyticsService.php:56), but its click filter 'expiring_inactive' means 7 days and inactive (AdminAnalyticsDefinitions.php:77).
11. The list badge and the header disagree on a cancelled plan. The list (AdminTherapistSubscriptionBadge.php:24-32) shows success while the end date is in the future, even if status is Cancelled. The header (TherapistDetails.tsx:127 via subTone) shows danger for 'Cancelled'.
12. "Trial" exists only as a dead branch in shared.ts:12 and as an Analytics slice. The server never sends a trial status to the therapist detail (TherapistAdminDetailService.php:49-57 sends None, Cancelled, Expired, Active).
13. Portal state: the Badge comment reserves `outline` for "Not activated", but PatientDetail.tsx:51 uses neutral. "Awaiting first login" and "Activation pending" are both warning, so they cannot be told apart by colour.
14. Lead "muted" and Contact "muted" (Other) are not in the statusTone map (lib/admin/statusTone.ts:3-11), so they fall back to neutral by accident.
15. Dashboard recent activity uses the same label in different colours: "Billing" is neutral, success or warning by event; "Status" is success or danger; "Access" is success or warning (AdminDashboardActivityPresenter.php:56-138).
16. Enquiry "Request access" and "Waiting list" are both primary.
17. Discount on/off is a Switch (PlanDetails.tsx:114), while the view modal shows the text status 'Active'/'Inactive' (:247) and the filter uses the same words.
18. Pagination and counts are formatted three ways (see section 4). Analytics always prints Latin digits, even in Arabic, but its t() tooltips print Arabic digits. This produces mixed digits inside one tooltip.
19. Hard-coded English not routed through t(): Analytics presets, WhatsApp and Top labels (Analytics.tsx:57-79), "Not enough data" (:406), "No history yet" (:350), "days active" nouns (:637), Billing "payments" (:132), "$" prefix (Billing.tsx:214), Leads summary (Leads.tsx:60), PatientDetail capitalize (:257).
20. Analytics chart copy: "1 active therapists" has no singular (analyticsCharts.ts:345). The KPI row prints the previous value with 0 dp ("vs 8" for 8.4, Analytics.tsx:348).
21. Therapist plan picker drops cents ("Pro — $50 / mo" for 49.50, TherapistPlanFields.tsx:72). The billing edit modal hard-codes "$" next to a USD fallback (Billing.tsx:214-216).
22. Out of scope but noticed: lib/dates/format.test.ts imports formatPercent, formatServerDateTime and formatServerLabel and expects intlLocale with a numerals option, none of which exist in lib/dates/format.ts. The test file is ahead of, or out of sync with, the module.
23. Not audited: P/Templates.tsx, P/Exercises.tsx and P/ExerciseDetails.tsx are wrappers around pages/shared/*, which is outside lib and components and was not read in depth.

## 6. ui-review per page

The review was done from the rendered screenshots at 375, 768 and 1440. Files: `docs/najdi/audits/admin-ui-ux-screens/before/<page>-<width>.jpg`. The Arabic-cookie shots are in `before/ar/`. The DOM metrics (target sizes, unnamed controls, font and radius sets, axe results) are in `before/_metrics.json`.

### 6.0 How to read this section

**Cross-checked against the code.** Some screenshot findings say a confirm is missing where the code has one. These are **corrected** here:
- Seeds: a ConfirmModal is used (`Seeds.tsx:39-60`).
- System Errors, Clear all: a ConfirmModal is used (`SystemErrors.tsx:144-146`).
- Library import, Wipe: a ConfirmModal with the count is used (`ExerciseLibraryImport.tsx:176-190`).
- Exercise details, Delete: a ConfirmModal is used.

The real gap is the style (solid red, or primary) and the missing typed confirm, as section 7 lists. The Billing pencil is a real edit action (`Billing.tsx:57`). It stays, as a separate icon button.

**Suggestions that hard rule 1 rules out (data inventory) and that will not be done:**
- removing the System Activity "No" column or the Leads/Notes columns;
- grouping repeated System Errors rows;
- deduping notifications;
- hiding the Seeds nav item or route;
- removing the Templates Owner field or the "Default" and "Active" pills;
- dropping the blog "EN" chip;
- moving patient contact into the detail view;
- hiding filters when a list is empty;
- removing the Analytics "AI requests" card.

Where a suggestion is really about noise, Phase 2 reaches the same goal within the rule: muted styling, a badge shown only for exceptions where the same value is still on screen, or a tooltip.

**Possible data bugs. These are checked, not polished:**
- **Plans view mode:** "$360 for 1 month" next to "$30 / month" may be a 12-month total labelled as 1 month.
- **Blog edit SEO counters:** they read "0 characters" under fields that are filled.
- **Analytics WhatsApp card:** 26 of 49 sends failed, shown as small red text.

If any of these is a calculation error, it is listed as *needs backend*, not fixed in the UI.

### 6.1 Cross-page themes

| # | Theme | Pages | Phase 2 answer |
|---|---|---|---|
| T1 | At 768 the expanded sidebar (255px) leaves about 450px. Tables clip names to one letter or a fragment and push row actions off-screen with no scroll cue | Admins, Therapists, Patients, Leads, Billing, Storage, Contact, System Errors, System Activity, Blog Posts, Plan details, Templates, Settings | The shell collapses the sidebar to icons below 1024 (admin only). The data table gets a priority column order, a horizontal scroll inside the card with an edge fade, and a sticky actions column |
| T2 | Icon-only row actions (eye, pencil, kebab) at about 32px with no tooltip | Every table, plus Exercises cards and Blog Categories | B.3 icon button (36 visual, 44 hit area, tooltip, label). The most-used action becomes a labelled button (B.10) |
| T3 | Phone lists drop the status badge and show it as grey text in the meta line | Billing, Storage, Blog Posts, Leads, Patients, Blog Categories | The mobile row template always shows the status badge from the status map |
| T4 | Pagination: three components and two layouts, split over two rows at 375 | Therapists (numbered), System Activity (custom), the rest (footer) | One pager: "Showing 1 to 10 of 18", one row, labelled Previous/Next at 44px on phones |
| T5 | Stat grids leave holes; summary data is shown as inline text with stray leading "·" | Dashboard, Analytics, AI Usage, Billing, Storage, Leads, Exercises, Contact, AI Brief Limits, Company Expenses | B.6 stat card grid, with the column count chosen from the number of cards |
| T6 | The primary action moves between header top-right (1440) and under the subtitle (375/768) | Admins, Templates, Contact, Company Expenses, Therapists | B.7: top-right from 768 up; a full-width button under the title at 375 |
| T7 | Destructive actions are solid red, or primary-blue, in the page flow | Library import, System Errors, Seeds, Exercise details, Blog edit, Whish Pay | Outline danger in the page, solid only inside the confirm. Typed confirm for wipe, clear all and delete |
| T8 | Developer copy | Exercises, Library import, AI Usage, System Errors, Seeds, Whish Pay, Analytics, Exercise details, Blog Categories, Add-ons empty state | Section D rewrite. Every relabel is listed |
| T9 | Five date formats, plus "1 month ago" on every row | Admins, Blog, Billing, System Errors, System Activity, Plan details, Exercise details, Patient detail | B.11, where a raw value exists (risk 2) |
| T10 | The sidebar footer truncates the name and email; the nav clips the last item (Seeds) under the footer at 900px height | All | Footer: full value on hover. The nav scrolls independently of the footer |

### 6.2 Arabic-cookie pass

From `before/ar/*`:
- The whole shell mirrors: the sidebar moves right and the tables mirror.
- Punctuation and signs land on the wrong side: ".Central control center…", "100.0%-", "minutes ago25", and phones as "600 220 71 961+".
- Sidebar nav labels stay English because they are server literals, but the chrome is Arabic: sign out, More, pagination, dialog buttons.

The single lock in section 1.5 removes all of it. Phone, email and URL values also get the LTR atom (A.3), so they stay correct inside a mixed value.

### 6.3 Per page

Must fix, should fix and nice to have, as the review found them, before the corrections and exclusions in 6.0 were applied.

### 6.4 Measured (DOM metrics, `before/_metrics.json`)

The capture covered:
- all 31 pages at 3 widths;
- the 3 other Therapist Details tabs;
- the 4 other Analytics tabs;
- the 7 Settings sections;
- the Therapists row menu and the mobile "More" sheet;
- all 14 dialogs and drawers, at 1440 and 375;
- 31 pages with the Arabic cookie.

That is 214 screenshots. "Create category" is a route, not a dialog.

**Arabic pass**
- All 62 captures are `lang="ar" dir="rtl"`, with the sidebar on the right.
- Arabic strings per page at 1440: Notifications 46, Patients 44, System Errors 39, Billing 30, Leads 29, Blog Posts 29, Plans 25, Therapists 23. The other pages have 8 to 16.
- The English pass has 0 Arabic strings.

**Raw keys:** `physio.exercises.exercise_actions` (Exercises, as the sr-only menu trigger text).

**Unnamed controls:** 1, on the Settings › Profile phone input, which has only a placeholder.

**Targets under 44px at 375 (of all interactive elements)**

| Page | Under 44px | Total |
|---|---|---|
| System Activity | 114 | 117 |
| Exercises | 105 | 108 |
| Patients | 59 | 62 |
| System Errors | 45 | 48 |
| Therapists | 30 | 43 |
| Blog edit | 30 | 36 |
| Leads | 28 | 31 |
| Blog Posts | 28 | 31 |
| Billing | 27 | 30 |

The causes are 36px inputs, selects and buttons, and the 32px row icons.

**axe** (WCAG 2 A and AA, 1440):
- one violation, `nested-interactive` (serious): 11 nodes in the Notifications rows;
- no color-contrast violations.

**Horizontal page scroll:** none. Tables clip inside their frame at 768 (T1).

**Capture side effect:** opening "View details" on a Contact Submission sends a GET (`useOpenContactSubmission`). The GET may have marked one dev submission as viewed.

#### Dashboard
Purpose: scan platform health and triage what needs attention; the one thing the admin must do is work through "Needs attention" (3 expired subscriptions).

**Must fix**:
1. 375, whole page - nine stacked metric cards (about 2,300px) come before "Needs attention" and "Recent activity", so the triage section starts well below the fold. Most metric values are 0. Why: the page's job is triage, and it is buried under low-value numbers. Fix: on mobile put "Needs attention" first and show metrics as a compact 2-up grid or a single summary row.
2. 375, Recent activity - three identical "Sign-in security event recorded" rows, two identical "Therapist Panel Theme Updated" rows whose subtitle repeats the title ("PhysioDemo · Therapist Panel Theme Updated"), and masked values ("Authentication · ***"). Why: rows cannot be told apart and read like raw audit-log output. Fix: write a human sentence per row (who, what, which record, when), drop the repeated subtitle, and make each row link to its record.

**Should fix**:
3. 768 Quick actions and 1440 Key metrics row 2 - Quick actions is a 2-column grid with 3 items, leaving the bottom-right empty. At 1440 the second metric row has 3 cards and leaves two empty columns on the right. Why: the grid looks unfinished. Fix: use a grid that divides evenly (for example 5 or 6 columns at desktop, a 3-up or stacked list for actions) or fill the gap.
4. 768, Needs attention "Expired subscriptions" card - the "Urgent" pill runs into the alert icon tile. Badge placement also differs: pills sit beside the title in Needs attention and at the bottom right in Recent activity. Fix: keep the icon tile clear of the badge and use one badge position across the page.
5. All widths, stat cards - icon tile tints vary (grey, pink on revenue, orange on expiring), "Users online" has an inline "View" button, and card heights differ. Therapists uses a different stat card (left-border accent). Why: the "one stat card style" rule is not met. Fix: one card template (label, value, meta line, optional icon with one tint rule) used on every page.
6. Copy, metric cards - "Subscriptions expiring in 7 days" shows "Expires in 2–7 days" plus a vague "Action" pill; "Users online" shows "Live · 0 therapists · 0 patients · 0 admins"; WhatsApp shows "0 activation · 0 reminders". Why: jargon and vague labels with no clear next step. Fix: plain labels, and a pill that names the action (for example "Review").
7. 375, 768, 1440, "No one connected" block - a centered icon and one line with no explanation or next step. Why: the empty state reads as broken. Fix: explain it in one sentence or hide the block when the count is zero.

**Nice to have**:
8. 375 bottom nav - Patients and Leads sit under "More" while Admins gets a tab. Why: Patients is a core entity and is hard to reach on mobile. Fix: swap Admins for Patients or move Admins under More.
9. 1440 header subtitle "Central control center for therapists, patients, billing, storage, and platform health." is generic. Fix: state the job, for example "Review what needs action today."
10. 1440 sidebar - group labels and secondary text (People, Library, Content) are small light text on the teal gradient, which looks low contrast. Fix: darker or solid background behind labels.

**Works:** Needs attention cards use severity pills and a clear icon, and the 375 quick action rows are full-width tap targets.

#### Admins
Purpose: create and edit administrator accounts; the one thing the admin must do is create an admin or edit an existing one.

**Must fix**:
1. 768, table - the Name column shows only avatar initials (names are not visible), and the actions column is clipped off the right edge. Why: rows cannot be identified and edit is not reachable without a scroll that is not signposted. Fix: give Name its text and a fixed width, collapse the sidebar at tablet, and keep the actions column in view.
2. 375, card list - edit (pencil) and kebab icon buttons look about 24px and have no labels. The second line starts with a stray "·" before the phone number. The avatars shown at 768 and 1440 are missing at 375. Why: tap targets are below 44px, the stray dot is a copy error, and the rows do not match the other breakpoints. Fix: 44px hit areas, a labelled "Edit" button with the rest in the kebab, remove the stray dot, and add the avatar.
3. 1440, row actions - edit and kebab are icon-only with no tooltip or label. The kebab likely holds the destructive actions, but nothing indicates that. Fix: a labelled "Edit" button, and place delete inside the kebab in outline style, with confirm.

**Should fix**:
4. All widths - no account status (active or disabled), no role, and no "you" marker on the admin's own row. Why: the admin cannot see whether an account can sign in, or which row is their own. Fix: add a status badge, a "(you)" tag, and last login.
5. Page header - "Create admin" sits top-right at 1440 but under the subtitle at 375, and the primary action sits in a different place on Therapists. Fix: one primary-action pattern across list pages.

**Nice to have**:
6. 1440 - all three "Created" dates are identical (Sep 12, 2026) and the date format differs from patient detail ("Nov 21, 2026 · 6:27 PM"). Fix: one date format, and show time only where it matters.

**Works:** The 1440 table is clean, with aligned columns and an obvious primary button.

#### Therapists
Purpose: find a therapist and manage account access and subscription; the one thing the admin must do is find the right therapist and change their status.

**Must fix**:
1. 768, table - Therapist Name truncates to "Vernice …" and "Analytics …", so all five "AT" rows look the same. The email is cut at the edge, and the Subscription, Active and actions columns are off-screen. Why: at tablet the admin cannot tell therapists apart or see their account state. Fix: collapse the sidebar at tablet, move Phone into a sub-line, combine Subscription and Active into one status cell, and pin the actions column.
2. 375, top of page - three stacked stat cards, a search box, three stacked filters and an Add button push the first therapist row to about y=800, which is at the fold. Icon-only eye and kebab buttons look about 24px. Why: the list is not visible without scrolling and the touch targets are small. Fix: one compact stat strip, a single search row with a "Filters" control, Add therapist in the header, and 44px row actions.
3. 1440, Subscription badges - "Free Trial" is green for Analytics Therapist 5–8 but pink for Analytics Therapist 4. "None" is grey. Why: the same status shows two colours and implies different meanings. Fix: one badge map, with one colour per subscription state.

**Should fix**:
4. 1440, Active column - the account toggle changes access inline with no visible confirm and no reason shown for "Off" (Analytics Therapist 8). Fix: confirm before deactivating, or move the toggle into the detail view.
5. 375, row meta - "Physical Therapist · None" repeats the same type on every row, and "None" does not say none of what. Fix: a labelled subscription badge such as "No plan", and drop the repeated type.
6. 375, 768, 1440, stat cards - "Expiring Soon" uses a 30-day window here while the dashboard uses 7 days. The left-border style also differs from the dashboard. Fix: align the window and use the single stat card template.
7. 375, 768, 1440, pagination - 375 shows arrows and numbers only, 768 and 1440 show "Previous 1 2 Next", and no count is shown. Patients and Leads show "Showing 1–25 of 56". Fix: one pagination component with the count everywhere.

**Nice to have**:
8. 768, filters - the filter row wraps to three lines with Add therapist alone on the last line, and the "Expiring Soon" card sits alone with an empty right half. Fix: a single filter row or a wrapped row that fills its width.

**Works:** The 1440 table is the clearest in the set, with aligned columns, inline subscription and account state, and a visible paginator.

#### Patients
Purpose: find a patient and open their record; the one thing the admin must do is open the right patient.

**Must fix**:
1. 768, table - the Patient name column shrinks to a single letter ("S", "J", "E", "A") and the status and actions columns are clipped. Why: the main identifier on the page is unreadable at tablet. Fix: collapse the sidebar at tablet, set a minimum width for the name column, and move Contact under the name if space is short.
2. 375, card list - each row has four lines (name, "Physio Demo · Physical Therapist", email, phone), and the Analytics rows wrap to four lines. The 25-row page is about 4,000px tall. Status (Open, Closed, Active) is not visible on mobile at all. Why: scanning is slow and patient status is missing where the admin often works. Fix: name, a status badge and the therapist per row; contact moves into the detail view; 44px rows.
3. 1440, Status column - two pills per row ("Open" or "Closed" plus "Active") sit under one Status header with no legend. "Open/Closed" is case status and "Active" is account status. Why: the admin cannot tell what each pill means, and the two states can disagree. Fix: split into two labelled columns, Case and Account, using the same badge map used elsewhere.

**Should fix**:
4. 1440 and 375, stat cards - "Total patients 56" and "Active accounts 56" show the same number with different labels. Why: the duplicate looks like an error. Fix: keep the number and make the second label explain the difference, or drop one card.
5. 1440, row actions - eye and kebab icon-only buttons look about 20px, and the eye has no label. Fix: 44px hit areas and a labelled "View".
6. 768 and 1440, Therapist filter - the placeholder "Therapist name, phone," is cut off. Fix: a shorter placeholder such as "Therapist".

**Nice to have**:
7. 375, pagination - arrows and the "Showing 1–25 of 56" text sit on separate lines. Fix: a single row with labelled buttons.

**Works:** The 1440 table shows the name with the patient ID, assigned therapist and contact, with the primary Add patient button separated from the outline Export Excel button, and a clear "Showing 1–25 of 56" footer.

#### Patient-detail
Purpose: review and edit one patient's identity and account access; the one thing the admin must do is edit identity fields or change account access.

**Must fix**:
1. 375 and 768, header - "Account active" toggle and "View in therapist panel" share the row with the name. At 768 the name wraps to two lines and "DEMO-P001 · Physical Therapist" wraps to four narrow lines. Why: the identity header, the anchor for the page, is cramped. Fix: put the name on one line and move the toggle and button onto their own row or a right-aligned action bar.
2. All widths, account state - "Active" appears four times on the page: the header pill, the toggle label, the Status pill and the Portal access pill. The toggle turns portal login on or off with no visible confirm. Why: the duplicated state adds noise and the login-access toggle is unguarded. Fix: show the status once in the header, and confirm before deactivating with a clear message about what it blocks.

**Should fix**:
3. All widths, navigation - the breadcrumb "Patients > Sarah Demo" and the back link "< Patients" appear together. Fix: keep one.
4. 375, Identity & contact - eleven single-column fields in one card (about 1,500px) with "—" for empty Middle name and Address. Why: long scroll and unclear empty values. Fix: group fields into Personal, Contact and Health sections and use "Not provided" for empties.
5. All widths, Assigned therapists - "View therapist →" reads at body size like a heading. "Basic" is unexplained, and "File no: DEMO-P001" repeats the header ID. Fix: make the therapist name the link, label the plan explicitly, and drop the repeated ID.
6. 1440, layout - the Account card in the right column is short and leaves about 500px of empty space beside the left column. Fix: balance the columns, for example by moving Account under Assigned therapists or placing both cards in one column.

**Nice to have**:
7. All widths, dates - "Created on Sep 12, 2026" has no time, while "Last login Nov 21, 2026 · 6:27 PM" has one. Fix: one format across the page.
8. All widths, case context - the list shows Open or Closed cases, but no case status appears on the detail page. Fix: add a case summary card or link to the cases.

**Works:** Identity, Assigned therapists and Account are grouped clearly, and the subtitle sets the boundary between admin-owned and therapist-owned data.

#### Leads
Purpose: follow up with therapists who have not subscribed; the one thing the admin must do is contact a not-contacted lead and record the outcome.

**Must fix**:
1. 1440, 768 and 375, action path - every lead says "Not contacted", and Follow-up and Notes show "—" on all 10 visible rows. The "Overdue only" filter has nothing to act on. There is no "Log contact" action, only an edit pencil. Why: the page's purpose has no visible next step. Fix: add a per-row "Log contact" action, show the next follow-up date, and sort by due date.
2. 375, pagination - the "‹" and "›" buttons are arrow-only, and the "Next" button wraps onto its own row below "Showing 1–10 of 18 leads · Page 1 of 2". Why: the control looks broken and the arrow buttons are small. Fix: one row with labelled Previous and Next buttons at 44px, matching desktop.
3. 768, table - the pencil and kebab actions are clipped at the right edge, and the phone cells are blank for two leads with no placeholder. Fix: collapse the sidebar at tablet, keep actions in view, and show "—" or "No phone" for empty cells.

**Should fix**:
4. 375 and 768 - the source ("Google Maps" or "Instagram search") is visible only at 1440, so the origin of each lead is hidden on smaller screens. Fix: show source in the row meta.
5. 375, lead rows - "Not contacted" is grey plain text on mobile but a grey pill on 768 and 1440. For leads with no phone it reads as a dangling "· Not contacted". Fix: one badge component in the same place at every width.
6. 375, "Overdue only" - the checkbox is about 14px and sits inline with the Source select, so the label is a small target. Fix: a 44px checkbox row.

**Nice to have**:
7. 1440, count - "Leads 18" and "Showing 1–10 of 18 leads" say the same thing. Fix: keep one.
8. 1440, search - the search field has no label while Status and Source do. Fix: add a label for consistency.

**Works:** The 1440 table shows name, source, phone, status and actions in aligned columns, and the subtitle explains the page's purpose.

#### templates
Manages the three form templates (Inspection & Palpation, Pain Assessment, ROM & Strength); the admin must open a template to edit it.
**Must fix**:
1. (375, Edit template buttons, top-right of each card) - The button is about 36px tall, under the 44px touch-target rule. Why: the admin's main action on this page is hard to hit on a phone. Fix: 44px minimum height and hit area.
2. (375, card metadata) - Owner "Unassigned" and Type "System" repeat the same fact on all three system templates. Why: wasted space and noise. Fix: hide Owner for system templates and show "System" once as the type badge.
**Should fix**:
3. (375, card layout) - The Owner/Type/Applies to/Fields pairs are stacked one per row, so each card is roughly 410px tall and only one card shows above the fold. Fix: a compact 2-column label/value grid, or a single row for Applies to and Fields.
4. (768, cards) - Titles and values truncate ("ROM & Strength Asses…", "Case, Sess…"), and the 255px sidebar leaves the card grid at about 224px per card. Fix: collapse the sidebar at 768, or let titles wrap.
5. (all widths, Edit template buttons) - Three identical "Edit template" labels. Why: screen-reader users hear the same link three times. Fix: add the template name to the accessible label, e.g. "Edit Pain Assessment".
**Nice to have**:
6. (1440 vs 375/768) - "Create template" is top-right of the header at 1440 but sits under the subtitle at 375 and 768. Fix: keep one placement.
7. (all widths, "Default" pill) - It is not explained what "Default" means next to "System" and "Unassigned". Fix: a label or tooltip, or drop the pill if it is always true.
8. (375, bottom nav) - The filled blue "More" pill competes with the page's primary action. Fix: render "More" as a plain nav item.
**Works:** Each card repeats one consistent label/value structure, and Create template is always visible at the top.

#### exercises
Admin browses about 114 library exercises, filters them, and opens or edits one; the one must-do is finding an exercise and editing it. Note: the 375 and 768 renders are too downscaled to read text, so those findings are layout-only. Source files are in docs/najdi/audits/admin-ui-ux-screens/before/ (all 21 screenshots present).
**Must fix**:
1. (1440 and 375, each card footer) - The eye and pencil buttons are icon-only with no labels and small hit areas, repeated on every card. Why: unlabeled icons and sub-44px targets on the page's main action. Fix: visible "View"/"Edit" text buttons or aria-labels, with 44px targets.
2. (375, top of page) - The search and four filter selects stack above the fold, followed by a very long two-column grid (about 7000px tall at this width). Why: the admin scrolls a long way to find one exercise. Fix: collapse filters behind a "Filters (n)" button and show a one-column list of compact rows on phones.
**Should fix**:
3. (1440, subtitle) - "Platform-wide exercise library filters and load-more fetch pages from the server." Why: implementation copy. Fix: "Browse and manage the exercise library."
4. (1440, stat line and results line) - "114" appears four times ("Total exercises 114", "Active 114", "114 match filters", "114 total in library"), and the stats are a plain text strip rather than the one stat card style. Fix: one count line such as "114 exercises · 48 shown", and show Inactive only when it is above zero.
5. (1440, every card) - The green "Active" pill appears on all cards (Inactive is 0) and "Default" on most. Why: badges that carry no information. Fix: show only exceptions, such as Inactive.
6. (1440, grid) - Cards without an image show a blank white thumbnail with no placeholder (the stats say 20 cards have no image). Fix: a neutral placeholder with "No image".
7. (1440, grid) - Card footers sit at different heights because of differing tag and equipment line counts. Fix: a flex column with the action row pinned to the bottom.
8. (1440, "⋮" beside Add exercise) - Unlabeled overflow button whose contents are not visible. Fix: label it or replace it with visible actions.
**Nice to have**:
9. (1440, card titles) - Titles truncate mid-word ("Assisted Chest Dip (kneeli…", "Barbell Decline Wide-Grip…"). Fix: two-line clamp with a title tooltip.
10. (1440, bottom) - "Load more" does not say how many remain. Fix: "Load more (66 left)".
**Works:** Search and the four filters sit above the grid, and thumbnails with name and body area make the list easy to scan. Add exercise is the only primary action.

#### exercise-details
Admin reviews one exercise's classification, library status, instructions and session usage; the one must-do is to edit it (Edit) or check where it is used.
**Must fix**:
1. (375, 768, 1440, header) - Delete is a solid red button beside the outline Edit button, making the destructive action the most prominent control. Why: it breaks the rule that danger actions are outline unless inside a confirm, and a mis-tap is easy. Fix: outline danger style (red border and text), with a confirm dialog, and more separation from Edit.
2. (1440 and 375, Attachments) - The remove control on "0001.webp" is an icon-only X, small, with no label, and no visible confirm. Fix: a labelled "Remove" text button with a confirm and 44px target.
**Should fix**:
3. (1440, Attachments row) - The attachment is named by its raw file name "0001.webp" with a generic document icon for an image. Fix: show a thumbnail and the exercise name.
4. (1440 and 768, Session usage) - "Unique sessions (Across 0 patient accounts)", "Matching records 0", and "Results load in pages of up to 50 rows." are developer-style copy. Fix: "Used in 0 sessions across 0 patients."
5. (768, Library status card) - "Active — available for assig…" truncates in a half-width card. Fix: stack Classification and Library status at 768.
6. (1440, Description and Video) - The Description card holds "Also works: hip flexors, lower back" (secondary muscles), and the Video card is a full-width card with a bare "—". Fix: relabel as "Also works", and show "No video added" as the empty state.
7. (1440, Audit) - Dates read "Oct 31, 2026 · 22:32" while the blog list uses "Aug 6, 2026" and "1 month ago". Fix: one date format across admin pages.
**Nice to have**:
8. (1440/375, Instructions) - Steps are unnumbered lines run together. Fix: an ordered list.
9. (1440, session filters) - The Therapist select has a label above it, but the search box beside it has none. Fix: consistent labels.
10. (1440, empty session state) - A heart icon is used for "No session usage yet", which does not match the content. Fix: a neutral icon.
**Works:** Breadcrumb, grouped cards, and an empty session state that explains why it is empty.

#### library-import
Admin runs bulk imports and deletions for the exercise library; the one must-do is to choose "Import all" or "Import range" without accidentally wiping data.
**Must fix**:
1. (1440, Delete library) - "Wipe all" and "Wipe matching filters" are solid red and side by side, with no visible confirm. "Wipe all" sits next to a filter-scoped wipe whose "Any" filters make the scope unclear. Why: the most destructive actions are the most prominent and easiest to hit. Fix: outline danger style, a confirm stating the row count (for example "Wipe 114 exercises?"), and a typed confirm for Wipe all.
2. (768, Import actions) - The description paragraph runs under the "Import range" and "Attach missing images" buttons, so text and controls overlap. Fix: stack the description above the buttons below about 1024px.
3. (768, Delete library) - The Target muscle select is clipped at the right edge of the viewport. Why: horizontal overflow. Fix: wrap the filters into a 1- or 2-column grid.
4. (1440 and 375, Delete by name) - A destructive action styled as a neutral outline button, with no name field or explanation of what it matches. Fix: danger-outline style, a name input, and a confirm.
**Should fix**:
5. (all widths, copy) - "public/data/exercises/exercises.xlsx", "Excel ids", "queue", "rows" and "covers" are developer or internal terms. Fix: "Import from the exercises spreadsheet on the server."
6. (all widths) - The subtitle says "Progress updates while this page is open", but no progress, last run, or error area is visible. Fix: a status panel with last import, counts and failures, and an empty state such as "No imports run yet".
7. (375, Import actions) - The three import buttons wrap 2 + 1, which looks unfinished. Fix: a stacked full-width button group.
**Nice to have**:
8. (1440) - The two-column section layout (description left, controls right) reads well. Keep it.
**Works:** Import, Delete by name and Delete library are separated into sections, and the note that linked exercises are always skipped sets expectations.

#### blog-posts
Admin finds a post by title, status or category and opens it to edit; the one must-do is to find a post and edit it, or start a new one with Write a post.
**Must fix**:
1. (1440 and 375, row actions) - The pencil and "⋮" buttons are icon-only with no labels, and the "⋮" hides actions the admin cannot see. Fix: a labelled "Edit" button and a labelled overflow menu, with 44px targets.
2. (768, table) - The Status, Published and Updated columns are clipped at the right edge, and the title column wraps to four lines. Why: admins cannot see status at this width. Fix: hide Image and Updated below about 1024px, or switch to stacked rows.
**Should fix**:
3. (1440, Updated column) - "1 month ago" appears on every row while Published uses absolute dates ("Aug 6, 2026"). Fix: absolute dates for both, with relative time as a tooltip.
4. (1440, row 7 thumbnail) - A broken-image icon appears for "A Consistent Naming Pattern for Exercise Libraries". Fix: a placeholder fallback and a check of the stored file.
5. (375, row meta line) - Status is text after the category ("· Published") with no badge, and it wraps onto a second line. Fix: a status pill on its own line, matching the desktop pills.
6. (375, pagination) - The previous chevron, the "Showing 1–10 of 15" text and the next chevron are split across two rows, with icon-only buttons. Fix: "Previous" and "Next" text buttons on one row.
7. (1440, filters) - The placeholder values "Status" and "Category" repeat their labels, so it is unclear whether a filter is applied. Fix: "All statuses" and "All categories".
8. (1440, title column) - An "EN" chip on every row, and every post is EN. Fix: drop it until a second language exists.
**Works:** Clear header with a primary Write a post, the public URL hint in the subtitle, and a search-filter-paginate sequence that suits the task.

#### blog-create
Admin drafts a new post (title, body, cover image, alt text, category, SEO); the one must-do is to supply the cover image with alt text and save the draft, since Publish is blocked until then.
**Must fix**:
1. (1440 and 375, Cover image) - The file input is the browser's native "Choose File / No file chosen" control, with no drop zone, no preview and no hint of the required format. The cover is one of the publish blockers, so this is the step that stalls the admin. Fix: a styled upload area with a dashed drop zone, a 16:9 preview after upload, and the format hint beside it.
2. (375, whole form) - The form runs to roughly 3000px, Save draft is at the very bottom, and Publish is disabled in the card far above. There is no sticky action bar. Fix: a sticky footer with Save draft and the Publish state.
**Should fix**:
3. (1440, Before you publish) - The requirements use empty radio-style circles that look selectable but are not, while the edit page uses ✓ text for the same items. Fix: one status icon set (✓ or •) shared by both pages.
4. (1440, Publish card) - "1 min read" shows on an empty body. Fix: show "—" until the body has text.
5. (1440, "MORE OPTIONS · 1 FILLED") - The collapsed header uses uppercase, unlike the sentence-case section headings, and it hides translation, search and image settings behind "1 filled". Fix: sentence-case heading and a clearer count such as "1 of 6 set".
6. (1440, Article toolbar) - Bold, Italic, Link and the other formatting controls render as plain text with no button styling. Fix: icon buttons with tooltips and aria-labels.
7. (1440 and 375, header and cover copy) - "Import article" has no explanation, and the subtitle "Add pictures from the inline images card" refers to a card that is not on the page. Fix: remove the copy or explain the import and point to the real image control.
8. (1440, Category tiles) - The radio circles are about 12px and the tiles look clickable only in part. Fix: make the whole tile the target and enlarge the radio.
**Nice to have**:
9. The Title and Body fields show required asterisks, but Alt text says "Required to publish" with no asterisk.
10. "Hide from search engines" appears as both the section heading and the toggle label.
11. The search preview shows "localhost/en/blog/your-slug", so confirm it shows the production domain.
**Works:** The right rail of Publish, Category and SEO at 1440 keeps the form readable, and the "Still needed" list explains exactly why Publish is disabled.

#### blog-edit
Admin edits an existing post (here a draft, "A Draft Framework for Reviewing Documentation Templates"); the one must-do is to finish the missing items and publish, or save the draft.
**Must fix**:
1. (375, between More options and Publish; 768 same order; 1440 in the main column above Save draft) - "Delete this post" is a solid red button placed before Publish on phones and tablets. Why: a destructive action sits in the main flow beside the primary actions, and it breaks the rule that danger is outline unless inside a confirm. Fix: an outline danger button at the very end of the page, separated from Save draft, with a confirm dialog.
2. (1440 and 768, SEO) - The meta title shows "0 characters · aim for up to 60" under a filled field, and the meta description shows "0 characters" under filled text. Why: the counters contradict the content. Fix: count the real value length.
**Should fix**:
3. (1440, Publish card) - A "Preview" label sits under the Publish button with nothing below it. Fix: a preview link once publishable, or hide the label until then.
4. (1440 and 375, Publish) - Publish is a light outline button, while Save draft is the primary at the bottom of the page, even though all four checks are ✓. Fix: promote Publish once ready, and make Save draft secondary.
5. (1440 and 375, header copy) - "Add pictures from the inline images card" refers to a card that is not on the page. Fix: correct the copy, as on blog-create.
6. (1440, SEO meta description) - The filled value is in grey, the same colour as placeholder text, so it looks empty. Fix: dark text for filled values.
7. (1440, Cover image) - The preview fills about 790px of width and dominates the form, and its flat placeholder art reads as stock. Fix: a 16:9 preview capped at about 480px wide, or about 200px in a column.
**Nice to have**:
8. "Hide from search engines" repeats as heading and label (as on blog-create).
9. The slug and search preview show "localhost" and "demo-draft-documentation-template-review", so check the production domain and draft data.
**Works:** The checklist shows each publish blocker with a ✓, the selected category is clearly highlighted, and the alt text counter is correct.

#### blog-categories
Manage blog categories (name, order, visibility); the admin must create a category or fix a category's name, order or active state.
**Must fix**:
1. 375 list rows, pencil and kebab icon-only buttons - they look about 20-24px and have no labels - below the 44px touch rule. Fix: 44px hit areas and an aria-label or visible "Edit" text.
2. 375 list rows, Active status, post count headers and reorder are not shown at all - an inactive category cannot be spotted on a phone. Fix: add an Active badge (one status map) to each card, and say whether reorder is intentionally desktop-only.
**Should fix**:
3. 1440 table, Order column - the "Order" header sits right of the Up/Down buttons (header about x1255, buttons about x1127-1243), and the unlabeled "0" values beside them are raw sort indexes, all 0. Fix: align the header over its controls and drop or label the 0s.
4. 1440 table, Arabic name column - every row shows "—", so the locale gap is invisible. Fix: show a "Missing" badge or fill the translations.
5. 768 table vs 375/1440 - the Slug column is missing at 768, and the kebab menu appears only at 375/1440, so row actions differ by width. Fix: one column set and one row-action pattern across widths.
6. 768/1440 Active column - bare checkboxes with no label and no save feedback, unlike the badges used on other pages. Fix: the one status badge map, or a labelled switch with a saved confirmation.
7. 375 card meta "announcements · 1" - the count has no unit, so it reads like a slug suffix. Fix: "announcements · 1 post" and keep the slug in a secondary line.
**Nice to have**:
8. Copy, subtitle "appear as filters at the top of it" is vague (top of what?). Fix: "Categories group posts and appear as filters on the blog."
**Works:** Create category is a clear single primary action at each width, and search sits directly above the list.

#### analytics
Read therapist and business performance for a chosen period; the admin must spot what is down versus the prior period and export if needed.
**Must fix**:
1. 375 and 768 tab bar (Overview / Revenue / Growth & engagement / Usage / Therapists) - clipped at the right edge ("U…" at 375, "Therapis" at 768) with no scroll cue. Fix: a scrollable tab row with an edge fade, or a select on phone.
2. 1440 Overview and More key metrics grids - the sixth card ("Sessions completed" and "AI requests") sits alone on row two, leaving most of the row empty. Fix: a 3 x 2 grid at 1440 for both sections.
3. 375 and 1440 WhatsApp card - "26 failed" out of 49 sent is shown as tiny red text under the trend, so the main problem (over half failed) is buried. Fix: show failed count and failure rate as their own metric in the same card.
**Should fix**:
4. 375 all sections - 12 stat cards in one column, so only about two cards are visible above the fold. Fix: a 2-up grid for the compact cards at 375.
5. Overview and More key metrics, charts - sparklines have no axis, dates, units or values, and "Paying therapists" and "New therapists" draw flat lines for zero. Fix: a date axis and min/max labels, or "No data this period" when all values are 0.
6. Stat card style - colored left bars (red on New therapists and Sessions, green on New patients and WhatsApp) do not say whether the color means good or bad, and only some cards have sparklines. Fix: one stat card style, with the delta arrow and color as the only signal.
7. Copy - "charts every 5 to 15" has no unit, "↓ -100.0%" repeats direction twice, "+125.0%" is over-precise, and "next 7 days" repeats the label "Expiring in 7 days". Fix: "Charts refresh every 5 to 15 minutes", "-100%", "+125%", and a plain "Ends this week" note.
**Nice to have**:
8. "AI requests" here duplicates the headline AI Usage figures, with a different card style. Fix: link to the AI Usage page or remove it here.
**Works:** The period segmented control, Compare with previous checkbox and comparison date line are clear and placed well above the data.

#### ai-usage
Track OpenAI case-brief usage and cost; the admin must confirm whether the feature is being used and what it costs.
**Must fix**:
1. Page subtitle - "tokens, status, and spend over time" promises spend, but no cost or currency figure appears at any width. Fix: add an estimated cost stat card (currency labelled), or remove "and spend" from the copy.
2. 375 whole page - six zero stat cards plus four separate empty-state cards come before anything useful, so the first screen is all zeros. Fix: one empty state with a short "what will appear here" line, and show the stat cards only once there is data, or collapse them into a single summary row.
**Should fix**:
3. Period control (Weekly / Monthly / Yearly / Custom) at 375, 768 and 1440 - no date range is shown, so the admin cannot tell which month is on screen. Fix: a visible range such as "1-30 Nov 2026" under the toggle, matching the analytics date line.
4. 375 "Requests 0 requests" section header - duplicates the Requests stat card value. Fix: remove the header count, or make it the table count only.
5. Copy - "Metrics cached for 1 minute", "Prompt / input", "Completion / output", "Each generate stores two OpenAI requests", "after a generate". These are developer terms. Fix: "Refreshes every minute", "Sent to the model", "Returned by the model", "Each brief sends two requests to OpenAI", "after a brief is generated".
6. 1440 summary grid - five cards on row one and "Therapists" alone on row two. Fix: a 3 x 2 grid.
7. 1440 Token trends - three identical "No ... yet" empty states side by side with near-identical copy. Fix: one empty state for the group.
**Nice to have**:
8. Date and number formats differ across pages (ai-usage has none, analytics uses "Oct 23, 2026", plan pages use "2026-10-03 13:20"). Fix: one date format across admin pages.
**Works:** The period toggle and Request / Status filters sit above the data at every width, and the empty states say what will trigger data.

#### ai-brief-limits
Grant therapists case-brief access and set their request limits; the admin must add a therapist to the access list.
**Must fix**:
None visible. The screens show only the empty state, and its single primary action is clear.
**Should fix**:
1. 375, 768 and 1440 - the count "therapists 0" is lowercase and unlabelled, so it reads like a stray label. Fix: "0 therapists with access" in sentence case, placed with the list header.
2. 375, 768 and 1440 empty state copy - "Add a therapist to give them the sidebar meter and case brief button" uses internal UI terms. Fix: "Add a therapist to let them generate case briefs. They will see their remaining requests in the sidebar."
3. Terminology - subtitle says "Grant case brief access", the header and empty-state buttons say "Add access", and the empty state says "give them". Fix: use "Add access" everywhere and drop "grant" from the subtitle.
**Nice to have**:
4. 375 and 768 and 1440 - "Add access" appears twice on screen (header and empty state). Fix: keep the header action and make the empty-state button secondary, or remove it on phone.
**Works:** Clear empty state with one primary action, and the search and status filter sit in a tidy row above it.

#### subscription-plans
Configure subscription plans, limits and prices; the admin must review each plan's price and status and add or edit plans and add-ons.
**Must fix**:
1. 375 and 768 and 1440 plan cards - every plan carries both an "Active" and a "Current" chip, and all three cards share the same blue outline, so the status signals say nothing about any one plan. Fix: one status badge from the status map, a clear meaning for "Current" (or remove it), and a highlight only for the selected plan.
2. 375 Add-ons empty state - "Seed the add-on catalog to manage pricing here" is developer jargon, and there is no action to add an add-on. Fix: "No add-ons yet. Add one to offer it alongside plans." with an "Add add-on" button.
**Should fix**:
3. 375 and 768 and 1440 - prices and storage use different formats: cards show "$30" with no period while View mode shows "$30 / month", and storage reads "5 GB" in the description but "5.0 GB" in the list and table. Fix: one price format ("$30 / month") and one storage format ("5.0 GB").
4. 768 plan grid - two cards in row one and Starter alone in row two, and the chips wrap differently per card so headers and feature lists do not line up. Fix: a single column at this width, or three cards on one row at 1440 with fixed header height.
5. 375 plan cards - each card repeats its description, feature list and comparison table, and the comparison sits about 1,300px down the page. Fix: keep the comparison table and cut the per-card feature list to price and actions.
6. 1440 comparison table - the highlighted Basic column is not explained, and check and cross icons carry no text for screen readers. Fix: a short caption ("Current plan") and an accessible label on each mark.
**Nice to have**:
7. 375 status control - the "Status" and "Billing period" selects sit above the cards in full width and take a fair share of the first screen. Fix: a single filter row on wider screens, or a filter sheet on phone.
**Works:** Each plan card puts price, limits and View / Edit in one place, and the comparison table gives a clear side-by-side at a glance.

#### plans-view-mode
Preview how active plans look for a selected billing period; the admin must check that the 1 mo and 12 mo prices and discounts are shown correctly.
**Must fix**:
1. 375, 768 and 1440 price blocks - the "1 mo" view shows "$360 for 1 month" for Basic and "$153 for 1 month" for Starter next to "$30 / month" and "$15 / month". $360 equals 12 x $30 and $153 equals $180 less 15%, so the 12-month totals appear to be labelled as the 1-month price. Fix: check the calculation and label the total with its real period, e.g. "$360 billed yearly" versus "$30 / month".
**Should fix**:
2. 375, 768 and 1440 top of page - breadcrumb "Subscription Plans > View mode" and the back link "Subscription plans" stack on top of each other. Fix: keep one, preferably the back link.
3. 375, 768 and 1440 plan cards - features repeat ("Max patients: Up to 150" and "Up to 150 patients"; "Storage: 1.0 GB" and "1.0 GB total storage"), and the Starter discount is stated twice (the "15% off · Valid until" line and the "15% off" footer tag). Fix: one line per fact, and the discount shown once with its expiry.
**Nice to have**:
3. 768 and 1440 Basic card - list rows are spaced about 50px apart while the Starter card on the same screen uses about 28px, so the rhythm differs between cards. Fix: one row height and one gap per card.
4. 1440 layout - two cards fill about a third of the content width, leaving the rest empty. Fix: a fixed-width preview frame or a side-by-side with the price list.
5. Accessibility - the struck-through original price is light grey and small. Fix: darker grey, and an accessible text "Was $180".
6. Copy - toggle reads "1 mo / 12 mo" while the rest of the admin says "1 month". Fix: "1 month / 12 months". The title "View mode" names a mode, not a task. Fix: "Plan preview" with the existing subtitle.
**Works:** The 1 mo / 12 mo toggle reprices every card in one place, and the struck-through price plus discount tag make the offer easy to read.

#### plan-details
Review one plan's limits, pricing, subscribers and discounts; the admin must confirm who is subscribed and whether to edit the plan.
**Must fix**:
1. 768 Subscriptions table - therapist names and emails are truncated to fragments ("Physio De…", "Analytics …", "physio@exa…"), and at 375 the emails are hidden, so the two "Physio Demo" rows and two "Analytics Therapist" rows look identical. Fix: widen the therapist column, drop or shorten the price column, and show the full email on a second line at all widths.
**Should fix**:
2. 375 header - Edit and Delete sit beside the title, which squeezes the description into a narrow column four lines tall. Fix: put the actions on their own row under the title, or in the card header.
3. 768 and 1440 Delete button - disabled and grey with no reason shown, and a neutral style for a danger action. Fix: a visible reason ("Plans with subscribers cannot be deleted") and the outline danger style used for destructive actions.
4. 375 General information and 768 General information - Description is cut at the card edge ("…stor…", "…patient…"). Fix: wrap to full width or show a "Read more".
5. 768 and 1440 Subscriptions - the eye icon is the only control per row, with no label and a small target. Fix: a labelled "View" action at 44px, or make the whole row tappable.
6. 375 Subscriptions - rows show a price and a date with no column labels, so the price could be read as a total or a monthly fee. Fix: "Total $360 · Started 3 Oct 2026".
**Nice to have**:
7. Status appears twice, as the badge under the title and as "Status: Active" in General information. Fix: keep one.
8. Discounts empty state - the heading "No discounts yet" repeats in the body copy, and the Type and Status filters stay visible with no data. Fix: one line of copy and hide the filters when the list is empty.
9. Date format "2026-10-03 13:20" with no timezone, and the "Created" header is ambiguous for a subscription. Fix: "3 Oct 2026, 13:20" and "Started".
**Works:** General information, Subscriptions and Discounts stack in the order an admin reviews a plan, and the two-column key/value grid at 1440 reads quickly.

#### billing
One line: Lists every therapist payment and subscription charge; the admin must find failed and overdue payments, but the only visible row action is an unlabeled kebab menu.
**Must fix**:
1. 768, table - Billing Date and the row kebab are clipped at the right edge with the sidebar still expanded, and nothing signals that the table scrolls - dates and row actions are hidden at tablet width - collapse the sidebar below 1024 or let the table scroll inside its card with a visible cue.
2. 375, payment cards - status is only grey text after the amount ("· Failed", "· Overdue") with no badge, and billing date is dropped entirely - failed and overdue charges look like paid ones on a phone - show a badge from the shared status map (Paid green, Pending/Overdue amber, Failed red) and the date in the meta line.
3. 1440, Amount column - every amount carries a pencil icon, which reads as "edit this charge" on live payment records - staff may think amounts are editable - remove the pencil, or if editing is real, put it behind an explicit Edit action with a confirm.
**Should fix**:
4. 1440 and 768, summary strip - Total paid, Paid, Failed and Outstanding are inline text, not the one stat-card style, and "22 payments" repeats the sum (19 + 1 + 2); the wrapped lines start with a stray "·" - one stat-card row, and drop "22 payments".
5. 1440, Plan column - rows labelled "Free Trial" show $49-$79 charges with status Paid - the label contradicts the money - rename the column to what was billed, or show trial state separately from charge.
6. 1440, therapist cell - four rows are named "Analytics Therapist 1" and the email is cut mid-word ("demo-admin-analytics-therapist-1...") - the only identifier that separates them is hidden - show the full email on a second line that wraps, or disambiguate by plan and date.
7. 375, filters - search plus three stacked half-width dropdowns sit above the first row, pushing the data below the fold - collapse to one row or a filter sheet with an active-filter count.
**Nice to have**:
8. 1440 and 768, sidebar footer - "Operations..." and "admin2@exa..." are cut mid-word, so the signed-in identity can't be read - show the full address on wrap or as a tooltip.
**Works:** Desktop table has a clear column order, two-line therapist cells, right-aligned amounts that line up, and a consistent green/amber/red status pill set.

#### whish-pay
One line: Test checkout and callback diagnostics for the Whish integration; the admin must run "Pay $1 (test)" and read the follow-up, but the page is mostly developer configuration.
**Must fix**:
1. 375, 768 and 1440, "Pay $1 (test)" - a solid primary button, the page's main action, with no confirm, while the subtitle says "Live $1 test checkout" - a live gateway charge can be triggered in one tap and "Live" and "test" contradict each other - use an outlined or secondary style with a mode badge (Test/Live), a confirm stating the amount and gateway mode, and reword the subtitle to name one mode.
2. Configuration card, all widths - raw developer config is shown as-is: camelCase label "websiteUrl", env var name "WHISH_PUBLIC_BASE_URL", "externalId=EXAMPLE", "API base" and "Public callback base" - staff cannot act on it and it exposes internal endpoints - move to a collapsed "Integration settings" section, use sentence-case labels, and drop the env var name from the UI.
**Should fix**:
3. 375 and 768, long monospace URLs - wrap mid-token ("https://pub-" / "d94cb6c31..."; "callb" / "ack" at 768) - hard to read and copy - show values with word-break at slashes or with a copy button.
4. 375 and 768, Enabled and Credentials ready - green lowercase "yes" pills that do not follow the Title Case status badges used elsewhere - replace with "Configured" / "Missing credentials" in the shared badge map.
5. All widths, labels - the small grey field labels appear light and low-contrast - verify against 4.5:1 and darken to the meta token colour if needed.
**Nice to have**:
6. 1440, Configuration - each value runs on one line across about 1100px and the right half is empty - use a two-column label/value grid.
7. 375, empty states - "Recent intents" and "Follow-up detail" each take a full card with the same icon-plus-title pattern - combine into one empty card with a single next step.
**Works:** Clear top-to-bottom hierarchy (config, actions, intents and follow-up), empty states have an icon and a next-step sentence, and the layout holds at all three widths with no horizontal overflow.

#### company-expenses
One line: Records and reviews operating costs; the admin must record an expense, and the screen shows only the empty state with no money summary.
**Must fix**:
None visible in these screenshots.
**Should fix**:
1. 375 and 768, date range - the five-option segmented control wraps to two rows with uneven widths ("Last 90 days" and "Custom range" orphaned on 375; "Custom range" alone on 768) and reads as broken - use a single select for the date range below 1024, or a horizontally scrolling single row.
2. 375 and 768, header actions - Categories and Record expense sit under the description at 375 and 768 but top-right at 1440, so the primary action moves between widths - keep the primary action in one header slot (top-right at 768+; full-width sticky button at 375).
3. 1440, filter row - the Category dropdown has a visible label, the date range group has none - add a "Date range" label for parity.
4. All widths, money summary - the only count is a lowercase meta line "expenses 0", and no total or period summary is shown - the screen exists to show costs, so add a total stat card for the selected range once data exists, with end-aligned tabular figures.
**Nice to have**:
5. All widths, empty state - Record expense appears twice on one screen (header and empty card) at every width - keep the empty-card CTA and drop the header button while the list is empty, or the reverse.
**Works:** The empty state is clear: one icon, a one-sentence explanation and one CTA, and the selected preset is visibly highlighted at 1440.

#### system-errors
One line: Triage of application and CSP exceptions; the admin must find and diagnose failures, but the most prominent control is a solid red "Clear all" that deletes all 238 records.
**Must fix**:
1. All widths, header - "Clear all" is a solid red filled button with the same weight as primary actions and no visible confirm - one tap can remove all 238 persisted errors - make it an outline danger button, and gate it behind a confirm that states the count and that it cannot be undone.
2. 375 and 768, table - at 375 the rows run off the right edge, and the Preview text, row actions and "Page 12" pagination text are cut off; at 768 Preview and the actions are clipped with no scroll cue - the message, the only useful field, is hidden on phones and tablets - on 375 render each error as a stacked card (time, source, summary, expand), and on 768 let the table scroll inside its card with a sticky When column.
3. All widths, Preview column - raw payloads and PHP class names are the preview, e.g. "[exception.uncaught] App\Core\Render\Exceptions\RendererUnavailableException: Health check: the renderer is unreachable..." and raw JSON '{"document_uri": ..., "violated_directive": ...}' - staff see internals and the useful part is truncated - show a plain summary ("Renderer unavailable: health check failed") and move class names and JSON into an expandable detail.
4. 1440, table rows - 16 of the 20 rows on page 1 are two repeated messages (RendererUnavailableException and CSP violations for localhost:8080) - the list hides distinct failures and inflates the 238 count - group identical errors with an occurrence count and last-seen time.
**Should fix**:
5. 1440, eye and kebab icons - icon-only, about 16px, no labels or tooltips - unclear what each does and hard to hit - add aria-labels and tooltips and a 44px hit area; make the row itself open the detail.
6. 375 and 768, pagination - "Showing 1-20 of 238 errors · Page 1 of 12" is repeated next to Previous and Next, and the text is truncated at 375 - show one "Page 1 of 12" control with the count only once.
**Nice to have**:
7. Subtitle - "persisted in the application database" is developer phrasing - "Errors recorded by the app. Newest first."
**Works:** Desktop has a clear column order (When, User, URL, Preview), consistent full timestamps, and a readable pagination footer.

#### storage
One line: Per-therapist file storage against quota; the admin must spot therapists near or at their limit, but each row offers only an unlabeled view icon.
**Must fix**:
1. 768, therapist column - names and emails truncate mid-word ("Physio D...", "Analytics...", "Angelo M...", "Vernice ...", "demo-admi...") because Files, Used, Usage and Status take the width - the identity needed to act on a near-limit therapist is unreadable - let Therapist take priority, merge Used into the Usage cell, and show the email on a wrapping second line.
**Should fix**:
2. 375 and 768 vs 1440, usage format - 1440 shows Used and Quota as columns, 375 shows "0 B / 5 GB" in the meta line, and 768 drops quota entirely - the same figure appears in three layouts - use one format everywhere, such as "220.2 KB of 5 GB" with a bar.
3. 1440, Usage column - Physio Demo has 220.2 KB of 5 GB and shows "0%", a rounding-down that reads as no usage; "Utilized" is repeated under every row - show "<0.1%" and move the word into the column header.
4. 375, rows - status is "Normal" as plain text inside a meta line of four dot-separated facts, with no badge or bar - a near-limit therapist would look almost the same - show the shared status badge and a thin usage bar, as on 1440.
5. 375, 768 and 1440, summary line - "Total used (Across 17 therapists) 220.2 KB · Near limit 0 · At limit 0" is inline text with a stray "·" starting the wrapped lines - not the stat-card style - use one stat-card row.
6. All widths, eye icon - an unlabeled icon-only button on every row, and it is unclear whether it opens files or the profile - label it "View files" with a tooltip and a 44px target.
**Nice to have**:
7. 768 and 1440, avatars - letter avatars use arbitrary colours per initial (blue, orange, pink) that compete with the status colours - use one neutral avatar style.
**Works:** Desktop table has clear columns, status pills use one green style for Normal, and the search placeholder names the fields it matches.

#### contact-submissions
One line: Inbox of public contact-form enquiries; the admin must open and act on each one, but the list shows no received date, no unread state and no visible reply action.
**Must fix**:
1. 768, Contact column - names truncate mid-word ("Parity Ch...", "Parity Tes...") while Enquiry and Subject take the width - the name is the identifier and it is unreadable - give Contact a minimum width and let Subject truncate first.
2. 1440 and 768, list - there is no received date column, although the filters are All time, Last 7 / 30 / 90 days, so the date filters have no visible effect on any row - add a "Received" date-time column and sort newest first.
**Should fix**:
3. Sidebar badge and page header - the badge "6" on Contact Submissions equals the page total "submissions 6" exactly - it is either a duplicate count or an unread count with no unread styling on the rows - show the badge only for unread items and give unread rows a bold name and dot.
4. 375 vs 768 and 1440, row anatomy - 375 shows plain "Other · Fixed subject here" text with no avatar and no email, while 768 and 1440 use avatars and enquiry chips - the search says "Name or email..." but no email appears in any row - use one row layout with the email under the name.
5. 1440, row action - a single icon-only eye at the far right, about 40px from the subject, with no label, and no obvious row click target - add a "View" label or make the whole row open the detail.
6. 768, sidebar - the nav overflows and "Seeds" is cut off behind the user footer - make the nav region scroll independently.
**Nice to have**:
7. Data - "Parity Check", "Parity Tester", "Fixed subject here" and "Parity check subject" read as test fixtures in the admin list - seed realistic names or clear fixtures before review; ignore if this is a test environment.
8. Export CSV - top-right at 1440 but above the list at 375 and 768 - keep it in one header slot.
**Works:** The table is clean at 1440 with full-width columns, and the search, enquiry-type filter and date presets sit above the list in a clear order.

#### system-activity
Audit log of who changed what across the platform; the admin must scan recent events and narrow by actor, action or entity to find one change. (Caveat: the 1440 and 375 captures are very tall and downscaled, so row copy was read at low resolution.)

**Must fix**:
1. 768, table region (docs/najdi/audits/admin-ui-ux-screens/before/system-activity-768.jpg): the "What happened" text is clipped at the right edge and the "About" column is off-canvas. Why: the subject of each event is unreachable at tablet width. Fix: at under about 1024px, stack the event sentence and the About value into one cell, or hide "No" and let the table scroll inside its own container with a visible scroll cue.
2. 1440, "About" column (system-activity-1440.jpg): generic fallbacks such as "an activity record" repeat on many rows, and the actor names are demo data ("Physio Demo", "Analytics Therapist 4"). Why: the column carries no information on those rows, and demo names in a feed suggest staging data. Fix: show the real subject name or an em dash when there is none, and link the subject to its record.

**Should fix**:
3. 1440, filter block above the table (system-activity-1440.jpg): search, Actor, Action type and Entity are four full-width stacked controls, then the time chips, then "Per page 100". Why: about 180px of height goes to filters before the first row, and "Entity" and "Action type" are developer terms. Fix: one toolbar row (search left, compact selects, time as a segmented control) with plain labels such as "Person", "Event" and "Item".
4. 1440, "What happened" cells (system-activity-1440.jpg): a grey tag sits under each sentence and repeats it ("Panel Theme Updated", "Appointment Date/Time Changed", "Reminder Sent"). Why: the tag is redundant and adds visual noise to every row. Fix: keep one of the two, or use the tag only as a filterable category.
5. 1440 footer (system-activity-1440.jpg): default is "Per page 100" with the copy "Showing 1 to 100 events - more available" and only Previous/Next. Why: a 100-row dense table with no total count is hard to scan or resume. Fix: default to 25, show the total and page numbers.
6. 375, stacked rows (system-activity-375.jpg): the "Who" letter avatars (T, P, S, A) have no legend, and the table turns into stacked text lines. Why: the actor type is unclear. Fix: show the actor name or type as text and add a legend if avatars stay.

**Nice to have**:
7. 1440, "No" column (system-activity-1440.jpg): a row index with no use. Fix: remove it.

**Works:** Newest-first ordering, paired relative and absolute times ("24 minutes ago" / "Nov 21, 7:53 PM"), masked sign-in emails, and the time-range chips make the feed scannable.

#### notifications
Platform alerts, mostly therapist plan expiry; the admin must triage them and mark them read.

**Must fix**:
1. 375, row titles (docs/najdi/audits/admin-ui-ux-screens/before/notifications-375.jpg): titles truncate to "Therapist Plan Expi…" and "Therapist Should R…", and the body to "Analytics Therapist 4…". Why: "expired" and "should renew" look identical, so the admin cannot triage without opening each row. Fix: full-width title and body, two-line clamp, and a type chip (Expired / Renew soon).
2. 768, row columns (notifications-768.jpg): the bold "TheraLink" sender column takes about a third of the row, leaving the title and body about 90px wide ("Therapist …" / "Analytics T…"). Why: the content is unreadable at tablet width, and "TheraLink" is the same on every row. Fix: drop the sender column, or fold it into the meta line, and give the message the flexible width.
3. 1440, message text (notifications-1440.jpg): the body cuts off mid-sentence ("Follow up so they can r…"), hiding the action. Fix: show the action as a second line or make the row open a detail view with the full text.

**Should fix**:
4. 1440, Today / This week / Earlier groups (notifications-1440.jpg): the same subjects repeat across groups ("Analytics Therapist 4 / 3 / 1 subscription plan expired", with Nov 14 and Nov 20 copies and an Oct 4 "should renew, expires in 2 days" row). Why: the 11 unread badge in the sidebar counts repeats, and stale expiry rows stay on screen. Fix: dedupe per therapist and type, clear resolved items, and count unique unread.
5. 1440 and 375 (notifications-1440.jpg, notifications-375.jpg): every row has the same pink danger tint, including "Should renew". Why: red stops meaning urgent. Fix: danger tint only for expired, neutral for unread.
6. 1440 and 375, small controls (notifications-1440.jpg, notifications-375.jpg): row checkboxes and chevrons look about 20-24px. Why: below the 44px touch target. Fix: make the whole row the hit area, at least 44px tall.

**Nice to have**:
7. 1440 and 375 section labels (notifications-1440.jpg, notifications-375.jpg): "TODAY", "THIS WEEK", "EARLIER" are small uppercase tracked labels, while system-activity and settings use sentence-case section titles. The filter is an icon-only button with no label or active count. Fix: align section headers to the admin pattern and label the filter.

**Works:** Date-grouped sections with right-aligned dates are a clear scan pattern, and the sidebar unread badge sits next to the nav item.

#### settings
Platform-wide on/off switches; the admin flips a switch (for example Maintenance mode) and saves.

**Must fix**:
1. 1440, switch list (docs/najdi/audits/admin-ui-ux-screens/before/settings-1440.jpg): Maintenance mode, a site-wide kill switch, sits first with no description or consequence line, in the same list and under the same Save as "Show waiting list on homepage". Why: a high-impact toggle looks like a cosmetic one. Fix: give each switch a one-line consequence, move Maintenance mode into its own card with its own Save, and confirm before enabling.
2. 1440, Save button (settings-1440.jpg): one full-width blue Save (about 670px) sits outside any card while the sub-nav is a card. Why: this breaks the rule that each settings section is a card with its own Save sized to its label. Fix: wrap each section in a card with a right-aligned Save sized to the label.
3. 1440 and 375, Off toggle (settings-1440.jpg, settings-375.jpg): the Off track is light grey on white with a white knob, and the toggle is about 32px tall. Why: the control boundary is low contrast (below 3:1), and the target is under 44px. Fix: darker off track, a visible focus ring, and a 44px hit area.

**Should fix**:
4. 375, sub-nav (settings-375.jpg): the horizontal sub-nav is cut at "Appearance" and the other five sections are off-screen, with no scroll cue. Why: sections are hidden and unreachable. Fix: use a select above the content, or a stacked list.
5. 768, content column (settings-768.jpg): the form is squeezed to about 185px beside the 255px sidebar and the 255px sub-nav card, so labels wrap and Save is about 184px. Fix: stack the sub-nav above the content at tablet width so the form gets about 480px.
6. 1440, labels (settings-1440.jpg): "Plans purchasing" and "Show waiting list on homepage" are terse and carry no help text. Fix: write "Allow plan purchases" and add a short help line.

**Nice to have**:
7. 1440 (settings-1440.jpg): no visible unsaved-changes or saved state on the page. Fix: show a dirty indicator and a saved confirmation.

**Works:** Sub-nav icons and active state are clear, and each switch shows On/Off as text rather than color alone.

#### seeds
Runs catalog seeders; the admin runs the right seeder once, and the page must make clear which runs are risky in production.

**Must fix**:
1. 1440, 768 and 375, "Admin accounts" row description (docs/najdi/audits/admin-ui-ux-screens/before/seeds-1440.jpg, seeds-768.jpg, seeds-375.jpg): the copy reads "Seed admin@example.com (and admin2/admin3). Password: password." Why: a plain-text password is on screen, on an admin page that also says it runs "for staging and production". Fix: remove the password and any credential text, and describe the outcome only (for example "Creates three admin accounts; passwords are shown once").
2. 1440, buttons (seeds-1440.jpg): all three "Seed …" actions are filled primary blue, the same weight as normal actions. The subtitle says each action "requires confirmation" but no confirm is visible in the screenshot. Why: creating admin accounts is a privileged, state-changing action. Fix: treat it as danger with an outline button, and open a confirm modal that states the exact effect. Use danger styling only inside the confirm.
3. 1440, page scope (seeds-1440.jpg): dev tooling ("Run catalog seeders for staging and production") is in the production System nav group. Fix: hide the nav item and route unless the environment is staging or dev, or limit it to a super-admin role.

**Should fix**:
4. 375, rows (seeds-375.jpg): descriptions truncate ("Seed Free Trial, Starter, and…", "Seed admin@example…"), and the buttons take about half the row at about 32px tall. Fix: stack title, full description and a full-width 44px button.
5. Copy (seeds-1440.jpg): "Each action is idempotent" is developer jargon. Fix: "Safe to run more than once. Each action asks you to confirm."
6. No result state on any screen size (seeds-1440.jpg, seeds-768.jpg, seeds-375.jpg): no last-run time, no created count, no success or failure feedback. Fix: show last run and outcome per row.

**Nice to have**:
7. 1440 sidebar (seeds-1440.jpg, also settings-1440.jpg): the Seeds item is clipped under the user footer at this viewport height. Fix: make the sidebar nav scroll independently of the footer.

**Works:** Each seeder is one row with its scope in the description, and the actions align right consistently.

#### Arabic cookie pass
Checked: ar/dashboard-1440.jpg, ar/dashboard-375.jpg, ar/therapists-1440.jpg, ar/therapists-375.jpg (in docs/najdi/audits/admin-ui-ux-screens/before/ar/). Glob found no ar/ captures for system-activity, notifications, settings or seeds.
- ar/dashboard-1440.jpg: layout mirrors correctly. The sidebar is on the right, headings and cards flow right to left, and the Quick actions chevrons point the right way.
- ar/dashboard-1440.jpg: nearly all chrome and content is English, including the sidebar groups (Dashboard, People, Library, Content, Business, System), the title, subtitle, card labels, quick actions and the activity rows. Only "تسجيل الخروج" (sign out) is Arabic. The Arabic cookie gives an English panel in an Arabic layout.
- ar/dashboard-1440.jpg: punctuation sits on the wrong side. The subtitle renders as ".Central control center…", and "Therapists who have not completed their first login yet." wraps with the period at the line start.
- ar/dashboard-1440.jpg: relative times render as "minutes ago25" and "minutes ago34", with the number detached after the phrase.
- ar/dashboard-1440.jpg: the minus sign trails the value in "100.0%-", so the sign is reversed. The storage subline ("…iv KB avg · Across 13.0 therapists") also looks garbled, but I could not read it exactly.
- ar/therapists-1440.jpg: phone numbers render with the "+" trailing ("600 220 71 961+", "007 200 78 961+"). Phone and email need an LTR isolate.
- ar/therapists-1440.jpg: the table mirrors correctly (Therapist Name at right, row actions at left), but the cell values ("Physical Therapist", "Free Trial", "None") and headers are English.
- ar/therapists-375.jpg: the search placeholder ellipsis sits on the wrong side ("…Search by name or email"), and each name line is Arabic-aligned while its "Physical Therapist · None" sub-line is English, creating mixed-direction lines.
- ar/dashboard-375.jpg: the bottom nav mirrors (More on the left, Dashboard on the right), but its labels are English.

## 7. Destructive and irreversible actions

Endpoints are relative to the `/api` client base (`resources/js/spa/lib/api/client.ts:11`), except the export rows, which post to panel routes outside `/api`. Style key: "solid red" is `Button variant="danger"` (`resources/js/spa/components/common/Button.tsx:20`); "red item" is a RowActions menu entry with `tone: 'danger'` (`resources/js/spa/components/common/RowActions.tsx:91-135`); "outline" is `secondary`; "solid primary" is the default primary.

| Action | Page | Trigger file:line | Endpoint | Confirm today | Style |
|---|---|---|---|---|---|
| Delete therapist | Therapists | `resources/js/spa/pages/admin/Therapists.tsx:65` (row menu); modal `:180-205` | DELETE `/api/admin/therapists/{id}` (`resources/js/spa/lib/api/admin/therapists.ts:265-267`) | ConfirmModal: "Delete therapist", subtitle "This action cannot be undone.", body "Are you sure you want to delete {name}?"; confirm "Delete therapist" | Red item; confirm solid red |
| Suspend / activate therapist (row switch) | Therapists | `Therapists.tsx:104` | PATCH `/api/admin/therapists/{id}/active` (`therapists.ts:253-256`) | None, fires on toggle | Switch |
| Suspend / activate therapist (details switch) | Therapist Details | `resources/js/spa/pages/admin/TherapistDetails.tsx:140` | PATCH `/api/admin/therapists/{id}/active` | None | Switch |
| Export therapist data (full archive) | Therapist Details | `TherapistDetails.tsx:137` (button); modal `:175-190` | POST `/api/admin/therapists/{id}/export` (`therapists.ts:283-287`) | ConfirmModal: "Export therapist data", confirm "Start export" | Trigger outline; confirm solid primary |
| Remove quota increase (access/limit) | Therapist Details > Quota | `resources/js/spa/pages/admin/therapistDetails/QuotaPanel.tsx:51` (row "Remove"); modal `:129-145` | DELETE `/api/admin/therapists/{id}/quota/{limitId}` (`therapists.ts:356-358`) | ConfirmModal: "Remove quota increase", subtitle "This will lower the therapist's limit…", confirm "Remove increase" | Trigger icon button; confirm solid red (variant alert) |
| Assign plan (plan change) | Therapist Details > Subscription | `resources/js/spa/pages/admin/therapistDetails/SubscriptionPanel.tsx:167`; form `:205` | POST `/api/admin/therapists/{id}/subscriptions` (`therapists.ts:313-316`) | None (FormModal submit) | Trigger solid primary; submit primary |
| Add subscription days | Therapist Details > Subscription | `SubscriptionPanel.tsx:137`; form `:206` | POST `/api/admin/therapists/{id}/subscription-days` (`therapists.ts:326-328`) | None | Outline; submit primary |
| Send referral gift (+30 days) | Therapist Details > Subscription | `SubscriptionPanel.tsx:143`; form `:207` | POST `/api/admin/therapists/{id}/referral-gift` (`therapists.ts:336-338`) | None | Outline; submit primary |
| Resend therapist activation link | Therapist Details | `TherapistDetails.tsx:135` | POST `/api/admin/therapists/{id}/activation` (`therapists.ts:274-276`) | None | Outline |
| Edit therapist incl. password (password reset) | Therapist Details | `TherapistDetails.tsx:133` opens `therapistDetails/EditModal.tsx`; save PUT | PUT `/api/admin/therapists/{id}` (`therapists.ts:242-244`) | None | Outline; submit primary |
| Permanently delete patient account (+ guardian ack) | Patients | `resources/js/spa/pages/admin/Patients.tsx:205` (row menu); modal `:401-436` | DELETE `/api/admin/patients/{id}` body `{confirm:'DELETE', guardian_ack}` (`resources/js/spa/lib/api/admin/patients.ts:275-278`); preview GET `/api/admin/patients/{id}/deletion` (`patients.ts:217-221`) | Typed confirmation: must type `DELETE` (input `Patients.tsx:435`, gate `:411`); guardian checkbox when required (`:425-431`); confirm "Permanently delete" | Red item; confirm solid red |
| Unlink patient from therapist | Patients | `Patients.tsx:204` (row menu); modal `:365-385`; blocked-reasons alert `:387-399` | POST `/api/admin/patients/{id}/unlink` body `{confirm:'DELETE'}` (`patients.ts:255-259`) | Typed confirmation `DELETE` (input `:384`, gate `:375`); confirm "Unlink from therapist" | Red item; confirm solid red |
| Patient account enable / disable (switch) | Patient Detail | `resources/js/spa/pages/admin/PatientDetail.tsx:92` | PATCH `/api/admin/patients/{id}/active` (`patients.ts:285-288`) | None | Switch |
| Remove guardian (access) | Patient Detail | `PatientDetail.tsx:143` (row menu); modal `:218-231` | DELETE `/api/admin/patients/{id}/guardians/{guardianId}` (`patients.ts:333-336`) | ConfirmModal: "Remove guardian", subtitle "remove_guardian_subtitle", no body; confirm "Remove guardian" | Red item; confirm solid red |
| Reset patient login password (via identity save) | Patient Detail | `PatientDetail.tsx:327-334` (new password fields, Save primary at `:334`) | PUT `/api/admin/patients/{id}` (`patients.ts:309-312`) | None | Solid primary |
| Send portal activation link | Patient Detail | `PatientDetail.tsx:265` | POST `/api/admin/patients/{id}/activation` (`patients.ts:296-298`) | None | Outline |
| Export patients to Excel (queued) | Patients | `Patients.tsx:277` | POST `/admin-dashboard/exports/patients` (panel route, `patients.ts:172-179`, `resources/js/spa/lib/api/queuePanelExport.ts:13`) | None | Outline |
| Delete lead | Leads | `resources/js/spa/pages/admin/Leads.tsx:107` (row menu); modal `:214-230` | DELETE `/api/admin/leads/{id}` (`resources/js/spa/lib/api/admin/leads.ts:94-96`) | ConfirmModal: "Delete lead?", subtitle "Remove this outreach record permanently", confirm "Delete lead" | Red item; confirm solid red |
| Delete admin | Admins | `resources/js/spa/pages/admin/Admins.tsx:87` | None. The item is `disabled` ("Delete is not available yet"), and no delete hook exists in `lib/api/admin/admins.ts` | None (disabled) | Red item, disabled |
| Edit admin incl. password | Admins | `Admins.tsx:86` | PUT `/api/admin/admins/{id}` (`admins.ts:63-67`) | None | Outline; submit primary |
| Delete blog post | Blog post form | `resources/js/spa/pages/admin/BlogPostForm.tsx:358` (Danger zone); modal `:451-461` | DELETE `/api/admin/blog-posts/{id}` (`resources/js/spa/lib/api/admin/blog.ts:269-271`) | ConfirmModal: "Permanently delete post?", body "This deletes the post and every image it…"; confirm labelled "Confirm" (generic) | Solid red trigger; confirm solid red |
| Unpublish blog post | Blog post form | `BlogPostForm.tsx:390`; modal `:451` (variant confirm) | POST `/api/admin/blog-posts/{id}/unpublish` (`blog.ts:260-262`) | ConfirmModal (not red), confirm "Confirm" | Outline; confirm solid primary |
| Delete inline image (local until Save) | Blog post form | `BlogPostForm.tsx:462-467` | None at delete; the change persists on Save | ConfirmModal: "Delete this image?", confirm "Delete image" | Confirm solid red |
| Delete blog category | Blog categories | `resources/js/spa/pages/admin/BlogCategories.tsx:64` (row menu); modal `:137` | DELETE `/api/admin/blog-categories/{id}` (`blog.ts:201-203`) | ConfirmModal: "Permanently delete category?" (variant alert), confirm "Delete"; disabled while `posts_count > 0` | Red item; confirm solid red |
| Blog category active (checkbox) | Blog categories | `BlogCategories.tsx:76` | PATCH `/api/admin/blog-categories/{id}/active` (`blog.ts:180-183`) | None | Checkbox |
| Delete subscription plan | Plan details | `resources/js/spa/pages/admin/PlanDetails.tsx:140` (outline button, disabled unless `can_delete`); modal `:253-256` | DELETE `/api/admin/subscription-plans/{planId}` (`resources/js/spa/lib/api/admin/subscriptionPlans.ts:198-200`) | ConfirmModal: "Delete subscription plan?", subtitle "Remove {name} permanently", confirm "Delete plan" | Trigger outline; confirm solid red |
| Activate / deactivate plan discount (plan change) | Plan details | `PlanDetails.tsx:114` (switch); modal `:257-260` (blocked when another discount is active or expired) | PATCH `/api/admin/subscription-plans/{planId}/discounts/{id}` (`subscriptionPlans.ts:231-234`) | ConfirmModal: "Update discount status", confirm "Activate" / "Deactivate" | Switch; confirm solid primary |
| Save plan (price, limits, features) | Plan details / Subscription plans | `PlanDetails.tsx:139`; `SubscriptionPlans.tsx:116` | PUT `/api/admin/subscription-plans/{id}` or POST `/api/admin/subscription-plans` (`subscriptionPlans.ts:186-190`) | None | Outline / solid primary |
| Edit add-on price or active | Subscription plans | `resources/js/spa/pages/admin/SubscriptionPlans.tsx:148` | PUT `/api/admin/subscription-plans/addons/{id}` (`subscriptionPlans.ts:209-212`) | None | Outline |
| Delete company expense | Company expenses | `resources/js/spa/pages/admin/CompanyExpenses.tsx:120` (row menu); modal `:239-253` | DELETE `/api/admin/company-expenses/{id}` (`resources/js/spa/lib/api/admin/companyExpenses.ts:85-89`) | ConfirmModal: "Delete expense?", body "Delete expense for {payee}… This cannot be undone.", confirm "Delete" | Red item; confirm solid red (variant alert) |
| Deactivate expense category | Company expenses (Manage categories) | `CompanyExpenses.tsx:293` (icon-only) | POST `/api/admin/company-expenses/categories/{id}/deactivate` (`companyExpenses.ts:122-124`) | None, fires on click | Icon-only solid red |
| Activate / deactivate case-brief access | AI brief limits | `resources/js/spa/pages/admin/CaseBriefLimits.tsx:71` (row menu, no tone); modal `:188-205` | POST `/api/admin/ai-brief-limits/{id}/toggle` (`resources/js/spa/lib/api/admin/caseBriefLimits.ts:74-77`) | ConfirmModal: "Change access", body "Deactivate / Activate case brief access for {name}…", confirm "Confirm" | Menu item plain; confirm solid primary |
| Delete contact submission | Contact submissions | `resources/js/spa/pages/admin/ContactSubmissions.tsx:253` (detail dialog); modal `:259-272` | DELETE `/api/admin/contact-submissions/{id}` (`resources/js/spa/lib/api/admin/contactSubmissions.ts:84-86`) | ConfirmModal: "Delete submission?", confirm "Delete submission" | Trigger solid red; confirm solid red |
| Export contact submissions CSV (queued) | Contact submissions | `ContactSubmissions.tsx:151` | POST `/admin-dashboard/exports/contact-submissions` (`contactSubmissions.ts:74-81`) | None | Outline |
| Delete system error | System errors | `resources/js/spa/pages/admin/SystemErrors.tsx:61` (row menu) and `:135` (detail dialog); modal `:140-142` | DELETE `/api/admin/system-errors/{id}` (`resources/js/spa/lib/api/admin/system.ts:122-124`) | ConfirmModal: "Delete this error?" (variant alert), confirm "Delete" | Red item; confirm solid red |
| Clear all system errors | System errors | `SystemErrors.tsx:84` (header; disabled when total is 0); modal `:144-146` | POST `/api/admin/system-errors/clear` (`system.ts:132-134`) | ConfirmModal: "Clear all errors?", body "Delete every system error record…", confirm "Clear all"; no typed confirmation | Trigger solid red; confirm solid red |
| Run catalog seeder (exercise library, form templates, admin accounts) | Seeds | `resources/js/spa/pages/admin/Seeds.tsx:33` (per row, `size="sm"`); modal `:39-60` | POST `/api/admin/seeds` body `{key}` (`resources/js/spa/lib/api/admin/system.ts:171-174`) | ConfirmModal: "Run catalog seeder?", body from server `confirm_title` / `confirm_body`, confirm "Run seeder" (no `variant`, so primary) | Solid primary, not red |
| Wipe all exercises ("Delete library") | Exercise library import | `resources/js/spa/pages/admin/ExerciseLibraryImport.tsx:152`; preview GET at `lib/api/admin/exercises.ts:211-218`; modal `:176-190` | POST `/api/admin/exercise-library-import/wipe` body `{wipe_all:true}` (`resources/js/spa/lib/api/admin/exercises.ts:205-208`) | ConfirmModal: "Wipe all exercises", body with count, confirm "Wipe all" (variant alert); no typed confirmation | Trigger solid red; confirm solid red |
| Wipe matching filters ("Delete library") | Exercise library import | `ExerciseLibraryImport.tsx:153`; same preview and modal | POST `/api/admin/exercise-library-import/wipe` body `{wipe_all:false, …filters}` (`exercises.ts:205-208`) | ConfirmModal: "Wipe matching exercises", confirm "Wipe matching" | Trigger solid red; confirm solid red |
| Delete exercise by name | Exercise library import | `ExerciseLibraryImport.tsx:118` opens FormModal `:192-218`, submit "Delete exercise" | DELETE `/api/admin/exercise-library-import/exercises` body `{exercise_id}` (`exercises.ts:221-224`) | None besides the FormModal submit | Trigger outline; submit solid primary |
| Live Whish Pay checkout "Pay $1 (test)" | Whish Pay | `resources/js/spa/pages/admin/WhishPay.tsx:138`; `startCheckout` `:95-101`, redirect `:98` | POST `/api/admin/whish-pay/test-checkout` (`resources/js/spa/lib/api/admin/billing.ts:108-111`) | None. Subtitle says "Live $1 test checkout" (`lang/en/admin.php:2125`) | Solid primary |
| Send broadcast, specific user | Broadcast modal | `resources/js/spa/pages/admin/BroadcastModal.tsx:132` (submit "Send notification"); `sendNow` `:85`, `:114-116` | POST `/api/admin/notifications/broadcast` (`resources/js/spa/lib/api/admin/broadcast.ts:52-55`) | None, sends immediately | Solid primary |
| Send broadcast, all users / by plan | Broadcast modal | `BroadcastModal.tsx:132` ("Review and send"); modal `:245-271` | POST `/api/admin/notifications/broadcast` (`broadcast.ts:52-55`) | ConfirmModal: "Send broadcast?", subtitle "This cannot be undone…", confirm "Send broadcast" (no variant, so primary) | Confirm solid primary, not red |
| Download encrypted database backup | System settings > Data export | `resources/js/spa/pages/admin/SystemSettings.tsx:253`; modal `:290-304` | POST `/api/admin/settings/database-backup` (`resources/js/spa/lib/api/admin/systemSettings.ts:109-112`) | ConfirmModal: "Download database backup?", confirm "Download backup" (primary) | Solid primary |
| Export analytics (queued) | Analytics | `resources/js/spa/pages/admin/Analytics.tsx:244` | POST `/admin-dashboard/exports/analytics` (`resources/js/spa/lib/api/admin/analytics.ts:277-285`) | None | Outline |
| Change own admin password | System settings > Password | `SystemSettings.tsx:246` (submit) opens modal `:270-288` | PUT `/api/admin/settings/password` (`systemSettings.ts:94-97`) | ConfirmModal: "Change password?", confirm "Confirm change" (primary) | Solid primary |
| Save general settings (maintenance mode, plan purchase, waiting list, WhatsApp reminders) | System settings > General | Toggles `SystemSettings.tsx:159-168`; Save `:171`; modal `SettingsSaveConfirmModal` `:260-268` | PUT `/api/admin/settings/general` (`systemSettings.ts:48-51`) | SettingsSaveConfirmModal (confirm primary) | Solid primary |
| Save notifications / profile / activation limits | System settings | Save `:198`, `:230`, `:214`; same modal | PUT `/api/admin/settings/notifications`, `/profile`, `/activation-limits` (`systemSettings.ts:60-85`) | Same modal | Solid primary |
| Edit payment amount | Billing | `resources/js/spa/pages/admin/Billing.tsx:57` (row menu) | PUT `/api/admin/billing/payments/{id}` (`resources/js/spa/lib/api/admin/billing.ts:86-89`) | None | Menu item; submit primary |

Notes:
- **Seeds "Password: password":** the text comes from the server. The page renders it at `resources/js/spa/pages/admin/Seeds.tsx:32` (`item.description`, the ListRow meta) and `Seeds.tsx:57` (`confirm_body`). The source is `app/Core/Seeds/Enums/CatalogSeederKey.php:47` ("Seed admin@example.com (and admin2/admin3). Password: password.") and `:65` ("…(password: password)."). The Seeds subtitle says it runs for staging and production.
- **Templates:** the admin Templates page has no delete or deactivate. `resources/js/spa/pages/shared/templates/TemplatesPage.tsx:127-164` is create and edit only. The Delete action at `TemplatesPage.tsx:183-187, 341` belongs to the physio panel.
- **Per-exercise delete:** none in `Exercises.tsx` or `ExerciseDetails.tsx`. The only single-exercise delete is by name.
- **Access / removals:** "access" maps to the case-brief access toggle (`CaseBriefLimits.tsx:71`), guardian removal (`PatientDetail.tsx:143`) and quota removal (`QuotaPanel.tsx:51`).
- **Not confirmed at all:** therapist, patient and blog switches; the blog category checkbox; the expense category deactivate; resend activation; the Whish checkout; patient and admin password changes; export queueing.

## 8. Tests that pin markup or text

Paths are under `resources/js/spa/pages/admin/` unless shown. Helper hits in admin tests total about 1,267 (`byRole`, `byLabel`, `hasText`, `querySelector`), so this table lists the copy, role and date pins most likely to break. No admin test uses `toMatchSnapshot`. The only `.snap` files are under `resources/js/renderer/`. There is no `tests/Browser` directory in this checkout. `renderPage.tsx:77` and `test/setup.ts:6` force the English catalog, so every literal string assertion is an English lock.

### Therapists
| Test file:line | Pins | Breaks when |
|---|---|---|
| `Therapists.test.tsx:89-100` | Subtitle, stat captions ("All therapists on the platform", "Accounts currently active", "Subscriptions expiring within 30 days"), filter labels "Status", "Subscription", "Ending" | Stat cards are restructured or captions change; filters are relabelled or become a menu |
| `Therapists.test.tsx:85, 96` | Stat values and "Total Therapists" label | Stat card replaced with inline text, or relabelled |
| `Therapists.test.tsx:97` | No "Suspended" label or chip outside the filter | The suspended state is shown as a badge |
| `Therapists.test.tsx:106-107` | Name cell is a link with `aria-label`/"view" text | The name stops being a link, or View moves |
| `Therapists.test.tsx:113-115` | Filters are `<select>` elements in order (`selects()`) | Filters become a combobox, menu or chips |
| `Therapists.test.tsx:118-127` | "No therapists found", retry button "Try again" | Empty or error copy changes |
| `Therapists.test.tsx:134` | `/next/i` button for pagination | Pagination becomes "Showing x of y" or numbered pages |
| `Therapists.test.tsx:143-148` | Row `switch` toggles and toast "Therapist deactivated" | The switch becomes a badge or menu item, or a confirm is added |
| `Therapists.test.tsx:156` | Copy button named `/copy.*email/i` | Copy-email control moves or is relabelled |
| `Therapists.test.tsx:161-171` | Delete via direct "Delete" or "More actions for {name}" → "Delete"; dialog "Delete therapist"; "Are you sure you want to delete …?"; "This action cannot be undone."; confirm "Delete therapist" | Delete moves into a menu, is relabelled, or the copy changes |
| `Therapists.test.tsx:173-183` | Row click navigates; the menu does not | Row click is removed |
| `Therapists.test.tsx:188` | "Add therapist" button | Relabelled |
| `Therapists.test.tsx:194-214` | Stat cards show `aria-busy` while loading, then "31" | Stat cards are restructured |

### Patients
| Test file:line | Pins | Breaks when |
|---|---|---|
| `Patients.test.tsx:59` | "Total patients120" (stat plus value concatenated) | Stat becomes a badge or the order changes |
| `Patients.test.tsx:63-64` | "+2 more" link; "Disabled" status | Status is relabelled ("Inactive") or becomes a toggle |
| `Patients.test.tsx:67-74` | Stat captions "All patients on the platform", "Can log in to the portal", "At least one active injury", "No active injuries"; "+961 70 123 456Guardian" | Captions change or the guardian label moves |
| `Patients.test.tsx:85-89` | Labels "Search patients", "Therapist", "Case status" | Relabelled |
| `Patients.test.tsx:92-96` | "Exporting filtered results" text; button "Export Excel" | Export moves into a menu, or it is relabelled |
| `Patients.test.tsx:48-51` | Row menu "More actions for {name}" → "Unlink from therapist" / "Permanently delete patient account" | Row menu changes |
| `Patients.test.tsx:277-282` | Unlink button disabled until `DELETE` is typed | Typed confirmation becomes a checkbox, or the button is relabelled |
| `Patients.test.tsx:296-301` | "Cannot unlink patient" copy; "Understood" button | Blocked-dialog copy changes |
| `Patients.test.tsx:310-318` | "Permanently delete" disabled until typed; guardian checkbox "I understand this will remove their guardian access for these dependents." | Checkbox wording changes or typed confirmation is replaced |
| `Patients.test.tsx:153-161, 181, 200, 254` | Role-style "Clinic patient" / "Private patient" checkboxes with `aria-checked` | Checkboxes become a radio or segmented control |
| `Patients.test.tsx:203` | Switch named "Has a guardian" | Switch becomes a checkbox |
| `Patients.test.tsx:157, 201, 224-228` | Label `/^Password$/`; "Password confirmation does not match." | Password label or validation copy changes |
| `Patients.test.tsx:338` | "More actions for Lina Saab" absent after delete | Row actions change |

### PatientDetail
| Test file:line | Pins | Breaks when |
|---|---|---|
| `PatientDetail.test.tsx:85` | "Active" badge | Badge becomes a switch label |
| `PatientDetail.test.tsx:91` | Concatenated label:value text: "Date of birthApr 02, 1990", "Age36 years", "PasswordSet · hidden", "Account typePatient", "Portal accessActive", "Created byMaya Saab", "Created onJan 02, 2026", "Last loginToday" | Date format changes (for example ISO or "02 Apr 1990"), the DescriptionList is restructured, or labels change |
| `PatientDetail.test.tsx:94, 141` | Switch with parent text "Account active"; the press toggles it immediately | The toggle becomes a confirm step, a menu item or a badge |
| `PatientDetail.test.tsx:122` | "First visit: Jan 05, 2026" | Date format changes |
| `PatientDetail.test.tsx:153-155` | "Last sent 2 hours ago." | Relative-time copy changes |
| `PatientDetail.test.tsx:157, 168, 172` | "Send activation link"; "Activate guardian portal access" | Relabelled |
| `PatientDetail.test.tsx:242-251` | Row menu "Remove" → alertdialog "Remove guardian?" → "Remove guardian" | Remove is relabelled or moved |
| `PatientDetail.test.tsx:264` | No "More actions for" when no guardians | Row actions change |
| `PatientDetail.test.tsx:295` | Heading "Password" | Heading renamed |

### Leads
| Test file:line | Pins | Breaks when |
|---|---|---|
| `Leads.test.tsx:111, 119` | `/next/i` pagination | Pagination text changes |
| `Leads.test.tsx:129, 136-141` | "Clear" button (one control for filters, search and page) | Clear renamed or moved |
| `Leads.test.tsx:65-68, 221-233` | Row menu "Delete" → alertdialog "Delete lead?" → confirm "Delete lead" | Relabelled or moved |

### CompanyExpenses
| Test file:line | Pins | Breaks when |
|---|---|---|
| `CompanyExpenses.test.tsx:79-87, 209-212` | Menu "Delete" → alertdialog "Delete expense?" → confirm "Delete" | Relabelled or moved |
| `CompanyExpenses.test.tsx:153` | `/next/i` pagination | Pagination text changes |
| `CompanyExpenses.test.tsx:194` | Request body `paid_at: '2026-01-05'` (ISO) | The date picker or its format changes |
| `CompanyExpenses.test.tsx:264` | Icon-only button `/^Deactivate Hosting$/` | Icon button is relabelled or moved to a menu |

### SystemErrors
| Test file:line | Pins | Breaks when |
|---|---|---|
| `SystemErrors.test.tsx:81` | "Clear all" disabled when empty | Clear moves into a menu |
| `SystemErrors.test.tsx:55-57, 110-112, 121-122` | Menu "Delete"; alertdialog "Delete this error?"; confirm "Delete" | Relabelled or moved |
| `SystemErrors.test.tsx:128-143` | Alertdialog "Clear all errors?"; "Clear all" is both trigger and confirm, so the name is ambiguous | The trigger and confirm labels are changed |
| `SystemErrors.test.tsx:150-153` | `/next/i` pagination | Pagination text changes |

### SystemActivity
| Test file:line | Pins | Breaks when |
|---|---|---|
| `SystemActivity.test.tsx:66, 112, 117, 129, 135` | "Showing 1 to 2 events", "Showing 1 to 2 events · more available", "Showing 101 to 101 events", "Showing 0 events" | Count phrasing changes, or it moves to "Page x of y" |
| `SystemActivity.test.tsx:67, 114, 118, 126` | Buttons "Next page" and "Previous page" | Pagination becomes numbered or the labels change |
| `SystemActivity.test.tsx:84, 87, 91, 99-102` | Label "Panel"; combobox "Filter by action type"; label "Search action, actor, entity, or email..."; radios "7 days" and "Custom" | Controls are relabelled or become chips |
| `SystemActivity.test.tsx:70-78` | Dialog "Activity details" with raw ids: "App\\Models\\Patient", "10.0.0.1", "Phone+961 1+961 2" | The raw-id display is polished away |
| `SystemActivity.test.tsx:134` | "No activity recorded yet" | Empty copy changes |

### SystemSettings
| Test file:line | Pins | Breaks when |
|---|---|---|
| `SystemSettings.test.tsx:34, 53, 231` | Section keys and labels; `section(page,'Password')`; `goTo('Password')` | Section nav is relabelled or regrouped |
| `SystemSettings.test.tsx:217` | Exact section nav order ['General Settings', 'Appearance', 'Notifications', 'Activation limits', 'Profile', 'Password', 'Data export'] | Nav is reordered, renamed or split |
| `SystemSettings.test.tsx:61` | alertdialog "Save changes?" | Save-confirm copy changes |
| `SystemSettings.test.tsx:69, 90` | Switches named "Off" / `/Maintenance|Off/` | On/off text is replaced by a badge or other label |
| `SystemSettings.test.tsx:169-174` | alertdialog "Change password?"; PUT payload | Confirm copy or payload changes |
| `SystemSettings.test.tsx:198-206` | alertdialog "Download database backup?" | Relabelled |

### TherapistDetails
| Test file:line | Pins | Breaks when |
|---|---|---|
| `TherapistDetails.test.tsx:91` | "Total patients" stat | Stat card becomes inline text |
| `TherapistDetails.test.tsx:127` | Account switch press toggles directly | The switch becomes a badge or a confirm |
| `TherapistDetails.test.tsx:139-140, 173-174` | Button "Export data"; dialog "Export therapist data"; confirm "Start export" | Relabelled or moved to a menu |
| `TherapistDetails.test.tsx:154` | Button "Export in progress…" (ellipsis character) | Copy changes to "Exporting…" |
| `TherapistDetails.test.tsx:221` | progressbar named "Storage" | Meter label changes |
| `TherapistDetails.test.tsx:232` | "Subscription ends", "2026-07-01" (ISO), "Ends in 3 weeks", "21 days left", "Extend subscription", "Add subscription days", "Send gift", "Subscription history", "Total price", "Discount", "Welcome gift", "+14 days" | Date format changes, badges replace text, or headers are relabelled |
| `TherapistDetails.test.tsx:260` | A switch inside the plan dialog | Switch becomes a checkbox |
| `TherapistDetails.test.tsx:283-287` | Button "Send gift" and dialog "Send gift" (same name) | Either label changes |
| `TherapistDetails.test.tsx:360-364` | `/^Remove/` button; dialog "Remove quota increase"; confirm "Remove increase" | Relabelled or moved |
| `TherapistDetails.test.tsx:373` | "Total sends", "Activation links", "Appointment reminders", "Daily send time" | Activity labels are restructured |
| `TherapistDetails.test.tsx:395-400` | "Clear" button | Filter clear moves |

### Dashboard
| Test file:line | Pins | Breaks when |
|---|---|---|
| `Dashboard.test.tsx:32, 118` | "Total therapists" | Stat relabelled |
| `Dashboard.test.tsx:55, 101` | "Total patients1,250" | Stat restructured |
| `Dashboard.test.tsx:63` | "2 minutes ago" | Relative time changes |
| `Dashboard.test.tsx:67` | "Expires in 2–7 daysAction" | Row copy or the "Action" button label changes |
| `Dashboard.test.tsx:107` | "Expired subscriptionsUrgent2" | "Urgent" badge removed or stat moved |

### Analytics
| Test file:line | Pins | Breaks when |
|---|---|---|
| `Analytics.test.tsx:24, 83` | "Last 30 days · Updated 2 min ago" | Header meta is restructured |
| `Analytics.test.tsx:125, 152` | Checkbox "Compare with previous" | Becomes a switch or a menu |
| `Analytics.test.tsx:148, 155` | "Clear" button | Relabelled |
| `Analytics.test.tsx:186-202` | Legend buttons `/^Active/` with `aria-pressed` | Legend becomes chips or a menu |
| `Analytics.test.tsx:211-214` | "Tracking started Sep 27, 2026." | Date format changes |
| `Analytics.test.tsx:234-236` | Badge class regexes: "In grace" → `/warning/`; "Reminders failing" → `/destructive|danger/` | Badges become stat cards or tone classes change |
| `Analytics.test.tsx:244` | Button "Export" | Relabelled |

### AiUsage
| Test file:line | Pins | Breaks when |
|---|---|---|
| `AiUsage.test.tsx:74` | "Total tokens3,000-10%" | Stat layout changes |
| `AiUsage.test.tsx:126-133` | "Clear" button | Relabelled |

### Billing
| Test file:line | Pins | Breaks when |
|---|---|---|
| `Billing.test.tsx:66-67` | Row menu "More actions for" → "View therapist" menuitem or link | Menu items change |
| `Billing.test.tsx:102` | `/next/i` pagination | Pagination text changes |
| `Billing.test.tsx:136` | "Deleted user" orphan row | Copy changes |

### BlogCategories and BlogCategoryForm
| Test file:line | Pins | Breaks when |
|---|---|---|
| `BlogCategories.test.tsx:58-69` | "Rehab AR" (Arabic name always shown in its own cell) | Name column is merged or hidden |
| `BlogCategories.test.tsx:89` | Checkbox `/active.*Rehab/i` | Checkbox becomes a switch or badge |
| `BlogCategories.test.tsx:44-54, 114-121` | Button "Delete" (regex `^Delete(: name)?$`), disabled while posts exist; alertdialog | Delete moves into a menu or is relabelled |
| `BlogCategoryForm.test.tsx:61, 65, 113-114` | Labels "Name (Arabic)", "Name (English)", "Description (English)" | Labels change |
| `BlogCategoryForm.test.tsx:116, 132` | Switch `aria-checked` for active | Switch becomes a checkbox |

### BlogPostForm and BlogPosts
| Test file:line | Pins | Breaks when |
|---|---|---|
| `BlogPostForm.test.tsx:144, 182` | alertdialog "Publish this post now", "Return this post to draft"; confirm "Confirm" | Confirm copy or the generic "Confirm" label changes |
| `BlogPostForm.test.tsx:189-190` | Button "Delete this post"; alertdialog "Permanently delete post"; "Confirm" | Relabelled |
| `BlogPostForm.test.tsx:219` | Button "Remove question" | Relabelled |
| `BlogPostForm.test.tsx:291-296` | "Delete image"; dialog "Delete this image"; confirm "Delete image" | Relabelled |
| `BlogPostForm.test.tsx:159` | "Preview" link href | Link moves |
| `BlogPosts.test.tsx:55-59` | Menuitem or link "Preview", "View on site" | Row actions change |
| `BlogPosts.test.tsx:23` | "2 days ago" fixture | Relative-time format changes |
| `BlogPosts.test.tsx:101-114` | Label "Language" and option `ar` | Filter is relabelled, or English-only lock changes |
| `BlogPosts.test.tsx:117` | Language filter hidden when Arabic is off | The gating changes |
| `BlogPosts.test.tsx:152-155` | `/next/i` | Pagination text changes |

### BroadcastModal
| Test file:line | Pins | Breaks when |
|---|---|---|
| `BroadcastModal.test.tsx:67-69, 87-89, 122` | alertdialog "Send {title} to {n} recipients?"; confirm "Send broadcast" | Confirm copy or label changes |
| `BroadcastModal.test.tsx:108-110` | Chip button "Remove Rana Haddad"; submit "Send notification" | Chip or submit labels change |
| `BroadcastModal.tsx:132` | Submit "Review and send" for non-user audiences | Label changes |

### ContactSubmissions
| Test file:line | Pins | Breaks when |
|---|---|---|
| `ContactSubmissions.test.tsx:27` | `submitted_at: '2026-01-05 10:00'` | Date format changes |
| `ContactSubmissions.test.tsx:97-100` | Button "Delete submission" in the dialog, then confirm "Delete submission" | Relabelled or moved |
| `ContactSubmissions.test.tsx:110` | Button "Export CSV" | Relabelled |
| `ContactSubmissions.test.tsx:135, 139` | `/next/i` | Pagination text changes |

### ExerciseLibraryImport
| Test file:line | Pins | Breaks when |
|---|---|---|
| `ExerciseLibraryImport.test.tsx:63-68` | "Wipe matching filters" → confirm "Wipe matching" | Relabelled |
| `ExerciseLibraryImport.test.tsx:77-89, 102` | "Delete by name" button and "Delete exercise" submit | Relabelled |
| `ExerciseLibraryImport.test.tsx:113` | "Wipe all" disabled while busy | Button moves |
| `ExerciseLibraryImport.test.tsx:120-125` | Heading "Delete library"; `closest('section')` holds the wipe buttons | Section is restructured or the danger zone moves |
| `ExerciseLibraryImport.test.tsx:114` | progressbar "Importing exercises" | Progress label changes |

### Seeds
| Test file:line | Pins | Breaks when |
|---|---|---|
| `Seeds.test.tsx:9-10` | Fixture copy: "Seed the exercise library?", "Existing exercises are kept." | Server copy changes |
| `Seeds.test.tsx:22, 29, 44, 66` | Buttons "Seed templates", "Seed exercises" | Buttons are relabelled or turned into a menu |
| `Seeds.test.tsx:31, 45` | Alertdialog "Seed the exercise library?"; confirm "Run seeder" | Confirm copy or label changes |

### WhishPay
| Test file:line | Pins | Breaks when |
|---|---|---|
| `WhishPay.test.tsx:72, 84, 98, 109` | Button "Pay $1 (test)" pressed directly | Relabelled, or a confirm step is added (the press would then need a second click) |

### PlanDetails
| Test file:line | Pins | Breaks when |
|---|---|---|
| `PlanDetails.test.tsx:26, 187` | "Dec 31, 2026" expiry; "Active" badge | Date format changes; badge becomes a switch |
| `PlanDetails.test.tsx:70-72` | Button "Delete" and its `title` "Remove or reassign all subscriptions before deleting this plan." | Delete moves, is relabelled, or the title changes |
| `PlanDetails.test.tsx:108-121` | Discount switches named "Off"; dialog "Activate the discount Percentage · 10%"; button "Activate" | Switch labels or the dialog copy change |
| `PlanDetails.test.tsx:133-144` | "Another discount is already active for this plan. Deactivate it first." with "Activate" disabled | Blocked copy changes |
| `PlanDetails.test.tsx:159-160` | "Delete" → "Delete plan" confirm | Relabelled |
| `PlanDetails.test.tsx:193-197` | "Clear" button | Relabelled |

### SubscriptionPlans
| Test file:line | Pins | Breaks when |
|---|---|---|
| `SubscriptionPlans.test.tsx:131` | Switch named "Off" in the dialog | Switch label changes |
| `SubscriptionPlans.test.tsx:149` | Checkbox "WhatsApp reminders sent" | Becomes a switch |
| `SubscriptionPlans.test.tsx:181-184` | "Clear" button | Relabelled |

### CaseBriefLimits
| Test file:line | Pins | Breaks when |
|---|---|---|
| `CaseBriefLimits.test.tsx:68-76, 153` | Row menu "Activate" / "Deactivate" → alertdialog "Change access" | The menu item is relabelled or becomes a switch |
| `CaseBriefLimits.test.tsx:161-165` | "Activate case brief access for Dr. Sami Khoury" | Confirm copy changes |

### Admins
| Test file:line | Pins | Breaks when |
|---|---|---|
| `Admins.test.tsx:56-60` | Delete control `^Delete {name}` or menu "Delete" (the item is disabled) | Delete item is removed or relabelled |
| `Admins.test.tsx:78` | `/next/i` pagination | Pagination text changes |
| `Admins.test.tsx:120` | Label `/^Password/` | Password label changes |

### TherapistCreateModal
| Test file:line | Pins | Breaks when |
|---|---|---|
| `TherapistCreateModal.test.tsx:52, 57, 103` | Switch in the dialog (discount include) | Becomes a checkbox |
| `TherapistCreateModal.test.tsx:54` | "10% off · valid until 2026-12-31" | Date format changes |

### Storage
| Test file:line | Pins | Breaks when |
|---|---|---|
| `Storage.test.tsx:89` | `/next/i` | Pagination text changes |

### Shell, breadcrumb and search
| Test file:line | Pins | Breaks when |
|---|---|---|
| `resources/js/spa/shells/AdminShell.test.tsx:29-33` | Nav link `/^Contact submissions/`; link text "Contact submissions3" (count inline in the link text) | The count moves to a dot or a separate element, or the nav label changes |
| `AdminShell.test.tsx:32` | No "Search pages…" button | Page search is added |
| `AdminShell.test.tsx:36-42` | Banner "Maintenance mode is on. Only admins can use TheraLink." with link "Settings" | Banner copy changes |
| `AdminShell.test.tsx:56, 65, 78` | Button "Toggle sidebar"; `data-theme="dark"`; logo alt "TheraLink" | Shell controls or logo change |
| `resources/js/spa/shells/shared/PageBreadcrumb.test.tsx:24-30` | Breadcrumb link "Therapists" | Breadcrumb label changes |
| `resources/js/spa/shells/shared/PanelPageSearch.test.tsx:31` | Search options include "Export patients" | Search item renamed |

### PHP feature tests (`tests/Feature`)
| Test file:line | Pins | Breaks when |
|---|---|---|
| `Api/AdminBlogCategoriesTest.php:98, 144` | `meta.delete_message`: "This cannot be undone."; "This category is used by 1 post, so it cannot be deleted." | Delete copy changes |
| `Api/AdminCompanyExpensesAndAnalyticsTest.php:45-47` | `amount_label` "$12.50", `paid_at_label` "Oct 1, 2026" | Money or date format changes |
| `Api/AdminLeadsTest.php:55-58` | `follow_up_label` "Oct 1, 2026", `source_label` "Referral", `badge` "info" | Date format or badge tone changes |
| `Api/AdminExercisesTest.php:208-210` | `created_at_label` format `M j, Y · H:i` | Date format changes |
| `Api/AdminPlanDetailsAndBillingTest.php:68-69` | `price_label` "$40", `storage_label` "512 MB" | Money or storage format changes |
| `Api/AdminWhishPayTest.php:41` | `amount_label` "$1.00 USD" | Amount format changes |
| `Api/AdminSeedsTest.php:16, 55` | Seeder fields `label`, `confirm_body`, `button_label`; "Too many seed runs. Please wait a minute and try again." | Seeder copy changes |
| `Api/AdminPatientsTest.php:168, 186, 261` | `confirm => 'nope'` validation; "Please wait a moment before searching again."; "asks for a practice setting with the Filament message" | Typed-confirm rule or copy changes |
| `Api/AdminBroadcastTest.php:94` | "Enter a title." | Validation copy changes |
| `Api/AdminSystemSettingsTest.php:208` | `data-theme="dark"` | Theme markup changes |
| `Api/AdminTemplatesAndPlansTest.php:32` | `owner_label` ends with " (Admin)" | Owner label changes |
| `Api/SpaShellTest.php:74, 94` | Nav group labels ['Clinical', 'Business', 'Account']; item "Home" | Nav regrouped or renamed |
| `Api/LoginSpaTest.php:162, 174` | "Your account is suspended. Contact your administrator."; title "Login — TheraLink" | Suspend copy or the page title changes |

## 9. Risks and open questions

### Risks

1. **Shared components are shared with Physio and Patient.** Every off-scale value comes from a shared component, not from the admin pages (section 3: 0 raw size, radius or colour classes in `pages/admin/**`):
   - the 12.48px `text-label` token;
   - the 32px icon buttons and 18px switches;
   - the 18px empty-state title;
   - the 4px checkbox radius.

   Changing any of them in place changes Physio and Patient, which breaks hard rule 6 and verification 8. **Plan:** every admin change is an explicit variant. That means a prop such as `size="touch"`, `appearance="admin"` or `variant="outline-danger"`, or a token override scoped to `[data-portal="admin"]` in `styles/admin.css`. Physio and Patient screenshots are compared before and after.
2. **Most dates, money and storage values are formatted by the server** (section 4):
   - dates use `'M j, Y'`, `'M d, Y'`, `'Y-m-d'`, `'Y-m-d H:i:s'`, `'M j, g:i A'` and Carbon `diffForHumans`;
   - money comes from `PlatformMoney` or `CurrencyFormatter`, storage from `ByteFormatter::compact`.

   The backend is frozen. The single date, money and storage format (B.11) only works where the payload also carries a raw value: an ISO timestamp, cents, or bytes. Phase 2 starts by listing, field by field, which labels have a raw sibling. Fields without one stay as the server sends them and go into the report as *needs backend*, with the formatter to change.
3. **The English lock cannot fix server-rendered Arabic.** The server-side admin override in `ApplyLocaleFromCookie` does not run on the document request (section 1.1), so with `tl_locale=ar` any server-built label in a document or API payload can come back Arabic. The SPA lock fixes the shell, the SPA strings and the client formatters. The remaining server strings are found by the scripted DOM check (verification 1). The real fix is one line in `bootstrap/app.php`: run the middleware after `StartSession`. That is backend, so it goes in the report as *needs backend*. It also affects Therapist and Patient locale resolution, so it needs its own test.
4. **Seeds "Password: password" is server copy.** It comes from `app/Core/Seeds/Enums/CatalogSeederKey.php:47, :65`. Removing it from the screen without touching the backend means hiding part of `item.description` on the client, which is fragile string surgery. **Proposed:** show the seeder description only inside the confirm dialog, which reuses the existing field, and list the server copy change as *needs backend*. To decide at approval.
5. **Test churn.** About 200 assertions pin copy, roles, switch controls and date strings (section 8). The biggest groups are Therapists, Patients, PatientDetail, TherapistDetails, SystemSettings, SystemActivity and Analytics. Tests are updated in the same pass as each page. A test is changed only where the polish deliberately changes the pinned text or control, and every change is listed in the report. The PHP tests that pin labels (`amount_label`, `paid_at_label`, `created_at_label`) stay green because the backend does not change.
6. **Adding confirms changes behaviour.** Today the therapist and patient account switches, the blog category checkbox, the expense category deactivate button and the Whish $1 checkout fire with one click. Adding a confirm is required by the prompt (C.3, C.16, C.25). It adds a step but leaves the endpoint and payload as they are.
7. **Typed confirms.** Wipe, clear all and delete gain a typed word. Patients already uses typed `DELETE` (`Patients.tsx:411`). The new shared confirm reuses that pattern so there is one implementation.
8. **Rate limit.** The API returns 429 when requests come faster than about one page every 2.5s, so the before and after capture runs are slow (about 20–30 minutes each). Screens are compared on dev data, which can change between runs. Counts can differ, but the layout comparison holds.
9. **`lib/dates/format.test.ts` is out of sync with `lib/dates/format.ts`** (section 5, flag 22). It may already fail. That is checked before Phase 2 so a pre-existing failure is not blamed on this work.
10. **The working tree has your unrelated changes**, in booking, `ConfirmModal.tsx`, `SubjectiveInfoPage`, and the `patient_health` lang files.
    - `components/common/modal/ConfirmModal.tsx` is already modified and is the base for the typed-confirm dialog.
    - Phase 2 builds on that file as it is and does not revert anything.
    - The final diff will mix your edit with mine in that one file.

### Open questions (defaults I will use unless you say otherwise)

| # | Question | Default |
|---|---|---|
| Q1 | Seeds password line: hide it on the client (fragile), or move the description into the confirm and list the server copy as *needs backend*? | Move it into the confirm and list it as needs backend |
| Q2 | Fix the middleware order in `bootstrap/app.php` (one line, backend)? | No. Report it only; the backend stays frozen |
| Q3 | Dates the server only sends pre-formatted: leave them as they are and list them, or parse the label on the client? | Leave them and list them. No label parsing |
| Q4 | Admin variants: a token override scoped to `[data-portal="admin"]` for type, radii and target size, or explicit props on each shared component? | Scoped tokens for type, radius and hit area; props only where the markup changes (danger outline, touch size) |
| Q5 | Therapists numbered pager versus the cursor footer pager everywhere else: move Therapists to the shared footer? | Yes. Same data, one pager |
| Q6 | Sidebar "Developer" group for Whish Pay and Seeds: the nav labels come from the server (`SpaShellBuilder.php`). Regroup on the client or report it? | Regroup on the client by route key, with the English label from the admin lang group. If the order cannot be changed without the server, list it as needs backend |

## 10. Therapist Details design spec

Planning only; no files were changed. All inputs were read, including the six tab screenshots that have since landed in `docs/najdi/audits/admin-ui-ux-screens/before/` (`therapist-details--tab-{subscription,quota,activity}-{1440,375}.jpg`).

**One measurement drives the breakpoints.** The sidebar (255px) is present from 768px up, so the content column is 343px at 375, 464px at 768 and 1136px at 1440. Tablet is barely wider than phone, so most desktop layouts start at `lg` or `xl`, not `md`.

**Decisions made (not asked):**
- One status vocabulary: Active / Suspended. "Inactive" is retired from this page.
- The header subscription badge and the Switch are removed; activate/suspend moves into the More menu behind a confirm.
- Four key-fact tiles replace the two lone cards, all from the detail payload.
- The active tab goes in the URL as `?tab=`.
- Tab labels and order stay as they are.
- "Assign plan" moves to the Current subscription card.
- Quota increases become their own card.

### 0. Scales used on this page

| Rule | Maps to (existing unless marked NEW) |
|---|---|
| Page title 20 semibold | `h1 text-page-title` in DetailHeader |
| Section 16 semibold | Card `title` (`text-section-title`) |
| Card title 14 semibold | In-card group heading: `Text as="h3" size="sm" weight="semibold"` |
| Body 14 | DL values, table cells, header facts |
| Meta 12 | DL labels, captions, stat label and hint, Badge |
| Stat value | 20 semibold (the page-title step; no 24px on this page) via NEW `StatCard variant="compact"` |
| Buttons 36 / 32 / 44 | `md` default; `sm` only in pagers and table rows; `touch` prop gives 44 below 1024px |
| Icon buttons | `size="md" iconOnly touch` inside shared `Tooltip` |
| Radii | `rounded-md` 10 controls, `rounded-lg` 12 cards, `rounded-full` pills |
| Colour | Semantic tokens only: `primary`, `success`, `warning`, `destructive` |

### A. Detail header

| Slot | Component and variant | Content |
|---|---|---|
| Container | `EntityHeader layout="identity"` (NEW; no `inline`, no `back`) | Grid `[auto 1fr]`, plus a third `auto` column from `lg` |
| Avatar | `Avatar size="md" tone="auto"` (40px) | `initials` |
| Title | h1 | `name`; wraps, never truncates |
| Status (the only badge) | `Badge dot`, tone `success` or `danger`, on the title row | From `is_active`: `active` "Active" / NEW `suspended` "Suspended". Raw `account_status` is no longer printed (same value) |
| Facts line (`meta` slot) | Page-local `HeaderFacts`: a `ul`, `flex flex-wrap gap-x-4 gap-y-1`, body 14 muted, 16px icon per fact, sr-only label | See facts table |
| Actions | `Button variant="secondary" touch` x2 | "Edit therapist" (SquarePenIcon), then "More actions" (EllipsisIcon) opening `DropdownMenu align="end"` |

Facts, in order. A fact is left out when its value is empty, "—" or "N/A"; the Profile tab still shows the placeholder.

| Fact | Icon | Value | Extra |
|---|---|---|---|
| Email | MailIcon | `email`, dir ltr | Copy icon button (CopyIcon, CheckIcon for 1.6s). Tooltip "Copy email" then "Copied". Accessible name "Copy {email}". Same clipboard logic as `Therapists.tsx:49-57`; fails silently |
| Phone | PhoneIcon | `phone_display` | |
| Specialty | StethoscopeIcon | `specialty` | |
| Member since | CalendarIcon | "Member since Sep 26, 2026" | `registration_date` (raw `Y-m-d`), formatted |

More menu. Every item keeps its current request and toast.

| # | Item | Icon, tone | Shown / disabled | Behaviour |
|---|---|---|---|---|
| 1 | Resend activation link | SendIcon | Only when `can_resend_activation`. Disabled and "Sending…" while pending | POST `/activation` at once, as today |
| 2 | Export data | DownloadIcon | Disabled and "Export in progress…" while pending or generating | Opens the existing export confirm |
| — | separator | | | |
| 3 | Suspend account / Activate account | BanIcon `tone="danger"` / CircleCheckIcon default | Disabled while the toggle is pending | Opens a NEW confirm (section F), then PATCH `/active` |

Layout by width:

| Width | Layout |
|---|---|
| 1440 | One block: avatar, then name + badge with the facts on one line under it, actions top-right at 36px |
| 768 | Avatar, name + badge; facts wrap to two lines; actions on their own row under the facts, start-aligned, 44px |
| 375 | As 768; facts wrap to 3-4 lines; action row is full width, "Edit therapist" `flex-1`, "More actions" auto width, both 44px |

The label is "More actions", not "More", because the phone bottom nav already has a "More" item.

### B. Key facts row

`StatGrid columns={4}` (NEW prop) with four `StatCard variant="compact"` (NEW). It sits under the header on every tab and needs no extra fetch. `aria-label` "Key facts".

| # | Label | Value | Hint line | Icon, tone | Source |
|---|---|---|---|---|---|
| 1 | Total patients | `total_patients`, locale-formatted | "Limit: 50 + 10"; hidden when the breakdown is "" or "—" | UsersIcon, primary | `total_patients`, `patient_limit_breakdown` (typed on detail, unread today: flagged) |
| 2 | Current plan | Plan name, truncated with title | Status `Badge` via `subTone`; hidden when status is "None" | BanknoteIcon, primary | `subscription_plan`, `subscription_status` |
| 3 | Subscription ends | "Jul 1, 2026" from raw `renewal_date` | `Badge`: "21 days left" / "1 day left" / "Ends today" / "Expired", tone as today | CalendarIcon, tone follows `subscription_ends_state` | `renewal_date`, `subscription_days_remaining`, `subscription_ends_state` |
| 4 | Storage used | "20%" | `used_label` ("1.2 GB / 6 GB"), then `Meter size="sm"` named "Storage used" | DatabaseIcon, tone follows `storage.status` | `storage.*` |

"None" handling uses the NEW `emptyText` prop: a 14px medium muted line in place of the value.

| Case | Display |
|---|---|
| Plan is "None" or "" | Tile 2 shows muted "No plan". The status badge still shows if the status is real (days-only access gives "No plan" + Active) |
| `subscription_ends_state === 'none'` | Tile 3 shows muted "No active subscription", no badge |
| Plan and status both "None" | "No plan", no badge. "None · None" can no longer be built |

Grid: `grid-cols-2 gap-3 xl:grid-cols-4 xl:gap-4`. That is 2×2 at 375 and 768 and 4×1 at 1440, never a hole and never one tile per row. Tiles stretch to equal height. Icon tiles (36px) are hidden below `sm`.

### C. Export progress

- **Placement:** between the header and the key facts, on every tab, only while pending or generating.
- **Look:** `Card tone="primary"` (existing soft tint), no header rule, fixed three lines so the 3s poll never shifts the layout.

| Line | Content |
|---|---|
| 1 | DownloadIcon + "Export progress" (14 semibold); "{percent}%" at the end (14 semibold, tabular) |
| 2 | `Meter` (md, primary), `label` "Export progress", `valueText` "{percent}%" |
| 3 (meta 12 muted) | Generating: "Collecting files · 5 of 12 patients · About 1 min remaining", or "… · Estimating time remaining…". Pending: "Queued — waiting to start…" (unchanged) with the meter at 0 |

No `role="status"` on the card, or the poll would be re-announced every 3s.

### D. Tabs

- Shared `Tabs`, default appearance, unchanged size (36px list). It fits 343px.
- Order and labels unchanged: Profile, Subscription, Quota, Activity. Group label unchanged.
- URL: `?tab=subscription|quota|activity`. Missing or unknown means Profile. Choosing Profile deletes the param, so every inbound `?therapist_id=` link is already canonical.
- Writes use `replace: true` and keep `therapist_id` (same pattern as `Analytics.tsx:190-199`), so Back still returns to the list.
- Unchanged: each tab fetches on first open, and panel state resets on tab switch.

### E. Tabs, section by section

Shared rules:
- Raw `Y-m-d` and `Y-m-d H:i` values are formatted as "Nov 21, 2026" and "Nov 21, 2026, 7:53 PM".
- "N/A" and "" show as muted "—".
- Counts use the app locale, not bare `toLocaleString()`.
- Every Card with a header action sets NEW `stackHeaderActions`, which puts the actions on their own row under the title below `lg`.

**E1. Profile** — one Card, title "Profile details". Three groups separated by a hairline. Each group is a 14-semibold heading plus `DescriptionList columns={2} wrap`. From `lg` the heading sits in a 12rem rail beside the list.

| Group | Items |
|---|---|
| Contact | Email (ltr) with caption "Official email for account and verification communication."; Phone number; Clinic address (flag F1) |
| Account | Member since; Last login (server label, flag F3); Password ("••••••••" + "Hidden from admins", else "—") |
| Professional | Specialty; License number (flag F1) |

States: none of its own (detail payload). Width: 375 one column; 768 two columns with the heading above; 1440 rail plus two columns.

**E2. Subscription**

| Card | Title / description | Header action | Body | States |
|---|---|---|---|---|
| A | "Current subscription" | Primary "Assign plan" (the tab's only primary) | `DescriptionList columns={4} wrap`: Plan (muted "No plan"); Status (badge or "—"); Renewal date (formatted); Subscription ends | Subscription ends cell: server label `subscription_ends_at` (flag F3) + days-left badge + caption "Ends in 3 weeks" / "Expired …". None state: "No active subscription" + "Assign a plan or add days to start the subscription window." |
| B | "Day extensions" / "Add manual days or send a referral gift without assigning a plan." | Secondary "Add days" (PlusIcon), secondary "Send gift" | DataTable: Days added (info badge), Notes, Created (formatted). Cursor pager "day extensions" | Loading skeleton, refetch dim, error with retry, empty "No day extensions yet" (all as today) |
| C | "Subscription history" / "Past and current subscriptions for this therapist." | none | FilterBar unchanged (search, Status select, Clear), then the DataTable with the same 7 columns; Created formatted | As today, including both empty variants |

Phone rows (ListRow) now carry every column:

| Table | Title | Trailing | Meta (clamps to 2 lines) |
|---|---|---|---|
| History | Plan | Status badge | "12 months · $120 · 10% · Welcome gift · Jan 2, 2026, 2:05 PM" |
| Day extensions | "+14 days" | — | "Goodwill · Feb 1, 2026, 10:12 AM" |

Width: A is 4 columns at 1440 and 2 columns at 768 and 375. At 768 the 7-column table scrolls sideways inside its frame (`ui/table.tsx:8` already has `overflow-x-auto`).

**E3. Quota** — `grid gap-4 xl:grid-cols-2` for cards 1 and 2, then card 3 at full width.

| Card | Title / description | Header action | Body | States |
|---|---|---|---|---|
| 1 | "Storage" | Status `Badge` (Normal / Warning / Full) in `headerActions` | Row: "20%" (20 semibold) and `used_label` (muted). `Meter size="lg"`, label "Storage", tone success / warning / danger by status. `DescriptionList columns={3}`: Storage limit, Files, Remaining | Detail payload; none of its own |
| 2 | "Patient quota" / existing description | Secondary "Add patients" (PlusIcon) | "12 of 60 patients" + `Meter` (primary; danger when no slots remain). Shown only when `max_patients` is a number and the plan is not unlimited (flag F2). `DescriptionList columns={3}`: Patient limit (with the "Plan 50 + extra 10 = 60 total" caption), Patients in use, Remaining slots | Loading "—" as today. Error: compact `ErrorState` with retry replaces the body (today it stays "—" silently) |
| 3 | "Quota increases" | none | DataTable: Type, Amount, Note, Created (formatted), Remove | As today. Empty "No quota increases yet" |

Remove action:
- **Desktop:** `RowActions size="md" touch` (NEW props), trash glyph, `title` "Remove", name "Remove: +10".
- **Phone:** `ListRow` gets `actions={…same RowActions}`, with title = type, trailing = amount, meta = "note · created". This fixes the unreachable Remove.

**E4. Activity** — `grid gap-4 xl:grid-cols-[2fr_1fr] items-start`.

| Card | Title / description | Body | States |
|---|---|---|---|
| 1 | "WhatsApp usage" / existing description | Toolbar row: `DateRangeFilter` (unchanged options and behaviour) at the start, period label ("This month", server label, muted) at the end; it wraps under on phones. Then `StatGrid columns={3}` of compact StatCards: Total sends (SendIcon), Activation links (ShieldCheckIcon), Appointment reminders (BellRingIcon) | StatCard `loading` skeletons. Error: compact `ErrorState` replaces the grid. Zeros as today |
| 2 | "Reminder settings" / "When appointment reminders are sent to this therapist's patients." | `DescriptionList` (1 column): Reminder timing; Daily send time, only when `fixed_time` | Detail payload |

Width: stats are 3-up from `sm` and stacked at 375. The two cards sit side by side only from `xl`.

**Missing id:** `EmptyState` with title "Therapist not found." (unchanged text), description "Open a therapist from the Therapists list." and a secondary `ButtonLink` "Back to therapists".

### F. Confirm dialogs

| Dialog | Variant, id | Title | Body | Confirm (busy) | Closes |
|---|---|---|---|---|---|
| Suspend | `danger`, `suspend-therapist` | Suspend account | "Suspend the account of {name}?" / "They are signed out of every device and cannot sign in until the account is activated again. Patients, records and the subscription are not changed." | Suspend account (Suspending…) | On settle |
| Activate | `confirm`, `activate-therapist` | Activate account | "Activate the account of {name}?" / "They will be able to sign in again." | Activate account (Activating…) | On settle |
| Remove quota increase | `danger` (was `alert`, same render) | unchanged | unchanged | Remove increase (Removing…) | On success, as today |
| Export | `confirm` | unchanged | unchanged | Start export (Starting…) | On settle, as today |

The suspend copy matches `TherapistService::toggleTherapistStatus` (sets `is_active`, revokes sessions). I did not read the login check, so the coder should confirm "cannot sign in" there before shipping the string.

### Relabels, removals, new keys, flags

**Relabels (old → new)**

| Where | Old | New |
|---|---|---|
| Profile card | Information | Profile details |
| Profile | Contact info | Email |
| Profile | Registration date | Member since |
| Profile | Specialty / category | Specialty |
| Subscription card A | Subscription | Current subscription |
| Card A item | Current plan | Plan |
| Subscription card B | Extend subscription | Day extensions |
| History description | View past subscriptions or assign a new plan for this therapist. | Past and current subscriptions for this therapist. |
| Header toggle | Switch "Active" / "Inactive" | Menu item "Suspend account" / "Activate account" |
| Stat tile | (new) | Storage used |
| Export line | "40% — Collecting files (5 of 12 patients done) — ~1 min remaining" | "Collecting files · 5 of 12 patients · About 1 min remaining" |
| Placeholders | "None", "N/A" | "No plan", "—" |

**Removed as exact duplicates on the same screen**

| Removed | Still shown at |
|---|---|
| Header badge "{plan} · {status}" | Current plan tile |
| Switch label "Active" / "Inactive" | Status badge |
| "Export progress" printed as both card title and visible meter label | Title only; the meter keeps it as its accessible name |
| Box-row headings "Add subscription days" and "Send gift" | The two buttons |
| "Grant 1 free month for a successful referral." | Gift modal subtitle (same key) |

**New keys** (`admin.therapist_details.*`; add to both `lang/en/admin.php` and `lang/ar/admin.php` with the same English text, because `TranslationSourceGuardTest` fails on key drift):

| Key | English |
|---|---|
| `suspended` | Suspended |
| `more_actions` | More actions |
| `suspend_account` | Suspend account |
| `activate_account` | Activate account |
| `suspending` | Suspending… |
| `activating` | Activating… |
| `suspend_account_question` | Suspend the account of :name? |
| `suspend_account_effect` | They are signed out of every device and cannot sign in until the account is activated again. Patients, records and the subscription are not changed. |
| `activate_account_question` | Activate the account of :name? |
| `activate_account_effect` | They will be able to sign in again. |
| `copy_email` | Copy email |
| `copied` | Copied |
| `copy_email_named` | Copy :email |
| `copied_email_named` | Copied :email |
| `specialty` | Specialty |
| `member_since` | Member since |
| `member_since_date` | Member since :date |
| `key_facts` | Key facts |
| `patient_limit_hint` | Limit: :limit |
| `no_plan` | No plan |
| `storage_used` | Storage used |
| `export_patients_progress` | :done of :total patients |
| `export_eta` | About :minutes min remaining |
| `export_estimating_time` | Estimating time remaining… |
| `profile_details` | Profile details |
| `group_contact` | Contact |
| `group_professional` | Professional |
| `current_subscription` | Current subscription |
| `day_extensions_title` | Day extensions |
| `subscription_history_description` | Past and current subscriptions for this therapist. |
| `quota_increases_title` | Quota increases |
| `patients_used_of` | :used of :limit patients |
| `patient_usage` | Patient usage |
| `reminder_settings` | Reminder settings |
| `reminder_settings_description` | When appointment reminders are sent to this therapist's patients. |
| `therapist_not_found_description` | Open a therapist from the Therapists list. |
| `back_to_therapists_list` | Back to therapists |

Reused existing keys: `account` (group heading), `email`, `license_number`, `clinic_address`, `plan`, `active`.

**Flags**

| # | Flag |
|---|---|
| F1 | Clinic address and License number are new on the page. They come from `therapist.edit.*`, which is already typed, so no type change. Drop both items if "inventory unchanged" is read strictly; nothing else depends on them. Date of birth is deliberately not shown |
| F2 | The patient-usage meter and the "Limit: …" hint are new presentations of values already shown. The hint reads `patient_limit_breakdown` from the detail payload (typed, unread today) |
| F3 | Server labels kept as sent, since no raw value exists: `last_login_at` ("Nov 4, 2026 · 2:18 PM"), `subscription_ends_at` ("Jul 1, 2026 · 14:30", 24h), `subscription_ends_at_human`, `reminder_time_label`, `period_label`, export `current_step`. Two of them will not match the "Nov 21, 2026, 7:53 PM" shape. A strict client re-print is possible but breaks the "keep the label" rule, so it is left out |
| F4 | `--success` is `#047857` and `--destructive` is `#e11d48` in the shared `tokens.css`, not `#4CAF93` / `#DC2626`. The fix is an admin-scoped override in `styles/admin.css` under `[data-portal="admin"]`, which changes every admin page, so it belongs to the panel token step. `#4CAF93` is 2.7:1 on white: fills, dots and icons only |
| F5 | The DL label token `text-label` is 12.48px, not 12. Shared; not touched |
| F6 | Icon buttons are 36px with a 44px hit area below 1024px (`touch`). Button has no way to give a 44px hit area on desktop pointers; not added |
| F7 | RowActions shows the tooltip through the native `title`, as on every other admin table, not the shared `Tooltip` |
| F8 | The success toast still says "Therapist deactivated" (`admin.therapists.*`, shared with the list page). Suggested follow-up: change that text to "Therapist suspended" |
| F9 | The history Status filter still has no "Expired" option (filters frozen) |
| F10 | "Extend access by a custom number of days." leaves the page. It is explanatory copy, not data, and the Days modal subtitle says the same thing in other words |
| F11 | Email, phone, specialty and member-since appear in both the header and the Profile tab; plan, status and end date appear in both the key facts and Subscription card A. Kept on purpose (summary vs full record) |
| F12 | "None", "N/A" and "—" are English server sentinels. Compare them in one place (`shared.ts`) |

### Wireframes

Header, key facts and tabs at 1440 (content 1136):

```
Therapists > Vernice Will
(VW)  Vernice Will  [* Active]                                 [Edit therapist] [... More actions]
      [mail] rollin13@example.org [copy]   [tel] +961 71 220 600   [spec] Physical Therapist   [cal] Member since Sep 26, 2026

+-- Export progress (only while running) ------------------------------------------------- 40% --+
| ==============--------------------------------------------------------------------------------- |
| Collecting files · 5 of 12 patients · About 1 min remaining                                     |
+--------------------------------------------------------------------------------------------------+

+----------------------+ +----------------------+ +----------------------+ +----------------------+
| [i] Total patients   | | [i] Current plan     | | [i] Subscription ends| | [i] Storage used     |
|     12               | |     Pro              | |     Jul 1, 2026      | |     20%              |
|     Limit: 50 + 10   | |     [Active]         | |     [21 days left]   | |     1.2 GB / 6 GB    |
|                      | |                      | |                      | |     ====------------ |
+----------------------+ +----------------------+ +----------------------+ +----------------------+

[ Profile | Subscription | Quota | Activity ]
```

Same at 375 (content 343):

```
Therapists > Vernice Will
(VW) Vernice Will [* Active]
     [mail] rollin13@example.org [copy]
     [tel] +961 71 220 600
     [spec] Physical Therapist
     [cal] Member since Sep 26, 2026
[ Edit therapist            ] [ ... More actions ]      <- 44px high
+---------------+ +---------------+
| Total patients| | Current plan  |
| 12            | | No plan       |   <- muted 14px, no badge
| Limit: 50 + 10| |               |
+---------------+ +---------------+
+---------------+ +---------------+
| Subscription  | | Storage used  |
| ends          | | 20%           |
| No active     | | 1.2 GB / 6 GB |
| subscription  | | ===---------- |
+---------------+ +---------------+
[Profile|Subscription|Quota|Activity]
```

Profile at 1440:

```
+-- Profile details -----------------------------------------------------------------------------+
| Contact        | Email                                   Phone number                          |
|                | rollin13@example.org                    +961 71 220 600                       |
|                | Official email for account and ...                                            |
|                | Clinic address (F1)                                                           |
|                | Hamra, Beirut                                                                 |
|------------------------------------------------------------------------------------------------|
| Account        | Member since                            Last login                            |
|                | Sep 26, 2026                            Nov 4, 2026 · 2:18 PM                 |
|                | Password                                                                      |
|                | ••••••••  Hidden from admins                                                  |
|------------------------------------------------------------------------------------------------|
| Professional   | Specialty                               License number (F1)                   |
|                | Physical Therapist                      PT-12345                              |
+------------------------------------------------------------------------------------------------+
```

Subscription at 1440:

```
+-- Current subscription ------------------------------------------------------- [Assign plan] --+
| Plan            Status          Renewal date       Subscription ends                           |
| Pro             [Active]        Jul 1, 2026        Jul 1, 2026 · 14:30  [21 days left]         |
|                                                    Ends in 3 weeks                             |
+------------------------------------------------------------------------------------------------+
+-- Day extensions ------------------------------------------------- [+ Add days] [Send gift] --+
| Add manual days or send a referral gift without assigning a plan.                              |
| | Days added   | Notes                                   | Created                 |          |
| | [+14 days]   | Goodwill                                | Feb 1, 2026, 10:12 AM   |          |
| Showing 1-1 of 1 day extensions                                            [Previous] [Next]   |
+------------------------------------------------------------------------------------------------+
+-- Subscription history ------------------------------------------------------------------------+
| Past and current subscriptions for this therapist.                                             |
| [Search by plan name        ]  Status [All statuses v]  [Clear]                                |
| | Plan | Duration  | Total price | Discount | Status   | Notes        | Created              | |
| | Pro  | 12 months | $120        | 10%      | [Active] | Welcome gift | Jan 2, 2026, 2:05 PM | |
| Showing 1-1 of 1 subscriptions                                             [Previous] [Next]   |
+------------------------------------------------------------------------------------------------+
```

Quota at 1440:

```
+-- Storage ------------------------- [Normal] --+ +-- Patient quota ------------ [+ Add patients] --+
| 20%                          1.2 GB / 6 GB     | | Manually increase the therapist's patient      |
| =========------------------------------------- | | limit. Each addition is recorded in the ...    |
| Storage limit    Files         Remaining       | | 12 of 60 patients                              |
| 6 GB             340           4.8 GB          | | =========------------------------------------- |
|                                                | | Patient limit    Patients in use  Remaining    |
|                                                | | 50 + 10          12               slots  48    |
|                                                | | Plan 50 + extra 10 = 60 total                  |
+------------------------------------------------+ +------------------------------------------------+
+-- Quota increases -------------------------------------------------------------------------------+
| | Type     | Amount | Note             | Created                |  [trash] |                    |
| | Patients | +10    | Trial extension  | Feb 3, 2026, 9:40 AM   |          |                    |
| Showing 1-1 of 1 quota increases                                             [Previous] [Next]   |
+--------------------------------------------------------------------------------------------------+
```

Activity at 1440:

```
+-- WhatsApp usage ------------------------------------------------+ +-- Reminder settings ---------+
| Patient-facing activation links and appointment reminders ...   | | When appointment reminders   |
| [Day|Week|Month|Year|Custom]                        This month  | | are sent to this ...         |
| +-----------------+ +-----------------+ +-----------------+     | | Reminder timing              |
| | [i] Total sends | | [i] Activation  | | [i] Appointment |     | | Fixed time                   |
| |     25          | |     links   4   | |     reminders 21|     | | Daily send time              |
| +-----------------+ +-----------------+ +-----------------+     | | 9:00 AM                      |
+-----------------------------------------------------------------+ +------------------------------+
```

### G. Tests in `TherapistDetails.test.tsx` to update

| # (lines) | Change | Why |
|---|---|---|
| 4 (111-122) | Open "More actions" (key Enter, as in `Admins.test.tsx:59`), then use `menuitem /Resend/`; the negative case checks the open menu | Resend is a menu item |
| 5 (124-132) | Replace the switch press with menu "Suspend account" → dialog → confirm. Assert no PATCH before confirm and `{is_active:false}` after. Add the mirror case from an `is_active:false` fixture | Switch removed, confirm added |
| 6 (136-149), 9 (170-176) | "Export data" is a `menuitem` | Moved into the menu |
| 7 (151-159) | Assert the disabled menu item "Export in progress…", the new progress line, and `progressbar` named "Export progress" | Moved, relabelled; the storage tile adds a second progressbar, so an unnamed lookup proves nothing |
| 8 (161-168) | New estimating string; the queued string is unchanged | Relabel |
| 11 (201-215) | "Information" → "Profile details" | Relabel |
| 12 (217-225) | Scope the storage assertions to the Storage card; `progressbar` "Storage" now has a sibling named "Storage used" | The key-facts tile shows "6 GB" and a meter on every tab |
| 13 (227-235) | "Extend subscription" → "Day extensions"; drop the "Add subscription days" text check; scope "21 days left" to card A | Relabel, heading removed, tile duplicates the text |
| 19 (343-367) | Scope "50 + 10" to the Patient quota card | The Total patients tile shows it before the quota loads |
| Fixture (43, 50-51, 68-69) | Use backend shapes: `registration_date: '2026-01-02'`, `renewal_date: '2026-07-01'`, `subscription_ends_at: 'Jul 1, 2026 · 14:30'`, `created_at: '2026-01-02 14:05'`, `ends_state: 'active'` | So the date formatting is actually tested |

Unchanged: tests 1, 2, 3, 10, 14-18, 20, 21, 22. Test 2 keeps its text because the EmptyState title is the same string.

New tests:
- `&tab=quota` opens Quota and fetches it once; choosing a tab updates `page.location().search`; an unknown tab falls back to Profile.
- A "None" fixture shows "No plan" and never "None · None".
- The badge reads "Suspended" when `is_active` is false.
- Copy email writes to the clipboard.
- Under the fake `matchMedia` in `resources/js/spa/test/media.ts`, the phone quota row exposes Remove.
- Formatted dates appear ("Jan 2, 2026", "Jan 2, 2026, 2:05 PM").

Shared component tests:
- Extend `StatCard.test.tsx`, `Card.test.tsx` and `RowActions.test.tsx`: the new prop works, and the default output is unchanged.
- Add `layout/DetailHeader.test.tsx`.

### H. Implementation plan

New props on shared components. All are additive and default to today's output, because Physio uses every one of these components.

| Component | New prop | Effect |
|---|---|---|
| `DetailHeader`, `EntityHeader` | `layout="identity"` | Badges on the title row, meta as a wrapping line under it, actions in a third column from `lg` and a full-width row below it |
| `StatCard` | `variant="compact"`, `emptyText` | 36px tone icon tile (hidden below `sm`), label 12, value 20 semibold with truncate and title, hint 12, children under. `emptyText` replaces the value with a muted 14px line |
| `StatGrid` | `columns={2\|3\|4}` | Fixed columns: 4 is `grid-cols-2 xl:grid-cols-4`, 3 is `grid-cols-1 sm:grid-cols-3`, 2 is `grid-cols-1 sm:grid-cols-2` |
| `Card` | `stackHeaderActions` | Below `lg`, header actions take their own row under the title and subtitle |
| `RowActions` | `size="sm"\|"md"`, `touch` | 36px inline and menu buttons; 44px below `lg` |

Not changed: Badge (`dot` exists), Tabs, DescriptionList (2, 3 and 4 columns exist), Meter (tones and sizes exist), Avatar (`md` exists), DropdownMenu, ConfirmModal, Button (`touch` exists).

| Step | Work | Files | Level |
|---|---|---|---|
| 1 | Add the new keys to en and ar; rebuild i18n (export runs in the container) | `lang/en/admin.php`, `lang/ar/admin.php` | Simple (Sonnet) |
| 2 | Admin date and count helpers: day, date-time, pass-through for other shapes, using `intlLocale`; unit test. Do not edit `lib/dates/format.ts` (it has uncommitted changes) | NEW `resources/js/spa/lib/admin/dates.ts` and test | Simple |
| 3 | Sentinel helpers (`hasPlan`, `hasStatus`, placeholder), and move the ends tone and badge logic out of SubscriptionPanel | `resources/js/spa/pages/admin/therapistDetails/shared.ts` | Simple |
| 4 | `DetailHeader` / `EntityHeader` `layout="identity"` plus test | `resources/js/spa/components/common/layout/DetailHeader.tsx`, `EntityHeader.tsx` | Complex (Opus): shared with Physio |
| 5 | `StatCard` compact and `emptyText`, `StatGrid columns`, plus tests | `resources/js/spa/components/common/StatCard.tsx` | Complex: 37 uses across 7 admin files plus Physio |
| 6 | `Card stackHeaderActions`; `RowActions size` and `touch`; tests | `resources/js/spa/components/common/Card.tsx`, `RowActions.tsx` | Simple, but shared: assert the defaults are unchanged |
| 7 | Page shell: header, facts with copy, More menu, two confirms, export banner, key facts, tab in URL, not-found state | `resources/js/spa/pages/admin/TherapistDetails.tsx`, NEW `therapistDetails/HeaderFacts.tsx` | Complex |
| 8 | Profile tab | `therapistDetails/ProfilePanel.tsx` | Simple |
| 9 | Subscription tab: three cards, moved actions, phone rows, dates | `therapistDetails/SubscriptionPanel.tsx` | Complex (301 lines, three modals must keep working) |
| 10 | Quota tab: split cards, usage meter, error state, phone Remove | `therapistDetails/QuotaPanel.tsx` | Simple to medium |
| 11 | Activity tab | `therapistDetails/ActivityPanel.tsx` | Simple |
| 12 | Update and add tests per section G | `resources/js/spa/pages/admin/TherapistDetails.test.tsx` | Complex (menu and dialog flows, scoping) |
| 13 | Verify: run only the touched test files plus `TranslationSourceGuardTest`; screenshot four tabs at 375 / 768 / 1440; spot-check Physio (`ExerciseDetailsPage` header, dashboard StatCards) for no change | — | Simple |

Order: 1-3 first. 4-6 can run in parallel but must land before 7-11. 7 comes before 8-11 because it owns the tab plumbing. 12 is last.

No change to `therapists.ts` types, EditModal, NotesField, TherapistAccountFields, TherapistPlanFields, the router or the backend.

**Risks**

| Risk | Mitigation |
|---|---|
| Shared edits leak into Physio | Every prop is opt-in; existing component tests must pass untouched; step 13 spot-check |
| Dirty working tree: many shared files already have uncommitted changes, possibly from another session | Check `git status` on each shared file before editing; avoid `lib/dates/format.ts` |
| Tablet is narrower than it looks (464px) | Desktop layouts start at `lg` / `xl`; verify the 768 screenshot specifically |
| Key-facts tiles repeat text the tests search for | Scope assertions to the card (section G) |
| Radix menu opening an alert dialog | Same pattern as RowActions delete confirms; `DropdownMenu` is already `modal={false}`; focus returns to "More actions" |
| Lang drift guard and i18n build | Mirror keys in ar; run the export in the container |
| Clipboard API unavailable on a non-secure origin | Fail silently, as the list page does |
| Suspend copy over-promises | Confirm the login check for `is_active` before shipping the string |

### Therapist Details inventory (input to the spec)



Read-only. Nothing edited, no tests run. Line numbers refer to the file named in each heading. Labels are English from `lang/en/admin.php` unless noted; "kit.*" strings come from shared components and are not enumerated.

#### Files in scope

| File (absolute) | Lines | Role |
|---|---|---|
| resources/js/spa/pages/admin/TherapistDetails.tsx | 194 | Page: header, stat cards, tabs, export confirm, edit modal mount |
| resources/js/spa/pages/admin/therapistDetails/ProfilePanel.tsx | 46 | Profile tab |
| resources/js/spa/pages/admin/therapistDetails/SubscriptionPanel.tsx | 301 | Subscription tab, plus plan, days and gift modals |
| resources/js/spa/pages/admin/therapistDetails/QuotaPanel.tsx | 170 | Quota tab, quota modal, remove confirm |
| resources/js/spa/pages/admin/therapistDetails/ActivityPanel.tsx | 61 | Activity tab |
| resources/js/spa/pages/admin/therapistDetails/EditModal.tsx | 32 | Edit therapist modal |
| resources/js/spa/pages/admin/therapistDetails/NotesField.tsx | 20 | Shared note textarea (500 max) |
| resources/js/spa/pages/admin/therapistDetails/shared.ts | 15 | `FormParts` type, `textOf`, `subTone` |
| resources/js/spa/lib/api/admin/therapists.ts | 364 | Hooks and TS types |
| lang/en/admin.php | 1866-2049 | `therapist_details` keys; 1813-1865 `therapist_create_modal`; 1474-1476 `storage.status_*`; 2050+ `therapists` (toast keys) |
| resources/js/spa/pages/admin/TherapistAccountFields.tsx | 40-159 | Shared account fields; edit layout 108-132 |
| resources/js/spa/pages/admin/TherapistPlanFields.tsx | 55-129 | Shared plan/duration/discount fields. Also used by TherapistCreateModal.tsx, so changes here reach the create modal |
| resources/js/spa/pages/admin/TherapistDetails.test.tsx | 403 | Only test file for this page |

No test files exist under `therapistDetails/`.

Inbound links that depend on the URL shape: Therapists.tsx:59 builds it; tests in Billing, PatientDetail, Patients, Storage, Therapists, ListPieces, RowActions and PageBreadcrumb pin `/admin-dashboard/therapist-details?therapist_id=`. Route: resources/js/spa/router.tsx:97.

#### 0. Entry, URL and local state

| Item | Where | Behaviour |
|---|---|---|
| Route | router.tsx:97 | `/admin-dashboard/therapist-details`, lazy |
| Only query param | TherapistDetails.tsx:83-84 | `therapist_id`. No tab, period or filter params |
| Missing id | TherapistDetails.tsx:106-108 | Text "Therapist not found." (`therapist_not_found`). No request sent |
| Tab state | TherapistDetails.tsx:85 | Local `useState`, default `profile`. Not in URL, so reload resets it |
| Panel state resets on tab switch | SubscriptionPanel.tsx:42-45 (page, search, status, validityPage); QuotaPanel.tsx:34-35 (page, pending remove); ActivityPanel.tsx:12-13 (period, applied range) | Each panel unmounts when its tab is left |
| Page title and breadcrumbs | TherapistDetails.tsx:92-98 | Title = name, fallback `therapist_details` ("Therapist Details"). Crumbs: "Therapists" (`therapists`) to `/admin-dashboard/therapists`, then name (fallback "Therapist") with url null |

#### 1. Page structure, top to bottom

**1.1 Frame and header** (TherapistDetails.tsx)

| # | Element | Lines | Content and behaviour |
|---|---|---|---|
| 1 | Data boundary | 112 | `QueryBoundary variant="detail"`: skeleton, error or content. See section 4 |
| 2 | Header, `EntityHeader inline` | 118-143 | `inline` puts name, email, badges and actions on one wrapping row (DetailHeader.tsx:10, 21-23, 28) |
| 2a | Avatar | 120 | `alt` = name, `fallback` = initials, `tone="auto"` |
| 2b | Title (h1) | 121 | `name` |
| 2c | Meta | 122 | `email` (dimmed text) |
| 2d | Badge: account status | 125 | Text `account_status` (raw English: "Active" or "Suspended", from TherapistAdminDetailService.php:103). Tone `success` if `is_active`, else `danger` |
| 2e | Badge: plan and status | 126-128 | Text `"{subscription_plan} · {subscription_status}"`, tone `subTone(subscription_status)`. Shown when both strings are non-empty. See "None · None" in section 5 |
| 2f | Button "Edit therapist" | 133 | secondary, icon SquarePenIcon. Opens EditModal with `edit` values and blank passwords. No request until save |
| 2g | Button "Resend activation link" | 134-136 | Only when `can_resend_activation`. secondary. Disabled and label "Sending…" while pending. POST `/activation`, no confirm |
| 2h | Button "Export data" | 137-139 | secondary, icon DownloadIcon. Label "Export in progress…" and disabled while export is pending or generating. Opens export confirm |
| 2i | Switch | 140 | `checked = is_active`. Label "Active" or "Inactive". Disabled while toggling. PATCH `/active` immediately, no confirm |
| 3 | ExportProgress card | 145 | Only when status is pending or generating. See 1.2 |
| 4 | StatGrid, 2 StatCards | 147-150 | See 1.3 |
| 5 | Tabs | 152-167 | Four tabs, see 1.4 |
| 6 | EditModal mount | 173 | Always mounted, closed by default |
| 7 | Export ConfirmModal | 175-190 | Always mounted, closed by default. See 1.5 |

**1.2 ExportProgress card** (TherapistDetails.tsx:53-80, rendered at 145)

| State | Lines | Text (key → English) | Meter |
|---|---|---|---|
| pending | 55-62 | `queued_waiting_to_start` → "Queued — waiting to start…" | value 0, label `export_progress` |
| generating | 64-79 | `<strong>{progress_percent}%</strong>` then parts joined by space: `export_step` ("— {step}", `current_step`), `export_patients_done` ("({done} of {total} patients done)"), and either `export_minutes_remaining` ("— ~{n} min remaining", `eta_seconds`/60 ceil, min 1) or `export_estimating` ("— Estimating…") | value = percent, valueText "{percent}%" |

Card title: `export_progress` ("Export progress"). Source: `export` object of detail.

**1.3 Header stat cards** (StatGrid at TherapistDetails.tsx:147-150)

| Label key → English | Value | Source | Lines |
|---|---|---|---|
| `total_patients` → "Total patients" | `total_patients.toLocaleString()` (bare, no locale) | detail.total_patients | 148 |
| `current_plan` → "Current plan" | `subscription_plan \|\| '—'` (backend sends "None", not empty) | detail.subscription_plan | 149 |

No hint, no icon, no delta. Both stretch to full width because StatGrid is `grid-cols-[repeat(auto-fit,minmax(12rem,1fr))]` (components/common/StatCard.tsx:336).

**1.4 Tabs** (TherapistDetails.tsx:152-167)

Group accessible label: `therapist_detail_sections` ("Therapist detail sections").

| Order | Key | Tab label key → English | Default | Panel | Data source | Fetches |
|---|---|---|---|---|---|---|
| 1 | profile | `profile` → "Profile" | yes (line 85) | ProfilePanel | detail only | none |
| 2 | subscription | `subscription` → "Subscription" | no | SubscriptionPanel | `GET /subscriptions` | on mount of panel (when tab opened) |
| 3 | quota | `quota` → "Quota" | no | QuotaPanel | `GET /quota` | on mount of panel |
| 4 | activity | `activity` → "Activity" | no | ActivityPanel | `GET /activity` | on mount of panel |

No URL param. Tabs component is controlled (`value`, `onChange`).

**1.5 Export confirm (ConfirmModal, always mounted)** (TherapistDetails.tsx:175-190)

| Item | Key → English | Lines |
|---|---|---|
| dialogId | `export-clinician-data` | 178 |
| Title | `export_therapist_data` → "Export therapist data" | 176 |
| Subtitle | `generates_a_downloadable_archive_of_this_therapist_s` → "Generates a downloadable archive of this therapist's patients, cases, sessions, and documents." | 177 |
| Body 1 | `start_a_full_data_export_for` → "Start a full data export for {name}?" | 188 |
| Body 2 | `this_runs_in_the_background_and_may_take_a` → "This runs in the background and may take a few minutes for accounts with many patients. You'll get a notification when the download is ready, and the file expires automatically after 48 hours." | 189 |
| Confirm | `start_export` → "Start export" (busy `starting` → "Starting…") | 183-185 |
| Cancel | kit default | 180-181 |
| Action | POST `/export`. On error, refetch detail. Modal closes on settle, even on error | 182 |

#### 2. Sections, field by field

**2.1 Profile tab: ProfilePanel.tsx**

One card: title `information` → "Information" (line 10). DescriptionList with `columns={6}` and `wrap` (lines 11-13). Six items:

| # | Label key → English | Value | API field | Format | Lines |
|---|---|---|---|---|---|
| 1 | `contact_info` → "Contact info" | Email (dir ltr) plus caption `official_email_for_account_and_verification` → "Official email for account and verification communication." | `email` | raw | 16-25 (19, 21) |
| 2 | `phone_number` → "Phone number" | `phone_display` | `phone_display` | pre-formatted by backend; no frontend fallback | 26 |
| 3 | `registration_date` → "Registration date" | `registration_date \|\| '—'` | `registration_date` | backend `Y-m-d`, or "N/A" (TherapistAdminDetailService.php:123) | 27 |
| 4 | `last_login` → "Last login" | `last_login_at` | `last_login_at` | backend `M j, Y · g:i A` (English), or "—" (service:124) | 28 |
| 5 | `specialty_category` → "Specialty / category" | `specialty \|\| '—'` | `specialty` | raw enum value, or "N/A" (service:120-122) | 29 |
| 6 | `password` → "Password" | If `has_known_password`: "••••••••" (dir ltr) plus caption `hidden_from_admins` → "Hidden from admins". Else "—" | `has_known_password` | literal dots | 30-40 (34, 36) |

No table, no actions, no empty state. Email also appears in the header meta (TherapistDetails.tsx:122).

**2.2 Subscription tab: SubscriptionPanel.tsx**

*Card A, title `subscription` → "Subscription" (line 97), no subtitle.*

DescriptionList, 3 columns (99-109), source = detail (`row`), not the subscriptions payload:

| Label key → English | Value | Lines |
|---|---|---|
| `current_plan` → "Current plan" | `subscription_plan \|\| '—'` (shows "None" for no-plan therapists) | 102 |
| `renewal_date` → "Renewal date" | `renewal_date \|\| '—'` (backend `Y-m-d` or "N/A") | 103 |
| `status` → "Status" | Badge `subTone(subscription_status)` with raw text, or "—" | 104-107 (106) |

BoxList labelled `subscription_end_date` → "Subscription end date" (110). One BoxRow (111) with trailing end badge:
- Label `subscription_ends` → "Subscription ends" (112).
- If `subscription_ends_state === 'none'` (113-117): `no_active_subscription` → "No active subscription" (medium weight), then `assign_a_plan_or_add_days_to_start_the_subscription` → "Assign a plan or add days to start the subscription window." No badge.
- Else (118-127): raw `subscription_ends_at` (backend `M j, Y · H:i`, service:214) in medium weight. Caption: `expired_when` → "Expired {when}" if state is expired, else `ends_when` → "Ends {when}". `when` = `subscription_ends_at_human` (Laravel diffForHumans, English).

End badge (83-93, 111):
- expired: "Expired" (`expired`), tone danger
- days_remaining 0: "Ends today" (`ends_today`), tone by state
- days_remaining 1: "1 day left" (`1_day_left`)
- otherwise: "{count} days left" (`n_days_left`)
- Tone: expired → danger, expiring → warning, active → success, else neutral. Not shown when state is none.

*Card B, title `extend_subscription` → "Extend subscription", subtitle `add_manual_days_or_send_a_referral_gift_without` → "Add manual days or send a referral gift without assigning a plan." (133)*

Grid with two BoxRows (135-148):

| Box | Title key → English | Description key → English | Button (secondary) | Opens |
|---|---|---|---|---|
| 1 (137) | `add_subscription_days` → "Add subscription days" (h3) | `extend_access_by_a_custom_number_of_days` → "Extend access by a custom number of days." | `add_days` → "Add days" | DaysModal |
| 2 (143) | `send_gift` → "Send gift" (h3) | `grant_1_free_month_for_a_successful_referral` → "Grant 1 free month for a successful referral." | `send_gift` → "Send gift" | GiftModal |

Day-extensions table, DataTable (149-160), no subtitle, no card title:

| Column | Header key → English | Cell |
|---|---|---|
| days | `days_added` → "Days added" | Badge info, `plus_days` → "+{days}" (days is backend "14 days" → "+14 days") (77) |
| notes | `notes` → "Notes" | `<span title=notes.title>` `notes.text` (78) |
| created | `created` → "Created" | raw `created_at` (79) |

- Row actions: none.
- Pagination: cursor mode (158). Label `day_extensions` → "day extensions". Prev/next via `validityPage`, page size 10 (backend AdminTherapistSubscriptionController.php:50).
- Mobile (below md, 157): ListRow title `+{days}`, meta "`notes.text` · `created_at`".
- Empty (159): `no_day_extensions_yet` → "No day extensions yet"; description `no_manual_day_extensions_have_been_added_for_this` → "No manual day extensions have been added for this therapist yet."
- Loading, error, refetch: see section 4.

*Card C, title `subscription_history` → "Subscription history", subtitle `view_past_subscriptions_or_assign_a_new_plan_for` → "View past subscriptions or assign a new plan for this therapist.", header action (167): primary `assign_plan` → "Assign plan" (opens PlanModal).*

FilterBar (170-187):

| Control | Label or placeholder key → English | Options / behaviour |
|---|---|---|
| Search | `search_by_plan_name` → "Search by plan name" | Debounced 300 ms; sent as `search`; resets page to 1 |
| Select | `status` → "Status" | `all` → "All statuses" (`all_statuses`), `active` → "Active", `cancelled` → "Cancelled". Sent as `status`; resets page to 1. No "Expired" option even though Expired rows exist (SubscriptionTableRowFormatter.php:70-71) |
| Clear (ghost) | kit `clear` | Shown only while search or status is set (`filtered`, line 64). Resets search, status, page |
| Busy | — | Disabled while fetching (line 186) |

History DataTable (188-201):

| Column | Header key → English | Cell | Lines |
|---|---|---|---|
| plan | `plan` → "Plan" | TitledText of `plan_name` (`{text,title}`) | 67 |
| duration | `duration` → "Duration" | raw string, e.g. "12 months" | 68 |
| price | `total_price` → "Total price" | raw `total_price` (PlatformMoney) | 69 |
| discount | `discount` → "Discount" | TitledText of `discount` (raw "None" or "10%") | 70 |
| status | `status` → "Status" | Badge tone from `status_variant` (`success`→success, `info`→info, `danger` or `gray`→danger, else neutral), text `status_label` (English: Active, Cancelled, Expired) | 71, 219-224 |
| notes | `notes` → "Notes" | TitledText of `notes` | 72 |
| created | `created` → "Created" | raw `created_at` ("Y-m-d" + nbsp + "H:i") | 73 |

- Row actions: none.
- Pagination: cursor, label `subscriptions` → "subscriptions", page size 10 (backend line 48).
- Mobile (196): ListRow title = plan name text, meta "`duration` · `status_label`".
- Empty (198-200): if filtered: `no_subscriptions_match_the_current_filters` → "No subscriptions match the current filters" / `try_adjusting_or_clearing_your_filters` → "Try adjusting or clearing your filters." If not: `no_subscriptions_yet` → "No subscriptions yet" / `no_subscriptions_recorded_for_this_therapist_yet` → "No subscriptions recorded for this therapist yet."

Note: TitledText (213-216) and the validity-day notes span both use `title` as the tooltip for truncated text.

*Modals in this tab (205-207, 226-300):*

| Modal | dialogId | Title key → English | Subtitle key → English | Submit (busy) | Fields | Endpoint and payload | Success toast | Failure toast |
|---|---|---|---|---|---|---|---|---|
| PlanModal | `assign-tier-modal` | `assign_subscription_plan` → "Assign subscription plan" | `choose_a_plan_duration_and_optional_discount_for_this_therapist` → "Choose a plan, duration, and optional discount for this therapist." | `assign_subscription` → "Assign subscription" (`assigning`) | TherapistPlanFields (below) plus Extra days section | POST `/subscriptions`: `{plan_id, duration_months, custom_discount_percent, include_discount, extra_days, extra_days_notes}` | `subscription_assigned_successfully`, or warning `subscription_assigned_but_extra_days_failed` + body when `extra_days_failed` | `could_not_update_subscription` |
| DaysModal | `add-sub-days` | `add_subscription_days` → "Add subscription days" | `extend_access_without_assigning_a_plan_or_discount` → "Extend access without assigning a plan or discount." | `add_days` → "Add days" (`adding`) | Number of days (required, 1-1000, placeholder "e.g. 30", hint `adds_days_to_the_therapist_s_current_subscription_end_date`); Notes | POST `/subscription-days`: `{days, notes}` | `subscription_days_added_successfully` | `could_not_update_subscription` |
| GiftModal | `referral-gift` | `send_gift` → "Send gift" | `grant_1_free_month_for_a_successful_referral` | `send_gift` → "Send gift" (`sending`) | Body text `adds_exactly_1_month_30_days_to_this_therapist_s` → "Adds exactly 1 month (30 days) to this therapist's current subscription end date."; Notes with placeholder `referred_friend_name_or_email` | POST `/referral-gift`: `{notes}` | `referral_gift_sent_successfully` | `could_not_update_subscription` |

All three use `useFormModal` (reset to blank after success, 422 mapped to field errors).

PlanModal fields, from TherapistPlanFields.tsx (section title `plan_billing` → "Plan & billing", SubscriptionPanel.tsx:242):

| Field | Label key → English | Behaviour | Lines |
|---|---|---|---|
| Plan | `plan` → "Plan" (required) | Options `plan_option` → "{name} — ${price} / mo" (en-US formatted price). Replaced by ErrorState with retry if options fail | TherapistPlanFields.tsx:64-76 |
| Duration | `duration` → "Duration" (required) | Disabled until plan chosen (placeholder `choose_a_plan_first`, else `select_duration`). Options: plan durations as "{n} month(s)", `d:N` days as "{n} days", `c:custom` as "Custom" when `allows_custom` | 78-95 |
| Custom duration | `custom_duration` → "Custom duration" (required, hint) | Months 1-12 | 96-100 |
| Custom discount | `custom_discount` → "Custom discount" | number 0-100, hint "Applies to this therapist only. Leave at 0 for no discount." | 107-108 |
| Catalog discount | `discount` → "Discount" | Shown only when a catalog discount covers the months: `desc` text, "Applies to {durations_label}", Switch "Included" / "Not included" | 112-123 |
| Summary | `subscription_access_will_last_from_now` → "Subscription access will last {duration} from now." | Shown when plan and duration chosen | 124-126 |
| Extra days section | `extra_days` → "Extra days" (section title and field label), description `optionally_extend_access_further_after_the_plan_duration_is_applied` | Number, optional, 1-1000, hint `adds_days_on_top_of_the_plan_duration_leave_blank` → "Adds days on top of the plan duration. Leave blank to skip." | SubscriptionPanel.tsx:251-253 |
| Extra notes | `notes` → "Notes" (optional), placeholder `optional_reason_or_internal_note` | NotesField | 255 |

Options come from GET `/options` only while the modal is open (`useTherapistFormOptions(form.open)`, SubscriptionPanel.tsx:228).

**2.3 Quota tab: QuotaPanel.tsx**

*Card A, title `storage` → "Storage" (62), no subtitle, no actions. Data: detail.storage (not quota payload).*

| Element | Key → English | Value | Lines |
|---|---|---|---|
| Used label | none | `storage.used_label` (backend e.g. "1.2 GB / 6 GB", English) | 67 |
| Percent | none | `used_percent` + "%" in strong | 68 |
| Meter (progress bar) | `storage` → "Storage" (label), valueText = `used_label` | value `used_percent`; tone primary (normal), warning, danger (full) | 70 |
| Status badge | `admin.storage.status_{normal\|warning\|full}` → "Normal", "Warning", "Full" | Tone success, warning, danger | 72 |
| Storage limit | `storage_limit` → "Storage limit" | `quota_label` | 77 |
| Files | `files` → "Files" | `file_count.toLocaleString()` (bare) | 78 |
| Remaining | `remaining` → "Remaining" | `remaining_label` | 79 |

*Card B, title `patient_quota` → "Patient quota", subtitle `manually_increase_the_therapist_s_patient_limit_each` → "Manually increase the therapist's patient limit. Each addition is recorded in the quota history below.", action (88): secondary `add_patients` → "Add patients" (opens QuotaModal).*

DescriptionList, 3 columns (91-112). Values from the quota payload; "—" while loading:

| Label key → English | Value | Lines |
|---|---|---|
| `patient_limit` → "Patient limit" | `patient_limit_breakdown` (e.g. "50 + 10", English). Caption when `extra_patients > 0`, not unlimited, plan max not null: `plan_extra_total` → "Plan {plan} + extra {extra} = {total} total" (if max_patients not null) else `plan_extra` → "Plan {plan} + extra {extra}". Numbers via bare `toLocaleString()` | 95-107 (98, 99, 101-103) |
| `patients_in_use` → "Patients in use" | `total_patients.toLocaleString()` (bare) | 109 |
| `remaining_slots` → "Remaining slots" | `remaining_patients_label` ("Unlimited", "—", or formatted number, English) | 110 |

DataTable "quota increases" (113-124):

| Column | Header key → English | Cell | Lines |
|---|---|---|---|
| type | `type` → "Type" | `type_label` ("Patients" or "Storage", English) | 42 |
| amount | `amount` → "Amount" | `amount` (e.g. "+10") | 43 |
| note | `note` → "Note" | `<span title>` `note.text` | 44 |
| created | `created` → "Created" | raw `created_at` | 45 |
| actions | sr-only `actions` → "Actions" | RowActions with `label` = amount, primary `remove` → "Remove" (Trash2Icon). Opens remove confirm | 46-53 (51) |

- Pagination: cursor, label `quota_increases` → "quota increases", page size 10 (backend AdminTherapistQuotaController.php:40).
- Mobile (121): ListRow title `type_label`, meta "`amount` · `created_at`". **No Remove action on mobile.**
- Empty (123): `no_quota_increases_yet` → "No quota increases yet" / `no_manual_quota_increases_have_been_recorded_for_this` → "No manual quota increases have been recorded for this therapist yet."

*QuotaModal (128, 150-169):*
- dialogId `add-quota`, title `add_quota_increase` → "Add quota increase", subtitle `record_a_manual_increase_to_this_therapist_s_limits` → "Record a manual increase to this therapist's limits.", submit `add_quota` → "Add quota" (busy `adding`).
- Field `patients_to_add` → "Patients to add" (required, number 1-1000, hint `adds_patients_to_the_therapist_limit_1_1000_per`, placeholder "e.g. 10").
- Field `note` → "Note" (optional, NotesField, placeholder `optional_reason_or_internal_note`).
- POST `/quota` with `{type: 'patients', nb, note}` (therapists.ts:348). Success `quota_increase_recorded` → "Quota increase recorded". Failure `could_not_add_quota_increase` → "Could not add quota increase".

*Remove confirm (ConfirmModal, 129-145), variant alert:*
- dialogId `remove-quota-increase`. Title `remove_quota_increase` → "Remove quota increase". Subtitle `this_will_lower_the_therapist_s_limit` → "This will lower the therapist's limit."
- Body 1: `are_you_sure_you_want_to_remove` → "Are you sure you want to remove {label}?" (label = amount, e.g. "+10").
- Body 2: `removal_is_blocked_if_the_therapist_s_current_usage` → "Removal is blocked if the therapist's current usage would exceed the reduced limit."
- Confirm `remove_increase` → "Remove increase" (busy `removing`). Cancel default.
- DELETE `/quota/{limit id}`. Success `quota_increase_removed` → "Quota increase removed". Failure `could_not_remove_the_quota_increase`.

**2.4 Activity tab: ActivityPanel.tsx**

Card, title `whatsapp_usage` → "WhatsApp usage" (line 19), subtitle `patient_facing_activation_links_and_appointment_reminders_sent` → "Patient-facing activation links and appointment reminders sent on behalf of this therapist."

| Element | Key → English | Value | Lines |
|---|---|---|---|
| Period text | `this_month` → "This month" (fallback while loading) | `period_label` from activity payload | 21 |
| DL row 1 | `reminder_timing` → "Reminder timing" | `reminder_mode_label` (enum label, English) | 24 |
| DL row 2 (only when `reminder_mode === 'fixed_time'`) | `reminder_time` → "Daily send time" | `reminder_time_label` or "—" (backend "g:i A") | 25 |
| Period filter | `DateRangeFilter` (components/common/DateRangeFilter.tsx) | Segmented "Period" (kit): `day` → "Day", `week` → "Week", `month` → "Month" (default), `year` → "Year", plus kit "Custom". Custom shows From and To date inputs (kit `date_range.from` / `to`), Apply (secondary, disabled until ordered) and Clear (ghost, resets to monthly). Presets apply at once | 28-47 (38-43) |

StatGrid (48-56), three StatCards, all with `loading` = pending and value `?? 0`:

| Label key → English | Value | Lines |
|---|---|---|
| `total` → "Total sends" | `total` | 52 |
| `activation` → "Activation links" | `activation` | 53 |
| `reminders` → "Appointment reminders" | `reminders` | 54 |

No table, no row actions. Error (48-49): ErrorState compact with retry replaces the stat grid when there is no data.

**2.5 Edit therapist modal: EditModal.tsx** (dialogId `edit-clinician-modal`)

- Title `edit_therapist` → "Edit therapist". Subtitle `update_the_therapist_account_and_profile_details` → "Update the therapist account and profile details." Submit `save_changes` → "Save changes" (busy `saving` → "Saving…").
- If options fail: ErrorState compact with retry (24-26).
- Options loaded only while open (line 12).
- Fields come from TherapistAccountFields in `edit` mode:

| Section (title key → English) | Field (label key → English) | Required | Notes | Lines |
|---|---|---|---|---|
| `account` → "Account" (2 cols) | `first_name` → "First name" (`therapist_create_modal.first_name`) | yes | | TherapistAccountFields.tsx:50, 112 |
| | `last_name` → "Last name" | yes | | 60, 113 |
| | `middle_name` → "Middle name" | no | | 55, 114 |
| | `email_address` → "Email address" | no | type email | 65, 115 |
| `personal_information` → "Personal information" | `phone_number` → "Phone number" | yes | PhoneCountryInput, blurSync in edit | 70, 118 |
| | `date_of_birth` → "Date of birth" | no | DatePicker, min 1900-01-02, max yesterday | 75, 119; 45-47 |
| `professional_details` → "Professional details" | `therapist_type` → "Therapist type" | yes in edit | Select: "Select type…" and "Physical Therapist" (enum has only that case) | 80, 122 |
| | `license_number` → "License number" | no | | 88, 123 |
| | `clinic_address` → "Clinic address" | no | | 93, 124 |
| `password` → "Password" (description `leave_blank_to_keep_the_current_password_the_new` → "Leave blank to keep the current password. The new password is not sent automatically — share it with the therapist directly.") | `new_password` → "New password" (edit label) | no | no generate button in edit | 98, 126-127 |
| | `confirm_password` → "Confirm password" | no | | 103, 128 |

- PUT `/admin/therapists/{id}` with 9 edit fields plus `password`, `password_confirmation` (therapists.ts:242-250). Success `therapist_updated_successfully` → "Therapist updated successfully". Failure `could_not_update_therapist` → "Could not update therapist". 422s map to fields.

**2.6 NotesField** (shared by PlanModal, DaysModal, GiftModal, QuotaModal): Field label as passed, optional, hint `notes_count` → "{count} / 500 characters", textarea 3 rows, maxLength 500.

#### 3. API shape

**3.1 Endpoints used by this page**

| Hook (therapists.ts) | Lines | Method and path | Route (routes/api.php) | Controller | Notes |
|---|---|---|---|---|---|
| `useTherapist` | 189-200 | GET `/admin/therapists/{id}` | 155 | AdminTherapistController::show | Returns `{data: TherapistDetail}`. Polls every 3 s while export pending or generating |
| `useTherapistFormOptions` | 181-187 | GET `/admin/therapists/options` | 152 | AdminTherapistController::options | Enabled only while EditModal or PlanModal is open |
| `useTherapistSubscriptions` | 202-211 | GET `/{id}/subscriptions` | 161 | AdminTherapistSubscriptionController::index | Params `page`, `search`, `status`, `validity_page`; 10 per page |
| `useAssignTherapistPlan` | 313-324 | POST `/{id}/subscriptions` | 162 | AdminTherapistSubscriptionController::store | Returns `{assigned, extra_days_failed}` |
| `useAddTherapistDays` | 326-334 | POST `/{id}/subscription-days` | 163 | ::days | `{days, notes}` |
| `useSendReferralGift` | 336-344 | POST `/{id}/referral-gift` | 164 | ::referral | `{notes}` |
| `useTherapistQuota` | 213-219 | GET `/{id}/quota` | 165 | AdminTherapistQuotaController::index | Param `page`; 10 per page |
| `useAddQuotaIncrease` | 346-354 | POST `/{id}/quota` | 166 | AdminTherapistQuotaController::store | Forces `type: 'patients'` |
| `useRemoveQuotaIncrease` | 356-363 | DELETE `/{id}/quota/{limit}` | 167 | AdminTherapistQuotaController::destroy | |
| `useTherapistActivity` | 221-228 | GET `/{id}/activity` | 168 | AdminTherapistActivityController::show | Params `period`, `from`, `to` |
| `useUpdateTherapist` | 242-250 | PUT `/{id}` | 156 | ::update | |
| `useSetTherapistActive` | 253-263 | PATCH `/{id}/active` | 157 | ::active | Body `{is_active}` |
| `useResendTherapistActivation` | 274-280 | POST `/{id}/activation` | 159 | ::resend | |
| `useStartTherapistExport` | 283-301 | POST `/{id}/export` | 160 | ::export | 409 is treated as warning, not failure |

Every write invalidates `queryKeys.admin.therapistsRoot` (therapists.ts:163), so the detail and all tab queries refetch.

**3.2 Toasts (success and failure)**

| Action | Success | Failure | Lines |
|---|---|---|---|
| Resend | `activation_link_sent_the_therapist_will_receive_a` → "Activation link sent. The therapist will receive a WhatsApp message to set their password." | `could_not_resend` → "Could not resend" | therapists.ts:277-278 |
| Toggle active | `therapists.therapist_activated` → "Therapist activated". Warning `therapists.therapist_deactivated` → "Therapist deactivated" | `therapists.could_not_update_the_account` → "Could not update the account" | 258-261 |
| Export | `export_started_you_ll_be_notified_when_it` → "Export started — you'll be notified when it's ready." 409: warning with server message or `an_export_is_already_in_progress_for_this` → "An export is already in progress for this therapist." | `could_not_start_the_export` → "Could not start the export" | 296-299 |
| Assign plan | `subscription_assigned_successfully` → "Subscription assigned successfully". Warning `subscription_assigned_but_extra_days_failed` → "Subscription assigned, but extra days failed" + body | `could_not_update_subscription` → "Could not update subscription" | 318-321 |
| Add days | `subscription_days_added_successfully` → "Subscription days added successfully" | `could_not_update_subscription` | 330-331 |
| Gift | `referral_gift_sent_successfully` → "Referral gift sent successfully" | `could_not_update_subscription` | 340-341 |
| Add quota | `quota_increase_recorded` → "Quota increase recorded" | `could_not_add_quota_increase` → "Could not add quota increase" | 350-351 |
| Remove quota | `quota_increase_removed` → "Quota increase removed" | `could_not_remove_the_quota_increase` → "Could not remove the quota increase" | 360-361 |
| Edit | `therapist_updated_successfully` → "Therapist updated successfully" | `could_not_update_therapist` → "Could not update therapist" | 246-247 |

**3.3 TS types and fields**

`TherapistDetail` (therapists.ts:72-105). "Shown" = where the page reads it.

| Field | Shown at | Note |
|---|---|---|
| id | hooks only | |
| name | TherapistDetails 93-96, 121, 188 | |
| email | TherapistDetails 122; ProfilePanel 19 | Shown twice |
| initials | TherapistDetails 120 | |
| is_active | 125, 140 | |
| can_resend_activation | 134 | |
| has_known_password | ProfilePanel 32 | |
| account_status | 125 | |
| subscription_plan | 126-127, 149; SubscriptionPanel 102 | |
| subscription_status | 126-127; SubscriptionPanel 104-107 | |
| total_patients | 148 | |
| patient_limit_breakdown | **not read from detail** | Quota payload used instead |
| extra_patients | **not read from detail** | Quota payload used |
| plan_max_patients | **not read from detail** | Quota payload used |
| plan_max_patients_unlimited | **not read from detail** | Quota payload used |
| max_patients | **not read from detail** | Quota payload used |
| specialty | ProfilePanel 29 | |
| registration_date | ProfilePanel 27 | |
| last_login_at | ProfilePanel 28 | |
| phone | **not shown** | Only `edit.phone` is used |
| phone_display | ProfilePanel 26 | |
| reminder_mode | ActivityPanel 25 | Only as condition |
| reminder_mode_label | ActivityPanel 24 | |
| reminder_time_label | ActivityPanel 25 | |
| renewal_date | SubscriptionPanel 103 | |
| subscription_ends_at | SubscriptionPanel 120 | |
| subscription_ends_at_human | SubscriptionPanel 123-124 | |
| subscription_days_remaining | SubscriptionPanel 84, 87-91 | |
| subscription_ends_state | SubscriptionPanel 82-83, 111 | |
| edit (TherapistEdit, 60-70) | TherapistDetails 133 → EditModal | All 9 fields used |
| export (ExportStatus, 51-58) | TherapistDetails 114-115, 145; ExportProgress | All 6 used |
| storage (line 104) | QuotaPanel 62-83 | Used: used_label, quota_label, status, used_percent, file_count, remaining_label |

Backend fields sent by TherapistDetailResource.php but **absent from the TS type and not shown**: `license_nb` (line 62), `clinic_address` (63), `date_of_birth` (64), `adjust_storage_quota` (86, always false). Backend storage array (StorageService.php:51-66) also sends `used_bytes`, `quota_mb`, `quota_bytes`, `usage_label`, none typed or shown.

Subscriptions payload `TherapistSubscriptions` (therapists.ts:123-133):
- `plan`, `status`, `renewal_date`, `ends_at`, `ends_at_human`, `days_remaining`, `ends_state` are typed, but the page reads the same values from detail, not from this payload.
- `history` and `validity_days` are used.

`SubscriptionHistoryRow` (107-118). Backend (SubscriptionTableRowFormatter.php:36-51) also sends `record_type`, `cancelled_at` (`Y-m-d H:i` or "—", line 44), `notes_full`, `has_notes`. None typed, none shown. `sort_at` is removed by SubscriptionsResource:78.

`ValidityDayRow` (121): id, days, notes, created_at. All used.

`QuotaRow` (135): backend also sends `type` (QuotaLimitRowFormatter.php:25), not typed, not shown.

`TherapistQuota` (137-146): all fields used.

`TherapistActivity` (148): all used.

`NumberedPageMeta` (types.ts:21): `total`, `per_page`, `current_page`, `last_page`. Backend also sends `from` and `to` (NumberedPageMeta.php:33-34), not typed, not used.

`PlanOption` (39-47): `discount.type`, `discount.value`, `discount.label` are not used by TherapistPlanFields.

#### 4. States

| Area | Loading | Error | Empty |
|---|---|---|---|
| Whole page | `QueryBoundary` → `PageSkeleton variant="detail"` (QueryBoundary.tsx:39) replaces header, tabs and all. Modals stay closed | `ErrorState` page-level with retry, only when no data (QueryBoundary.tsx:35-36). Test: TherapistDetails.test.tsx:104-109 | Missing id: "Therapist not found." (TherapistDetails.tsx:106-108) |
| Header | Resend button disabled and busy while pending. Export button disabled while exporting. Switch disabled while toggling | | |
| Export progress | Pending: "Queued — waiting to start…". Generating with unknown ETA: "— Estimating…". Polls every 3 s via refetchInterval (therapists.ts:195-198); the page does not show a skeleton during polls because data is present | | Card hidden when status is not pending or generating |
| Profile | No loading state of its own (uses detail) | Only via page error | No empty state; null values fall back to "—" in ProfilePanel 27, 29 (not in 26, 28) |
| Subscription card A | No loading of its own | | "No active subscription" block when state is none (SubscriptionPanel.tsx:113-117) |
| Day extensions table | `DataTable loading` = query pending (skeleton, line 153) | DataTable error with retry, only when no data (line 155-156). Shared query with history, so both tables show the error | "No day extensions yet" (159) |
| Subscription history table | Skeleton (192). Dimmed while refetching (193). FilterBar busy disables Clear (186) | Same error, retry (194-195) | Two variants, see 2.2 (198-200) |
| Plan modal options | ErrorState compact with retry replaces the plan picker (TherapistPlanFields.tsx:64-65), `retrying` = fetching | Same | Plan select shows "Select plan…" (no plans) |
| Quota: storage card | No loading of its own (detail) | | |
| Quota: patient-limit DL | Values show "—" while the quota query is pending (QuotaPanel.tsx:98, 109, 110). No error UI for these values | Values stay "—" on error. DataTable below shows the error | |
| Quota table | Skeleton (117). Dimmed while refetching (118) | Error with retry, only when no data (119-120) | "No quota increases yet" (123) |
| Activity period text | "This month" fallback (21) | | |
| Activity stats | Skeleton per StatCard (`loading`, 52-54) | ErrorState compact with retry replaces the stats (48-49) | Zeros via `?? 0` (52-54) |
| Edit modal options | Fields still editable | ErrorState compact with retry (EditModal.tsx:24-26) | Phone country list empty (`?? []`) |
| Export confirm | Busy label "Starting…" and locked while pending | Closes on settle even when it fails (TherapistDetails.tsx:182) | |

#### 5. Known problems visible in code

| # | Problem | Where | Cause |
|---|---|---|---|
| 1 | Badge "None · None" | Built at TherapistDetails.tsx:126-128. `subscription_plan` and `subscription_status` both come back as "None" | TherapistAdminDetailService.php:49 sets status "None" when there is no subscription and no plan. Line 106 sets plan to "None" as fallback. The page's `!== ''` guard (line 126) never trips because the backend never sends "". TherapistDetailResource.php:49-50 passes both through |
| 1b | Same "None" leaks elsewhere | "Current plan" stat (TherapistDetails.tsx:149), SubscriptionPanel.tsx:102 (plan), 104-107 (status badge "None", tone neutral) | Same backend values |
| 2 | Two full-width stat cards, each one number | TherapistDetails.tsx:147-150. Also ActivityPanel.tsx:51-55 (three cards) | StatGrid auto-fit `minmax(12rem,1fr)` (StatCard.tsx:336). Default StatCard layout (StatCard.tsx:288-318) puts label above value at `text-2xl`. "Current plan" holds text, not a number |
| 3 | "Information" as one row of six columns | ProfilePanel.tsx:12 (`columns={6}`), 13 (`wrap`). DescriptionList.tsx:14 `xl:grid-cols-6` puts six across at xl | Six items in one row at desktop widths |
| 4 | Header packs name, email, two badges, Edit, Export and toggle on one line | TherapistDetails.tsx:118-143 (`inline` at 119). DetailHeader.tsx:21-23 (inline row flex) and 28 (actions in the same flex-wrap header) | `inline` prop |
| 5 | Registration date shown as "2026-10-03" | ProfilePanel.tsx:27 shows raw `registration_date`. Source TherapistAdminDetailService.php:123 `format('Y-m-d')`. Fallback "N/A" bypasses `|| '—'` | Backend date format, no frontend formatting |
| 5b | Other raw dates | Renewal date SubscriptionPanel.tsx:103 (service:133, `Y-m-d` or "N/A"). Subscription end SubscriptionPanel.tsx:120 (service:214, `M j, Y · H:i`). Last login ProfilePanel.tsx:28 (service:124, English format). History "Created" SubscriptionPanel.tsx:73 and validity "Created" :79 (SubscriptionTableRowFormatter.php:118, ValidityDayRowFormatter.php:84, `Y-m-d` + nbsp + `H:i`). Quota "Created" QuotaPanel.tsx:45 (QuotaLimitRowFormatter.php:68) | All formatted in PHP, not locale-aware |
| 5c | Relative end text | SubscriptionPanel.tsx:122-124 uses `subscription_ends_at_human` (diffForHumans, English) | Backend |
| 6 | Raw, untranslated English strings from backend | TherapistDetails.tsx:125 `account_status` ("Active", "Suspended"). TherapistDetails.tsx:127 and SubscriptionPanel.tsx:102, 106 (plan, status). ProfilePanel.tsx:29 `specialty`. ActivityPanel.tsx:24-25 (`reminder_mode_label`, `reminder_time_label`). QuotaPanel.tsx:42-43 (`type_label` "Patients"/"Storage", `amount`). QuotaPanel.tsx:67, 77, 79 (storage labels, including "Unlimited"). QuotaPanel.tsx:98, 110 (`patient_limit_breakdown`, `remaining_patients_label`). SubscriptionPanel.tsx:67-72 (`duration` "12 months", `total_price`, `discount` "None", `status_label` "Active"/"Cancelled"/"Expired"/"Granted"). SubscriptionPanel.tsx:77 (`days` "14 days" wrapped as "+14 days"). ActivityPanel.tsx:21 (`period_label`). TherapistDetails.tsx:73-74 export `current_step` | Strings from PHP formatters, not through `t()`. Storage status is translated (QuotaPanel.tsx:72) |
| 7 | Bare `.toLocaleString()` | TherapistDetails.tsx:148. QuotaPanel.tsx:78 (files), 102-103 (plan, extra, total), 109 (in use). No locale argument, so output depends on browser locale. Compare TherapistPlanFields.tsx:72 which passes 'en-US' | |
| 8 | Quota Remove action missing on phones | DataTable.tsx:263 and 300-303: below md the `mobile` renderer replaces the table, and columns (incl. actions) are not rendered. QuotaPanel.tsx:121 mobile ListRow has no action | Mobile path |
| 9 | Header Switch label and badge disagree | Switch says "Inactive" (TherapistDetails.tsx:140) when `is_active` is false, but the badge reads `account_status` = "Suspended" (service:103, badge at 125) | Two vocabularies for one state |
| 10 | Header Switch toggles account access immediately | TherapistDetails.tsx:140. No confirm, unlike Export and Remove. Preserve per the no-behaviour-change rule; flagged only | |
| 11 | Same data shown in several places | Name in h1, breadcrumb and export body. Email in header and ProfilePanel.tsx:19. Plan in header badge, Current plan stat and SubscriptionPanel.tsx:102. Status in header badge and SubscriptionPanel.tsx:104-107 | |
| 12 | Subscription status filter lacks "Expired" | SubscriptionPanel.tsx:176-180 vs SubscriptionTableRowFormatter.php:70-71 (Expired rows exist) | |
| 13 | History and day-extension tables share one query | SubscriptionPanel.tsx:59, 153-156, 192-195. One failure or loading state drives both tables | |
| 14 | State lost on tab switch and reload | TherapistDetails.tsx:85, 163-166; panel state resets as listed in section 0 | |
| 15 | Duplicate labels | "Extra days" is both section title and field label (SubscriptionPanel.tsx:251-252). "Export progress" is card title and Meter label (TherapistDetails.tsx:57-59) | Minor |
| 16 | Test fixtures do not match backend formats | TherapistDetails.test.tsx:43 `registration_date: 'Jan 2, 2026'` (backend `Y-m-d`). :51 `subscription_ends_at: '2026-07-01'` (backend `M j, Y · H:i`). :68 `ends_state: 'ok'` (backend: none, expired, expiring, active). Tests cannot catch real format issues | |
| 17 | Unused lang keys in this namespace | `back_to_therapists`, `section_identity`, `section_contact`, `section_password`, `first_name`, `last_name`, `email`, `phone`, `license_number`, `clinic_address`, `confirm_password`, `from`, `to` (admin.php:1867-1871, 1893-1906, 1908). Nothing in resources/js references them. Check Blade or PHP before deleting | |

#### 6. Tests

All in resources/js/spa/pages/admin/TherapistDetails.test.tsx. No test covers mobile layout, ProfilePanel items (except the "Information" heading at :204), header Active/Inactive label, subscription status badge, the "None · None" badge, "Current plan" value, registration date, or export and edit success toasts.

| # | Lines | Test | Pins |
|---|---|---|---|
| 1 | 82-95 | Reads from `?therapist_id`, shows overview cards, no tab data | GET detail URL; title; breadcrumbs; "Total patients", "12", "Current plan"; only one request |
| 2 | 97-102 | No id: not found, nothing sent | "Therapist not found."; zero requests |
| 3 | 104-109 | Load failure shows retryable error, no tabs | role alert; no "Profile" tab |
| 4 | 111-122 | Resend only when `can_resend_activation` | No "Resend" button when false; POST `/activation`; toast text |
| 5 | 124-132 | Switch sends new state | PATCH `/active` with `{is_active: false}` |
| 6 | 136-149 | Export needs confirmation | "Export data" opens dialog; three copy lines; no POST before confirm; "Start export" POSTs `/export` |
| 7 | 151-159 | Second export blocked while generating; progress shown | Button "Export in progress…" disabled; "40%"; "— Collecting files (5 of 12 patients done) — ~1 min remaining"; progressbar |
| 8 | 161-168 | Queued and Estimating texts | "Queued — waiting to start…"; "(1 of 12 patients done) — Estimating…" |
| 9 | 170-176 | 409 is a warning toast | warning-status toast |
| 10 | 180-197 | Edit: prefilled values, PUT, 422 under field | "Edit therapist" dialog; First name "Maya"; Email; description and password help text; PUT URL and payload; "That email is taken." under field; dialog stays open |
| 11 | 201-215 | Profile is default; quota loads only on Quota tab | Profile aria-selected; "Information"; zero quota and subscription calls at open; after Quota: "48", "Plan 50 + extra 10 = 60 total", "Patients in use", "Remaining slots", "Trial extension"; one call |
| 12 | 217-225 | Storage bar and fields | progressbar "Storage"; "Normal"; "Storage limit", "6 GB", "Files", "340", "Remaining", "4.8 GB"; no "Adjust quota" |
| 13 | 227-235 | Subscription end, extend block, validity days | Texts: "Subscription ends", "2026-07-01", "Ends in 3 weeks", "21 days left", "Extend subscription", "Add subscription days", "Send gift", "Subscription history", "Total price", "Discount", "Welcome gift", "+14 days" |
| 14 | 237-246 | History loads with paging and filter params | Params `{page:1, search:'', status:'all', validity_page:1}`; choosing "cancelled" sends `status=cancelled`, page 1 |
| 15 | 248-268 | Assign plan: options, durations, payload | Copy; "Pro — $10 / mo" option; no duration before plan; "Applies to 12 months"; POST payload `{plan_id:'pl1', duration_months:'12', custom_discount_percent:null, include_discount:'1', extra_days:'7', extra_days_notes:'Goodwill'}` |
| 16 | 270-290 | Add days and gift | Days payload `{days:'14', notes}`; gift copy "Adds exactly 1 month (30 days)…"; gift payload `{notes}` |
| 17 | 292-327 | Modals reopen empty after success | Days and plan fields empty on reopen |
| 18 | 329-341 | Days 422 keeps modal open | "The days must be at least 1." under field; modal open; value "0" kept |
| 19 | 343-367 | Quota add and remove | POST payload `{type:'patients', nb:'5', note}`; "15 / 500 characters"; Remove asks "Are you sure you want to remove +10?"; no DELETE before confirm; "Remove increase" calls DELETE `/quota/q1` |
| 20 | 369-378 | Activity labels and period | "Total sends", "Activation links", "Appointment reminders", "Daily send time"; 25; params `{period:'monthly', from:undefined, to:undefined}`; choosing Week sends `weekly` |
| 21 | 382-388 | "redesign": breadcrumbs, no back link | Crumb 1 url null, crumb 0 Therapists; no link named "Therapists" in root |
| 22 | 390-401 | "redesign": Clear button | No "Clear" by default; appears after status "cancelled"; clicking removes it |
