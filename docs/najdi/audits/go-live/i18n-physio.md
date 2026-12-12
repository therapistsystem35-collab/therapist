# Physio panel: English and Arabic coverage (lane I18N-PHYSIO)

Date 2026-11-30. Base `s0` (build `.worktrees/s0/storage/app/css-b0/s0`). Scope: every React page of the Physio panel, in Arabic. Builds on `react-and-arabic-coverage-audit.md` (2026-11-26) and `physio-arabic-parity-*.md`; verified items were not redone.
Note on screenshots: baseline-3 became complete at 02:18, after the probe ran. The crops come from my own probe run on the same s0 build and fixtures, so they are equivalent to baseline-3. Crops: `docs/najdi/audits/go-live/i18n-shots/physio/` (git-ignored).

## 1. Method
- Key diff on generated JSON (`physio`, `kit`, `portal`, `account`, `errors`, `validation`): missing, extra, empty, placeholders, English left in `ar`.
- Literal `t()` key scan over all of `resources/js/spa`: does the key exist.
- Hard-coded text scan (JSX text, aria-label, placeholder, title, alt, toast literals) in `pages/physio`, `components/physio`, `shells/physio`, `components/common`, `shells/shared`.
- Class/CSS scan for physical left/right utilities and CSS, and unmirrored directional icons.
- Runtime probe (new): `css-harness/i18n-physio-probe.mjs` + `i18n-probe-fn.mjs`. All 20 Physio routes and their states, 177 shots, Arabic, 390 and 1440 px, through `run-locked.sh capture`. Records `scrollWidth > clientWidth` with the overflowing elements, visible English text and attributes, unmirrored arrows, Arabic-Indic digits, unisolated phones/emails.
- Visual read of baseline-2 Arabic shots (pre-A2) for dashboard, patients, profile, case, subscription, exercise details.
Limit: fixtures contain real patient and exercise names. Those are user data and were filtered out by hand. Dynamic-key helpers are checked only through what renders.

## 2. Counts
| Category | Count |
|---|---|
| 1. English text on an Arabic page | 12 issues (E1-E12): 9 backend or stored data (frozen), 3 front-end |
| 2. Missing keys in en or ar | 0 (physio 2718 keys in both, 0 missing, 0 extra; all other groups the same). `kit.save` from the old audit is fixed (code now uses `kit.sticky_save_bar.save`) |
| 2b. ar value identical to en | 28 physio, 4 kit, 3 portal. All correct formats, units, brand, file types or placeholders except K1-K2 below |
| 3. Hard-coded text | 3 (H1-H3), all proposals |
| 4. Numbers, dates, phones | 0 wrong direction, 0 Arabic-Indic digits, 0 unisolated phones in 177 shots. 3 format items (F1-F3, server-formatted dates) |
| 5. RTL layout | 2 issues (R1-R2) and 1 bidi issue (B1). 0 pages overflow at 390 px (0 of 177 shots have scrollWidth > clientWidth) |
| 6. Mixed language on one screen | 3 (M1-M3), plus 1 by design |
| Patches applied | 0 |

