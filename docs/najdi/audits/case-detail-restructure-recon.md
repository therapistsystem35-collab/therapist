# Case detail restructure: Phase 1 recon

Date: 2026-11-19. Branch: `work/from-play`. Read-only: no file was changed except this one.

Route: `/physio-dashboard/patients/case?patient_id=…&case_id=…[&session_id=…]`

Paths are relative to the repo root. `spa/` is short for `resources/js/spa/`. Anything marked *(inferred)* was not read directly or not run in a browser.

## Summary: what does not match the brief

Seven assumptions in the brief do not match the code. Each needs a decision before Phase 2 (see section 10).

| # | Brief assumes | Code has |
|---|---|---|
| 1 | A right side slide-over is "already used for new cases" | New case is a centered `FormModal` dialog, full screen below 1024px. A right-side `Drawer` exists but no case form uses it. |
| 2 | An existing documents list to move into the Files tab | No documents list UI exists for a case. Only the upload modal exists. List, delete and download API hooks exist with no consumer. |
| 3 | Session rows can show payment badge and status | The case payload gives each session only id, date, duration, pain before, pain after and ordinal. Payment is only in the per-session request. |
| 4 | "Existing color coding" for pain before and after | None. Session chips show plain text ("45 min · Pain 6→3"). No pain colour helper exists. |
| 5 | A session opens a session detail route | There is no separate route. The session opens as an inline panel on the same page through `?session_id=`. |
| 6 | A case timeline toggle may exist | It does not. The nearest thing is the "Page layout" modal (show or hide pain progression and referral). |
| 7 | English and Arabic both work today | Physio panel documents are served with `<html dir="ltr">` hard-coded on the server, and nothing on the client changes it. Arabic layout direction is unverified. |

Also: the two bars in the brief (patient tabs, anchor nav) only render below 1024px. At 1024px and up neither shows.

## 1. Stack and files

**React SPA only.** Laravel serves the shell; React Router renders the page.

- Server route: `routes/panels.php:94` (`$page('/patients/case', …)`), prefix `physio-dashboard` at `:27`, handled by `app/Http/Controllers/Spa/SpaController.php:36-58`.
- Client route: `spa/router.tsx:155`, lazy `CaseDetailPage`, nested under `PhysioShell` (`:132-134`).
- The case is identified by query string (`CaseDetailPage.tsx:87-91`): `patient_id`, `case_id`, `session_id`, plus a one-shot `action=upload|assign` that is stripped after load (`:112-121`). Ids are encrypted and re-encrypted on every response.

### Page and children (`spa/pages/physio/patients/`)

| File | Role |
|---|---|
| `CaseDetailPage.tsx` (440 lines) | Page. Owns modal state, mutations, header, gear menu, anchor nav, unsaved guard. |
| `case/CaseInfoSection.tsx` | Case info card `#case-info-section`: facts grid, notes, discharge, pain map thumbnail. |
| `case/CaseReferralSection.tsx` | "Referral & Assessment" card `#case-referral-assessment`: reason for referral, activities, assigned templates. |
| `case/CaseSessionsSection.tsx` | Sessions card `#patient-case-sessions`: pain chart, session chips, selected session panel. |
| `case/CaseEditModals.tsx` | Edit case, notes, discharge, referral, activities, close case. |
| `case/NewSessionModal.tsx` | Add session form. |
| `case/PainMapModal.tsx` | Pain map editor. |
| `case/UploadDocModal.tsx` | Upload document, then a success confirm. |
| `case/CaseTemplateModals.tsx` | Assign template, fill or view template (SurveyJS), remove template. |
| `case/CaseConfirms.tsx` | Delete case confirm (type DELETE). |
| `case/CaseBriefModal.tsx`, `CaseBriefExtras.tsx` | AI case brief (Brief / Diff / History). |
| `case/CaseTextPreviewModal.tsx` | Read-only text preview opened by the eye buttons. |
| `case/CaseLayoutModal.tsx`, `case/caseLayoutPrefs.ts` | "Page layout" switches, stored in localStorage. |
| `case/caseForms.ts`, `case/caseUnsaved.ts`, `case/useFieldsDirty.ts` | Form defaults, unsaved-changes provider and guard, dirty detection. |
| `case/session/*` | Selected session panel: `CaseSessionPanel`, `SessionInfoSection`, `SessionTreatmentSection`, `SessionExercisesSection`, `SessionTemplatesSection`, and their modals. |
| `PatientRecordNav.tsx` | Patient tab bar (Overview / History / Intake / Visits). Shared with four other patient pages. |
| `CaseDocumentsPage.tsx`, `PatientSessionPage.tsx` | Legacy URLs that redirect to the case page. |

