# React and Arabic coverage audit

Date: 2026-11-26
Branch: `work/from-play`, HEAD `ac43b6520` (working tree clean when checked)
Scope: everything outside the Admin panel must run in React and work in English and Arabic. The Admin panel is checked for Filament and Livewire only.
Mode: read-only. The only file written is this report.

## Status

All six audit areas are finished:

| Area | Checked by |
|---|---|
| Filament, Livewire, Blade, composer, vendor, providers | me |
| Routes and surfaces (179 web routes), Vite, mail, PDF, WhatsApp | me (route list, Blade, mail and PDF classes) and reader |
| Translation keys, en against ar, literal React keys | me |
| Public site, auth, booking | reader |
| Patient panel | reader |
| Physio panel | reader |
| Shared shell, common components, shadcn UI, i18n helpers | reader |
| Backend messages shown to users | reader |

Most rows say who checked it. `me` means I read the code or ran a read-only command. `reader` means a read-only reader agent reported it with file and line. Reader rows were not all re-read, and a few are marked where I checked them.

Not done: runtime checks. No page was rendered in a browser, and no tests were run.

## 1. Summary

**Filament and Livewire are already gone.** Nothing is left to remove from `composer.json`.
- `composer.json` and `composer.lock` have no `filament/*` or `livewire/livewire` entries. `vendor/filament` and `vendor/livewire` do not exist. `app/Filament` and `app/Providers/Filament` do not exist. (me)
- No class under `app/` extends a Livewire component. No Blade view is tracked in git (`git ls-files '*.blade.php'` returns 0). (me)
- `tests/Unit/Architecture/FilamentRemovedGuardTest.php` guards this. (reader)
- Pages still in Filament or Livewire: **0 reachable, 0 dead**. Admin React has no Filament or Livewire code. (me)

**Translation keys are complete.** (me)
- 22 language groups. `en` and `ar` have identical key sets in every group, and no value is empty.
- 5,261 distinct literal `t()` and `tChoice()` keys in React. All exist in both languages except `kit.save`, which exists in neither.
- 128 dynamic-key call sites are not verified.

**The gaps are English text, hardcoded strings and RTL, not missing keys.** Highest impact first:
1. **Sign-in, recovery, 2FA and activation.** No language switch on these screens. 18 `account.auth_pages` values are English in `ar` (documented as temporary). Six lines of English copy are hardcoded in `AuthPages.tsx`. Lockout, suspension, session-timeout and password-recovery messages are English on the backend. Patients reach activation from a WhatsApp link.
2. **Patient panel.** Therapist type is shown as raw English server text. "Patient Portal" appears in the brand line and tab title. Booking validation and export messages are English.
3. **Physio panel.** Daily-briefing greeting, insights and appointment types are English. The plan-lock upsell is English. The "WhatsApp reminders" nav label is English. About 220 validation messages in Request classes are English, most of them physio's.
4. **Public site.** Waitlist validation and messages are English, although Arabic keys already exist for them. Policy and contact labels are English.
5. **Visible bug.** `kit.save` is missing in both languages, so the leave-unsaved dialog shows the raw key.
6. **Language choice is per browser.** The account's saved locale is written but never read to set the language on a new device. (me)
7. **RTL.** Back arrows and breadcrumb and step chevrons do not flip in Arabic.
8. **Email.** Five mails force the locale to English, so their subjects are English for every recipient. Examples: the case report (`PatientCaseReportMail.php:27`, me) and the password reset code (reader). Whether the bodies follow was not checked.

**Dates are mostly right.** The shared date helper uses the active locale on the Arabic path (`resources/js/spa/lib/dates/format.ts`). (me) Some Arabic screens print Latin digits where the rest of the app uses Arabic-Indic digits. (reader)

## 2. Table 1: pages not yet in React

No page is still rendered by Filament, Livewire or Blade.

Residue that does not block removal:

| Item | Where | Type | Reachable | Action |
|---|---|---|---|---|
| `.merge-play/`, a local copy with about 45 old Filament Blade views | `.merge-play/` (excluded by `.git/info/exclude:19`, 0 tracked files) (me) | Dead local copy | No | Delete locally. Not done. |
| Style variant named `filament` | `resources/js/spa/components/common/DataTable.tsx:83`, `Pagination.tsx:64`, `resources/js/spa/pages/physio/income/IncomeTransactionsPanel.tsx:139` (me) | Naming | Yes (prop value) | Rename to `panel` when convenient |
| Comments citing `public/css/filament` or Filament pages | Many `.tsx`, `.css` and PHP comments, e.g. `resources/js/spa/styles/site/home.css:16` (me) | Provenance comments | n/a | None |
| Test names that mention Filament or Livewire | e.g. `tests/Feature/Api/PhysioSettingsTest.php:192` (me) | Naming | n/a | None |
| Blade on a request path | Only `/up`, the framework health page (reader) | Framework | Yes | None |
| Laravel's default 4xx error page | Codes outside `ErrorPageResponder`'s list, e.g. 409 from export downloads | Framework | Yes | Not located (reader) |

Dead routes are listed in Section 3.

## 3. Routes and surfaces

Source: `docker exec myproject-app-1 php artisan route:list --json` (read-only). 520 routes. 338 are under `/api` and were not classified. The 179 web routes were classified by reading each route's controller or closure. (me for the list; reader for the classification)

| Group | Routes | Renders | Reachable |
|---|---|---|---|
| Public site and blog | `/{locale}/home`, `about`, `policies`, `contact`; `/{locale}/blog…`; `/blog/feed`; `/llms.txt`; `/sitemap.xml`; `/media/…`; `/blog-preview/…` (admins) | React site (server-rendered), or XML, RSS or text | Yes (`/llms.txt` for crawlers only) |
| Auth | `/login`, `/logout`, `/two-factor-challenge`, `/forgot-password`, `/verify-reset-otp`, `/reset-password/{token}`, `/user/confirm-password`, `/activate/{token}`, `/email/verify…` | React auth host | Yes, except `/email/verify…` (dead in practice) |
| Physio panel | `/physio-dashboard/*` (33) and queued exports (POST) | React physio shell | Yes |
| Patient panel | `/patient-dashboard/*` (13), and patient PDF views | React patient shell; PDF views | Yes, except three dead routes |
| Admin | `/admin-dashboard/*` (41) | React admin shell, English only | Yes |
| Online booking | `/book/{slug}/*`, `/booking/{token}/*` (about 30) | React booking flow | Only while `BOOKING_ENABLED` is on (value not read) |
| Other | `/e/{token}` (exercise share), `/map/{code}` and `/contact/{code}` (appointment links), `/avatars/…`, `/webhooks/meta/whatsapp`, `/whish/*`, `/rum/web-vitals`, `/csp-violation-report`, `/broadcasting/auth`, `/up`, `/storage/*` | React pages, JSON, images or framework | Yes, except `/storage/*` |

