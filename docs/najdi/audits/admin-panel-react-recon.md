# Admin panel: React recon (Phase 1, read-only)

Branch `work/from-play`, written 2026-11-21. Nothing in the codebase was changed. The only new files are this report and the folder `admin-panel-react-recon/`.

## Read this first: the brief's starting point does not match this branch

The brief assumes the Admin panel is still Filament/Livewire on this branch. It is not.

- **There is no Filament on `work/from-play`.** `app/Filament`, `app/Providers/Filament`, `resources/views` and `public/css/filament` do not exist here.
- **The Admin panel is already a React SPA.** It has 37 page components in `resources/js/spa/pages/admin/` (about 12,900 lines with the shell), 30 JSON controllers in `app/Http/Controllers/Api/Admin/`, about 130 routes under `api/admin/*`, 21 Pest API test files and 31 Vitest page tests. Every `/admin-dashboard/...` GET is served by `SpaController` (`routes/panels.php:39-70`).
- **The Filament reference exists only on other branches.** `origin/main` has the newest version: 27 pages, 2 resources, 10 Livewire components and 11 concerns, about 57,800 lines across PHP, Blade and CSS. `origin/play` has an older copy. Both were read with `git archive` into a scratch folder and never checked out.

So Phase 2 cannot be "convert Filament pages to React". What this branch needs is **parity fixes on React pages that already exist**, plus a small number of missing pages and features. That is the same situation the Patient panel was in ("parity + Arabic on existing React"). This report is written that way. For every page it compares `origin/main` Filament (the reference) with the React page on this branch.

Hard rules 3 and 8 change meaning as a result:

- **Rule 3, backend frozen.** The admin endpoints already exist. Where main's page relies on domain code that this branch does not have, parity needs that code first. See section 19, D3.
- **Rule 8, keep Filament as reference.** There is nothing to keep on this branch. The reference stays readable on `origin/main`.

## Decisions needed before Phase 2

| # | Decision | Why it blocks |
|---|---|---|
| D1 | Confirm Phase 2 is "parity fixes on the existing React admin", not "convert". | Changes the scope of every page. |
| D2 | **Arabic keys are required by the build and the tests** (section 13). Today `lang/ar/admin.php` mirrors English key for key, with English values, so no Arabic is written. Keep that practice for new admin keys (my recommendation), or exempt the `admin` group in `TranslationJsonExporter` and `I18nExportCommandTest`? | Brief rule 6 says stop if Arabic keys are required. |
| D3 | **The backend has drifted from main.** Leads, WhatsApp Messages, patient identity, and the therapist "can edit patient identity" switch all depend on main-only migrations, models, Actions and Services (section 11). Port that domain code from main as a separate sync step, or leave these items out of parity? | Rule 3 blocks it. Parity with main is impossible for these items without it. |
| D4 | **Which reference wins where this branch deliberately differs from main?** Examples: the per-user colour theme, no top bar, the Analytics tabs and therapist typeahead (play design), cursor pagination in System Activity, the "Patient" actor filter, the Settings sections layout, and the subscription expiry toggle enabled (main disables it). | Phase 2 would undo some of these. |
| D5 | **Old detail URLs.** Main uses `exercise-details?exercise_id=<int>` and `plan-details?plan_id=<int>`. The branch uses `?exercise=<encrypted>` and `?plan_id=<encrypted>`. Old links from notifications and audit rows may not open (section 12). Should React accept both forms? | Rule 5. |
| D6 | Approve or decline the endpoint additions in section 10 (WhatsApp list, dashboard recent activity, template fields). | Rule 3. |
| D7 | **Seeds page.** Any admin can run the "admin accounts" seeder in production. It creates `admin@example.com`, `admin2@example.com` and `admin3@example.com` with password `password`. There is no environment gate on main or on this branch. | Security. Report only; no change proposed in Phase 1. |

### Answers (2026-11-21)

| # | Answer |
|---|---|
| D1 | Yes: Phase 2 is parity fixes on the existing React admin. |
| D2 | Mirror English. New admin keys go into `lang/ar/admin.php` with the English text. No Arabic is written. |
| D3 | Leave out for now. Full Leads parity, the WhatsApp Messages page, main's patient identity services and the therapist identity switch are listed as blocked. |
| D4 | "Only work on the from-play branch": keep this branch's deliberate choices (themes, no top bar, Analytics tabs and typeahead, cursor paging, expiry toggle). Fix only what is missing by omission. |
| D5 | Accept both. Detail pages also open main's old id formats. |
| D6, D7, R3 | Still open. |

## Summary of what is missing or wrong in React today

The full list is in the per-group files. These are the ones that change data or behaviour, not only looks.

| Area | Gap | Detail |
|---|---|---|
| WhatsApp Messages | Whole page missing (nav item, route, page, endpoint). Main's backing service, repositories and columns (`read_at`, `button_taps`, `error_*`, `pricing_*`) are not on this branch. | `07` section 1 |
| Leads | Main has bulk actions, import and export (xlsx), stat cards, sorting, a per-page selector, a details drawer and 5 more filters. This branch lacks 10 lead columns and the Actions behind them. Lead delete writes no `therapist_leads.deleted` audit row. | `07` section 2 |
| Templates | No SurveyJS fields designer on create, and `POST /api/admin/templates` ignores `fields`, although `TemplateService::createAdminTemplate` supports it. | `05` section 5 |
| Subscription plans | No "Plan feature access" section (automation, analytics exports, document exports, 12 metrics). Edit keeps stored features. Create sends defaults. No comparison table. Discount `is_active` has no control and is always sent as true. Plan Details edit has no "Duration in days" field. | `06` sections 1 and 3 |
| Dashboard | No Recent activity panel (the API does not return it), no Quick actions, and no "Action" badge on the Expiring card. | `03` section 2 |
| Analytics | **Bug:** the Needs-attention badge tone checks reasons that never occur (`expired`, `churn_risk`, `expiring`), so every badge is grey (`Analytics.tsx:723`). Also: tabs instead of one scrolling page, filters apply at once with no Apply step, revenue hint tooltips dropped, MRR bridge colours and labels missing, raw ISO dates. | `03` section 3 |
| Patients | The add-patient form has no password, guardian block, practice-setting checkboxes or duplicate-phone check, and always sets `is_clinic_patient=true`. Activation can only send to the stored phone. Unlink, delete and guardian dialogs differ. The Account card is missing on Patient Detail. | `04` section 8 |
| Patient identity (backend) | This branch's `AdminPatientService::updateIdentity` throws `RuntimeException` on duplicates and writes one `patient.identity_updated` row per save even with no change. Main uses `PatientContactUniquenessService` and per-field `patient.identity_field_updated`, and skips saves with no change. | `04` section 1 |
| Exercises | Body area, difficulty and target muscle show raw slugs (`upper_back`, `jaw_tmj`) in filters, cards, detail and the wipe filters. The session-usage table has no Patient ID column and no "capped at 5,000" notice. Delete and wipe confirms leave out "cannot be undone" and the storage line. The delete-by-name search has no debounce. | `05` sections 2-4 |
| Storage | 25 rows per page against main's full list. The disabled "Adjust quota" button is missing (it is dead on main, see section 16). | `03` section 4 |
| Billing / Whish | Amount is not click-to-edit, there is an extra Invoice column, and the visible result summary is screen-reader only. Whish amounts show `$1` instead of `$1.00`. | `06` sections 4-5 |
| Company expenses | No Apply step. An incomplete custom range is silently dropped, and an inverted range has no check. | `06` section 6 |
| Settings | Subscription expiry toggle is live here and disabled on main (D4). Notification toast text differs. The password success body is missing. | `07` section 6 |
| Blog | Plain textarea instead of the Markdown toolbar editor. No slug auto-generation, no translation link UI, no inline category create, no counters. Empty FAQ rows return 422 with no visible error. | `07` section 7 |
| Shell | Sidebar 15rem against 16rem. No maintenance banner. No top bar (search, breadcrumb, avatar menu). Lucide glyphs replace heroicons. | section 2 |
| Therapists | No patient identity switch (main only, D3). Assign plan is much thinner: no custom terms, no discount toggle (always sends `include_discount=0`), no estimated total, no extra-days notes, although the API accepts them. The Quota tab is folded into Profile and has no Note column. The storage block has no bar, status or limit. The validity-days table is not rendered (the API returns it). Export progress shows only the generating state: no queued state, patient count or ETA. The "Total patients" and "Current plan" header cards are missing. Resend activation does not catch `MessageDeliveryException` (likely a 500). The list filters apply at once, and a "Suspended" card is computed on the client. No endpoint returns a password. | `08` section 4 |