### Shared components used (`spa/components/common/`)

`casepage/CasePageParts.tsx` (`CaseHeader`, `CaseClosedNotice`, `CaseAnchorNav`), `casepage/CaseInfo.tsx` (card, fact and block primitives, `PainMapThumbButton`), `casepage/SessionCarousel.tsx`, `casepage/PainProgressionCard.tsx`, `canvas/pain-map/*`, `CollapsibleCard.tsx`, `Breadcrumb`, `Button`, `SoftButton`, `DropdownMenu`, `modal/FormModal.tsx`, `modal/ConfirmModal.tsx`, `EmptyState`, `Tabs`, `session/SessionSection.tsx`.

### Hooks and API

- `spa/lib/api/physio/cases.ts`: `useCaseDetail` (`:195`) and every case mutation.
- `spa/lib/api/physio/caseSession.ts`: `useSessionPanel` (`:135`) and session mutations.
- `spa/lib/hooks/useFormModal.ts`, `spa/lib/api/mutation.ts`, `spa/lib/api/queryKeys.ts:154-163`.
- Backend, for reference only: `routes/api.php:378-413`, `PhysioCaseDetailController`, `PhysioCaseSessionController`, `PhysioCaseDocumentsController`, `PhysioAssignedTemplateController`, `app/Http/Resources/Physio/Cases/CaseDetailResource.php`.

### Styles

No page stylesheet. Everything is Tailwind utilities in the TSX. Entry sheet is `spa/styles/physio.css`; tokens are in `spa/styles/tokens.css`; chart colours in `spa/styles/chart-palette.css`; pain map canvas in `canvas/pain-map/painMap.css`.

### Translations

Source of truth is PHP: `lang/en/physio.php` and `lang/ar/physio.php`. `npm run i18n:build` compiles them to `resources/js/generated/i18n/{en,ar}/*.json` (git-ignored).

| Namespace | en line | ar line |
|---|---|---|
| `physio.patients_case_detail_page` | 741-976 | 742-977 |
| `physio.patients_patient_record_nav` | 1362 | 1363 |
| `physio.case_export` | 1801 | 1802 |
| `physio.case_toasts` | 1834 | 1835 |
| `physio.case_session_panel` | 2019 | 2020 |
| `physio.patients_case_documents_page` (upload categories) | not located | not located |
| `kit.*` (`discard`, `keep_editing`, `close`, `show_more`, `show_less`) | `lang/en/kit.php` | `lang/ar/kit.php` |

New strings (tab names, empty states, "3 fields empty", summaries) must be added to both PHP files. Those are language files, not backend logic, but they are PHP: confirm that is acceptable under hard rule 1 (question 9).

## 2. The other stack

- The Filament version is not in this checkout: no `app/Filament`, no `app/Livewire`, no `resources/views`, no Filament in `composer.json`.
- It exists on `main` (checked with `git cat-file`): `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` and `resources/views/filament/physio/patients/cases/detail.blade.php`. The same two anchors are defined there (`detail.blade.php:877-878, 925, 1177`).
- Nothing is shared between the stacks in this checkout, so this change cannot affect the Filament page. `main` was not touched.

## 3. Sections on the page today

Render order from `CaseDetailPage.tsx:277-437`. All data comes from one request, `GET /api/physio/patients/{p}/cases/{c}` (`useCaseDetail`), unless stated. All endpoints below are under `/api/physio/patients/{p}/cases/{c}`.

