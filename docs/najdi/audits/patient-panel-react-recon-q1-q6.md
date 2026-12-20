# Patient panel to React: recon (Phase 1)

> Restored copy. Another session later wrote its own recon to `patient-panel-react-recon.md`; this is the recon the Q1-Q6 answers of 2026-11-21 refer to.

Branch `work/from-play`, read on 2026-11-20 and 2026-11-21. Read-only: nothing in the app was changed, staged or committed. `main` was read from a `git archive main` copy, never checked out.

The detailed evidence (every value with `file:line`) is in four appendices. This file is the summary, the decisions and the plan.

- [A. Filament shell, `--pt-*` tokens, breakpoints](patient-panel-react-recon/A-filament-shell-tokens-breakpoints.md)
- [B. Filament My Files (Reports) and Therapist detail](patient-panel-react-recon/B-filament-home-therapist.md)
- [C. Filament Case detail, Profile, Notifications, PDF routes](patient-panel-react-recon/C-filament-case-profile-notifications.md)
- [D. React patient panel on this branch: routes, data, auth, i18n, tests](patient-panel-react-recon/D-react-branch-data-auth-i18n-tests.md)

---

## Verdict: the premise of the brief does not match this branch

1. **The Patient panel has already been ported to React on this branch.** `/patient-dashboard` is served by `SpaController` (`routes/panels.php:108-135`). It has `PatientShell`, `HomePage`, `TherapistDetailPage`, `CaseDetailPage`, `ProfilePage`, `BookAppointmentPage` and the shared `NotificationsPage`. It also has `/api/patient/*` endpoints (`routes/api.php:448-480`) and Feature and SPA tests that assert on the React document.
2. **The Filament Patient panel does not exist on this branch.** `app/Filament`, `resources/views` and `public/css/filament` are all gone (`tests/Unit/Architecture/BladeFreeGuardTest.php` asserts `resources/views` does not exist). The reference exists only on `main`.
3. So Phase 2 is not "build React pages". It is "**bring the existing React pages to pixel parity with `main`'s Filament pages, and make them complete in Arabic**". Hard rule 7 ("do not delete the Filament pages") has nothing to act on here.
4. **The React pages are not at parity today.** There are no `--pt-*` tokens anywhere under `resources/` (`patient.css` only sets `--primary: var(--brand-patient)` = `#0369a1`, while Filament's primary is `#0EA5E9`). The copy, structure and some features also differ from `main` (see §2 and §13).
5. **Two things in the brief need backend changes that hard rule 6 freezes.** The language switch needs one, and keeping the old audit action names needs another (§9, §6). Both need your decision before Phase 2.

---

## 1. Pages

| # | Page | Filament on `main` (class, view, CSS) | Route | Nav on `main` | React on this branch | Differs from `main` |
|---|---|---|---|---|---|---|
| 1 | Shell | `PatientPanelProvider`, `filament/patient/laralcn/shell-open`, `shell-close`, `mobile-nav`; `Patient/patient-panel.css`, `laralcn-sidebar.css`, `treatment-experience.css`, `Pages/dark-overrides.css` | n/a | n/a | `shells/PatientShell.tsx` on the shared `ShellFrame`/`AppShell`; `styles/patient.css` | Yes: shared physio-style shell, no `--pt-*`, different primary colour, brand text, account menu |
| 2 | My Files / Home | `Pages/Reports.php`, `pages/reports.blade.php`, `Pages/reports.css` | `/patient-dashboard` | "Home", `heroicon-o-home`, sort 1 (mobile label "Treatment") | `pages/patient/HomePage.tsx` | Yes: card layout and copy differ, plus a "Book an appointment" button that `main` does not have |
| 3 | Therapist detail | `Pages/TherapistDetail.php`, `therapist-detail.blade.php`, `therapist-detail.css` | `/patient-dashboard/therapist/{encryptedPatientId}` | hidden | `pages/patient/TherapistDetailPage.tsx` | Yes, in copy and layout |
| 4 | Case detail | `Pages/CaseDetail.php`, `case-detail.blade.php`, `case-detail.css` | `/patient-dashboard/case/{encryptedInjuryId}` | hidden | `pages/patient/CaseDetailPage.tsx` | Yes: PDF flow is queued (see §6); copy differs |
| 5 | Profile | `Pages/Profile.php`, `profile.blade.php`, `profile.css` | `/patient-dashboard/profile` | "Profile", `heroicon-o-user-circle`, sort 5 | `pages/patient/ProfilePage.tsx` | Yes: theme picker moved inline; layout differs |
| 6 | Notifications | `Pages/Notifications.php` → `Shared/Pages/BaseNotificationsPage`, `shared/pages/notifications.blade.php`, `shared/notifications.css` | `/patient-dashboard/notifications` | "Notifications", `heroicon-o-bell`, sort 5, unread badge | `pages/shared/NotificationsPage.tsx` (shared with physio) | Shared component; not checked against the patient-scoped Filament CSS |
| 7 | Inline PDF views | closures in `PatientPanelProvider.php:85-107` | `/view/case/{id}`, `/view/session/{id}` | n/a | `Exports\PatientReportViewController` | Yes: the branch now writes `patient.case_report_viewed` / `session_report_viewed`; `main` wrote no audit on view |
| 8 | PDF downloads | `Exports\PatientExportController` (sync stream) | `/exports/case/{id}`, `/exports/session/{id}` | n/a | queued `POST /api/patient/exports/*` + `/exports/{exportRequest}/download` | Yes, a different mechanism and different audit names (§6) |
| 9 | **Book appointment** | **does not exist on `main`** | `/patient-dashboard/book-appointment` (behind `EnsureBookingEnabled`) | not in nav; linked from Home | `pages/patient/BookAppointmentPage.tsx` | New on this branch. **Your decision is needed** (§13, Q4). |

The nav on `main` is **Home, Notifications, Profile**. The brief says "only My Files and Profile". Per your rule that the recon wins, I'd keep Notifications in the nav unless you say otherwise (Q3).

## 2. Element tables per page

The full top-to-bottom tables, with resolved values and `file:line`, are in Appendix B (Home, Therapist), Appendix C (Case, Profile, Notifications) and Appendix A (shell). Read these first, because they change what "parity" means:

- **Cascade trap:** `treatment-experience.css` loads after the per-page CSS and uses `.fi-panel-patient`-prefixed selectors. It overrides most of `reports.css` and `therapist-detail.css`. Many rules in those files are dead: the stats 1-col at ≤640, the therapist grid 2-col at 640 and 3-col at 1024, `.td-case-title 14px`, `.td-section-label 11px uppercase`, and others. Parity must copy the **resolved** values, not the per-page files. Appendix B lists which rule wins for each element.
- **Base `.tm-btn`** comes from `public/css/filament/form-modal.css:668-735`: height 2.5rem, padding 0 1.2rem, radius 0.65rem, 0.875rem/600, gap 0.45rem. `--ghost` and `--cancel` are transparent/white with a `#d1d5db` border and `#374151` text. `--primary` uses `--color-primary` (panel primary `#0EA5E9`), and the patient panel raises `min-height` to 44px, then to 48px (`treatment-experience.css:33-36`).
- Key resolved values (light theme):
  - **Page:** `.pt-page` gap 1.25rem (1rem ≤767), max-width 1200px centred at ≥768.
  - **Page title:** 28px/700/lh 1.3/-0.03em `#0F172A` (24px ≤767). Subtitle 16px/400/lh 1.5 `#475569`.
  - **Home stats:** always 3 columns, one bordered strip (`#F8FAFC`, 14px radius, 1px `#E2E8F0` dividers). Values 24px/700, labels 12px/500.
  - **Therapist cards:** grid `repeat(auto-fit, minmax(min(100%,20rem),1fr))`, gap 12px. Card padding 16px, radius 12px, 1px `#E2E8F0`. Name 17px/600.
  - **Badges and tags:** chips 12px/600, padding 4px 10px. Tags 11px/600, padding 5px 10px.
- **Unresolved from source** (to be measured in the browser on a `main` checkout in Phase 2):
  - Tailwind utility sizes in the laralcn components, such as `rounded-md` and `size-8`. `resources/css/laralcn-tokens.css` was not in the extract.
  - The `x-ui.*` component markup for the empty state, page header and breadcrumb.
  - Filament vendor CSS.

## 3. Shell (Appendix A §1-3)

| Item | `main` (Filament) |
|---|---|
| Root font size | Not set anywhere, so browser default 16px. The SPA doesn't set it either, so `rem` values map 1:1. |
| Font family | Manrope only (`->font('Manrope', …)`, `shared/manrope.css`, latin `woff2`, weights 400-700). `.fi-panel-patient` body 14px/400. |
| SPA today | `--font-sans: "Manrope", "IBM Plex Sans Arabic", "Segoe UI", system-ui` (`tokens.css:414`), which is already right for C8: Manrope for Latin, IBM Plex Sans Arabic for Arabic. |
| Primary | `#0EA5E9` (provider). `success` `#639922`. |
| Sidebar | 15rem (240px) inline (overrides the 16rem CSS default), 3rem collapsed, 18rem mobile sheet. Gradient frame `#4eae92` → `#2080be`. Content inset card margin 0.5rem, radius 0.875rem. |
| Logo | 1.75rem high, max-width min(11.5rem,100%). On-dark `Images/white-logo-dashbaord.png`, on-light `Images/Logo-dashboards.webp`. |
| Nav item | min-height 44px, padding 0.5rem, gap 0.5rem, 1rem font, 16px icon. Active/hover background `color-mix(#2080be 42%)`, text white. |
| Sidebar footer | avatar 2rem, name 14px/500, email 12px, "Sign out" button (44px min-height, `arrow-right-on-rectangle`). |
| Top bar | padding 0.75rem 2rem (≥768), about 68px tall. Breadcrumb 0.875rem, root crumb relabelled "Your treatment". 44px account button, dropdown "Profile & appearance" and "Sign out". |
| Mobile (≤767) | Sticky header, min-height 64px, brand "TheraLink" plus "Your treatment portal". Bottom nav: fixed, 3 columns (Treatment, Notifications, Profile), 56px links, 24px icons, 0.75rem/600 labels. **No visible way to open the sidebar** (only Ctrl/Cmd+B). That will be copied as is. |
| Themes | `colored` (default), `white`, `dark` from `patients.panel_theme`. The branch also allows `system` and `light` (`PortalTheme.php:17`). |

## 4. Breakpoints (Appendix A §4)

There are 28 `@media` blocks in the Patient CSS, plus 2 `@supports`, and no `@container`. The ones that still change layout after the cascade:

- **≤767 (mobile shell):**
  - Sticky 64px header and mobile brand; breadcrumb hidden.
  - `.fi-page` padding 0.75rem 1rem, plus 88px bottom for the nav.
  - Page gap 1rem, title 24px, inputs at 16px.
  - Bottom nav shown; cards and buttons stack.
- **≥768:** back link hidden, desktop breadcrumb shown, pages capped at 1200px, header padding-inline 2rem, `.fi-page` padding-inline 1.5rem.
- **≤1199 (`treatment-experience.css`) and ≤900 (`case-detail.css`):** the session table is hidden and replaced by session cards.
- **≤640:**
  - Case report row and buttons go full width.
  - Therapist case card becomes a column.
  - Profile grid becomes 1 column, inputs and the eye button get 44px.
  - Reminders switch becomes 3.25×2rem.
- **≤1100:** profile grid and password grid become 2 columns.
- **≤430:** phone input stacks.
- **≤960, ≤640, ≤480:** theme selector sizing.
- **`prefers-reduced-motion`:** transitions off.

## 5. States and exact text

All of them are listed in the appendices: Home and Therapist in B §2, Case, Profile and Notifications in C §4. Notes:

- **Every Patient string on `main` is hard-coded English.** There is no `__()` in any Patient page class or Blade view. Pluralisation is done by hand ("1 connected therapists" is an existing bug, kept as is).
- **No closed-case report banner on `main`.** It doesn't exist. The only closed-case element is a "Download case report" link (`case-detail.blade.php:102-112`, `141-152`). The `.cd-report-banner*` CSS is orphaned. `main` has a `/view/case/{id}` route, but nothing links to it. The brief's "banner with View and Download" would be a **new** element (Q5).
- Notifications has no visible title on `main`: the Filament header is hidden for the patient panel.

## 6. Interactions and audit

| Action | `main` | This branch |
|---|---|---|
| Approve access | Livewire `approveAccess`. Toast "Reports access approved" (shown even when the service no-ops). | `POST /api/patient/relationships/{p}/approve` → same `PatientPortalService::approveReportsAccess`. Audit `patient.reports_access_approved`. |
| Decline access | `declineAccess`. Warning toast "Reports access declined" / "Reports from this therapist will not appear in your portal." | `…/decline` → `declineReportsAccess`. Audit `patient.reports_access_declined`. |
| Dismiss care-team notice | `dismissCareTeamNotice`. No toast. | `…/dismiss-notice` |
| Save identity | `saveProfile` → `UpdateSharedPatientIdentityAction`. Toasts "No changes to save." / "Profile updated successfully." / guardian phone transfer. | `PUT /api/patient/profile/{p}`, same action |
| Save password | `savePassword`: `currentPassword` required, `newPassword` min 8, `same`. "The current password is incorrect." | `PUT /api/me/password` |
| Reminders toggle | `saveReminderPreference` → `SetPatientAppointmentRemindersAction`. "Appointment reminders are on." / "…off." | `PUT /api/patient/profile/{p}/reminders` |
| **Download case report** | `GET /exports/case/{id}`. Sync PDF stream. Closed only. **Audit `patient.case_report_downloaded`** | `POST /api/patient/exports/case/{id}` → queued job → `export_ready` notification → `/exports/{req}/download`. **Audits `patient.export_requested` and `patient.export_downloaded`.** `case_report_downloaded` is never written. |
| **Download session report** | `GET /exports/session/{id}`. **Audit `patient.session_report_downloaded`** | Queued, same as above. `session_report_downloaded` is never written. |
| View session PDF | `GET /view/session/{id}`, inline. No audit. | Same path, now audits `patient.session_report_viewed` |

**This breaks hard rule 5** ("every audit entry written today is still written, with the same action name") if "today" means `main`. On this branch those two names already have no writer. `patient.export_requested`, `patient.export_downloaded` and `patient.export_failed` are not in `AuditActionCatalog` or `ActivityLabels` either, so the admin activity feed can't label them. Fixing either side is a backend change (Q2).

## 7. Data: endpoints

All the endpoints exist (Appendix D §2-3). A full field-by-field diff against the Filament pages belongs at the start of each page in Phase 2. The gaps found so far:

| Page | Endpoint | Status |
|---|---|---|
| Shell | `GET /api/patient/shell` | exists |
| Home | `GET /api/patient/home` (+ approve, decline, dismiss) | exists. Note: `main` counts declined relationships in the "Therapists" and "Files" stats (B finding 1). Need to check that the resource matches. |
| Therapist | `GET /api/patient/relationships/{patient}` | exists |
| Case | `GET /api/patient/cases/{injury}`, `…/sessions/{s}/exercises`, `…/documents/{d}/url` | exists. The resource sends **English display strings** (`PatientCaseDetailResource.php:55-71`: "Untitled case", "Active since", "No sessions yet", …), so they can't be translated client-side as they are. That's **exists but missing fields**: it needs raw values or codes instead of copy. |
| Case PDFs | `POST /api/patient/exports/*` | exists (queued). The response text "Preparing your PDF" is hard-coded English (`PatientExportsController.php:58-62`). |
| Profile | `GET/PUT /api/patient/profile…`, `PUT /api/me/password`, `PUT /api/patient/theme` | exists |
| Notifications | shared notification endpoints | exists |
| Language | save the locale | **does not exist** (§9) |

The smallest fix for the English strings from the server: the resources return raw fields (status, dates, counts), which they mostly already do alongside the strings, and the React page formats them with `t()`. That is a change to `app/Http/Resources/Patient/*`, which is not on the frozen list, but it is PHP (Q6).

## 8. Auth (Appendix D §4)

- **Login:** Fortify view → `SpaController::login`. `LoginResponse::redirectPathForUser` sends patients to `/patient-dashboard` and honours an intended URL only under that prefix.
- **First login:** `claimPortalAccountOnFirstLogin` stamps `account_claimed_at`, audits `patient.account_claimed` and `patient.portal_activated`, revokes guardian access, and promotes reports access.
- **Activation:** `/activate/{token}` (48h, sha256). It sets the password, then redirects to `/login` with an English flash message.
- **Middleware:** `PanelRedirectToLogin:patient` plus `EnsureUserIsPatient`, on both web and `/api/patient`.
- The SPA is already mounted for the patient role without changing this flow. Nothing to do here.

## 9. Language today

- **The Filament Patient panel has no lang keys at all** and no language switch.
- **This branch:**
  - `lang/en/patient.php` and `lang/ar/patient.php` have 202 keys each. **194 of the Arabic values are identical to the English** (`docs/najdi/audits/physio-language-switch-arabic-gaps/patient.tsv`).
  - Some strings are still hard-coded in the components: `PatientShell` brand and "Your treatment", `HomePage:203`, `TherapistDetailPage:22-24`, `CaseDetailPage:181/345/347/375/288/390`, `ProfilePage:343`.
  - Some are hard-coded on the server: §7, plus `EnsureUserIsPatient`, `LoginResponse`, `ActivateAccountController`.
- **How the locale is decided:**
  - Panel documents and `/api` always use `APP_LOCALE` (`en`).
  - The `tl_locale` cookie is read only by `ResolvePublicLocale`, which skips `*-dashboard` paths, and by the booking pages.
  - There is no user column and no session key.
  - `SpaController.php:50` hard-codes `dir: 'ltr'` on `<html>`.
- **Consequence:** a language switch that survives a refresh, with server-translated validation messages and `dir="rtl"` on `<html>`, **is not possible without a backend change.** This is the same blocker the physio language-switch recon hit (`docs/najdi/audits/physio-language-switch-recon.md` §10). Its option A is the smallest change:
  1. A middleware on the panel and `/api` groups that calls `App::setLocale` from `tl_locale`.
  2. `SpaController` derives `dir` from the locale.
  3. Optionally, a small endpoint to write the cookie.

## 10. What the physio SPA already provides

These can be reused as they are:

- `t()` (`lib/i18n/t.ts`), `useT` and `useLocale` (`I18nProvider.tsx:73-81`), with `dir` from `directionOf(locale)`.
- The i18n build: `npm run build` → `php artisan i18n:export` → `resources/js/generated/i18n/{locale}/{group}.json`. It fails if the `en` and `ar` groups differ.
- Lazy `patient` group loading (`messages.ts`).
- `toast()` with `Toaster`, `FormModal`, `ConfirmModal`, `useApiMutation`, `ThemeSelector`.
- IBM Plex Sans Arabic is already loaded.

**Not available:** a language switch in any panel. Only the booking `?lang=` pattern and `AuthLocale.tsx` exist. The physio switch is blocked on the same decision.

## 11. Tests (Appendix D §6)

- **Backend:**
  - `tests/Feature/Api/Patient{Home,TherapistDetail,CaseDetail,Profile,Booking,PanelCutover}Test.php`
  - `tests/Feature/Domains/PatientPortal/*`, including `PatientPortalSecurityPassTest`
  - `tests/Feature/Exports/PatientReportViewTest`, `PatientSessionReportDownloadTest`, `PatientPdfExportThrottleTest`
  - Login and redirect tests, `SpaShellTest`, `SpaDocumentTest`, `PageStylesInHeadTest`
- **Frontend:** `pages/patient/*.test.tsx`, `shells/PatientShell.test.tsx`.
- **None assert on Blade or Livewire output.** A few test names still say "Livewire" or "shell-open.blade.php", but they call services or check JSON and the SPA document. `PatientPortalSecurityPassTest` passes against the API controllers (it source-scans `app/Http/Controllers/Api/Patient`).

## 12. Proposed order (smallest first)

0. **Tokens:** one `styles/patient-tokens.css` with every `--pt-*` and `--pt-panel-*` token at `main`'s values, light, white and dark. Nothing else changes yet.
1. **Shell:** sidebar, top bar, footer, mobile header and bottom nav, plus the language switch slot.
2. **Therapist detail:** read-only, no actions.
3. **My Files (Home):** stats, cards, approve and decline.
4. **Profile:** forms, password, reminders, guardian transfer.
5. **Case detail:** table and cards, pain chart, exercises modal, PDFs (depends on Q2 and Q5).
6. **Notifications:** patient-scoped look, if Q3 says it stays.
7. **Book appointment:** only if Q4 says so. It has no Filament reference, so the only parity target is the shell and tokens.

Each step: measure the React page against a `main` checkout in the browser at 390, 768, 1024 and 1440, translate its strings into `lang/{en,ar}/patient.php`, then run its tests.

## 13. Risks and open questions

**Decisions I need from you before Phase 2:**

- **Q1. Scope.** Do you agree Phase 2 means "parity and Arabic on the existing React pages", with `main` as the visual reference? There's no Filament on this branch to keep or delete.
- **Q2. Audit names.** `main` writes `patient.case_report_downloaded` and `patient.session_report_downloaded` on a synchronous download. This branch queues the PDF and writes `patient.export_requested` and `patient.export_downloaded` instead. Pick one:
  - (a) Accept the new names and add them to `AuditActionCatalog` and `ActivityLabels`, a small backend change.
  - (b) Also write the old names at download time, a backend change in the export flow.
  - (c) Leave it as is and record it as a known difference.
- **Q3. Navigation.** `main` shows Home, Notifications and Profile. Should Notifications stay, against the brief's "only My Files and Profile"?
- **Q4. Book appointment.** It's new on this branch and has no Filament design. Convert it (shell and tokens only), leave it alone, or hide it?
- **Q5. Case report banner.** It doesn't exist on `main`, which has only a "Download case report" link. Copy `main` exactly, or add View plus Download? The second is a new element, against hard rule 1.
- **Q6. Language backend.** A persistent switch and `dir="rtl"` need:
  1. a locale middleware on the panel and `/api` groups,
  2. `dir` from the locale in `SpaController`,
  3. ideally the patient resources returning raw values instead of English strings.

  All three are backend changes outside your frozen list (middleware, controller, HTTP resources). Approve, or should I do client-only translation that resets on reload? I don't recommend client-only.

**Risks:**

- **Inconsistencies on `main` that will be copied as is, per hard rule 1:**
  - Declined relationships are counted in the stats but have no card.
  - "1 connected therapists".
  - The approve toast shows even when nothing changed.
  - Case card dates mix `M d, Y` and `M j, Y`.
  - Name casing differs between the breadcrumb and the header.
  - Home is labelled "Home" on desktop and "Treatment" on mobile.
  - The mobile sidebar can't be opened.
  - Notifications has no title.
  - "Select all {n}" selects only the current page.
- **Security on `main`:** Therapist detail returns 404 before 403, which tells a patient whether an id exists. The branch guard returns 404 for unknown ids too. I'll check this in Phase 2 and not copy it worse.
- **Cascade and unresolved values:** values from Tailwind utilities, the `x-ui` components and Filament vendor CSS can't be read from source. They must be measured on a running `main`. Per memory, Filament source exists only on `main`, so this means a separate checkout or worktree. Phase 2 needs your OK to create a worktree of `main` for screenshots (read-only, no commits).
- **Themes:** `main` has `colored`, `white` and `dark`. The branch adds `system` and `light`. Parity in every theme multiplies the screenshot matrix by 3. Is English and Arabic in the default `colored` theme enough?
- **Duplicate work:** the physio language switch is blocked on the same Q6. Deciding once covers both panels.
- **`GET /api/patient/home` writes data** (`promoteOncePerSession`), the same as `Reports::mount` on `main`. Not changed, just noted.

STOP. Waiting for your answers to Q1-Q6 before any Phase 2 work.