Other bugs found along the way. They are not parity items, and nothing was fixed:

- Therapist resend activation: `AdminTherapistController::resend` does not catch `MessageDeliveryException`, so a delivery failure likely returns 500 instead of main's "delivery failed" message (UNVERIFIED global handler).
- The Therapists list "Suspended" card is `total - active`, computed in the browser (`Therapists.tsx:118`). Brief rule 1 forbids that.
- Leads "overdue" badge uses `isPast()`, so today's follow-ups show as overdue, while the filter uses `< today` (`TherapistLeadRowResource.php:44-46`).
- Leads search does not escape `%` and `_` in LIKE (`TherapistLeadRepository.php:166`).
- Exercise detail delete always shows the fixed text "Cannot delete exercise" instead of the domain message. This is UNVERIFIED and depends on `useApiMutation`.

## Per-group detail files

Items 3 to 9 of the brief (data inventory, tables, forms, actions, states, live behaviour, files) are written per page in these files. Each page has sections a to m: meta, data inventory, tables, forms, actions, states, live, files, logic in page class, dead items, endpoint status, parity gaps, readability. Paths written `origin/main:...` are read with `git show origin/main:<path>`.

| File | Pages |
|---|---|
| [01-shell-auth-strings.md](admin-panel-react-recon/01-shell-auth-strings.md) | Shell, navigation, auth, locale, strings (brief items 2, 12, 13) |
| [02-reuse-tests.md](admin-panel-react-recon/02-reuse-tests.md) | Reusable React parts, tests (brief items 14, 15) |
| [03-dashboard-analytics.md](admin-panel-react-recon/03-dashboard-analytics.md) | Dashboard, Analytics (plus main vs play diff), Storage, AI Usage, AI Brief Limits |
| [04-patients.md](admin-panel-react-recon/04-patients.md) | Patients, Patient Detail, Notifications and Broadcast, therapist identity edit access |
| [05-exercises.md](admin-panel-react-recon/05-exercises.md) | Exercises, Exercise Details, Library import, Templates, Seeds |
| [06-plans-billing.md](admin-panel-react-recon/06-plans-billing.md) | Subscription Plans, View mode, Plan Details, Billing, Whish Pay, Company Expenses |
| [07-whatsapp-system.md](admin-panel-react-recon/07-whatsapp-system.md) | WhatsApp Messages, Leads, Contact Submissions, System Activity, System Errors, System Settings, Blog |
| [08-therapists.md](admin-panel-react-recon/08-therapists.md) | Admins, Therapists, Therapist Details |

Each reader marked anything it could not confirm as UNVERIFIED. Those marks were kept. Readers read code only. Nothing was run, rendered or compared on screen.

## 1. Page inventory

Classes are under `origin/main:app/Filament/Admin/`. Views are under `origin/main:resources/views/filament/admin/`. CSS is under `origin/main:public/css/filament/Admin/Pages/`. The play column says whether `origin/play` differs from main.