| # | Section | Component | Data | Actions |
|---|---|---|---|---|
| 0 | Breadcrumb: Patients / patient / case | `Breadcrumb`, `CaseDetailPage.tsx:195-205` | `links.profile`, `patient_name`, `title` | Links. Already matches A.1. |
| 1 | Patient tab bar | `PatientRecordNav`, `:281-287`, `compactOnly` (hidden at 1024px and up) | `patient_id` | Route links to profile, medical history, subjective info, appointments. |
| 2 | Closed case notice | `CaseClosedNotice`, `:288-294` | `closed` | None. |
| 3 | Header | `CaseHeader`, `:296-312`. Already `max-lg:sticky top-0 z-[21]`. | `title` | Add session, Upload doc, Case brief (when `brief_enabled`), gear menu. See the table below. |
| 4 | Anchor nav | `CaseAnchorNav`, `:314-322`, `lg:hidden` | none | Overview and Sessions are `<a href="#…">`. Templates flips a layout pref and scrolls. Files navigates to the legacy documents URL. |
| 5 | Case info card | `CaseInfoSection.tsx:34-127` | `injury_type`, `cause`, `diagnose`, `assessment_completed`, `status_label`, `severity_label`, `body_area`, `injury_date_label`, `end_date_label`, `notes`, `discharge_summary`, `pain_points`, `closed` | Notes pencil → `PUT /notes`. Discharge pencil → `PUT /discharge`. Two eye buttons → text preview. Pain map thumbnail → editor → `PUT /pain-map`. Pencils are hidden on a closed case. |
| 6 | Referral & Assessment card | `CaseReferralSection.tsx:51-173`, shown when the `showReferral` pref is on (default on) | `referral`, `referral_form`, `activities`, `activities_form`, `assessments`, `assignable_templates` | Referral pencil → `PUT /referral`. Activities pencil → `PUT /activities`. Two eye buttons. Assign template → `POST /templates`. Row Fill or View → `GET` then `PUT /templates/{entry}`. Row Delete → `DELETE /templates/{entry}`. |
| 7 | Discharge summary card | inline `CollapsibleCard`, `:361-372`, only when closed and non-empty | `discharge_summary` | Collapse only. |
| 8 | Sessions card | `CaseSessionsSection.tsx:16-93` | `sessions[]` (`id`, `date`, `date_label`, `duration`, `pain_before`, `pain_after`, `case_ordinal`), `pain_progression` | "New Session" → same modal as Add session. |
| 8a | Pain progression chart | `PainProgressionCard.tsx:123-163`, shown when the `showPainProgression` pref is on | `pain_progression.points`, `hasChart` | None. |
| 8b | Session chips | `SessionCarousel.tsx` | `sessions[]` | Prev and next scroll buttons (hidden below 640px). Chip click sets `?session_id=` through the unsaved guard. |
| 8c | Selected session panel | `case/session/CaseSessionPanel.tsx`, only when `session_id` is set | `GET /sessions/{s}` (`useSessionPanel`) | Add payment, edit session, delete session, treatment editor (inline), exercises, session templates. |
| 9 | Documents | Not on this page. | | |

### Header and gear menu today (`CaseDetailPage.tsx`)

| Action | Where | Endpoint | Shown when |
|---|---|---|---|
| Add session | header `:299-302` | `POST /sessions` | case open |
| Upload doc | header `:303-305` | `POST /documents` (multipart) | case open |
| Case brief | header `:306-308` | `GET` and `POST /brief` | `brief_enabled` |
| Templates | gear `:249` | none (scroll) | always |
| Documents | gear `:250-252` | navigation | always |
| Page layout | gear `:253` | none (localStorage) | always |
| Edit Case | gear `:255` | `PUT /info` | case open |
| Export case report | gear `:256-262` | `POST /physio-dashboard/exports/case-report` | always |
| Reopen case | gear `:263-265` | `POST /reopen`, no confirm | case closed |
| Close case | gear `:266` | `POST /close` | case open |
| Delete case | gear `:268-273` | `DELETE` with `{confirm:"DELETE"}` | case open |

### Data loading

- TanStack React Query, one `QueryClient`, no `staleTime` override (default 0, *inferred*).
- On mount: one request (case detail). A second request only when `session_id` is set.
- Every case and session mutation invalidates the `['physio','cases']` prefix, so the detail query refetches after each save.
- Tabs as local state on one mounted page will not refetch anything on switch, which satisfies B.6. Leaving the page and returning refetches.