**Dead or dead in practice (static grep only; 16 routes).** Check external callers before removing any of them:
- Patient exports `patient-dashboard/exports/case/{injuryId}` and `…/exports/session/{sessionId}` (`patient.exports.*`), and the patient report view `…/view/case/{injuryId}` (`patient.report.case.view`). No caller builds these URLs. The SPA uses `/api/patient/exports/*`.
- `/user/confirmed-password-status` (`password.confirmation`). No caller.
- Two-factor management under `/user/two-factor-*` (7 routes). No setup screen or caller. Only the challenge is live.
- `/email/verify`, `/email/verify/{id}/{hash}` and `/email/verification-notification`. Nothing dispatches the registration event or the verification notification. Registration is disabled (`config/fortify.php:158–159`).
- `/storage/{path}` GET and PUT. Nothing mints local-disk signed URLs. Patient documents use the R2 disk.

**Vite.** The 20 inputs in `vite.config.js:21–48` all exist. None is Filament-only or Livewire-only. There is no `resources/css` directory. The SSR entry `renderer/server.ts` exists. (reader)

## 4. Table 2: language and RTL gaps

Issue types: `HARDCODED` (English text in code), `AR_ENGLISH` (the translation value is English), `NO_SWITCH` (no language control), `RTL`, `FORMAT`, `MISSING_KEY`, `OTHER`.

### 4.1 Sign-in, recovery, 2FA and activation

Therapists sign in here. Patients activate their accounts here from a WhatsApp link.

| File:line | Type | Exact text or key | Checked | Notes |
|---|---|---|---|---|
| `resources/js/spa/components/auth/AuthLocale.tsx`, `shells/AuthLayout.tsx`, `components/auth/AuthShell.tsx:30` | NO_SWITCH | Login, forgot password, OTP, reset, 2FA, confirm password, verify email and activation have no language control | reader | Language comes from the `tl_locale` cookie only. A patient on a new device who opens `/activate/{token}` cannot switch to Arabic on that page. |
| `lang/ar/account.php:11–28` | AR_ENGLISH | 18 `auth_pages.*` keys, e.g. `:14` "Two-factor authentication", `:23` "Log in", `:25` "Activate account" | me (keys); reader (lines) | The file header (`lang/ar/account.php:6–7`) says: "Arabic mirrors the English until the portals are translated." This is documented, not an oversight. Decide now or in the portal round. |
| `lang/ar/account.php:73`; `components/auth/AuthShell.tsx:62` | AR_ENGLISH | `shell_auth_layout.theralink_logo` = "TheraLink Logo" (alt text) | reader | Low |
| `resources/js/spa/pages/auth/AuthPages.tsx:204` | HARDCODED | "Enter a recovery code" / "Enter the code from your authenticator app" | me | |
| `AuthPages.tsx:245` | HARDCODED | "Please confirm your password to continue." | me | |
| `AuthPages.tsx:276` | HARDCODED | "Check your inbox for the verification link." | me | |
| `AuthPages.tsx:295` | HARDCODED | "Ask your therapist to send a new activation link." | me | Shown to patients on an expired link |
| `AuthPages.tsx:300` | HARDCODED | "Your account is already set up." | me | |
| `AuthPages.tsx:322` | HARDCODED | "Choose a password to finish activating your account." | reader | Two readers agree |
| `resources/js/spa/lib/auth/postAuth.ts:29, 35` | HARDCODED | "Something went wrong. Please try again." (shown in the auth banner) | reader | Fallback for any sign-in failure without a message |
| Auth document title | AR_ENGLISH | "Login — TheraLink" (`app/Http/Controllers/Spa/SpaController.php:293`) | reader | Auth screens never set `document.title` |
| `app/Core/Auth/Services/LoginAttemptService.php:42, 51` | HARDCODED | "Too many attempts. Your account is blocked. Contact your administrator." · "Too many attempts. Try again in N minute(s)." | reader | Shown on sign-in |
| `app/Domains/Settings/Services/MaintenanceModeService.php:18` | HARDCODED | "TheraLink is under maintenance. Please try again later." | reader | Sign-in, API 503 and SPA |
| `app/Core/Auth/Middleware/EnsureUserIsPhysioTherapist.php:49` | HARDCODED | "Your account is suspended. Contact your administrator." | reader | |
| `app/Core/Auth/Middleware/RedirectAuthenticatedUsersByRole.php:39`; `app/Http/Controllers/Spa/SpaController.php:147` | HARDCODED | "Your account does not have access to this application." | reader | |
| `app/Core/Auth/Middleware/PanelRedirectToLogin.php:24, 32` | HARDCODED | "Your session expired due to inactivity. Please log in again." | reader | |
| `app/Core/Auth/Middleware/RejectSoftDeletedAuthenticatedUser.php:29` | HARDCODED | "This account has been deactivated." (JSON) | reader | |
| `app/Core/Auth/Services/PasswordRecoveryService.php:87, 91, 97, 105, 111, 257` | HARDCODED | "Invalid request." · "No active reset request. Please start again." · "Code expired. Please request a new one." · "Too many attempts. Please request a new code." · "Invalid code." | reader | Forgot-password code step |
| `app/Http/Controllers/Auth/PasswordRecoveryController.php:26, 28, 65, 97` | HARDCODED | "If an account exists, a code has been sent." · "Please wait before requesting another code." | reader | Status and error flash |
| `app/Core/Auth/Support/PasswordResetSubmitGuard.php:16` | HARDCODED | "Too many reset attempts. Please wait before trying again." | reader | |
| `app/Core/Security/Actions/VerifyTurnstileTokenAction.php:14` | HARDCODED | "Unable to verify request. Please try again." | reader | Key `account.auth_pages.unable_to_verify_request_please_try_again` exists in `ar` but holds English. The backend uses the literal. |
| `vendor/laravel/fortify/src/Actions/ConfirmTwoFactorAuthentication.php:43`; `…/Http/Responses/FailedTwoFactorLoginResponse.php:19–20` | HARDCODED | "The provided two factor authentication code was invalid." and the recovery-code variant | reader | English only. Fortify ships no language files. Needs `lang/ar.json` or a vendor override. |
| `app/Domains/Users/Support/PasswordChangeGuard.php:47, 52` | HARDCODED | "Too many password change attempts. Please try again in about a minute." | reader | Therapist settings |

### 4.2 Patient panel

