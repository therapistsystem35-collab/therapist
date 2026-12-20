# i18n and RTL audit: Patient portal, auth pages, public booking flow

Lane I18N-PATIENT, overnight run 2026-11-30. Read-only recon plus one pre-approved patch.
Scope: all 6 patient pages plus notifications, the 8 auth pages, the booking flow (14 screens, 6 manage screens), appointment link pages (`/map`, `/contact`) and the exercise share page (`/e/`). Admin (English only) and the public marketing site are out of scope.
Builds on `docs/najdi/audits/react-and-arabic-coverage-audit.md` (2026-11-26). Rows already in that audit are marked "audit". New rows are marked "new".

## How it was checked
- Keys: en and ar key sets from the generated i18n json are identical (0 missing, 0 empty). 640 literal keys used by in-scope code. 41 have an ar value equal to the English value. Most are brand or locale names that must stay Latin. 18 are real untranslated `account.auth_pages.*` values.
- Hard-coded text: static scan of 289 files reachable from the in-scope pages (JSX text, aria-label, placeholder, title, alt, toast calls, any string literal that reads as a sentence). Found 10 sentences (listed below).
- Physical left/right Tailwind classes: token scan of the same files, 0 hits without an `rtl:`/`ltr:` or `dir=` variant (only the login sheet's explicit `[dir=rtl]` rules). Patient CSS files have no physical left/right rules.
- Screenshots: baseline-3 does not exist yet, so crops come from **baseline-2 (pre-brand-blue)**. Layout findings are not colour-sensitive.
- 390 px scan: new script `/home/user/playwright-verify/css-harness/overflow-i18n.mjs` (copy of capture.mjs, replaces the screenshot with a DOM measurement). Run on the **s0 build** through `run-locked.sh capture`, locale ar, width 390, every default and state variant. It records `scrollWidth > clientWidth`, the elements outside the viewport, and every visible Latin-letter text node, aria-label, placeholder, title and alt.
- Crops: `docs/najdi/audits/go-live/i18n-shots/patient/` (git-ignored through `.git/info/exclude`). These are 390 px contact sheets from baseline-2, not per-element crops.

## Result in one paragraph
No horizontal scroll at 390 px in Arabic on any in-scope route: 106 shots (all patient, auth, booking and public states in ar), 0 with `scrollWidth > clientWidth`, no element outside the viewport. Keys are complete. Physical left/right classes: none left. The real gaps are English text in Arabic mode (auth pages, backend-built text, server-supplied labels) and a few chevrons that do not mirror. Only one fix class was pre-approved (reuse existing Arabic). It covers 6 keys, shipped as a patch. Everything else is a proposal.

## Patch (applied in `.worktrees/i18n-patient`, base s0)
| Patch | Files | What |
|---|---|---|
| `locks/overnight/i18n-patient-auth.patch` | `lang/ar/account.php`, generated `resources/js/generated/i18n/ar/account.json` | 6 `account.auth_pages.*` values changed from English to the Arabic that the same English string already has elsewhere in `lang/ar` |

| Key | English | Arabic reused | Existing source |
|---|---|---|---|
| `code` | Code | الرمز | `booking.steps.code` |
| `confirm` | Confirm | تأكيد | `kit.confirm` |
| `confirm_password` | Confirm password | تأكيد كلمة المرور | `physio.settings_security_tab.confirm_password` |
| `continue` | Continue | متابعة | `booking.continue` |
| `log_out` | Log out | تسجيل الخروج | `physio.settings_security_tab.log_out` |
| `password` | Password | كلمة المرور | `account.login_page.password` |

Notes:
- The generated json is git-ignored, so it is in the patch as a plain `diff -u` and was edited by hand. **Rerun `php artisan i18n:export` in the app container after applying the lang change** (it must give the same json).
- Vitest, affected files only (`resources/js/spa/pages/auth`): 2 files, 34 tests passed.
- Visible effect: on `/two-factor-challenge`, `/activate/{token}`, `/user/confirm-password`, `/email/verify` in Arabic, the field labels and buttons turn Arabic. Titles and sentences stay English until the proposals below are approved. That leaves those four screens half Arabic, half English, so approve the proposals together with this patch if possible.

## Issue table by page

Severity: H = a user reads English on an Arabic page, or the layout is wrong. M = visible but narrow. L = minor. "Data" = text that comes from the database and is not copy, listed so nobody files it as a bug.

### Auth pages (`/login`, `/forgot-password`, `/verify-reset-otp`, `/reset-password`, `/two-factor-challenge`, `/activate`, `/user/confirm-password`, `/email/verify`)
Shots: `i18n-shots/patient/auth-2fa-activate-confirm-verify__ar390.png`, `auth-login-forgot-otp-reset__ar390.png`.

| # | Element | Problem | Sev | Fix |
|---|---|---|---|---|
| A1 | 2FA, activate, confirm-password, verify-email screens | Whole screen English in Arabic (title, helper text, buttons). In RTL the trailing full stop of the English sentence jumps to the left edge ("." before "account"). New detail: audit listed the keys but not the broken punctuation. | H | Patch (6 labels) plus proposals P-A1 to P-A14 |
| A2 | `AuthPages.tsx` lines 204, 245, 276, 295, 300, 322 | Hard-coded English sentences (audit) | H | New keys needed. Proposal only |
| A3 | `lib/auth/postAuth.ts:29,35` | Fallback "Something went wrong. Please try again." (audit) | M | New key. Proposal only |
| A4 | Tab title on every auth page and on `/map`, `/contact` | `Login — TheraLink` in English, even on activate or share pages (audit, confirmed at runtime in ar) | M | Server (`SpaController.php:293`) plus a key. Proposal only |
| A5 | `/forgot-password` after a 422 | Banner "The cf-turnstile-response field is invalid." and field error "The input field is invalid." are English (backend validation, new detail: the attribute name `cf-turnstile-response` is shown raw) | H | Backend. Add attribute names `input` and `cf-turnstile-response` to `lang/ar/validation.php` `attributes`. Proposal only |
| A6 | Logo alt "TheraLink Logo" | English alt (audit) | L | Proposal P-A13 |
| A7 | 390 px | No overflow | ok | none |

### Patient home (`/patient-dashboard`)
Shot: `home-notifications-therapist-detail__ar390.png`.

| # | Element | Problem | Sev | Fix |
|---|---|---|---|---|
| H1 | Therapist card, `data-pt=therapist-type` | "Physical Therapist" in English (audit). Also sits at the wrong edge in the card because the text is `dir=auto` | H | Label map by enum value. Proposal P-H1 |
| H2 | Tab title (every patient page) | `… - TheraLink · Patient Portal` has an English suffix, from `PatientShell.tsx:7` (audit) | M | Proposal P-H2 |
| H3 | Guardian notices state | Title and body English (server notification text) | M | Backend. See N1 |

### Notifications (`/patient-dashboard/notifications`)
| # | Element | Problem | Sev | Fix |
|---|---|---|---|---|
| N1 | Row title and body ("Session completed", "Your session on Jul 15, 2026 has been recorded.", "Exercise plan assigned", "Case closed", "Reports access approved", "New therapist on your care team") | English literals built in PHP (`ClinicalMessageBuilder`, `NotifyPatientTherapistLinkedAction.php:32-33` and others). New: the date inside the body is English too ("Jul 15, 2026") while the row date beside it is Arabic ("١٥ يوليو") | H | Backend. Store a key plus parameters, translate on read. Proposal P-N1 |

### Patient profile (`/patient-dashboard/profile`)
| # | Element | Problem | Sev | Fix |
|---|---|---|---|---|
| PR1 | Nationality field and picker (200+ options) | English demonym ("Lebanese", "Afghan"). Stored in English (audit) | M | Product decision. Needs an Arabic list. Proposal P-PR1 |
| PR2 | Phone country picker | English country names (audit) | M | Same |
| PR3 | Date of birth field | Shows `06/15/1992`, a native date input in Latin digits, month first. The browser draws it, so it follows browser locale | L | None in code. Note only |
| PR4 | Email placeholder `you@example.com` | Latin on purpose (documented) | ok | none |

### Therapist detail (`/patient-dashboard/therapist/{id}`)
| # | Element | Problem | Sev | Fix |
|---|---|---|---|---|
| T1 | Subtitle "Physical Therapist" | Same as H1. Aligned to the left edge of an RTL card | H | P-H1 |
| T2 | Case card dates | Arabic-Indic, correct | ok | none |

### Case detail (`/patient-dashboard/case/{id}`)
| # | Element | Problem | Sev | Fix |
|---|---|---|---|---|
| C1 | Case title, exercise names, session notes, equipment names ("Lower Back Rehabilitation", "Cat-Cow Stretch", "Yoga mat") | Data in English. `dir=auto` keeps them readable | Data | Content decision, not code |
| C2 | Pain chart legend (audit) | Legend `align: 'start'` stays left in RTL | L | Audit item, unchanged |
| C3 | `session.exercises.join(', ')` (audit) | ASCII comma in an Arabic page | L | Join with `، ` when locale is ar. Proposal |
| C4 | Back link "العودة إلى حالات العلاج →" | Arrow points right, which is correct for RTL back | ok | none |
| C5 | Sets, reps and duration in the exercises modal (audit) | Latin digits next to Arabic-Indic digits elsewhere | L | Audit item, confirm intent |

### Book appointment (`/patient-dashboard/book-appointment`)
Shot: `book-appointment-time-picked__ar390.png`.

| # | Element | Problem | Sev | Fix |
|---|---|---|---|---|
| B1 | Back link chevron (`EntityHeader.tsx:26`, `BackLink`) | `ChevronLeftIcon` without `mirrored`. In Arabic it points left (forward). Visible at the top of the page (audit, confirmed in the shot) | M | Add `mirrored` to the icon. One prop. Changes the picture, so proposal only. Shared with physio and admin detail pages, which are LTR-safe |
| B2 | Booking row and summary line | "الخميس 26 تشرين الثاني, 2026 10:00 صباحاً": Latin digits, ASCII comma (server label, audit) | L | Server (`LevantineArabicDate`). Confirm intent |
| B3 | Row meta "Physio Demo · Downtown ·" | Trailing "·" lands on the wrong side in RTL | L | Join the parts into one string with explicit direction. Proposal |
| B4 | Zone text "Asia/Beirut · 45 دقيقة" | Mixed, wrapped in `bdi`, reads fine | ok | none |
| B5 | State `cancellable-bookings` shows English rows ("Waiting for the clinic", "Confirmed") | Crafted English fixture in `states-c1.mjs`, not a product bug | n/a | none |

### Shell (all patient pages)
| # | Element | Problem | Sev | Fix |
|---|---|---|---|---|
| S1 | Locale toggle item "English" | Correct (language names stay in their own language) | ok | none |
| S2 | `PatientBreadcrumb.tsx` | Maps the literal `'Patient'` from the server crumb to a key. Works, but it depends on English server text | L | Server should send a key. Note only |
| S3 | `aria-label` on a div with no role (`ProfileThemeSelect`, `CaseDetailPage` 489, 516) (audit) | Name not announced | L | Audit item |

### Booking flow (`/book/{slug}/*`, `/booking/{token}`)
Shots: all 20 screens reviewed in ar at 390.
Result: copy is Arabic everywhere, 0 overflow, chevrons mirror (`rtl:rotate-180`), calendar grid mirrors, times and numbers are Latin by policy (`main.tsx:40`).

| # | Element | Problem | Sev | Fix |
|---|---|---|---|---|
| BK1 | Location name, address, therapist name ("Hamra Clinic", "Dr. Margarete Carter") | Data in English | Data | none |
| BK2 | Summary line "Hamra Clinic ،60 دقيقة" | Comma and duration order reads awkwardly in bidi | L | Wrap the clinic name in `bdi`. Proposal |
| BK3 | Landing page title "احجز مع Dr. Physio Demo" | Latin name inside Arabic title, correct for a name | ok | none |
| BK4 | Footer "© 2026" (`booking.copyright`) | Latin year by booking policy | ok | none |
| BK5 | Audit items still open: `BookingLayout.tsx:136` fallback initial "T", literal ":" and ", " next to translations | L | Audit items |

### Appointment link pages (`/map/{code}`, `/contact/{code}`) and exercise share (`/e/{token}`)
Shot: `public-map-contact-share-cancel__ar390.png`.

| # | Element | Problem | Sev | Fix |
|---|---|---|---|---|
| L1 | `/map`, `/contact` | Each page shows an English card and an Arabic card together ("Your appointment" / "موعدك"; Address, Phone, Call, WhatsApp in English). The page prints both languages by design (audit "confirm intent") | M | Decision for the owner. If bilingual is wanted, keep. If not, show only the active language |
| L2 | Tab title on both | `Login — TheraLink` (see A4) | M | Same as A4 |
| L3 | `/e/{token}` | Chrome is Arabic. Steps are English (data). Document is fixed to `lang="en"` on the server (`SpaController.php:263-265`, audit), so screen readers read the Arabic chrome with the wrong voice | M | Server. Proposal |

## Proposals with Arabic wording (not applied)
Wording follows the terms in `docs/najdi/audits/patient-panel-arabic-strings.md` (therapist = المعالج, account = الحساب, link = الرابط, code = الرمز).

### Auth, new keys or changed values
| ID | Key or location | English | Proposed Arabic |
|---|---|---|---|
| P-A1 | `account.auth_pages.two_factor_authentication` | Two-factor authentication | المصادقة الثنائية |
| P-A2 | `account.auth_pages.recovery_code` | Recovery code | رمز الاسترداد |
| P-A3 | `account.auth_pages.use_an_authentication_code` | Use an authentication code | استخدم رمز المصادقة |
| P-A4 | `account.auth_pages.use_a_recovery_code` | Use a recovery code | استخدم رمز الاسترداد |
| P-A5 | `account.auth_pages.verify_your_email` | Verify your email | تحقق من بريدك الإلكتروني |
| P-A6 | `account.auth_pages.resend_email` | Resend email | إعادة إرسال البريد |
| P-A7 | `account.auth_pages.this_link_has_expired` | This link has expired | انتهت صلاحية هذا الرابط |
| P-A8 | `account.auth_pages.this_link_was_already_used` | This link was already used | تم استخدام هذا الرابط مسبقاً |
| P-A9 | `account.auth_pages.log_in` | Log in | تسجيل الدخول |
| P-A10 | `account.auth_pages.set_up_your_account` | Set up your account | إعداد حسابك |
| P-A11 | `account.auth_pages.activate_account` | Activate account | تفعيل الحساب |
| P-A12 | `account.auth_pages.unable_to_verify_request_please_try_again` | Unable to verify request. Please try again. | تعذّر التحقق من الطلب. يرجى المحاولة مرة أخرى. |
| P-A13 | `account.shell_auth_layout.theralink_logo` (alt) | TheraLink Logo | شعار ثيرالينك |
| P-A14 | New key for `AuthPages.tsx:204` | Enter a recovery code | أدخل رمز الاسترداد |
| P-A15 | New key for `AuthPages.tsx:204` | Enter the code from your authenticator app | أدخل الرمز من تطبيق المصادقة |
| P-A16 | New key for `AuthPages.tsx:245` | Please confirm your password to continue. | يرجى تأكيد كلمة المرور للمتابعة. |
| P-A17 | New key for `AuthPages.tsx:276` | Check your inbox for the verification link. | تحقق من بريدك الوارد للعثور على رابط التحقق. |
| P-A18 | New key for `AuthPages.tsx:295` | Ask your therapist to send a new activation link. | اطلب من معالجك إرسال رابط تفعيل جديد. |
| P-A19 | New key for `AuthPages.tsx:300` | Your account is already set up. | تم إعداد حسابك بالفعل. |
| P-A20 | New key for `AuthPages.tsx:322` | Choose a password to finish activating your account. | اختر كلمة مرور لإكمال تفعيل حسابك. |
| P-A21 | New key for `postAuth.ts:29,35` | Something went wrong. Please try again. | حدث خطأ ما. يرجى المحاولة مرة أخرى. |
| P-A22 | `lang/ar/validation.php` attributes `input`, `cf-turnstile-response` | input, cf-turnstile-response | الإدخال، التحقق الأمني |
| P-A23 | Auth tab title (server) | Login — TheraLink | تسجيل الدخول — ثيرالينك |

### Patient
| ID | Where | English | Proposed Arabic |
|---|---|---|---|
| P-H1 | Therapist type label map (enum `Physical Therapist`) | Physical Therapist | أخصائي علاج طبيعي |
| P-H2 | `PatientShell.tsx:7` brand and tab suffix | TheraLink · Patient Portal | ثيرالينك · بوابة علاجك (the header already reads "بوابة علاجك") |
| P-N1 | Notification titles | Session completed | اكتملت الجلسة |
| | | Exercise plan assigned | تم تعيين خطة تمارين |
| | | Case closed | تم إغلاق الحالة |
| | | Reports access approved | تمت الموافقة على الوصول إلى التقارير |
| | | New therapist on your care team | معالج جديد في فريق رعايتك |
| | Bodies (with `:name`, `:date`, `:case`) | Your session on :date has been recorded. | تم تسجيل جلستك بتاريخ :date. |
| | | Your therapist assigned a new home exercise plan for :case. | عيّن معالجك خطة تمارين منزلية جديدة للحالة :case. |
| | | Your :case case has been marked as closed. | تم وضع علامة «مغلقة» على حالتك :case. |
| | | You approved file sharing with :name. | وافقت على مشاركة الملفات مع :name. |
| | | Dr. :name has been added to your care team. | تمت إضافة د. :name إلى فريق رعايتك. |
| P-PR1 | Nationalities and countries | n/a | Needs an Arabic source list (for example CLDR `ar` region names). Storage stays English, only the label changes |

### Code changes with no new text (visual, so not applied tonight)
| ID | Change |
|---|---|
| X1 | `EntityHeader.tsx:26`: `<Icon icon={ChevronLeftIcon} mirrored />` (B1) |
| X2 | Join exercise names with `، ` in Arabic (C3) |
| X3 | Wrap clinic name in `bdi` in the booking summary line (BK2), and join the row meta in one string (B3) |

## What was already verified and not redone
- 0 missing keys, 0 empty values, en and ar key sets identical (audit, rechecked on the generated json).
- No physical left/right utilities in the in-scope files, no physical left/right CSS in patient, booking or auth CSS (rechecked).
- Date helper uses the active locale (audit). Dates on patient pages render Arabic-Indic in the shots, booking and physio stay Latin by policy.

## Not covered
- Real-browser Arabic rendering of native `<input type=date>`, which follows browser locale.
- Server-side text in mails, PDFs and WhatsApp (separate section of the audit).
- baseline-3 shots: not used. Re-run the 390 px script against baseline-3 fixtures once they exist if brand blue changed any layout.
- Script left in place: `/home/user/playwright-verify/css-harness/overflow-i18n.mjs` (new file, no existing harness file changed). Usage: `../locks/run-locked.sh capture node overflow-i18n.mjs --out <dir> --portal <p> --locale ar --width 390 --build <s0 build> --boot <s0 build>/document.html`. Raw results were in the scratchpad and are summarised above.