## 4. Templates and Files today

**Templates** is not a modal. The gear item and the anchor nav item force the Referral & Assessment card open and scroll to it. The assigned templates are a block inside that card (`CaseReferralSection.tsx:149-169`).

- Row data (`CaseTemplateEntryRows.php:23-28`): `id`, `name`, `filled`, `assigned_at_label`, `filled_at_label`. Everything the Assessments tab needs is already in the payload.
- "Not yet filled" appears twice per row: the badge at `CaseReferralSection.tsx:162` and the meta line at `:163`.
- Actions: unfilled and open case → Fill. Filled → View, plus Delete when the case is open. An unfilled template cannot be deleted today. On a closed case an unfilled row has no action.

**Files** leads nowhere today.

- Gear "Documents" and anchor "Files" go to `/physio-dashboard/patients/case-documents?…`.
- `CaseDocumentsPage.tsx:7-26` redirects back to the case page with `&section=files`.
- `CaseDetailPage` never reads `section`. The user lands on the same page with no files list. The comment at `CaseDocumentsPage.tsx:5` describes a Files tab that was never built.
- Only upload exists: `UploadDocModal` (`caseUploadFile`, `caseUploadCategory`). Its success confirm offers a link to the same dead redirect.
- `useCaseDocuments`, `useDeleteCaseDocument` and `useCaseDocumentUrl` (`cases.ts:239, 437, 453`) and their endpoints (`GET /documents`, `DELETE`, download URL) exist with no UI consumer.
- A files browser kit exists (`components/common/FilesBrowser`, `FilePreviewPanel`, `DocumentTree`), used by the patient profile `DocumentsModal.tsx`. It reads patient-level endpoints, not the case ones.

## 5. Sessions

- A session does not have its own route. Clicking a chip sets `?session_id=` and `CaseSessionPanel` renders inside the sessions card. `patients/session` (`PatientSessionPage.tsx`) only redirects here.
- The open chip is matched by case ordinal, not id, because ids are re-encrypted per response (`CaseDetailPage.tsx:108`). Known issue F1 in `patient-flow-parity-status.md:123`.
- "Add session" (header) and "New Session" (sessions card, `CaseSessionsSection.tsx:53-55`) are the same thing: same handler, same `NewSessionModal`, same `POST /sessions`. Only label and placement differ. On save, the new session is selected.
- No case timeline toggle exists. "Timeline" is a read-only fact (start date to end date) in the info grid.

## 6. Forms, endpoints and payloads (baseline for Phase 2 verification)

Every form uses `useFormModal` in a `FormModal` dialog. Server validation is inline `$request->validate()` with rule classes; there are no FormRequest classes.

| Form | Component | Method and endpoint | Payload fields |
|---|---|---|---|
| Notes | `CaseEditModals.tsx:36-45` | `PUT /notes` | `caseFieldEdit_notes` |
| Discharge summary | `CaseEditModals.tsx:48-57` | `PUT /discharge` | `caseFieldEdit_discharge_summary` |
| Reason for referral | `CaseEditModals.tsx:157-206` | `PUT /referral` | `caseReferralEdit_reffered_by`, `_referred_date`, `_note`, `_pmh`, `_family_history`, `_general_health_status`, `_referral_medication`, `_diagnosis` |
| Activities | `CaseEditModals.tsx:208-245` | `PUT /activities` | `caseActivitiesEdit_activities_personal`, `_work`, `_leisure`, `_devices` |
| Case details | `CaseEditModals.tsx:65-155` | `PUT /info` | `caseEdit_diagnose`, `_injury_type`, `_cause`, `_status`, `_severity`, `_body_area`, `_notes`, `_discharge_summary` |
| Pain map | `PainMapModal.tsx:16-63` | `PUT /pain-map` | `points: [{x, y, severity}]` |
| Assign template | `CaseTemplateModals.tsx:28-96` | `POST /templates` | `template_id` |
| Fill template | `CaseTemplateModals.tsx:98-167` | `PUT /templates/{entry}` | `answers: {field_{id}: value}` |
| Add session | `NewSessionModal.tsx:19-80` | `POST /sessions` | `sessionForm_date`, `_duration`, `_pain_before`, `_pain_after`, `_progression`, `_notes`, `_feedback` |
| Upload document | `UploadDocModal.tsx:22-119` | `POST /documents` (multipart) | `caseUploadFile`, `caseUploadCategory` |
| Close case | `CaseEditModals.tsx:295-326` | `POST /close` | `closeCaseForm_end_date` |
| Delete case | `CaseConfirms.tsx:9-45` | `DELETE` (case) | `confirm` |