| File:line | Type | Exact text or key | Checked | Notes |
|---|---|---|---|---|
| `resources/js/spa/shells/PatientShell.tsx:7` | HARDCODED | Brand "TheraLink · Patient Portal" | me (line); reader (title in `shells/shared/ShellFrame.tsx:44`) | On every patient page, in the brand line and the tab title |
| `resources/js/spa/pages/patient/HomePage.tsx:215`; `components/patient/therapist/TherapistDetailView.tsx:70` | AR_ENGLISH | Therapist type shown raw from the server: "Physical Therapist" (`app/Domains/Therapists/Enums/TherapistType.php:9`) | me (code); reader (enum) | Fix at the enum, or add a label map |
| `components/patient/profile/FlagSelect.tsx:69, 78, 101` | AR_ENGLISH | Country names ("Afghanistan", "Åland Islands") from `config/phone_countries.php:6–7`. Nationalities from `config/nationalities.php:6–7`, stored in English (`app/Domains/Patients/Support/NationalityHelper.php:71–94`). | reader | Product decision. Translation needs an Arabic source, and nationality is stored in English. |
| `components/common/layout/EntityHeader.tsx:26`, used by `pages/patient/BookAppointmentPage.tsx:137` | RTL | `<Icon icon={ChevronLeftIcon} />` without `mirrored` | me; reader | The back arrow does not flip in Arabic |
| `pages/patient/components/CaseExercisesModal.tsx:73–76` | FORMAT | Sets, reps and duration as Latin digits | reader | The patient panel uses Arabic-Indic digits. Only physio and booking use Latin (`resources/js/spa/main.tsx:40`, me). |
| `pages/patient/BookAppointmentPage.tsx:250, 263, 267, 306` | FORMAT | Server day, slot and row labels with Western digits, a Latin year and ", " | reader | `app/Domains/Appointments/Support/LevantineArabicDate.php:10` documents Western digits. Confirm intent. |
| `pages/patient/CaseDetailPage.tsx:138` | RTL | Pain chart legend `align: 'start'` stays on the left in Arabic | reader | Canvas ignores `dir`. Low. |
| `pages/patient/CaseDetailPage.tsx:304` | OTHER | `session.exercises.join(', ')`, an ASCII comma in Arabic | reader | Low |
| `components/patient/profile/ProfileThemeSelect.tsx:87`; `pages/patient/CaseDetailPage.tsx:489, 516` | OTHER | `aria-label` on a div with no role, so the name is not announced | reader | Low |
| `app/Http/Controllers/Api/LocaleController.php:32–34` | OTHER | `users.locale` is written but never read to set the page language. See 4.4. | me | |

### 4.3 Physio panel

| File:line | Type | Exact text or key | Checked | Notes |
|---|---|---|---|---|
| `resources/js/spa/pages/physio/patients/SubjectiveInfoPage.tsx:446` | MISSING_KEY | `kit.save` exists in neither language | me | The leave-unsaved dialog shows the raw key in both languages. The translator returns the key when it is missing (`resources/js/spa/lib/i18n/translator.ts:152`, me). Fix: add `save` to `lang/en/kit.php` and `lang/ar/kit.php`. |
| `shells/shared/AppShell.tsx:189–202`; `shells/PhysioShell.tsx:40, 51, 62–70` | NO_SWITCH | `/physio-dashboard/templates/create` has no language toggle. The compact header drops `headerEnd`. | reader | Matches `PhysioShell.test.tsx:119` |
| `resources/js/spa/lib/shell/localizeShell.ts:12–23` | AR_ENGLISH | Nav item "WhatsApp reminders". The map has no `/reminders` key. Server label at `app/Core/Spa/SpaShellBuilder.php:326`. | reader | Visible in the physio sidebar and search |
| `shells/shared/PlanLockDialog.tsx:32–34`; `shells/shared/SidebarNavGroups.tsx:89, 118`; `shells/shared/MobileNav.tsx:108` | AR_ENGLISH | Plan-lock upsell: "… are not on your plan." · "Locked" · "<plan> plan" | reader | Shown to therapists on locked features (`app/Core/Spa/PhysioFeatureLock.php:78–85`) |
| `shells/physio/GlobalPopups.tsx:268` | AR_ENGLISH | Daily briefing greeting "Welcome back, Dr. {last}." and "Welcome back." | reader | Built in `app/Domains/Therapists/Actions/GetDailyBriefingAction.php:152, 158, 161` |
| `shells/physio/GlobalPopups.tsx:347` | AR_ENGLISH | Daily briefing insight sentences built in PHP (`app/Domains/Analytics/Physio/Services/AnalyticsService.php:836–854`). Fallback "No notable trends for this week yet." (`GetDailyBriefingAction.php:105`) | reader | |
| `shells/physio/GlobalPopups.tsx:395–396` | AR_ENGLISH | "Initial", "Follow-up", "Re-assessment", "Discharge" (`app/Domains/Appointments/Enums/AppointmentType.php:17–20`). "Guest patient" (`GetDailyBriefingAction.php:171`). | reader | |
| `components/common/exercises/ExerciseCard.tsx:156`; `pages/shared/exercises/ExerciseDetailsPage.tsx:137–138`; `pages/physio/exercises/PhysioExercisesPage.tsx:309` | AR_ENGLISH | Body-area and muscle labels ("Knee", "Quadriceps") from `app/Domains/Exercises/Support/ExerciseBodyAreas.php:26–37` (`Str::title`). No Arabic labels exist in any lang file. | reader (grep for Arabic labels: none) | Medium. Content work, not just a key. |
| `components/common/practice/TimezoneCombobox.tsx:22–34` | AR_ENGLISH | "Beirut, Lebanon (GMT+3)" from `app/Domains/Appointments/Support/TherapistTimezone.php:163–176` | reader | Medium |
| `pages/physio/exercises/PhysioExercisesPage.tsx:53, 113` | HARDCODED | 'Not specified' as the no-choice option (`pages/shared/exercises/ExerciseFormFields.tsx:70`) | reader | |
| `components/physio/reminders/RemindersView.tsx:303, 345` | FORMAT | Raw `row.sends_at` (`resources/js/spa/lib/api/physio/reminders.ts:44`) with no locale stamp | reader | Medium |
| `pages/physio/settings/RemindersPreview.tsx:22, 51, 54–55, 63, 90–91, 95–96` | HARDCODED | WhatsApp preview copy in English: "Appointment Reminder · ", "Hello … this is a reminder…", "Please arrive on time.", "Map · ", "Therapist · " | reader | The JSDoc says it mirrors the WhatsApp template. Decide whether the preview should be bilingual. |
| `components/common/DocumentTree.tsx:62` | RTL | Collapsed folder chevron never flips | reader | |
| `pages/physio/TemplateResponsesPanel.tsx:73, 88` | RTL | `<ChevronLeftIcon aria-hidden="true" />` and `<ChevronRightIcon aria-hidden="true" />` are not mirrored | me | Compare `pages/physio/patients/case/CaseSessionsTab.tsx:124`, which uses `Icon mirrored` |
| `components/ui/breadcrumb.tsx:79` (via `components/common/Breadcrumb.tsx:81`) | RTL | Default `ChevronRight` separator never flips. The physio body trail (`pages/physio/patients/PatientProfilePage.tsx:171`) is affected too. | reader | Medium |
| `components/common/booking-settings/BookingStatus.tsx:81`; `pages/physio/settings/booking/StatusCard.tsx:360` | RTL | External-link glyph not mirrored | reader | Conventional. Low. |
| `resources/lang-parts/ar/physio/settings.php:348` (`settings_practice_tab.n1_usd`) | AR_ENGLISH | "1 USD =" in the exchange-rate label | me | Medium |
| `resources/lang-parts/ar/physio/patients.php:291`; `resources/lang-parts/ar/physio/cases.php:88` | AR_ENGLISH | "DELETE" as the typed confirmation word | me | Decision. Users type this word. Keep it and explain, or change both sides. |
| `resources/lang-parts/ar/physio/appointments.php:101` | AR_ENGLISH | `hour_placeholder` "HH" (and `minute_placeholder` "MM") | me | Low |
| Server English fallbacks: `pages/physio/Subscription.tsx:86–89` (`row.status_label`); `pages/physio/patients/PatientBookingModal.tsx:265`; `pages/physio/appointments/CalendarBookingFields.tsx:67–73`; `pages/physio/patients/case/caseFormat.ts:17–19, 51`; `components/physio/reminders/remindersFormat.ts:61–65`; `pages/physio/patients/SubjectiveInfoPage.tsx:30`; `pages/physio/patients/DocumentsModal.tsx:58–61` | AR_ENGLISH | English labels from the server, or fallbacks shown for unknown keys | reader | Low each. Fix on the backend with keys. |
| `components/common/photo/ProfilePhotoField.tsx:135–138` | HARDCODED | "Zoom in", "Zoom out", "Reset zoom", "Close" | reader | Fallbacks only. Every caller passes labels today. Low. |
| `components/common/FilesBrowser.tsx:227` (physio only) | FORMAT | Uses the admin formatter `resources/js/spa/lib/admin/format.ts:9`, which is fixed to en-US | reader | Low |
| `resources/js/spa/lib/format/statementAmount.ts:13, 15` | FORMAT | en-US digits in every locale, with literal "$" and " L.L" | me; reader | By design, because physio uses Latin digits. Not a defect unless that decision changes. |
| `pages/physio/IncomeStatementPage.tsx:102`; `pages/physio/analysis/AnalysisPanels.tsx:35` | FORMAT | `toFixed(1)` for percentages and averages | me; reader | By design. Low. |
| `pages/physio/patients/SubjectiveInfoPage.tsx:106` | Not a defect | `toLocaleDateString('en-US')` | me | Only the non-Arabic branch. Lines 100–105 handle `ar` with `formatDay`. |

