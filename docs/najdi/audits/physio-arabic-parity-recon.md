# Physio panel Arabic parity: recon

Written 2026-11-21 on `work/from-play`. Read-only findings that drove the implementation. Companion files: `physio-arabic-parity-strings.md` (every new or changed Arabic string), `physio-arabic-parity-scan.md` (Arabic text scan), screenshots in `physio-arabic-parity-screens/` (git-ignored).

## 1. Why English showed in Arabic

| Cause | Count / where |
|---|---|
| Key exists, `ar` value equal to the English value | 627 of 2,515 physio keys (analytics 240, exercises 109, patients 73, appointments 71, shell 67, templates 55, settings 5, cases 6, health 1) |
| Key missing in `ar` | 0 |
| `ar`-only keys | 0 |
| Generated JSON stale | 0 at start (rebuilt after each change) |
| Hard coded in a component | about 15 places (AM/PM, "Name or phone…", relationship options, theme labels, "Today", `${days} days`, toast region name, date picker trigger) |
| Finished English text from the API | sidebar and mobile nav labels, dashboard greeting, notification titles and previews, analytics key insight and trend text, income categories, portal badge label, system template names |

## 2. Number, date and time formatting (source of mixed digits)

- `translator.ts` converted every numeric placeholder to Arabic-Indic digits in `ar`.
- `lib/dates/format.ts` pinned `ar-u-nu-arab`; `agendaModel`, `periodLabel`, FullCalendar header used bare `ar` (digits depend on the engine); `toLocaleString()` calls had no locale; `statementAmount` printed English month names by hand; `DatePicker` used date-fns with no locale.
- Result: Arabic-Indic from the translator and pinned helpers, Latin from bare calls and raw server labels, in the same screen.
- `ar-LB-u-nu-latn` prints "تشرين الثاني" and "1.234,5", which contradicts the month-name and money rules. `ar-u-nu-latn` prints "21 نوفمبر 2026", "1,234.5", "6:31 م".

## 3. Bidi

- Phones: only the Patient profile `tel:` link and appointment detail used `dir="ltr"`. The Patients table, mobile cards, search hits, activation sentence and the Add patient dialog did not.
- Money: `+${row.amount}` string concatenation on the income table, no isolation.
- Settings profile email input inherited `rtl`.

## 4. Top bar and document title

Each page calls `usePageMeta`. Pages with `header: 'panel'` (profile, case, subjective, health profile, chain) and the 404 show the backend panel label "Physio".

## 5. API-sourced text

| Text | Stable code from the API | Verdict |
|---|---|---|
| Sidebar, mobile nav, groups | path per item; groups have none | fixable in SPA (map by path / constant label) |
| Case status, severity, assessment, gender, practice setting | yes | already mapped |
| Appointment type and status | `typeClass`, status value | fixable in SPA |
| Exercise level | code | fixable in SPA |
| Template editor status, field types | code / value | fixable in SPA |
| Portal badge | `portal_variant` | fixable in SPA |
| Body area, case type | free text stored in English | user data |
| Exercise names, muscles, template names | user or seed data | user data |
| Dashboard greeting, notification text, key insight, trend text, lead-time buckets, income categories, timezone note | finished English | needs backend change |

## 6. Tests that pin formats

`DashboardPage.test.tsx`, `PatientProfilePage.test.tsx`, `AppointmentsChainPage.test.tsx`, `DocumentsModal.test.tsx`, `CaseSessionPanel.test.tsx`, `PatientBookingModal.test.tsx`, `caseText.test.ts`, `lib/dates/format.test.ts`, `translator.test.ts` pin Arabic-Indic digits for the default (non-physio) numbering and stay valid.