Notes for the brief:

- Background tab fields that exist beyond the brief's list: referral has **Referred date**; activities has **Work** and **Leisure**.
- Closing a case sends only the end date. It does not write the discharge summary. Discharge is written by its own modal or by Edit case, and both pencils are hidden once the case is closed.
- The eye buttons: notes and discharge (`CaseInfoSection.tsx:100, 111`), referral and activities (`CaseReferralSection.tsx:109-113, 132-136`), all opening `CaseTextPreviewModal`. The session panel has its own two (`SessionInfoSection.tsx:44, 51`) plus a "View full" link in the treatment section.

### Unsaved changes warning today

Two separate mechanisms:

1. **Page guard** (`CaseDetailPage.tsx:151-163`, `case/caseUnsaved.ts`). Fires on leaving the route (`useBlocker`, pathname change only), closing the tab (`beforeunload`), and switching session (`useCaseGuard`). Only four session-panel parts report dirty to it: add payment, edit session, exercise dose edit, and the inline treatment editor.
2. **Modal discard prompt** (`FormModal.tsx:185-204, 345-352`). Fires when a dirty dialog is closed by Esc, outside click or the close button. Used by every form in the table above. It does not fire on route change.

Consequence for tabs: a tab switch changes only the query string, so `useBlocker` will not see it. Tab switching must go through `useCaseGuard`, the same way session switching does. While a modal form is open the tab bar is behind the overlay, so a dirty modal cannot be tab-switched away from; the realistic dirty-switch case is the inline treatment editor on the Sessions tab.

## 7. Reusable components

| Need | Exists | Notes |
|---|---|---|
| Tabs | `components/common/Tabs.tsx:34-95` over Radix (`components/ui/tabs.tsx`) | Controlled. Radix gives `tablist`, `tab`, `aria-selected`, `tabpanel`, arrow keys, and unmounts inactive panels. `appearance="record"` passes `dir` for RTL arrow keys; the default appearance does not. No URL sync anywhere in the kit: that is new code. |
| Slide-over | `components/common/Drawer.tsx:25-80` (Radix Sheet) | Right or bottom, sizes md/lg/xl, `footer` slot, full width below 640px. The right side is physical (`right-0 border-l` in `ui/sheet.tsx:65-66`), so it will not flip in RTL *(inferred)*. No built-in dirty prompt. Used by appointments, admin dashboard, global popups. |
| Modal | `modal/FormModal.tsx` | Has the discard prompt, `mobileFullScreen` (below 1024px) and a sticky mobile footer. All case forms use it today. |
| Confirm | `modal/ConfirmModal.tsx` | Variants confirm, danger, alert, celebration. |
| More menu | `DropdownMenu.tsx` | Already used for the gear menu, `appearance="physio"`, has a `label` prop and a danger tone. |
| Table to cards | `RecordTable.tsx` | Rows become bordered cards below 1024px. Also `Table.tsx`, `DataTable.tsx` (cards below 768px). |
| Card | `Card.tsx`, `CollapsibleCard.tsx`, `casepage/CaseInfo.tsx` | |
| Badge | `Badge.tsx` (tones, text always present), `StatusDot.tsx` | |
| Payment badge | `Pill.tsx:92-115` `PaymentPill` | Takes `paid: boolean`. Used in the session panel. |
| Pain colours | Not found | Only chart tokens `--chart-pain-before/after` and case severity tokens `--severity-mild/moderate/severe`. |
| Breadcrumb | `Breadcrumb.tsx` | Already on the page. |
| Empty state | `EmptyState.tsx` | Has an `action` slot. |
| Show more | `RecordTable.tsx:364-405` `RecordNotes` | Two-line clamp with a toggle and `kit.show_more` / `kit.show_less`. No generic four-line clamp; `Text` clamps to 3, `ClampedText` to 6. |
| Buttons | `Button.tsx`, `SoftButton.tsx` | Size `record` already gives 44px minimum height below 1024px. |
| Icons | lucide-react 1.67.0 through `components/common/icons` | `Icon` has `label` and `mirrored` (RTL flip). |
| Chart | `casepage/PainProgressionCard.tsx`, Chart.js 4.4.1 | Width follows the container. Height is fixed at 232px. |