### 4.4 Language choice and persistence

| Item | Where | Checked | Notes |
|---|---|---|---|
| Switch present | Patient: every `/patient-dashboard` page (`resources/js/spa/shells/patient/PatientLayout.tsx:61`). Physio: every physio route except the template editor. Booking: `BookingLocaleSwitcher` (`BookingLayout.tsx:226`). Site: `SiteNav` desktop and mobile (`SiteNav.tsx:64, 88`). | reader | Patient loading and failure states have none (`shells/shared/ShellFrame.tsx:65–72`) |
| Choice saved | PUT `/api/locale` (`resources/js/spa/lib/api/shared/locale.ts:8`), then reload | me; reader | |
| Cookie | `tl_locale`, 1 year, path `/`, SameSite Lax (`app/Support/Localization/PublicLocale.php:11, 46–58`) | me | Read by `app/Http/Middleware/ApplyLocaleFromCookie.php:28–34` for guests, therapists and patients. Admins are forced to `en` (`:33`). |
| Account locale | `users.locale` is written (`app/Http/Controllers/Api/LocaleController.php:32–34`). It is read only for therapist notifications and export jobs. No code copies it into the cookie on sign-in or on a new device. | me (grep); reader | A patient on a new device starts in English until they switch. High confidence. |
| Public exercise share | `/e/{token}`: the document is fixed to `lang 'en'` (`app/Http/Controllers/Spa/SpaController.php:263–265`). No switch. | reader | Patient-facing |
| Appointment link pages | `/map/{code}` and `/contact/{code}` show English and Arabic copy together, with no switch | reader | Confirm intent |
| Site error page and standalone 404 | No nav and no switch (`resources/js/site/pages/ErrorPage.tsx`, `resources/js/site/errors/notFound/NotFoundPage.tsx`) | reader | The 404 copy is English on purpose (see 4.5) |

### 4.5 Public site

| File:line | Type | Exact text or key | Checked | Notes |
|---|---|---|---|---|
| `lang/ar/marketing.php:262`, used at `resources/js/site/marketing/policies/PoliciesSections.tsx:138` | AR_ENGLISH | `scenarios_aria_label` = "Security and account situations" (aria-label) | me (key); reader (use) | High |
| `lang/ar/marketing.php:312`, used at `resources/js/site/marketing/contact/ContactSections.tsx:147` | AR_ENGLISH | `contact.loading_sr` = "Loading" (screen-reader text) | me (key); reader (use) | High |
| `lang/ar/marketing.php:243` | AR_ENGLISH (unused in `ar`) | `glance_4_contact_form_link` = "contact form" | me (key); reader | The Arabic branch shows plain text, so this key is unused |
| `lang/en/marketing.php:231`, `lang/ar/marketing.php:231`, shown at `PoliciesSections.tsx:40, 64` | FORMAT | `last_updated_date` = '2026-09-19' in both languages, shown raw | me (key); reader (use) | Medium. It is an ISO date in both languages. Format it per locale. |
| `resources/js/site/enhance/nav.ts:8–9, 96` | HARDCODED | 'Open navigation' and 'Close navigation' | me (lines); reader | `lang/ar/site.php:14–15` already has "فتح التنقل" and "إغلاق التنقل". Comments say this is deliberate (`nav.ts:5–6`, reader). Arabic users hear English after the first toggle. Medium. |
| `resources/js/site/enhance/home.ts:370, 373, 384, 388, 392, 407, 422, 1138, 1243–1427` (19 lines); `resources/js/site/enhance/contact.ts:19–79, 166, 437`; `resources/js/site/enhance/phonePicker.ts:306` | HARDCODED | Fallback copy, e.g. 'Enter a valid email address.' | reader | Shown only when the i18n key is empty. The React side supplies the keys. Latent. |
| `resources/js/site/enhance/not-found.ts:301, 333, 375, 492, 493, 496, 572, 574, 593, 830, 1017, 1047, 1070` | HARDCODED | 404 mini-game labels and announcements, e.g. "Spine aligned. Now let's get you back on track." | reader | English on purpose. `NotFoundPage.tsx:17–22`: "The copy is English in both languages, as production's is." |
| `lang/ar/errors.php`: 28 `errors.not_found.*` keys, plus `page_title` | AR_ENGLISH | e.g. "This page pulled a muscle." | me (keys); reader | Same documented intent |
| `resources/js/site/marketing/home/HomeHero.tsx:76`; `Plans.tsx:121, 154`; `WaitingList.tsx:51`; `HomeSections.tsx:49`; `resources/js/site/marketing/ui.tsx:23` (no importer) | RTL | "→" and right-pointing arrow icons not flipped | reader | Medium |
| `resources/js/spa/styles/site/policies.css:417` | RTL | `summary::after` uses `right: 0.25rem`, with no `[dir=rtl]` override | reader | Medium |
| `resources/js/spa/styles/site/policies.css:474`; `resources/js/spa/styles/site/not-found.css:676` | RTL | Checklist mark `left: 0`; `text-align: left` | reader | Low |
| `resources/js/site/components/layout/SiteFooter.tsx:52`; `resources/js/site/components/content/BlogPagination.tsx:66, 68, 77` | FORMAT | Year and page numbers in Latin digits on Arabic pages | reader | Low. `resources/js/site/enhance/home.ts:12–17` converts digits on RTL pages, so the policy is inconsistent. |
| `resources/js/site/head/marketing.ts:53–54`; `resources/js/site/head/blog.ts:28` | FORMAT | `og:locale` is ar_SA on marketing pages and ar_LB on blog; en_US is hardcoded | reader | Metadata only. Low. |
| `resources/js/spa/components/auth/LoginView.tsx:109–113` | OTHER | One sentence split into three translated fragments around a link | reader | Word order fixed in English |
| `resources/js/site/marketing/policies/PoliciesSections.tsx:44–52` | OTHER | Arabic branch shows the email and contact link as plain text | reader | Low |
| `resources/js/spa/pages/auth/LoginPage.tsx:33–39, 244` | FORMAT | m:ss lockout countdown in Latin digits | reader | Low |
| `resources/js/spa/shells/BookingLayout.tsx:136` | HARDCODED | Fallback avatar initial 'T' | reader | Low |
| `resources/js/site/marketing/home/HomeSections.tsx:79` | HARDCODED | `aria-roledescription="carousel"` | reader | Low |
| `PoliciesSections.tsx:63`; `resources/js/spa/components/common/booking-settings/BookingStatus.tsx:159`; `resources/js/spa/pages/booking/screens/LocationScreen.tsx:70` | OTHER | ':' and ', ' typed as literals next to translations | reader | Low |