| Page | Main class | Main view | Main CSS | URL (`/admin-dashboard…`) | Nav | React page (branch) | Play vs main |
|---|---|---|---|---|---|---|---|
| Dashboard | `Pages/Dashboard.php` | `pages/dashboard.blade.php` | `admin-dashboard.css` | `/` | none, 1, squares-2x2 | `Dashboard.tsx` | same |
| Admins | `Pages/Admins.php` | `pages/admins.blade.php` | `admins.css` | `/admins` | People, 9, shield-check | `Admins.tsx` | same |
| Therapists | `Pages/Therapist/Therapists.php` + `Livewire/AdminTherapistCreateModal` | `TherapistPage/…` | `therapists.css` | `/therapists` | People, 10, user-group | `Therapists.tsx`, `TherapistCreateModal.tsx` | same |
| Therapist Details | `Pages/Therapist/TherapistDetails.php` + 4 tab Livewire + 3 tables | `TherapistPage/…` | `therapist-details.css` | `/therapist-details` (hidden) | hidden | `TherapistDetails.tsx`, `therapistDetails/*` | **differs**: main adds the patient identity switch (`AdminTherapistProfileTab`, `ManagesAdminTherapistProfile`, `therapist-patient-identity-section.blade.php`) |
| Patients | `Pages/Patients.php` + `Livewire/AdminPatientModal` + 5 concerns | `pages/patients.blade.php` | `patients.css` | `/patients` | People, 11, heart | `Patients.tsx` | same |
| Patient Detail | `Pages/PatientDetail.php` | `pages/patient-detail.blade.php` | `patient-detail.css` | `/patient-detail?patient=<enc>` (hidden) | hidden | `PatientDetail.tsx` | **differs**: duplicate-contact error handling (`04` section 6) |
| Leads | `Pages/Leads.php` | `pages/leads.blade.php` + 6 partials | `leads.css` | `/leads` | People, 12, phone-arrow-up-right | `Leads.tsx` | **differs**: play is the older design; main adds import, drawer, bulk, sort, stats |
| Templates | `Pages/Templates.php` | `pages/templates.blade.php` | `templates.css` | `/templates` | Library, 12, clipboard-document-check | `Templates.tsx` → `shared/templates/*` | same |
| Exercises | `Pages/Exercises.php` | `pages/exercises.blade.php` | `exercises.css` | `/exercises` | Library, 13, rectangle-stack | `Exercises.tsx` → `shared/exercises/*` | same |
| Exercise Details | `Pages/ExerciseDetails.php` | `pages/exercise-details.blade.php` | `admin-exercise-details.css` (+3 shared) | `/exercise-details?exercise_id=<int>` (hidden) | hidden | `ExerciseDetails.tsx` (`?exercise=<enc>`) | same |
| Library import | `Pages/ExerciseLibraryImport.php` | `pages/exercise-library-import.blade.php` | shared only | `/exercise-library-import` | Library, 14, arrow-down-tray | `ExerciseLibraryImport.tsx` | same |
| Blog Posts | `Resources/BlogPostResource` (List/Create/Edit) | `blog/…` | `blog.css` | `/blog-posts`, `/create`, `/{record}/edit` | Content, 10, newspaper | `BlogPosts.tsx`, `BlogPostForm.tsx` | same |
| Blog Categories | `Resources/BlogCategoryResource` (List/Create/Edit) | `blog/…` | `blog.css` | `/blog-categories`, `/create`, `/{record}/edit` | Content, 11, tag | `BlogCategories.tsx` | same |
| Analytics | `Pages/Analytics.php` | `pages/analytics.blade.php` + 4 partials | inline `<style>` | `/analytics` | Business, 5, chart-bar-square | `Analytics.tsx` | **differs**: play uses the therapist typeahead; main uses a full select. The branch follows play |
| AI Usage | `Pages/AiUsage.php` | `pages/ai-usage.blade.php` | `ai-usage.css` | `/ai-usage` | Business, 6, cpu-chip | `AiUsage.tsx` | same |
| AI Brief Limits | `Pages/CaseBriefLimits.php` | `pages/ai-brief-limits.blade.php` | `ai-brief-limits.css` | `/ai-brief-limits` | Business, 7, sparkles | `CaseBriefLimits.tsx` | same |
| Subscription Plans | `Pages/SubscriptionPlans.php` | `pages/subscription-plans.blade.php` | `subscription-plans.css` | `/subscription-plans` | Business, 20, rectangle-stack | `SubscriptionPlans.tsx` | same |
| View mode | `Pages/SubscriptionPlansViewMode.php` | `pages/subscription-plans-view-mode.blade.php` | `subscription-plans-view-mode.css` | `/subscription-plans/view-mode` (hidden) | hidden | `SubscriptionPlansViewMode.tsx` | same |
| Plan Details | `Pages/PlanDetails.php` | `pages/plan-details.blade.php` | `plan-details.css` | `/plan-details?plan_id=<int>` (hidden) | hidden | `PlanDetails.tsx` (`?plan_id=<enc>`) | same |
| Billing | `Pages/Billing.php` + `Livewire/AdminPaymentsTable` | `pages/billing.blade.php`, `livewire/admin-payments-table.blade.php` | `billing.css` | `/billing` | Business, 21, banknotes | `Billing.tsx` | same |
| Whish Pay | `Pages/WhishPay.php` | `pages/whish-pay.blade.php` | `whish-pay.css` | `/whish-pay` | Business, 22, beaker | `WhishPay.tsx` | same |
| Company Expenses | `Pages/CompanyExpenses.php` | `pages/company-expenses.blade.php` | `company-expenses.css` | `/company-expenses` | Business, 23, receipt-percent | `CompanyExpenses.tsx` | same |
| System Errors | `Pages/SystemErrors.php` | `pages/system-errors.blade.php` | `system-errors.css` | `/system-errors` | System, 31, exclamation-triangle | `SystemErrors.tsx` | same |
| Storage | `Pages/Storage/StoragePage.php` | `pages/storage.blade.php` | `storage.css` | `/storage` | System, 31, circle-stack | `Storage.tsx` | same |
| Contact Submissions | `Pages/ContactSubmissions.php` | `pages/contact-submissions.blade.php` | `contact-submissions.css` | `/contact-submissions` | System, 32, inbox-stack, badge: unviewed count | `ContactSubmissions.tsx` | same |
| System Activity | `Pages/SystemActivity.php` | `pages/system-activity.blade.php` | `system-activity.css` | `/system-activity` | System, 33, clipboard-document-list | `SystemActivity.tsx` | **differs**: play uses cursor paging, main numbered pages. The branch follows play |
| **WhatsApp Messages** | `Pages/WhatsAppMessages.php` | `pages/whatsapp-messages.blade.php` + details modal | `whatsapp-reminders.css` | `/whatsapp-messages` | System, 33, chat-bubble-left-right | **none** | **main only** |
| Notifications | `Pages/Notifications.php` | shared notifications page | none | `/notifications` | System, 34, bell, badge: unread | shared notifications page + `BroadcastModal.tsx` | same |
| Settings | `Pages/SystemSettings.php` | `pages/settings.blade.php` | `settings.css` | `/settings` | System, 35, cog-6-tooth | `SystemSettings.tsx` | **differs** (method bodies not diffed in full) |
| Seeds | `Pages/Seeds.php` | `pages/seeds.blade.php` | `seeds.css` | `/seeds` | System, 36, circle-stack | `Seeds.tsx` | same |

Modals that act like pages are covered in the per-group files: add therapist, add patient, broadcast, notification detail, lead drawer, contact submission details, system activity details, WhatsApp message details, and plan and discount view modals.

Widgets and other items that need your call (brief item 14):

- **WhatsApp Messages.** Page plus nav item, main only. Blocked by D3.
- **Maintenance banner.** Main only, CONTENT_START hook. Its copy conflicts with this branch's login gate (section 12).
- **Panel page search.** Main has it in the top bar. This branch has `PanelPageSearch.tsx`, but AdminShell does not use it.
- **Users online sheet** on the Dashboard. Present on both sides.
- **Admin theme picker** (Settings > Appearance). Branch only.

Main has no `getNavigationBadge` anywhere. The two badges (Contact Submissions unviewed, Notifications unread) are Livewire counters inside the nav item view. This branch sends them from the server in the shell payload.

## 2. Shell

Full detail is in [01-shell-auth-strings.md](admin-panel-react-recon/01-shell-auth-strings.md): panel settings, the 25-item nav table, render hooks, auth steps and strings. Main differences:

- Sidebar 15rem on the branch against 16rem on main. Icon width 3rem and mobile width 18rem match.
- No top bar on the branch (`header="none"`): no page search, no header breadcrumb, no avatar menu. Sign out appears once, in the sidebar footer.
- No maintenance banner.
- Lucide glyphs replace heroicons. The heroicon names are the same, mapped in `components/common/icons/registry.ts`.
- Per-user colour, white and dark themes on the branch. Main is light only, with a `#f8fafc` content background.
- Mobile uses a bottom "more" nav on the branch and an 18rem sheet on main.
- Groups, items, order and badges match, except for the missing WhatsApp Messages item.
- Font is Manrope on both, with no root font-size override on either side.

## 10. Data access plan

Every endpoint below sits in the `api/admin` group behind `EnsureUserIsAdmin` (`routes/api.php:132-134`). Exports and downloads sit in the `/admin-dashboard` web group behind `PanelRedirectToLogin:admin` + `EnsureUserIsAdmin` (`routes/panels.php:39-47`).