## 8. Breakpoints, shell and sticky offsets

- Tailwind 4.1.11, CSS-first, no config file. Default breakpoints: sm 640, md 768, lg 1024, xl 1280. JS hooks: `useIsMobile` (below 768) and `useMediaQuery`.
- **Scroll container** is `[data-shell-body]` (`shells/shared/AppShell.tsx:181`), an inner `overflow-y-auto` div. The window does not scroll.
- **Top bar** (`AppShell.tsx:158-177`) is a flex sibling above the scroll container, not sticky or fixed. So the sticky offset for the case header is `top-0`; no top bar height needs to be added.
- The scroll container has inner padding `px-page-gutter py-4`. A `top-0` sticky header will sit flush at the top while content scrolls behind the 16px padding band, so the header needs an opaque background that covers that band (the current `CaseHeader` already deals with this below 1024px).
- **Sidebar**: 15rem wide (3rem as an icon rail), fixed, `z-10`, outside the scroll container. Becomes a sheet below 768px. On the right side in RTL.
- **Mobile bottom nav** (`shells/shared/MobileNav.tsx:62`): fixed, `z-30`, below 768px. The scroll container reserves `pb-16` (64px) for it. Dialogs and sheets are `z-50`, above it, so a sheet footer is not covered by the nav.
- Existing z-index use is ad hoc: page sticky headers `z-[21]`, sidebar 10, rail 20, mobile nav 30, overlays 50.
- Page width: physio uses `max-w-content-wide` (96rem).

### RTL

- The app uses a custom i18n provider. `useLocale()` returns `dir = rtl` when the locale is `ar`.
- `SpaController.php:50` sends `dir: 'ltr'` for every panel document, and no client code sets `<html dir>` for panels (the only `documentElement` write is the theme attribute). So with an Arabic locale, React context says rtl while the document stays ltr; Tailwind logical utilities (`ms-`, `ps-`, `start-`) follow the document and would not flip *(inferred, not run in a browser)*.
- Panel locale is the app locale (`APP_LOCALE`). No per-user language switch was found.
- The case page files contain no directional utilities at all, physical or logical, so nothing there is wrong today; it is simply untested in Arabic.

## 9. Links to the anchors, and into the page

**The anchors** `#case-info-section` and `#patient-case-sessions`:

- Defined at `CaseInfoSection.tsx:58` and `CaseSessionsSection.tsx:47`.
- Linked only from the page's own anchor nav (`CaseDetailPage.tsx:317-318`).
- No other reference in PHP, tests, CSS or scripts. No redirect uses them. No test asserts them.
- Old bookmarks from the Filament page are the only realistic source of these hashes.

**Links into the page** (all use `patient_id` + `case_id`; none use a hash):

- `app/Http/Resources/Physio/PatientProfile/PatientProfileCaseResource.php:52`
- `app/Http/Resources/Physio/Shell/DailyBriefingResource.php:41-46`
- `spa/pages/physio/DashboardPage.tsx:68`
- `spa/pages/physio/patients/PatientSessionPage.tsx:26` (adds `session_id`)
- `spa/pages/physio/patients/CaseDocumentsPage.tsx:17-26` (adds `section=files`, optional `action`)
- `CaseDetailResource.php:127` builds `links.documents` (the legacy documents URL). It is backend, so it stays; the frontend can stop using it.

## 10. Tests

**Pest** (API level only; nothing requests the page URL, so a layout change should not affect any of these):