### 4.6 Shared shell and UI

| File:line | Type | Exact text or key | Checked | Notes |
|---|---|---|---|---|
| `resources/js/spa/components/common/Toaster.tsx:73` | HARDCODED | `aria-label` "Close toast" (library default, never overridden) | reader | Screen-reader text on every toast, in every language |
| `resources/js/spa/lib/toast/toast.ts:68` | HARDCODED | "New notification" fallback title | reader | Dormant: the caller passes a translated title |
| `resources/js/spa/components/common/photo/ProfilePhotoField.tsx:135–138` | HARDCODED | See 4.3 | reader | Low |
| `resources/js/spa/components/ui/command.tsx:31–32` | HARDCODED | Command palette screen-reader text | reader | Dormant: no callers |
| `resources/js/spa/components/common/Pagination.tsx:158, 220` | HARDCODED | Default label 'records' (rendered as "N records") | reader | Dormant where callers pass a label. Low. |
| `resources/js/spa/components/common/canvas/calendar/fullcalendar.css:467` | HARDCODED | Fallback 'Online booked' | reader | Dormant: `Calendar.tsx:178` sets the variable from the page |
| `resources/js/spa/components/ui/dialog.tsx:75`; `resources/js/spa/components/ui/sheet.tsx:79` | RTL | Close X uses physical `top-4 right-4` (needs `end-4`) | reader | Low |
| `resources/js/spa/components/ui/dropdown-menu.tsx:98, 133` | RTL | Check and radio indicators use physical `left-2` next to logical `ps-8` padding | reader | Low |
| `resources/js/spa/components/common/Timeline.tsx:41, 59` | RTL | Rail and dots use physical `left-[0.625rem]` on phones | reader | Low |
| `resources/js/spa/components/ui/avatar.tsx:61` | RTL | Status badge uses physical `right-0 bottom-0` | reader | Low |
| `resources/js/spa/lib/format.ts:8–10` | FORMAT | `formatNumber` has no locale parameter. It reads `document.documentElement.lang` (set by `app/Core/Spa/SpaDocument.php:103`). Works today, but bypasses the provider. | reader | Low |
| `resources/js/spa/components/common/appointments/agendaModel.ts:29`; `resources/js/spa/components/common/canvas/calendar/Calendar.tsx:42` | FORMAT | Same DOM `lang` pattern | reader | Low |
| `resources/js/spa/shells/AdminShell.tsx` | NO_SWITCH | Admin has no switch. By design: admins are forced to `en` (`ApplyLocaleFromCookie.php:33`). | reader | Not a gap |

Also: the shared shell and UI area had no hardcoded text in `shells/`, `components/ui/`, `pages/shared/` or `router.tsx` outside `t()`, except the rows above. (reader)

### 4.7 Admin panel (English only)

- No Filament or Livewire code in the admin React (me).
- `lang/ar/admin.php`: 2,335 of 2,593 values are identical to English. This is the decision to mirror English in `ar`, so it is not a gap. (me)
- Admin formatters are fixed to `en-US`: `resources/js/spa/lib/admin/format.ts:9`, `resources/js/spa/pages/admin/analyticsFormat.ts:8`, `resources/js/spa/pages/admin/Leads.tsx:72`. By design. (me)
- Admin backend messages are English by design (Section 5).

### 4.8 Checked, no issue

- Every literal React key exists in both languages (me).
- `resources/js/spa/lib/dates/format.ts` takes the locale. Its Arabic path uses `intlLocale`, which gives `ar-u-nu-arab`, or `ar-u-nu-latn` for physio. (me)
- The `dev` key group is used only in `_dev` pages (me).
- No physical margin or padding classes (`ml-`, `mr-`, `pl-`, `pr-`) in React code (me: 0 files). Logical `ms-`, `me-`, `ps-`, `pe-` are used in 69 files (me).
- Generated `resources/js/generated/i18n/*.json` is gitignored (`.gitignore:40`) and not tracked (me: 0 files). The source is `lang/*.php`.
- `dir="ltr"` on phones, emails, numbers, URLs and amounts is intentional. (reader)
- Booking chevrons flip with `rtl:rotate-180`. Blog pagination arrows flip. (reader)
- The shared date helper is used by 34 files. (me)

## 5. Table 3: backend messages shown to users

Method: English messages found in `app/Http/Requests`, controllers, services, middleware, notifications, mail and flash messages. Counts are approximate. "Literal" means English text in PHP, so Arabic is impossible without a change. "Key exists" means a translation key exists in `lang/ar`.

Top rows by user impact:

| File:line | Literal or key | English text | Arabic key exists? | Where shown |
|---|---|---|---|---|
| `app/Domains/Booking/Actions/CreateBookingRequestAction.php:617, 621, 625, 631` | literal ×4 | "Pick the patient to book for." · "Enter your patient file number." · "A new patient does not pick an existing file." · "Enter the patient's full name, 2 to 100 letters." | Partly. `booking.errors.file_number` (`lang/ar/booking.php:233`) and `booking.errors.name` (`:234`) exist, but the literal is emitted. | Public booking details step; patient portal |
| `app/Domains/Booking/Actions/CreateBookingRequestAction.php:449, 610` | literal ×2 | "This patient can no longer be booked online. Please contact the clinic." · "Please reload the page and try again." | No | Booking details and review steps |
| `app/Domains/Booking/Actions/CreateBookingRequestAction.php:595` (replaced at `app/Http/Controllers/PublicSite/BookingPublicController.php:588`) | key overwritten by literal | "Please agree to the cancellation policy to continue." | Yes (`lang/ar/booking.php:235`), but the literal overwrites it | Public booking review |
| `app/Domains/Booking/Actions/CreateBookingRequestAction.php:158` | literal | "Add a valid mobile number to your profile to book online." | No | Patient-portal booking |
| `app/Domains/Booking/Actions/CreateBookingRequestAction.php:600, 604` | literal | "Pick a date." · "Pick a time." | No | Not displayed. The controller redirects without errors (`BookingPublicController.php:595–598`). |
| `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:75–82` | literal ×8 | "Enter your full name." · "Full name must be at least 2 characters." · "Enter your phone number." · "Enter a phone number using normal international phone formatting." · "Enter a valid email address, or leave it blank." (+3 length messages) | No. Matching keys exist unused at `lang/ar/marketing.php:385–392`. | Waitlist form, inline 422 errors |
| `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:112` | literal | "This phone number is already on the waiting list." | Yes, unused: `lang/ar/marketing.php:396` | Waitlist phone field |
| `app/Http/Controllers/PublicSite/WaitingListController.php:23` | literal constant | "We could not save your details right now. Please try again in a moment." | Yes, unused: `lang/ar/marketing.php:383` | Failure JSON shown verbatim. It beats the Arabic fallback (`resources/js/site/enhance/home.ts:1424`). |
| `app/Http/Controllers/PublicSite/WaitingListController.php:25` | literal constant | "You are on the waitlist. We will be in touch soon." | Yes, unused: `lang/ar/marketing.php:384` | Success path; mostly not shown |
| `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:92–94` | attribute labels | "full name" · "phone" · "email" | n/a | Generic Laravel messages for rules without a custom message |
| `app/Domains/Patients/Requests/StorePhysioPatientRules.php:149–172` | literal ×17 | "Phone number is required." · "Date of birth must be in the past." · "Please enter a valid email address." · "This email address is already registered." · "Password must be at least 8 characters." | No | Physio add-patient form, 422 |
| `app/Domains/Patients/Requests/RehabilitationRecordRules.php:53–64`; `SurgicalHistoryRecordRules.php:51–62`; `StoreMedicalHistoryRecordRules.php:45–54`; `UpdateMedicalHistoryRecordRules.php:45–54`; `MedicationHistoryRecordRules.php:65–66`; `PatientDocumentRecordRules.php:61–63` | literal ×49 | "Condition is required." · "Surgery name is required." · "Since cannot be in the future." · "End date must be on or after the start date." | No | Physio clinical-history forms, 422 |
| `app/Domains/Sessions/Requests/SessionFormRules.php:126–128, 164–216` | literal ×28 | "Session date is required." · "Duration may not be greater than 480 minutes." · "Please select an exercise." · "Reps cannot exceed 500." | No | Physio session form |
| `app/Domains/Exercises/Requests/ExerciseFormRules.php:165–174`; `app/Domains/Exercises/Services/ExerciseDocumentService.php:33–126`; `app/Domains/Exercises/Services/ExerciseVisibilityService.php:71`; `app/Domains/Exercises/Actions/PinExerciseAction.php:54, 58` | literal ×20 | "Exercise name is required." · "You can only manage attachments for your own custom exercises." · "This exercise is not available in your library." | No | Physio exercise form and library |
| `app/Http/Controllers/Api/Physio/PhysioPatientsController.php:127, 196, 263–264`; `app/Domains/Patients/Support/PatientPracticeSettingGuard.php:13`; `app/Domains/Patients/Support/PatientUniqueConstraint.php:36, 41` | literal | "Select at least one practice setting: Clinic patient or Private patient." · "Could not save pinned order. Refreshing the list." · "This phone number is already registered." | No | Physio add and pin patient. `:263–264` map English strings by exact match, which breaks once those strings are translated. |
| `app/Http/Controllers/Api/Physio/PhysioPatientProfileController.php:146, 151, 165` | literal ×3 | "This patient has already logged in." · "Add a phone number before sending an activation link." | No | Physio patient profile, 422 |
| `app/Domains/Subscriptions/Support/TherapistSubscriptionGuard.php:91` | literal | "Your subscription has expired. Choose a plan to restore access." | No | Therapist 403 JSON and flash |
| `app/Domains/Exports/Support/ExportDownloadUrlEngine.php:35–36` | literal | "This export has expired. Please request a new export." · "This export failed to generate. Please request a new export." | No | Download pages in all four panels (409 and 410) |
| `app/Domains/Exports/Actions/RequestPatientExportAction.php:31–33` (via `app/Http/Controllers/Exports/PatientExportController.php:67` and `app/Http/Controllers/Api/Patient/PatientExportsController.php:55`) | English inside `__()` | "An export is already in progress. Please wait for it to finish before starting another." | The wrapper key exists (`lang/ar/patient.php:266`), but the English is inserted. The `abort(409)` at `PatientExportsController.php:55` has no key. | Patient export request |
| `app/Http/Controllers/Exports/PhysioExportController.php:146, 238–239, 249, 251–252, 262`; `app/Http/Controllers/Exports/AdminExportController.php:139–140, 152–153` | literal flash or 422 | "We'll add a Download notification to your bell menu when it's ready." · "Export already in progress" · "Choose USD or LBP." | No | Physio and admin export toasts |
| `app/Http/Controllers/Whish/WhishCallbackController.php:72, 98` | literal flash | "Payment received. Your plan will activate once Whish confirms (usually a few seconds). Refresh if it is not active yet." · "Payment was not completed. You can try again from the subscription page." | No | Physio subscription page (rendering not checked) |
| `app/Http/Controllers/Api/Physio/PhysioSubscriptionController.php:113, 121, 143, 157`; `app/Domains/Subscriptions/Services/SubscriptionRenewalGate.php:44, 47` | literal, 422 | "Plan changes are unavailable right now." · "No active plan subscription was found." · "Renewal opens on {date}, when your current plan expires." The date is in English format. | No | Physio subscription page |
| `app/Domains/Appointments/Requests/PhysioAppointmentRules.php:91` | literal | "Add a clinic location in Settings > Appointment before booking a clinic appointment." | No | Physio appointment form, 422 |
| `app/Domains/Patients/Requests/SearchPhysioPatientsRules.php:16, 40–42` | literal ×4 | "Enter a phone number, or fill in at least 2 other fields (name, date of birth, or email) to search." · "Enter at least 4 digits of phone number to search." | No | Physio patient search |
| `app/Domains/Finance/Services/TransactionService.php:200, 224`; `app/Domains/Finance/Services/TransactionCategoryService.php:158`; `app/Domains/Finance/Requests/TransactionRules.php:56–59`; `app/Domains/Finance/Requests/TransactionCategoryRules.php:41–42` | literal ×9 | "You do not own this transaction." · "Amount is required." · "Please select a category." · "Please select a type." | No | Physio income statement and categories |
| `app/Domains/Therapists/Support/TherapistPhotoProcessor.php:35, 41, 45, 51`; `app/Domains/Therapists/Requests/TherapistPhotoRules.php:28–30`; `app/Domains/Therapists/Requests/TherapistReminderSettingsRules.php:67` | literal ×8 | "Upload a JPEG, PNG or WebP photo." · "The photo must be 10 MB or smaller." · "Use a valid 24-hour time (HH:MM)." | No | Physio profile photo and reminder settings |
| `app/Domains/Templates/Services/TemplateService.php:187, 262, 281`; `app/Domains/Templates/Requests/SaveCustomTemplateRules.php:42–49`; `app/Http/Controllers/Api/Physio/PhysioTemplateEditorController.php:80, 89, 130`; `app/Http/Controllers/Api/Physio/PhysioTemplateController.php:82` | literal | "Cannot delete system templates." · "Add at least one field." · "This template cannot be edited." · "Choose draft or published." | No | Physio template editor |
| `app/Domains/Notifications/Messages/System/SystemMessageBuilder.php:93–242` (about 23 titles), `:239` | literal titles | "Export Ready" (`:174`) · "Export Failed" (`:190`) · "Referral Gift Granted" (`:242`) · "One of your add-ons expires tomorrow." (`:239`) | No (titles; bodies not checked) | In-app notification bell, therapists and admin |
| `app/Core/Auth/Jobs/DispatchAccountLockoutNotificationJob.php:119` | literal WhatsApp body | "We noticed repeated failed login attempts on your TheraLink account. For your protection, sign-in has been temporarily locked." | No | WhatsApp to the locked account holder |
| `app/Notifications/Auth/Mail/AccountLockedMail.php:22`; `app/Notifications/Auth/Mail/ResetPasswordCodeMail.php:23`; `app/Domains/PatientPortal/Mail/PatientCaseReportMail.php:27, 32`; `app/Domains/Patients/Mail/MonthlyNeglectedCasesReportMail.php:36`; `app/Domains/PublicIntake/Submissions/Mail/ContactFormReceived.php:33–36` | `__()` key, locale forced to `en` | `mail.reset_code.subject`, `mail.case_report.subject` and others | Yes (`lang/ar/mail.php:12, 18, 24, 32, 40`), but the locale is forced to English | Email subjects for every recipient. `PatientCaseReportMail.php:27` is `$this->locale('en')` (me). |
| `app/Domains/Users/Support/PasswordChangeGuard.php:47, 52` | literal ×2 | "Too many password change attempts. Please try again in about a minute." | No | Therapist change-password error |
| `app/Domains/Users/Requests/ChangeOwnPasswordRules.php:47–49` | attribute labels | "current password" · "new password" · "password confirmation" | n/a | Laravel's generic messages in Arabic show English field names |
| `app/Http/Controllers/NotFoundFallbackController.php:37, 45` | literal | "The route %s could not be found." | No | JSON 404 for unknown routes. Low. |