| Page | Endpoint | Status | What is missing |
|---|---|---|---|
| Shell | `GET api/admin/shell` (+ `notifications/unread-count`, `contact-submissions/unviewed-count`) | exists but missing fields | no maintenance-mode flag for a banner |
| Dashboard | `GET dashboard`, `POST dashboard/online-accounts` | exists but missing fields | `recent_activity`. The smallest addition is to return `AdminDashboardService::recentActivity(5)` (it exists on this branch) from `AdminDashboardHome::read` |
| Analytics | `GET analytics`, `analytics/therapists`, `analytics/sections/{section}`, `POST /admin-dashboard/exports/analytics` | exists | full therapist list only if D4 picks main's select (`AdminAnalyticsRepository::filterOptions`, capped at 200 here) |
| Storage | `GET storage` | exists | nothing (Adjust quota is dead on main) |
| AI Usage | `GET ai-usage` | exists | nothing |
| AI Brief Limits | `GET/POST ai-brief-limits`, `PUT {limit}`, `POST {limit}/toggle` | exists | nothing |
| Admins | `GET/POST admins`, `PUT admins/{admin}` | exists | see `08` |
| Therapists, Therapist Details | `therapists*`, `therapists/{t}/subscriptions*`, `/quota*`, `/activity`, `/export`, `/activation`, download route | exists | see `08`. The patient identity switch needs D3 (column `therapist_profiles.can_edit_patient_identity` is not on this branch) |
| Patients, Patient Detail | `patients*`, guardians, unlink, activation, deletion, `POST exports/patients` | exists | duplicate-phone check on create and main's identity services need D3 |
| Notifications | `me/notifications*`, `notifications/broadcast*` | exists | see `04` section 4 |
| Exercises, Details | `exercises*`, `exercises/{e}/usage`, `exercises/{e}/documents*` | exists but missing fields | labelled body area, difficulty and muscle values (main uses `ExerciseBodyAreas::label` etc.); `patient_user_id` in usage rows |
| Library import | `exercise-library-import*` | exists but missing fields | labelled `body_areas` |
| Templates | `templates*` | exists but missing input | `fields` on POST. `CreateAdminTemplateData` and `TemplateService::createAdminTemplate` already accept it. The SurveyJS normalisation lives in main's page class (section 11) |
| Seeds | `GET/POST seeds` | exists | nothing |
| Subscription Plans, View mode, Plan Details | `subscription-plans*`, `/preview`, `/{plan}/details`, discounts | exists | features are accepted (`AdminSubscriptionPlanController.php:108-114`); the gap is UI only. Discount `is_active` is accepted |
| Billing | `GET billing`, `PUT billing/payments/{payment}` | exists | nothing |
| Whish Pay | `GET whish-pay`, `POST test-checkout`, `POST intents/{id}/refresh` | exists | `$1.00` formatting comes from the resource (`PlatformMoney`) |
| Company Expenses | `company-expenses*`, categories | exists | nothing |
| Leads | `GET/POST leads`, `PUT/DELETE leads/{lead}` | exists but missing most of main | stats, sort, per page, extra filters, inline status and follow-up, bulk update and delete, import preview and confirm, export. All need D3 (10 columns + main's Actions) |
| Contact Submissions | `contact-submissions*`, `POST exports/contact-submissions` | exists | nothing |
| System Activity | `GET system-activity` | exists | total count and numbered pages only if D4 picks main |
| System Errors | `GET system-errors`, `POST clear`, `DELETE {error}` | exists | the clear response should carry the count for main's toast text |
| Settings | `GET settings`, 6 `PUT`s, `POST database-backup` | exists | nothing |
| Blog | `blog-categories*`, `blog-posts*` (+ `routes/blog.php` image routes) | exists | translation link (`translation_of`) not sent by React; the API already has `translation_group_id` |
| **WhatsApp Messages** | none | **does not exist** | the smallest endpoint is `GET api/admin/whatsapp-messages?period&status&q&page&per_page`, returning rows, summary and options. It would be backed by `OutboundMessage` + a port of main's `OutboundMessageReadRepository` and `WhatsAppMessageAdminService`. **Blocked by D3**: this branch's `outbound_messages` has no `read_at`, `button_taps`, `error_*`, `pricing_*` or `context_*`, and `OutboundMessageRepository::applyReceipt` never sets `read_at`, so "Read" would always be zero |

## 11. Logic that lives in Filament page classes on main

This logic is listed per page in each file under "i". The pattern on this branch: that logic was already moved into controllers, resources or domain classes when the React port was built. In most places it matches main. Where main's page class holds logic that this branch does **not** have anywhere, it cannot be carried over under rule 3:

| Main page class | Logic | On this branch |
|---|---|---|
| `Templates.php:239-243, 277-285, 421-449, 568-576` | SurveyJS field normalisation, field-type side effects, `is_default` sync | missing. Needed for the fields designer |
| `Leads.php` (whole page) | presentation of preview and rows, active stat card, filter normalisation, exception-to-field mapping. Business rules sit in main-only Actions | missing (D3) |
| `WhatsAppMessages.php` | filter and period handling around main-only services | missing (D3) |
| `PlanDetails.php:526-621` | discount create and toggle write the repository directly, with no Action and no audit | this branch has `PlanDiscountActivation`. Same strings, same lack of audit |
| `CompanyExpenses.php:578-589` | date preset resolution | this branch uses `CompanyExpenseDateWindow::bounds` |
| `StoragePage.php:111-143` | quota save | dead on main, not needed |
| `Seeds.php:76-82` | rate limiter | duplicated in `AdminSeedsController:52-58` |
| `Analytics.php:208-242` | therapist URLs, period summary text | moved to `AnalyticsMetaResource` |

## 12. Auth, locale and URLs

The middleware stack and the SPA mount are in `01-shell-auth-strings.md` (section 12). Extra points:

- An admin's locale is forced to English and LTR on this branch (`ApplyLocaleFromCookie.php:28-34`), whatever `tl_locale` says. That already meets the brief's "English, left to right even with an Arabic cookie" rule. It still has to be checked in a browser.
- **Detail URLs (D5).**

  | Page | Main | Branch | Old link still works? |
  |---|---|---|---|
  | Patient Detail | `?patient=<EncryptedId>` | `?patient=<enc>` | yes |
  | Therapist Details | Laravel `encrypt()` value in the query | `?therapist_id=<EncryptedId>` | **no** (the two encodings are not interchangeable) |
  | Exercise Details | `?exercise_id=<int>` | `?exercise=<enc>` | **no** |
  | Plan Details | `?plan_id=<int>` (`PlanDetails.php:90`) | `?plan_id=<enc>` | UNVERIFIED, likely no |
  | Blog edit | `/blog-posts/{record}/edit` | same path | UNVERIFIED (record key type) |

## 13. Strings

See `01-shell-auth-strings.md` (section 13). In short: main hard codes admin copy in Blade and PHP. This branch already has `lang/en/admin.php`, with 36 groups and 1,756 strings. Arabic key parity is enforced (D2).

## 14 and 15. Reuse and tests

Full detail is in [02-reuse-tests.md](admin-panel-react-recon/02-reuse-tests.md). In short:

- The admin pages already use the shared kit (tables, filters, date filter, dialogs, sonner toasts, Chart.js cards, file field, badges, empty and error states, lucide icons, react-query). Nothing needs a second pattern.
- Tests: 21 Pest API files, 2 export and 2 auth files, 31 Vitest page tests and the AdminShell test cover the branch.
- Main's 56 Filament admin tests all assert on Livewire or Blade.
- Main tests with no branch equivalent: WhatsApp Messages, Templates and the templates builder, the Exercises and Exercise Details pages, panel page search, and the two Browser smoke tests. There is no `tests/Browser` on this branch.

## 16. Dead items (nothing removed, waiting for your decision)

| Item | Where | Status |
|---|---|---|
| `payment_reminder` setting | Settings (main shows it disabled, "Coming soon") | stored and shown, never read by any sender |
| `expiry_reminders` setting | Settings | **live** (`SubscriptionExpiryService`). Disabled in main's UI, enabled here (D4) |
| `brand_logo_url` | none | does not exist in code on either tree. Only a QA doc mentions it (`docs/[05] TheraLink-QA-docs/Admin/09-system-settings.md:3`) |
| LogBull logs nav link | none | does not exist on main or here. Only a test asserts no `logbull` channel |
| Storage "Adjust quota" button + quota modal + `openQuotaModal`/`closeQuotaModal`/`saveQuota` | main `StoragePage.php`, `storage.blade.php:238-246, 341-349` | button disabled, modal never opened |
| `sidebar-brand.blade.php`, `sidebar-footer.blade.php` | main `resources/views/filament/admin/` | appear unreferenced (grep not exhaustive) |
| 38 Arabic strings in `lang/ar/admin.php` (e.g. `:330`, `:377-382`, `:471-479`, `:901-908`, `:1479-1484`, `:1767`) | this branch | never shown, since admin locale is always `en` |
| `PanelPageSearch.tsx` | this branch | built and tested, not used by AdminShell |
| Unused methods on main | `Patients::therapistSuggestions`, coming-soon toggles, `PatientDetail` disable/enable, `resendActivationLinkFromMenu`, `ExerciseDetails::mergeCurrentValueWithPreset`, `Templates::therapistOptionsForSelect`, `PlanDetails::updatedDiscountPerPage`, `Billing::refreshBillingStats` (no-op), `AdminPaymentsTable::refreshPayments` (no-op), notifications `nextPage`/`prevPage` | Filament only. They go away with Filament |
| Unused domain code on this branch | `AdminPatientService::count` + `TOTAL_COUNT_CACHE_KEY`, `DiscountSubscriptionPlanRepository::paginateForPlan`, `SubscriptionPlanFormMapper::addonToEditFormData` | no callers |
| Unused API fields | `owner_label` (exercise detail), `capped`/`full_total` (exercise usage), `desc` (plan preview) | returned, not rendered |

## 17. Polish audit (observations only, nothing changed)

These notes come from the readers' source review of the React pages. The `ui-design-review` skill named in the brief **does not exist**, either in `.claude/skills` or in `~/.claude/skills`. The skills that do exist are `ui-ux-pro-max`, `web-design-guidelines`, `frontend-design`, `design-system`, `emil-design-eng` and `hallmark`. I suggest `web-design-guidelines` as the review pass, with `ui-ux-pro-max` and `frontend-design` for the polish itself. The skill-driven review runs at the start of Phase 3, against rendered pages.

Most important first.

1. **Status shown by colour that carries no meaning.** Analytics Needs-attention badges are all grey (bug above). Storage status uses colour and uppercase text. Whish "Enabled" and "Credentials" are coloured badges on this branch and plain yes/no on main. There is no shared status map: the same status gets different tones on different pages (Billing "Pending" and "Overdue" are both warning, "Refunded" is neutral).
2. **Raw values instead of labels.** Exercise slugs (`upper_back`), blog post status in lower case (`published`), ISO dates in Analytics ("Tracking started on 2026-09-27"), and the System Activity entity IDs.
3. **Inconsistent date formats.** `M j, Y` (DisplayDate), `M d, Y` (main patient pages), `Y-m-d` (billing, plan details), `Y-m-d H:i` (plan subscriptions), `M j, g:i A` (AI usage), and `toLocaleString` (exercise audit).
4. **Inconsistent money formats.** `$1` vs `$1.00` (Whish), `$X USD` (Billing), `$1,234.50` (expenses), compact `$1.2k` (Dashboard).
5. **Lost hierarchy.** Storage and AI Brief Limits squeeze large stat numbers into a `SummaryStrip` sentence. Plan mix and Top therapists lose their column headers. Result summaries are screen-reader only on Billing and Contact Submissions.
6. **The same icon for different meanings.** `rectangle-stack` is used for Exercises and Subscription Plans, `circle-stack` for Storage and Seeds. `BanknoteIcon` is used for Monthly revenue and Payment alerts.
7. **Hard-coded English outside the string mechanism.** `Search therapists…` (Analytics), the combobox placeholders in System Activity, the Settings section labels, the Blog checklist hint, the plan card bullets ("Storage limit:", "Offered"), and the Plan Details view modal labels.
8. **Filters.** Some pages apply on change, some needed Apply on main. "Clear" sometimes appears only when a filter is active. There is no single active-filter summary.
9. **Forms.** Hints, min and max, and character counters are missing across plans, discounts, exercises, templates and blog. Validation runs on submit only (main validated on blur).
10. **Long components that mix concerns.** `ExerciseDetailsPage.tsx` (about 20 admin/physio ternaries, physio i18n keys used for admin copy), `Patients.tsx` (list + add-patient state machine), `BlogPostForm.tsx`, and `SystemActivity.tsx` (local icon and category regex).

Per-page readability notes are under "m" in each detail file.

## 18. Proposed order for Phase 2 (parity fixes)

Smallest and lowest risk first, shell first. Every step uses endpoints that already exist unless it says otherwise.

1. **Shell.** Sidebar width, maintenance banner (needs a shell flag, D6), and the top bar decision (D4).
2. **Seeds, System Errors, AI Usage, AI Brief Limits, Storage.** Copy, pagination and filter-apply fixes.
3. **Contact Submissions, System Activity, System Settings.**
4. **Company Expenses, Whish Pay, Billing.**
5. **Subscription Plans, View mode, Plan Details.** Feature access section, comparison table, discount active control, duration field. The API already accepts all of them.
6. **Dashboard** (recent activity needs D6) and **Analytics** (badge bug, structure per D4).
7. **Exercises, Exercise Details, Library import.** Labels need resource fields (D6). **Templates**: the fields designer is the largest single UI item and needs D6.
8. **Admins, Therapists, Therapist Details.**
9. **Patients, Patient Detail, Notifications.** Parts depend on D3.
10. **Blog posts and categories.** The editor, translations and counters are large.
11. **Blocked until D3: Leads (full parity) and WhatsApp Messages (new page).**

## 19. Risks and open questions

- **R1. Backend drift (D3).** Main's domain layer is ahead of this branch for leads, WhatsApp logging, patient identity and the therapist identity permission. Copying only the React side cannot reach parity. Porting the domain code is a branch sync. It touches migrations, which rule 3 forbids without approval.
- **R2. The dev R2 disk is the production bucket.** Blog image upload and delete, and the queued contact and analytics exports, write to R2. Phase 2 checks on dev must not exercise these against the shared bucket. Pest is safe, because `TestCase` fakes the s3 disks.
- **R3. Phase 2 "Filament beside React" screenshots** need a running main checkout. The docker container mounts only the current checkout, and checking out main is forbidden. Side-by-side shots need a separate `git worktree` of `origin/main` with its own container, or they cannot be taken. Please confirm whether a worktree of main is allowed.
- **R4. Browser suite.** This branch has no `tests/Browser`, and Pest never runs Alpine or React. Parity checks will rely on Vitest + Pest API tests + Playwright screenshots via `playwright-verify/env.sh`.
- **R5. Seeds in production (D7).**
- **R6. Maintenance copy.** Main's banner says "Only admins can use TheraLink". This branch's login gate allows only `config('maintenance.super_admin_emails')`. Which is the intended rule?
- **R7. The play design was adopted in places** (Analytics filter, System Activity paging). This may have been a deliberate choice that came in with the React port (D4).
- **R8. Readers marked unverified items** (audit names for some Actions, toast text surfaced by `useApiMutation`, export file paths and signed URL expiry, chart colour values). Those are checked when each page is worked on, not assumed.

## Phase 2 progress

| Step | Change | Checks | Waiting on |
|---|---|---|---|
| 1. Shell | `resources/js/spa/styles/tokens.css`: `[data-portal="admin"] { --shell-sidebar-w: 16rem; }` to match main's 16rem. Icon (3rem) and mobile (18rem) widths already matched. Groups, items, order and badges already matched. The WhatsApp item is left out (D3). The top bar stays absent (D4). | `vite build` passes, and the admin CSS carries the override. Vitest: all admin and shell tests pass. The 12 failures in 5 physio, booking, i18n and chart files are not admin. `tsc`: 5 errors and `lint`: 1 error, all in committed physio, booking and exercises files, not admin. Pest token guards, `SpaDocumentTest` and `SpaShellTest`: 30 passed. Full Pest not run (CSS-only change, and another session is editing this checkout). | Maintenance banner needs a shell flag (D6). Side-by-side shots need a main worktree (R3). |
| 1b. Shell banner | `SpaShellBuilder` sends `maintenance_mode` (admin only) from the existing `MaintenanceModeLoginService`. AdminShell shows main's banner ("Maintenance mode is on. Only admins can use TheraLink." + Settings link) in a new optional `notice` slot of `AppShell`. Saving general settings refreshes the shell query. | Pest `SpaShellTest`, Vitest `AdminShell.test.tsx` | none |
| 2. Seeds, Errors, AI Usage, AI Brief Limits, Storage | Errors clear toast carries the count ("No errors to clear." / "Cleared N error(s)."); AI Usage "Loading chart…" and strings in lang; Brief Limits placeholder removed; Storage visible percent + "Utilized", float percent, mobile row, Quota column hidden below lg. Seeds already matched main. | Pest + Vitest pass | none |
| 3. Contact, System Activity, Settings | Visible result summary; main's combobox placeholders; toasts "Notifications saved successfully" / "General Settings saved successfully", password success body; section labels via lang | Pest + Vitest pass | none |
| 4. Company Expenses, Whish Pay, Billing | Expenses: incomplete/invalid range messages, edit copy, delete-failure body. Whish: `$1.00` / `$1.00 USD`, success tone, persistent refresh message, main's layout order. Billing: click-to-edit amount, invoice moved into the row menu, main's modal copy, filter order/labels, truncation with title, visible summary | Pest + Vitest pass | none |
| 5. Plans, View mode, Plan Details | Plan feature access section (3 switches, 12 metrics from the server catalog, warnings); comparison table; discount active control; both billing periods off by default; Duration in days on edit; view-mode description + meta; all modal copy; server attribute names and messages; `?plan_id=<int>` accepted (D5) | Pest + Vitest pass | none |
| 6. Dashboard, Analytics | Dashboard: Recent activity (5, from `AdminDashboardService::recentActivity`), Quick actions, Expiring "Action" badge, own Payment alerts icon. Analytics: **attention badge bug fixed**, revenue hint tooltips, MRR bridge labels/colours, Plan mix and Top therapists tables with headers, KPI note with change, failed count as red text, dates `M j, Y` from the server, copy | Pest + Vitest pass | none |
| 7. Exercises, Details, Import, Templates | Labels instead of slugs (server `*_label`); Patient ID + capped notices + filter line; separate admin cards with "—"; server-formatted audit dates; main's delete/wipe/import copy; debounced delete-by-name search; chips, stat captions, modal subtitles, admin form order. Templates: **fields builder on create** (existing physio `FormBuilder`, `headerless`), `fields` saved through the existing `TemplateService::normalizeCustomTemplateFields`, missing validation messages, 160-character card text. Old `?exercise_id=` links already redirect (`SpaController::cutoverLegacyRedirect`) | Pest + Vitest pass (physio exercise and template tests too) | none |
| 8. Admins, Therapists, Therapist Details | Separate lazy Quota tab; Quota stats + Note column; storage bar/status/limit; validity-days table; Extend subscription block; Subscription ends states; Total patients + Current plan cards; export queued state, patient count, ETA, 48-hour copy, 409 warning; assign plan with custom terms, discount toggle, notes; main's create/edit sections and copy; client-computed "Suspended" card removed; i18n fragments joined; resend activation copy; old Filament `encrypt()` therapist links open (D5) | Pest + Vitest pass | none |
| 9. Patients, Patient Detail, Notifications | Add patient: password, guardian block, practice settings, direct create, search again, full therapist list, duplicate-phone 422 through the existing `CheckPatientPhoneDuplicateAction`. Activation: editable phone, guardian phone saved first (as main), body, last sent, rate-limit text. Unlink blocked dialog with reasons; hard-delete copy; 429 toast; Account card; one card per therapist relationship; "View in therapist panel"; "36 years"; `M d, Y`; identity form order and types; guardian card and modals. Broadcast copy and toast body | Pest + Vitest pass | none |
| 10. Blog | Markdown toolbar editor (new, admin only, 480px); slug hint (server derives it); inline category modal; image delete confirm with "still used in the body" warning; counters with limits from the server; FAQ required with row errors; reviewer under More options; status labels; Arabic name column always shown; category delete disabled when posts are linked | Pest + Vitest pass | none |

### Left out or different, by reason

- **D3 (backend on main only):** WhatsApp Messages page; Leads full parity; patient identity services; therapist identity switch; blog translation UI (`BlogTranslationService` is main only).
- **D4 (branch choice kept):** auto-apply filters instead of Apply; cursor pagination; SummaryStrip instead of stat cards; Analytics tabs; System Activity select and Patient actor; Settings sections and Appearance; expiry toggle enabled; Storage paging.
- **Would need new domain logic or a shared-component change:** therapist estimated total (main computes money in Alpine; no endpoint returns it); hiding the primary button in a blocked confirm (`ConfirmModal`); the "Please fix the highlighted fields" title on 422s (shared `mutation.ts`); table caption (`DataTable` has no caption prop); blur validation; exercise attachment thumbnails; guardian relationship free text (server rule kept).
- **Differences to know:** `jaw_tmj` shows "Jaw Tmj" (the existing `label()` only title-cases; main showed "Jaw / TMJ"). The `PasswordInput` generator makes 16 characters with symbols (main 14). Plan feature warnings are worked out in the browser from the server's metric pairs. Blog counter limits for excerpt and meta fields are written in the options resource, copied from main's form. The resend-activation `MessageDeliveryException` catch matches main but cannot fire while the job is queued on Redis.

### PHP files changed (rule 3)

All are in the areas approved under D6: `app/Http/Controllers/Api/Admin/*`, `app/Http/Resources/Admin/*` and `app/Core/Spa/SpaShellBuilder.php`. They only expose data from existing services, enums and presenters, or pass inputs that existing Actions and DTOs already accept. There are four edges:
- `app/Core/Analytics/Services/AdminDashboardHome.php` + its DTO: the read composer now also returns `recentActivity(5)`.
- `app/Domains/*/Requests/{AdminPatientRules,AdminSubscriptionPlanRules,AdminTemplateRules}.php`: messages and attributes. Templates also gain an optional `fields` rule. Patients' `q` is now optional, and patients' create gains `direct_create`.
- `Support/AdminTherapistLocator.php`: `Crypt::decrypt` fallback for old links (D5).
- `TherapistQuotaResource`: `remaining_patients_label` is one subtraction of existing DTO values, as main's Blade did.

Polish round (same areas):
- `AdminBlogPostController::show` with `BlogPostFormResource`: sends the category id as the options list's string.
- `SpaShellBuilder`: two nav icons.
- `WhishIntent{Row,Detail}Resource`: format in the intent's own currency.
- `AdminPatientController`: a narrower catch.
- `AdminTherapistLocator`: no unserialize.
- `AdminTemplateRules`: bounded `fields`.

No models, migrations, policies, Actions, Services, Repositories, jobs, config or seeders were changed.

### Architecture guard follow-up

The full Pest run caught admin files breaking the repo's UI guards. Fixed in the admin files only:
- AdminShell now uses the common `Alert`, not the `ui/alert` primitive.
- Bare `<p>`, `<span>` and `<div>` became `Text` and `Stack`.
- Layout classNames became `Grid`, `BoxList`, `BoxRow` and `Field full`.
- `AdminTemplateModal` uses `FormSection`.
- Hard-coded copy props went from 11 to 0.
- Two dialog ids lost their page prefix.

Two kit components gained small options: `Textarea` accepts `rows={20}`, and `CollapsibleCard` pads its body (its only user is the blog form).

Visual side effects of those fixes were checked on screen on 2026-11-21:
- The maintenance banner has its icon back (an optional `icon` on the kit `Alert`).
- The Dashboard rows look right.
- Numbers line up through the new `numeric` table column.

**Waiting on you:** `tests/Unit/Architecture/page-markup-ceilings.php` should be lowered to the new counts (bare_paragraphs 38, bare_spans 40, settings_sections_in_modals 3). Auto mode blocked that edit.

## Polish plan, admin token set and status map (Phase 2 item 8, applied 2026-11-21)

Every admin page was screenshotted at 390 and 1440 against the dev database, once before and once after this round. No page scrolls sideways at either width.

### Admin token set

Each portal sets only its primary colour, and the status colours are shared by every portal and contrast-checked (`DesignSystemTokenGuardTest`). The brief's colours therefore map onto existing tokens; no admin-only overrides were added.

| Brief colour | Token on this branch | Where it shows | Note |
|---|---|---|---|
| Primary `#3E6AB3` | `--brand-admin` → `--primary` (`admin.css`) | buttons, links, active nav | same value |
| Blue `#2080be` | `--brand-rail` | coloured sidebar gradient | same value |
| Brand green `#4eae92` | `--brand-rail-accent` | coloured sidebar gradient | same value |
| Success `#4CAF93` | `--success` stays `#047857` | badges, meters, success text | `#4CAF93` on white is about 2.5:1, below AA for text. It suits only fills, and the app has no fill-only success token |
| Danger `#DC2626` | `--destructive` stays `#e11d48` | danger buttons, error text | main's admin used `#dc2626`. Changing it for admin alone would break the one status palette. A one-line change in `admin.css` if you want it |
| Navy `#0a304f` | none | used by nothing in admin | main used it only on the WhatsApp reminders page (D3) |

### Status colour map

A single map in `resources/js/spa/lib/admin/statusTone.ts` covers the server's badge variants:

| Server variant | Badge tone |
|---|---|
| `success` | success |
| `warning` | warning |
| `danger` | danger |
| `info` | info |
| `primary` | primary |
| `gray`, `neutral` | neutral |
| anything else | the fallback, `neutral` by default |

Billing, Contact Submissions, Leads and the Dashboard activity list use it. Billing passes the `danger` fallback it always had. Therapist Details > Subscription keeps its own map on purpose: Filament draws expired (`gray`) rows in danger. Pages with a yes/no state use success for active and neutral for inactive. Therapist account status uses danger for inactive, as on main.

### Fixed in this round

- **Blog edit crashed** on any post with an empty meta title, meta description or reviewer. The API sends `null`, and the new counters read `.length`. The form now keeps `''` for those fields.
- **Blog edit never showed the saved category.** `EncryptedId` is not deterministic, and the post's id and the option ids were encrypted separately, so nothing matched. This bug was already in the committed code. `show` now sends the option's own string. A Pest assertion was added.
- **Long text ran off the table card:**
  - Blog Posts title pushed Status and the actions off the card at 1440.
  - The System Errors preview and URL ran off the card.
  - The System Activity "About" column was clipped.

  `DataTable` gained an optional `wrap` column, and the error preview is clamped to 3 lines with the full text on hover.
- **Numbers line up:**
  - `DataTable` gained an optional `numeric` column (end-aligned, tabular figures).
  - It is used for Storage files, used and quota; Billing amount; Plan Details total price; Company Expenses amount; and Blog Categories posts and order.
- **Labels instead of raw values:**
  - Storage status is Normal, Warning or Full, not `NORMAL`, on Storage and the Therapist Details quota tab.
  - The Whish Pay yes/no flags now go through lang keys, with main's lowercase text.
- **Duplicates and stray marks:**
  - Contact Submissions showed its count twice.
  - Admins mobile rows started with a stray "·" when the email was empty.
  - Blog Categories shows "—" for an empty Arabic name.
- **Detail pages:**
  - The Therapist Details "Official email…" hint was cut off. `DescriptionList` gained an optional `wrap`.
  - Header avatars use the same tinted tone as the list rows.
  - The Whish Pay URLs wrap at 390.
- **Plans view mode:** the original price is struck through and muted, as main's `.plans-view-mode__price-original` does. `Text` gained an optional `strike`.
- **Seeds:** the seed actions are real buttons, as main's `pcd-btn` was. They do exactly what they did before.
- **Dashboard:** the Needs-attention badge sits top-right on every card.
- **Maintenance banner:** the warning icon is back. The kit `Alert` gained an optional `icon`.
- **Sidebar icons:** Subscription Plans (credit card) and Seeds (archive box) no longer share icons with Exercises and Storage.
- **Security review of the admin PHP:**
  - The guardian-phone save could return SQL text in a 422.
  - The old-link decrypt unserialized its input.
  - Template `fields` had no size or shape limits.
  - Whish amounts in LBP showed as `$1,000.00 LBP`.
  - Patient detail loaded every subscription to read one.

  See "Security review" below for what was fixed.

All the kit options are optional and default to the old output, so physio screens are unchanged.

### Checked and left as is

- **Therapist Details "None · None" badge:** main shows the same badge, because the backend sends the text "None".
- **Analytics KPI accents:** they come from the server's change direction. Cards with no change stay neutral on purpose.
- **Whish Pay "yes"/"no" in lower case:** main's text.
- **Settings sub-nav and Analytics tabs at 390:** they scroll sideways with no fade cue. `SectionNav` and `Tabs` are shared with physio, so a cue would restyle physio. This is a follow-up if you want it everywhere.
- **Plans view mode:** feature rows spread out in a taller card. This is the shared `PricingCard` (`content-start` on its list would fix it), which physio's subscription page also uses.
- **Notifications at 390:** truncated titles. It is the shared notifications page.
- **Raw ids shown on purpose:** the exercise number and the usage "Patient ID" are raw ids that main also shows. They are display values, not used for routing.

### Leads 500 (fixed with approval, 2026-11-21)

Leads imported on main store six sources this branch's `TherapistLeadSource` lacked (`google_maps`, `instagram_search`, `instagram_google`, `instagram_hashtag`, `instagram`, `directory`). Because of that, `/api/admin/leads` threw `ValueError` and the page never loaded. Prod runs main, so prod data would have failed the same way.

With your approval, main's six cases and labels were added to the enum. Main's `fromFileLabel()` was not copied, because only main's import uses it. A Pest case was added to `AdminLeadsTest`. The dev Leads page now lists all 18 leads.

### Security and performance review of the admin PHP

This covers only the items from `docs/[03] Skills/security-audit.md` and `performance-audit.md` that the changed admin code touches: server-side authorization, IDOR, mass assignment, sensitive fields, exception leaks and query cost. The two files are 100-step loops for the whole app; the rest of them is out of scope here.

| Check | Result |
|---|---|
| Authorization | No routes were added. Every touched endpoint is in `api/admin/*` behind `auth:sanctum` and `EnsureUserIsAdmin`, and the changed methods keep their `Gate::authorize` calls. The maintenance flag is `null` outside the admin shell |
| Ids | Ids the API emits stay `EncryptedId`. **Fixed:** the old-link fallback in `AdminTherapistLocator` used `Crypt::decrypt` with unserialize on. It now uses `Crypt::decrypt($value, false)` and accepts only the `i:<int>;` form that `encrypt($id)` wrote. The plain-int `plan_id` is authorized after lookup, so there is no escalation |
| Sensitive fields | No password, token or secret is returned. `has_password` is a boolean |
| Mass assignment | No `$request->all()` reaches create or update |
| Input shape | **Fixed:** template `fields` was unbounded, and a nested array in a label caused a 500. It is now `max:200` (the physio preview limit) with string and array rules per row. A Pest case was added |
| Exception leaks | **Fixed (medium):** the guardian-phone save turned any `RuntimeException`, including SQL errors with the phone number, into a 422 message. Only the repository's curated duplicate-number message reaches the client now |
| Output | No `dangerouslySetInnerHTML` in admin code |
| Money | **Fixed:** Whish amounts were formatted as USD whatever the intent's currency. USD output is unchanged |
| Queries | `recentActivity(5)` is capped and cached for 30 seconds. Exercise usage is paginated with eager loads. Not fixed: patient detail eager loads every subscription of each linked therapist to read the latest. The load is in `AdminPatientRepository`, and no `latestSubscription` relation exists, so fixing it needs a repository change, which rule 3 does not allow |

### Phase 3: tablet widths, accessibility and keyboard (2026-11-21)

Every admin page was audited at 768 and 1024 with axe-core (WCAG 2.1 A/AA plus best practice) and a 25-step Tab walk. No page scrolls sideways at 390, 768, 1024 or 1440.

| Finding (axe) | Fix |
|---|---|
| **Colour contrast, serious, 68 nodes on 9 pages:** avatar initials in admin blue on its 15% tint, 4.38:1 | `palette.css` gains `--brand-admin-deep: #355a99` (main's `--admin-primary-hover`). `admin.css` uses it for avatar fallbacks in the light themes, about 5.4:1. Physio avatars are unchanged |
| **Colour contrast:** the blog "More options" subtitle in slate-400 on the card, 2.45:1 | `CollapsibleCard` subtitle uses the muted foreground (its only user is the blog form) |
| **No level-one heading on Settings** | `Page` gains an optional `srTitle` (a hidden `h1`). Settings passes "Settings" |
| **Empty table header** in the plans comparison | `ComparisonTable` gains an optional `rowHeader` (hidden "Feature" label) |

After the fixes, those pages have no serious or critical axe findings.

Left, because they come from components shared with physio and fixing them changes every portal:
- **Heading order (moderate):** kit cards, empty states, pricing cards and form sections hard-code `h3`, so pages with no `h2` skip a level.
- **Landmarks (moderate):** the shared sidebar is not inside a `nav` or `aside` landmark.
- **Nested interactive (serious, Notifications only):** unread rows are clickable and contain buttons. It is the shared notifications page.
- **Tab panels:** Radix makes a tab panel focusable, with no visible ring. This is standard behaviour.

Clickable table rows show focus with a background tint.

## Verification (2026-11-21)

Numbers below are after the polish round.

| Check | Result |
|---|---|
| `npx tsc --noEmit` | 5 errors, all in committed code (`lib/api/physio/exercises.ts` ×2, `booking/mobile.test.ts`, `physio/settings/LocationFormModal.tsx`, `physio/settings/booking/StatusCard.tsx`). None in admin or in the kit files changed here |
| `oxlint` on admin, `lib/admin`, `AdminShell` and the changed kit files | 0 errors. The 11 warnings are deliberate a11y patterns: a focusable scroll region and `role="img"` on charts |
| `vite build` | passes (`i18n:export` in the container) |
| Vitest, full SPA suite | 2,235 passed, 12 failed. The 12 are the same ones that failed before any admin change: ChartJs, i18n messages, physio Appointments, Income statement, Booking tab |
| Pest, full suite, run twice | both runs **30 failed, 34 skipped, 5,242 passed**, with the same failing tests in each. None are admin. They are physio, booking, appointment reminders, the PDF contract, public pages i18n (another session's work), and guards on non-admin files. Every `Admin*Test.php`, `SpaShellTest` and the API contract guard pass |
| Screens | all admin pages at 390 and 1440, before and after, against the dev DB. No sideways scroll and no console errors except Leads, which was then fixed (see "Leads 500"). The shots were temporary and have been deleted |

Not done in this pass:
- **Per-record parity tables** (Filament value beside React value) and **side-by-side screenshots.** Both need a running main checkout (R3).
- **Captured request plus audit row for each action.**
- **CSV comparison.**

No endpoints were added (only fields and inputs on existing ones), so the existing role tests in each `Admin*Test.php` still cover access. The polish plan (Phase 2 item 8) comes next, after an on-screen review.