`tests/Feature/Api/PhysioCaseSessionTemplateTest.php`, `PhysioCaseReferralTest.php`, `PhysioCaseDocumentsTest.php`, `PhysioCaseParityTest.php`, `PhysioAssignedTemplatesTest.php`, `PhysioSessionExercisesTest.php`, `PhysioPatientProfileTest.php`, `tests/Feature/Domains/ClosedCaseMutationGuardTest.php`, `tests/Unit/Domains/Injuries/Services/PainMapServiceTest.php`, `tests/Unit/Domains/Injuries/Actions/UpdateCaseActionTest.php`. There is no `tests/Browser` in this checkout.

**Vitest** (will break):

- `spa/pages/physio/patients/CaseDetailPage.test.tsx` pins the current layout. Examples: the "Case sections" nav with links Overview and Sessions and buttons Templates and Files (`:142-149`); an assertion that there are **no** tabs named Main, Assessments or Files (`:145`); gear item texts (`:185, 197`); "New Session" buttons and dialog title (`:531, 547, 637, 670`); the `/^Sessions/` collapsible toggle (`:527, 845`); "Referral & Assessment" (`:359`); layout pref keys in localStorage (`:833-838`).
- Also affected or adjacent: `CaseDocumentsPage.test.tsx` (asserts the `section=files` redirect), `components/common/casepage/CasePage.test.tsx`, `PatientRecordNav.test.tsx`, `case/caseUnsaved.test.tsx`, the `case/session/*.test.tsx` files.
- These run under `npm run test:spa`. CI (`.github/workflows/tests.yml`) runs `tsc`, `oxlint`, the build, the budget check, `test:renderer` and Pest; it does not appear to run `test:spa` *(grep only)*.

**Scripts**: `tmp/run-screenshots.mjs:99-113` clicks `button:has-text("New Session")` and `"Upload doc"`.

**Build**: `npm run build` = `i18n:build && tokens:build && vite build && vite build --ssr && prerender`. Lint: `npm run lint` (oxlint). Typecheck: `npx tsc --noEmit -p tsconfig.json`.

## 11. Risks

1. **The vitest file for this page must be largely rewritten.** The brief's verification lists the build and Pest only. Leaving `CaseDetailPage.test.tsx` as is means a red `test:spa`.
2. **Session list columns.** Payment and status cannot be shown per row without either a backend field (forbidden) or one extra request per session (slow on long cases).
3. **RTL.** If the document really stays `dir="ltr"` in Arabic, the Arabic screenshots will show an ltr layout with Arabic text, and the fix sits in a PHP controller.
4. **Drawer in RTL.** The right-side sheet is physically right. In Arabic it should open from the left; fixing that touches a shared kit primitive used by three other screens.
5. **Moving forms from `FormModal` to `Drawer`** loses the built-in discard prompt and the mobile full-screen with sticky footer, both of which `FormModal` already has and the brief requires. They would have to be rebuilt in or around `Drawer`.
6. **Page layout prefs.** `showPainProgression` and `showReferral` stop making sense once the chart is the Overview headline and referral is its own tab. Hard rule 4 says keep every feature; hard rule 7 says remove dead code.
7. **Encrypted ids change per response**, so "Open session" links and the last-session card must select by the id from the current payload, and highlight by ordinal, as today.
8. **Sticky header height on mobile.** Breadcrumb + title + meta line + tab bar must stay under one third of a 390px-wide screen's height (I.10). The meta line wraps, so this needs measuring, and may force the breadcrumb or meta line to scroll away below 768px.
9. **Discharge on an open case.** C.7 wants discharge reachable from the Close case flow. The close endpoint takes only the end date. Chaining it would mean two requests from one form, or a prompt after closing; and after closing, the discharge edit is hidden today and the server appears to reject writes on closed cases *(inferred)*.
10. **Unfilled templates cannot be deleted today.** E.2 lists "Fill, or View and Delete", which matches; noting it so it is not read as a bug.
11. **Chart height is fixed at 232px.** Fine at 390px wide, but at 200% zoom the axis labels may crowd; needs a visual check.

## 12. Open questions