Admin rows (English only by design, not a gap): `app/Domains/CompanyExpenses/Requests/CompanyExpenseRules.php:42–45, 76`; `app/Core/AgenticAi/Requests/CreateCaseAgentBriefLimitRules.php:31–35` and `UpdateCaseAgentBriefLimitRules.php:60–65`; `app/Domains/Users/Requests/StoreAdminUserRules.php:59–69` and `UpdateAdminUserRules.php:65–74`.

Counts per folder (approximate, from the reader; logs, internal exceptions and multi-line throw arguments were not all read):
- `app/Domains/*/Requests`: about 222 literal messages (Patients 79, Subscriptions 33, Sessions 28, Users 21 plus 3 attribute labels, Templates 16, Therapists 11, Exercises 10, PublicIntake 8, Finance 6, CompanyExpenses 5, Injuries 4, Appointments 1). Three `__()` keys.
- `app/Domains/*`, other (throws, constants, flash text): about 239. Subscriptions about 40, Exercises about 25, Notifications about 36 (about 23 are titles), Blog about 25 (admin), Therapists about 19, Injuries about 16, Patients about 14, PublicIntake about 12 (admin), Booking about 12, Users about 10, CompanyExpenses about 7, Exports 6, Sessions 5, Appointments 3, Templates 3, Finance 3, Analytics 2, Settings 1.
- `app/Http`: about 91. Controllers about 79 (Admin about 32, Physio about 24, Auth about 8, Exports about 9, Whish 4, PublicSite 2). Requests 9, plus 3 attribute labels.
- `app/Core`: about 33 (Auth about 15, AgenticAi requests about 11, admin, Analytics 6, Security 1).
- `app/Providers`: 2. `app/Notifications`: no other literal sentences beyond the mail subjects above.
- Total: about 590.

Key facts from the backend review:
- The `custom` validation blocks in `lang/en/validation.php:181–185` and `lang/ar/validation.php:171–175` hold the same placeholder ("attribute-name" › "rule-name" › "custom-message"). There are no real custom messages in either language. (reader)
- No `lang/*.json` exists, so sentence-style `__()` keys and framework messages stay English in Arabic. (reader; Glob found none)
- Registration is disabled (`config/fortify.php:158–159`). Two-factor (`:165`) and email verification (`:162`) are enabled. (reader)
- `bootstrap/app.php:107–125` has no domain-exception renderer. Non-HTTP exception text reaches users only where a controller forwards `getMessage()`, or through `withErrors` or flash. (reader)

## 6. Table 4: emails, PDFs and WhatsApp

Mail and PDFs are React templates, not Blade. Eight Mailable classes extend `app/Core/Mail/ReactMailable.php`, which renders React Email templates. PDFs go through `app/Core/Pdf/PdfRenderer.php` to React print templates. (me for the classes; reader for the rendering path)

| Item | Files | English | Arabic | How it is sourced | Notes |
|---|---|---|---|---|---|
| Booking emails: request, confirmed, cancelled | `resources/js/mail/BookingTherapistMail.tsx`; `app/Domains/Booking/Mail/BookingRequestMail.php`, `BookingConfirmedMail.php`, `BookingCancelledByPatientMail.php` (via `RendersBookingTherapistMail`) | Yes, `lang/en/booking_mail.php` | Yes, `lang/ar/booking_mail.php` | `t('booking_mail.*')` from generated JSON; subject via `__()` | Mail locale set from the booking (`BookingRequestMail.php:46`, `BookingConfirmedMail.php:46`) |
| Contact received | `resources/js/mail/ContactReceivedMail.tsx`; `app/Domains/PublicIntake/Submissions/Mail/ContactFormReceived.php` | Yes, `lang/en/mail.php` | Yes, `lang/ar/mail.php` | `t('mail.*')` | Subject locale forced to `en` (`:33–36`, reader) |
| Monthly neglected cases report | `resources/js/mail/NeglectedReportMail.tsx`; `app/Domains/Patients/Mail/MonthlyNeglectedCasesReportMail.php` | Yes | Yes | `t('mail.*')` | Subject forced to `en` (`:36`, reader) |
| Case report email | `resources/js/mail/CaseReportMail.tsx`; `app/Domains/PatientPortal/Mail/PatientCaseReportMail.php` | Yes | Yes | `t('mail.*')` | **Forced to English** (`:27`, `$this->locale('en')`, me). Arabic patients receive English. |
| Password reset code | `resources/js/mail/AuthMails.tsx` (ResetCodeMail); `app/Notifications/Auth/Mail/ResetPasswordCodeMail.php` | Yes | Yes | `t('mail.*')` | Subject forced to `en` (`:23`, reader) |
| Account locked | `resources/js/mail/AuthMails.tsx` (AccountLockedMail); `app/Notifications/Auth/Mail/AccountLockedMail.php` | Yes | Yes | `t('mail.*')` | Subject forced to `en` (`:22`, reader) |
| Mail chrome | `resources/js/mail/MailLayout.tsx`, `resources/js/mail/parts.tsx` | Yes | Yes | `t('mail.*')` | |
| 9 PDFs | `resources/js/print/*.tsx`: appointments schedule, income statement, patient session report, patient case report, case report, therapist export case report, analytics, exercise program, patient record | Yes, `lang/en/print.php` | Yes, `lang/ar/print.php` | `t('print.*')` via `app/Core/Pdf/PdfRenderer.php` | Three call sites pass `'en'`: `app/Domains/Exercises/Actions/ExportExerciseProgramAction.php:89`, `app/Domains/Appointments/Support/RenderAppointmentsSchedulePdf.php:25`, `app/Domains/Patients/Actions/ExportPatientRecordAction.php:42` (me) |
| WhatsApp reminders: appointment reminder, private reminder | `app/Domains/Automation/Support/WhatsAppTemplateCopy.php` (`BODY_CLINIC`, `BODY_PRIVATE`) | Yes | Yes, in the same literal, bilingual halves | Literal constants, not lang keys | `whatsapp:check-templates` compares them with Meta |
| WhatsApp auto-reply | `lang/en/whatsapp.php`, `lang/ar/whatsapp.php`; `app/Domains/Automation/Actions/HandleInboundWhatsAppMessageAction.php:130–135` | Yes | Yes | `__()` with locale | OK |
| Six other approved WhatsApp templates: subscription expiry, login ready, account locked, account activation, verification code, booking confirmed | `app/Domains/Automation/Enums/WhatsAppTemplate.php` | Not in repo | Not in repo | Text lives in WhatsApp Manager | `verification_code` is English only by design (`app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:137`) |