## 3. Issues by page
| ID | Page / route | Element | Shot | What is wrong | Fix |
|---|---|---|---|---|---|
| E1 | /physio-dashboard | h1 greeting "Welcome back, Dr. Demo" | E-greeting.png | API `data.greeting` is finished English (backend frozen) | Proposal P1 |
| E2 | /physio-dashboard daily briefing popup | greeting, insight, appointment types, "Guest patient" | (not captured, popup state) | Built in PHP (`GetDailyBriefingAction`) | Proposal P1 |
| E3 | /analysis | delta "-1 vs last month", insight sentence "This month: Sunday is your busiest day..." | E-delta.png, E-insight.png | Server text | Proposal P2 |
| E4 | /analysis, /income-statement | period label "Nov 1 – Nov 30, 2026" | E-period.png | `period_label` is formatted on the server in English | Proposal P3 (front-end can format from the period dates if the API sends them) |
| E5 | /subscription?tab=history | duration cells "1 month", "12 months", "14 days" | E-1month.png, E-14days.png | Server labels in `<bdi>`; Arabic plural keys already exist (`physio.subscription.period_months`, `physio.settings_booking_tab.value_days`) | Proposal P4 (move to keys, existing Arabic) |
| E6 | /notifications | titles and bodies ("Export Ready", "New Case Opened", "Sarah Demo booked an appointment on Thu, Nov 26 at 10:00 AM ...", "Your Income statement PDF is ready — download before Nov 16, 2026 09:51 Beirut time") | E-notif-export.png, E-notif-booked.png | Text is stored in English when the notification is created. Newer rows already come in Arabic, older rows stay English | Proposal P5 (store key + params, translate on read) |
| E7 | /settings > Booking | timezone "Asia/Beirut" | E-asia.png | IANA id shown raw | Low. Show the localized city name |
| E8 | /settings > Practice | timezone label "Beirut, Lebanon (GMT+2)" | E-tz.png | English label from server | Low, same as E7 |
| E9 | /settings > Reminders | preview date "Nov 29, 2026" and names "Patient", "Therapist" | E-remdate.png | Preview mirrors the bilingual WhatsApp template on purpose (RemindersPreview.tsx JSDoc). Not a defect | None |
| E10 | /settings > Categories, /income-statement | income categories "Consultation", "Session Fees", "Insurance Reimbursement", "Other Income", "Supplies" | E-category.png | Server seed names (frozen) | Proposal P6 |
| E11 | /exercises, /exercise-details | body-area and muscle labels ("Abs · Waist", "Quadriceps · Knee", "body weight") | (list shots) | No Arabic labels exist; content work | Proposal P7 |
| E12 | /patients/case* | case type "Chronic", body area "Neck" | E-chronic.png | Free text stored in English | Known and accepted (user data) |
| H1 | /exercise-details attachments (`pages/shared/exercises/ExerciseAttachments.tsx:61`) | "IMAGE · 46.15 KB" | E-attach.png | `category.toUpperCase()` of a server word, no key | Use `fileKindLabel()`; `kit.file_type_mark.image` = "صورة" exists. Proposal only |
| H2 | /exercises filters (`PhysioExercisesPage.tsx:53`) | `not_specified: 'Not specified'` default in `NO_CHOICES` | none (only before choices load) | Hard-coded fallback | Use an existing "not specified" key |
| H3 | /settings > Reminders (`RemindersPreview.tsx`) | English template words | E-remdate.png | By design, see E9 | None |
| K1 | /settings > Practice, `physio.settings_practice_tab.n1_usd` | "1 USD =" | | ar equals en | Proposal P8 |
| K2 | /appointments form, `physio.appointments_page.hour_placeholder` / `minute_placeholder` | "HH" / "MM" | | ar equals en | Proposal P8 |
| F1 | /reminders | raw `row.sends_at` | | Server-formatted date, no locale | Low, format in the SPA |
| F2 | /income-statement | amounts via `statementAmount` | | Latin digits, "$", " L.L" by design (physio uses Latin digits) | None |
| F3 | /analysis | `toFixed(1)` percentages | | By design | None |
| R1 | /templates/create > Responses (`pages/physio/TemplateResponsesPanel.tsx:73,88`) | previous/next chevrons | not rendered in fixtures | `ChevronLeftIcon` / `ChevronRightIcon` not mirrored | Add `rtl:rotate-180` or use `Icon mirrored` |
| R2 | shared `components/ui/dropdown-menu.tsx:98,133` | checkbox/radio indicator `left-2` while padding is `ps-8` | not captured | Indicator stays on the left in RTL, text starts on the right | `start-2` instead of `left-2`. Low |
| B1 | /exercises, /exercise-details | exercise name "3/4 Sit-Up" shows as "Sit-Up 3/4" (same for "45° Side Bend") | B-3-4.png | User text starting with digits is reordered in an RTL line | Wrap names in `<bdi>` or `dir="auto"` (`Ltr`-style atom for names). Proposal only |
| M1 | /dashboard, /analysis, /notifications | Arabic UI with English greeting, insight, notification text | E-greeting.png | See E1-E6 | |
| M2 | /patients/profile, /case | Arabic UI with English case titles, diagnosis, body area | | User data | None |
| M3 | /exercises | Arabic UI with English exercise names and "عرض <name>" buttons | | User and seed data | None |