1. **Edit container (H.3).** No slide-over is used for new cases. Options: (a) keep `FormModal` for all edits, which already goes full screen with a sticky footer on small screens and has the discard prompt; (b) move the section edits to `Drawer` and rebuild those behaviours there. Which do you want? I recommend (a) for less risk, or (b) only for notes, discharge, referral and activities.
2. **Files tab (G).** There is no list to move. May I build it from the existing unused hooks (`GET /documents`, delete, download URL) with the existing files kit? This is frontend only and uses existing endpoints, but it is new UI, not a move.
3. **Session payment and status columns (D.2, C.5).** Options: (a) drop both columns from the list and show payment only on the Last session card and the open session panel (one existing request); (b) fetch every session's detail to fill the columns; (c) allow adding two fields to `CaseDetailResource`. Which? Also: what is session "status"? I found no status field on a session.
4. **Pain colour coding (D.2).** None exists. Plain text "6 → 3", or reuse the chart's before/after tokens, or the severity tokens?
5. **Session detail (D.3).** Sessions open inline through `?session_id=`. Proposed: `?tab=sessions&session_id=…` shows the panel under the list (list stays visible), and a URL with `session_id` but no `tab` opens the Sessions tab. OK?
6. **Case brief button.** Not mentioned in the brief. Proposed: move it into the More menu. OK?
7. **Page layout modal and prefs.** Remove them (and the session-panel layout stays as is), or keep "Page layout" in the More menu? If kept, what should hiding "pain progression" or "referral" do under tabs?
8. **Arabic.** May I check the Arabic rendering in a browser first and report, before deciding how to handle `dir`? If the document does stay ltr, is setting `dir` on the page wrapper from `useLocale()` acceptable, given the controller is off limits?
9. **Translation files.** New labels go in `lang/en/physio.php` and `lang/ar/physio.php`. Confirm these PHP language files are in scope. Dead keys (for example `new_session`) get removed in the same pass.
10. **Vitest.** Should I rewrite `CaseDetailPage.test.tsx` and the adjacent tests to match the new layout, and run `test:spa`? Your standing preference is no tests unless asked, and the brief asks only for the build and Pest.
11. **Session panel internals.** H.4 removes eye buttons "on every tab". Does that include the two eye buttons and "View full" link inside the open session panel, or is the session panel out of scope for this pass?
12. **Legacy `case-documents` redirect.** Proposed: point it at `?tab=files` (and `action=upload` keeps opening the upload form), and have the upload success confirm switch to the Files tab. OK?
13. **Discharge and Close case (C.7).** Proposed: keep close as is (end date only), add a "Discharge summary" item to the More menu on open cases, and show the card on Overview when the case is closed or the summary has content. OK, or do you want the close form to also carry the summary (two requests)?
14. **Closed cases.** Today Edit case and Delete case are hidden on a closed case, and Reopen has no confirm. I will keep exactly that unless you say otherwise.

## 13. Separate task: panel shell `dir` (found in Phase 2, not fixed here)

Checked in Chromium on 2026-11-20 against the rebuilt SPA with the locale set to Arabic and the document exactly as the server sends it today:

- `<html dir>` stays `ltr`. `SpaController.php:50` hard-codes `dir: 'ltr'` for every panel document, and no client code sets it.
- React context still reports `rtl`. The pieces that read `useLocale()` flip: the sidebar moves to the right, and the case tab list gets `dir="rtl"` from Radix, so its first tab sits at the right edge.
- Everything driven by CSS direction does not flip: the page title is left-aligned with `direction: ltr`, logical utilities (`ms-`, `ps-`, `start-`) resolve as left-to-right, and the case header puts its actions on the right.
- Result: a mixed layout, RTL sidebar and tabs inside an LTR page. This affects every physio and admin panel page in Arabic, not only the case page.

The case page is written with logical properties only, so it renders correctly once `<html dir="rtl">` is set. Its Arabic screenshots were taken with `dir="rtl"` forced on `<html>`.

Proposed fix (needs a backend change, so out of scope here): pass the locale direction into `SpaDocumentData` in `SpaController.php` (for example `dir: app()->getLocale() === 'ar' ? 'rtl' : 'ltr'`) and include `dir` in the panel `spaConfig()` so `I18nProvider` and the document agree. Then recheck `components/ui/sheet.tsx` (`right-0 border-l`, physical) and the `record` tabs appearance in Arabic.