## 7. Suggested order to close the gaps

Most visible to patients and therapists first:

1. **Sign-in, recovery and activation.** Add a language switch to the auth shell. Translate the 18 `auth_pages` values and the six hardcoded lines in `AuthPages.tsx`, and the `postAuth.ts` fallback. Move the lockout, suspension, session, recovery and Turnstile messages to keys. Decide first whether "Arabic mirrors the English" (`lang/ar/account.php:6–7`) still holds for patients.
2. **Small visible bugs.** `kit.save`. The raw therapist type from the server. "Patient Portal" in the brand line and tab title. The "WhatsApp reminders" nav label. "1 USD =". "Not specified". The English export banner. The consent key that a literal overwrites in the booking review.
3. **Waitlist.** The Arabic keys already exist (`lang/ar/marketing.php:383–396`). Switch the validation messages and the failure literal to those keys. An easy win.
4. **Patient booking messages.** Move the literals in `CreateBookingRequestAction` (about nine lines) to keys. `lang/ar/booking.php:233–235` already has three of them.
5. **Physio daily briefing, plan lock and exercise labels.** Greeting, insights, appointment types, plan-lock copy, timezone labels. Body-area labels need Arabic content, not just keys.
6. **Physio validation messages.** Well over 100 literals across physio-facing request classes (Patients 79, Sessions 28, Exercises, Templates, Finance, Therapists). Move them to keys in both languages. Fix the exact-match mapping in `PhysioPatientsController.php:263–264` first, because it breaks once the text is translated.
7. **RTL.** The back arrow (`EntityHeader.tsx:26`). Template response chevrons (`TemplateResponsesPanel.tsx:73, 88`). The breadcrumb separator (`components/ui/breadcrumb.tsx:79`). The folder tree (`DocumentTree.tsx:62`). Public arrows (`HomeHero.tsx:76`, `Plans.tsx:121, 154`, `WaitingList.tsx:51`, `HomeSections.tsx:49`). `policies.css:417`. Then the low items: dialog and sheet close X, dropdown indicators, timeline, avatar badge.
8. **Language choice follows the account.** On sign-in, seed the `tl_locale` cookie from `users.locale` (`LoginResponse`). A small code change, but it needs a product yes.
9. **Public and patient pages.** Policies aria-label and the "contact form" key. Contact "Loading". The last-updated date. Nav open and close labels, if they are not meant to be deliberate. The exercise share `/e/{token}`, which is fixed to `en`. The appointment link pages, which stack English and Arabic. Switches on the error and 404 pages, if wanted.
10. **Email locale.** Five mails force English. Remove the forced locale, since the keys exist in `ar`. Decide the three PDF call sites.
11. **Product decisions.** Country and nationality names. The WhatsApp preview copy. The typed "DELETE" confirmation. The English 404, which is documented. Latin or Arabic digits per screen. The "Patient Portal" wording.
12. **Cleanup.** The 16 dead routes, after checking external callers. `.merge-play/`. The `filament` style names. The dead `WEEKDAYS` export (`resources/js/spa/pages/physio/settings/types.ts:3–10`, reader). The placeholder `custom.attribute-name` block in both validation files. The English JSON 404 message in `NotFoundFallbackController`.

## 8. Could not determine

- **Runtime.** No page was rendered and no test was run. Severities come from code reading.
- **Dynamic keys.** 128 call sites with `${…}` keys are not verified. Readers spot-checked the booking, marketing, physio and patient families.
- **Physio helper wrappers.** `text()`, `panelText()`, `tr()`, `hp()`, `label()`, `caseLabel()`, `docText()` and most `section()` calls were not exhaustively verified. (physio reader)
- **Server-supplied English.** Whether `sends_at`, status labels, reminder hints, booking labels, group titles and plan-lock copy are English is backend behaviour. Reported only where a fallback shows it.
- **Booking flag.** `BOOKING_ENABLED` was not read, so booking routes are conditional.
- **Framework error page.** Laravel's default page for 4xx codes outside `ErrorPageResponder` (for example 409) was not located.
- **External callers.** Whish return and callback URLs, the Meta webhook subscription, and old emails or bookmarks that point to the dead routes.
- **`/llms.txt` and `/email/verify`.** No internal link. Whether crawlers or users need them is unknown.
- **`/broadcasting/auth`.** Live only with Reverb keys. Not checked.
- **Appointment link copy.** Whether the stacked English and Arabic copy on `/map` and `/contact` is intended.
- **Arabic check.** The "identical to English" test misses partly translated values, where English and Arabic are mixed.
- **Patient CSS.** Only a physical-property grep was run. Site CSS has about 72 physical matches, mostly decorative absolute positions. Not fully triaged. (reader)
- **`users.locale` sync.** Narrow search only. No code path copies it into the cookie.
- **WhatsApp templates.** The text of six approved templates is not in the repo.
- **Exception rendering.** Text reaches users only where a controller forwards `getMessage()`. Not verified for `InjuryService`, `SessionService`, `ExerciseDocumentService` and some `TherapistSubscription` catch blocks. (backend reader)
- **Multi-line throws.** Some multi-line `ValidationException` and throw arguments were not read one by one. (backend reader)

## 9. Method

- Repository: `/home/user/myproject`, branch `work/from-play`, HEAD `ac43b6520`. Working tree clean when checked. Git used read-only (`status`, `ls-files`, `check-ignore`).
- Routes: `docker exec myproject-app-1 php artisan route:list --json` (read-only; allowed by the brief). Output saved to the scratchpad.
- Translation keys: `lang/{en,ar}/*.php` loaded directly, since they are the source of truth (physio parts merged in). Flattened and compared key by key. The "identical to English" check flags values that have no Arabic letters and equal the English value.
- React literal keys: every literal `t()` and `tChoice()` call in `resources/js/spa` and `resources/js/site` (1,036 files, 5,261 distinct keys), checked against both languages.
- Hardcoded strings: a heuristic candidate scan, then reader triage by area with file reads. The candidate lists were noisy and incomplete.
- Not run: `php artisan i18n:export` (it writes generated files), migrations, seeders, `composer install`, `npm install`, tests. No VPS or database access.
- Raw outputs: `/tmp/claude-1000/-home-user-myproject/3a85e7dd-46f5-4a7c-8236-866bb282fb71/scratchpad/` (`lang-flat.json`, `used-keys.txt`, `cand-spa.txt`, `cand-site.txt`, `routes.json`, `routes-nonapi.tsv`). This is the session scratch space and may be cleared.