False positives of the probe, checked: pager previous/next chevrons and the Reminders locked "Upgrade" arrow are mirrored with `rtl:rotate-180` (Tailwind v4 uses the `rotate` property, which the probe did not read). The one "unisolated phone" in the patient profile confirm modal is already wrapped in LRI/PDI. The patients create-modal 422 text "The addForm email field is invalid." comes from the harness's fake 422 body, not the backend. Arrow-up-right external-link glyphs are conventional and left unmirrored.

## 4. Proposals with Arabic wording (not applied)
| ID | English | Proposed Arabic |
|---|---|---|
| P1 | Welcome back, Dr. :name. / Welcome back. | أهلاً بعودتك، د. :name. / أهلاً بعودتك. (needs the greeting as a key + name, or the SPA builds it. Existing `shell_physio_shell.hello_dr` is "مرحباً د. :name", a different sentence) |
| P2 | :delta vs last month | :delta مقارنةً بالشهر الماضي. The insight sentences need structured data from the API (trend, weekday, count), then keys |
| P3 | Nov 1 – Nov 30, 2026 | 1 نوفمبر – 30 نوفمبر 2026 (via `intlLocale`, Latin digits) |
| P4 | 1 month / 12 months / 14 days | شهر واحد / 12 شهراً / 14 يوماً (existing plural keys give these) |
| P5 | Export Ready / Export Failed / New Case Opened / Case Closed / New Patient Added / Patient Portal Activated / A booking request expired / A booking request expires soon | التصدير جاهز / فشل التصدير / تم فتح حالة جديدة / تم إغلاق الحالة / تمت إضافة مريض جديد / تم تفعيل بوابة المريض / انتهت صلاحية طلب حجز / طلب حجز على وشك الانتهاء |
| P6 | Consultation / Session Fees / Insurance Reimbursement / Other Income / Supplies | استشارة / رسوم الجلسات / تعويض التأمين / إيرادات أخرى / مستلزمات |
| P7 | Body areas and muscles (Neck, Knee, Shoulder, Quadriceps, Abs, Waist...) | الرقبة، الركبة، الكتف، العضلة الرباعية، عضلات البطن، الخصر. Full list needs a content pass |
| P8 | 1 USD = ; HH ; MM | 1 دولار = ; س ; د |
| P9 | `delete_word` DELETE | Keep. The Arabic sentence already says "اكتب DELETE". Changing it is a product call |

## 5. Patches
None applied. The pre-approved class is "key missing in `lang/ar` whose same English has Arabic elsewhere". There is no such key in the Physio panel. `.worktrees/i18n-physio` is identical to s0, no generated JSON was touched, and `php artisan i18n:export` does not need a rerun for this lane. No `i18n-physio-*.patch` files were written.
Key-present-but-English candidates left alone on purpose:
- `account.auth_pages.*` (Confirm, Confirm password, Continue, Log out, Password, Code have Arabic twins). `lang/ar/account.php` documents the auth screens as mirrored English for now. Changing 6 of 18 would make the login screen mixed. Auth lane.
- `errors.not_found.back_to_home` / `go_back`: the Arabic 404 waits for the user.
- Brand "TheraLink" is Latin on purpose.
- `delete_word`: see P9.

## 6. Already fixed since the 2026-11-26 audit
`kit.save` key (code now uses `kit.sticky_save_bar.save`); nav label "WhatsApp reminders" (mapped by path); mixed digits (0 Arabic-Indic in 177 shots); phone and money isolation; calendar, pager, notification and dashboard chevrons mirrored; no physical Tailwind classes in `pages/physio`, `components/physio`, `shells/physio`; no physical CSS in the physio sheets and FullCalendar skin.

## 7. Re-run
`node i18n-physio-probe.mjs --out <dir> --portal physio --locale ar [--state a,b] --build <build> --boot <build>/document.html`, only through `run-locked.sh capture`. 15 Appointments shots have an unknown API (`GET /api/physio/booking-requests`, a fixture gap, same as baseline-3).
