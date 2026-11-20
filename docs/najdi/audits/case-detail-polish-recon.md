# Case detail polish (pass 2): Phase 1 recon

Date: 2026-11-20. Branch: `work/from-play`. Read-only: no file was changed except this one.

Pass 1 (tabs, sticky header) is still uncommitted in the working tree. Pass 2 builds on it, so the diff you review will contain both passes unless pass 1 is committed first.

`spa/` is short for `resources/js/spa/`. Anything marked *(inferred)* was not measured in a browser.

## 1. The 896px cap

- **Source.** The cap is `CaseColumn` in `spa/components/common/casepage/CaseRead.tsx:66-69` (`max-w-4xl` = 56rem = 896px, start-aligned). I added it in pass 1 as a "reading width".
- **Which tabs use it.** Sessions (`case/CaseSessionsTab.tsx:55, 63`), Assessments (`CaseAssessmentsTab.tsx:44`), Background (`CaseBackgroundTab.tsx:76`) and Files (`CaseFilesTab.tsx:112`). The session panel renders inside the Sessions column, so the exercise table is capped too.
- **Why Overview is wider.** It returns `CaseOverviewGrid` (`CaseRead.tsx:76-85`) directly, with no `CaseColumn`.
  - That grid is `lg:grid-cols-[minmax(0,2fr)_minmax(16rem,1fr)]`, with a 16px gap.
  - Its width comes from the shell: `PhysioShell` `width='wide'`, which is `max-w-content-wide` (96rem).
- **The fix.** Drop the cap from `CaseColumn`, or delete `CaseColumn` and use a plain full-width stack. Assessments can pass `main` and `side` to `CaseOverviewGrid` to get the same 2fr/1fr split as Overview. The brief asks for that split at 1280; the grid switches at 1024 today, so it needs an `xl` variant or a prop.

## 2. Session panel files

Panel: `spa/pages/physio/patients/case/session/`. Shared pieces: `spa/components/common/session/`.

| File | Renders |
|---|---|
| `CaseSessionPanel.tsx` | Wrapper keyed by session id. Loads `useSessionPanel` (GET session). Handles loading, 404 and error. Holds the toolbar and the Edit, Payment, Delete and preview modals. |
| `SessionInfoSection.tsx` | "Session Info": date, duration, payment pill, feedback and notes, each with an eye button. |
| `SessionTreatmentSection.tsx` | "Treatment": EmptyState with an illustration and "Write treatment", or a 6-line clamp with "View full", or the inline editor with Cancel and Save. |
| `SessionExercisesSection.tsx` | "Exercises": Download PDF, Create exercise and Add Exercise; count plus a "Rows" select; RecordTable with 8 columns; inline edit row; remove confirm; numbered pager ("Showing x–y of z"). |
| `SessionTemplatesSection.tsx` | "Assigned Templates": Assign Template, then a table with View or Fill plus Delete on every row. |
| `EditSessionModal`, `AddPaymentModal`, `DeleteSessionModal` (type DELETE), `TextPreviewModal`, `AssignTemplateModal`, `TemplateFillModal`, `AddExerciseModal`, `CreateExerciseModal`, `ExercisePicker`, `ExerciseDoseFields` | The modals and form parts. |
| `useOpenFields.ts`, `sessionFormat.ts`, `useSessionLayout.ts`, `testing.ts` | Field reset and dirty tracking, copy helpers, the three show/hide prefs, test fixtures. |
| `components/common/session/SessionSection.tsx` | `SessionPanelFrame`, `SessionToolbar`, `SessionSection`. The section is collapsible, with an uppercase title, a subtitle, a tinted head per tone and a chevron. This is where the "old look" comes from. |
| `components/common/session/SessionFacts.tsx`, `SessionText.tsx`, `SessionTable.tsx`, `SessionModalParts.tsx`, `PainSlider.tsx` | Facts list, text clamp and editor, exercise table bits, modal intro text, pain slider. |

**Toolbar today:** "Add Payment" is an amber `SoftButton` (`warning`), "Edit Session" is `info`, and "Delete Session" is red (`danger`).

### Endpoints (unchanged in pass 2)

All are relative to `/physio/patients/{p}/cases/{c}/sessions/{s}`:

- Edit session: `PUT` with `sessionEdit_*` (8 fields, including treatment).
- Treatment: `PUT /treatment` with `{sessionTreatmentDraft}`.
- Payment: `POST /payment` with `{paymentForm:{amount, transactionDate}}`.
- Delete session: `DELETE` with `{confirm}`.
- Exercises: `POST /exercises`, `PUT /exercises/{row}` and `DELETE /exercises/{row}`, each with `exerciseForm_*`.
- Templates: `POST /templates`, `GET /templates/{e}`, `PUT /templates/{e}` (`{answers}`) and `DELETE /templates/{e}`.
- Program PDF: `POST /physio-dashboard/exports/exercise-program` with `{patient_id, case_id, session_id}`.

### Parts that report dirty to `useCaseGuard`

- **Report it:** `session-treatment` (inline editor), `session-edit`, `session-payment`, `session-dose-edit` (inline exercise row).
- **Do not:** Add exercise, Assign template, Fill template, Delete, Create exercise. They use the modal's own discard prompt or none.

## 3. RecordTable column sizing

- **Only two width tokens exist** (`RecordTable.tsx:36-41`): `index` is `w-10` (40px), and `doc-actions` is `w-[130px]`. The `records` tone uses `table-fixed`.
- **Why "#7" wraps.** The index column is 40px. With 12px padding on each side, about 16px is left, and "#7" at 13px needs about 20px. The cells have `break-words`, so it breaks into "#" and "7". The header doesn't wrap because it is `whitespace-nowrap`.
- **Why names wrap next to free space.** Under `table-fixed`, every unsized column gets an equal share. At 896px:
  - Assessments has 5 columns of about 179px each.
  - Exercises has 8 columns of about 122px each.
  - The actions column gets the same share as the name, so names wrap while there is spare room in the action cells.
- **Smallest fix that respects the guards.** `ComponentKitGuardTest` forbids `className` and `style` props, but new width values are allowed. Add width tokens, for example `number` (wider than `index`, nowrap), `short` and `actions`. Size every column except the name, so the one unsized column takes the free width.
  - This keeps `table-fixed`, so `MedicalHistoryPage`, which shares the table, is unaffected.
  - New width classes must actually appear in the built CSS. Using them literally in the `.tsx` source is enough for Tailwind to generate them.

## 4. Scrollbar shift and `scrollbar-gutter`

- **Confirmed.** The scroller is `[data-shell-body]` (`shells/shared/AppShell.tsx:181`, `overflow-y-auto`). When a tab doesn't overflow, the scrollbar disappears and the header actions (`ms-auto`) shift by the scrollbar width.
  - The width depends on the OS: classic scrollbars are about 9 to 17px, and overlay scrollbars on macOS and mobile are 0.
  - The app top bar is outside the scroller and does not move.
- **Shell-wide `stable` is not recommended.** `AppShell` is shared by the admin, patient and physio shells. On classic scrollbars every non-scrolling page would get a permanent empty strip, and centred `default`/`wide` bodies would sit off-centre by half a gutter.
  - There is a precedent, `styles/app.css:93`, which sets `stable` on the sidebar content.
- **Recommended: scope it to the case page with CSS only, no new prop:**

  ```css
  [data-shell-body]:has([data-case-sticky-scope]) { scrollbar-gutter: stable; }
  ```

  with `data-case-sticky-scope` added to `CaseStickyScope` (`CasePageParts.tsx`). `:has()` works in every evergreen browser. The alternative is a `bodyGutter` flag in `usePageMeta`, which `AppShell` already reads, but that touches the shell for one page.
- **RTL.** The gutter follows the scrollbar to the left side *(inferred)*.

## 5. Tests that pin the session panel layout

- **`case/session/CaseSessionPanel.test.tsx`.** This is the main one. It pins:
  - the toolbar names "Add Payment", "Edit Session", "Delete Session";
  - section titles "Session Info", "Treatment", "Exercises", "Assigned Templates" and all four subtitles;
  - `aria-expanded` toggles and "Tap to expand";
  - "View full feedback" (eye) and "View full";
  - the treatment empty state text;
  - the Arabic titles;
  - the three show/hide prefs ("Toggle Treatment", etc.).
- **`case/session/SessionExercisesSection.test.tsx`.** It pins:
  - the exact headers `#, Exercise, Sets, Reps, Weight, Duration, Notes, Actions`;
  - the "Showing 1–10 of 12 exercises" pager and the "Rows" select;
  - the "Add Exercise" and "Create exercise" names;
  - the Download PDF confirm.
- **`case/session/SessionTemplatesSection.test.tsx`.** It pins:
  - the headers `Template, Status, Assigned, Last filled, Actions`;
  - "Not yet filled";
  - the counts of Fill, View and Delete buttons (Delete is on unfilled rows too);
  - the closed-case rules.
- **`CaseDetailPage.test.tsx`.** It mocks the panel, so only the page side is pinned:
  - the Sessions table and "Open session #N";
  - "Add session" in the Sessions tab head;
  - the Last session card's labelled fields;
  - panel mount and close, the ordinal fallback, and the guard on tab and session switches.
- **Architecture guards.** None reference session UI files. They still apply to any new page markup: the layout allowlist, the markup ratchet (currently exactly at its ceilings), and no `className` props on kit components.
- `components/common/session/` has no tests of its own.

## 6. Risks and open questions

### Risks

1. **Back button loses a dirty treatment edit today.** The blocker is `unsaved && currentLocation.pathname !== nextLocation.pathname` (`CaseDetailPage.tsx:117`), so a query-only change is not blocked. Back from `?session_id=…` to `?tab=overview`, or between two sessions, drops the edit without a prompt. Brief item A.7 and verification 4 need the blocker to also catch query changes to `tab` and `session_id`.
   - The catch: our own guarded switches (`guard(() => setTab(...))`) would then trigger the blocker a second time after the user has already confirmed.
   - Fix: set a "confirmed" ref before the guarded navigate, or let the blocker skip navigations that `guard` started.
2. **Auto-select at 1280 (A.4).** Writing `session_id` with replace while a guarded switch is pending must not race. Only auto-select when the URL has no `session_id`, the tab is Sessions, and the viewport is at least 1280. Needs a `useMediaQuery('(min-width: 1280px)')`; nothing in the code uses 1280 today.
3. **The sticky list pane (A.2) sits under two sticky layers** (header and tab bar). Its `top` has to be `var(--sticky-header-h) + tab bar height`, and its max height `100dvh` minus the top bar and those layers. The tab bar height isn't published yet; it needs a second CSS variable.
4. **Session assessments reusing the case Assessments rows (B.7).** The data types are identical, but the rules differ: today a session template can be deleted while unfilled, and a case template cannot. The brief says "keep every feature", so I'd share the row component, pass the delete rule in as a prop, and keep the session behaviour.
5. **Show/hide prefs.** Today the three `sessionPanel.*` prefs can hide Treatment, Exercises and Templates, but no UI can change them any more. The redesign is a good moment to drop them, but that removes a feature.
6. **Hiding the pager at 10 rows or fewer (B.6) changes the "Rows" select.** Today a user who picks 25 per page keeps the select. With 10 or fewer exercises there is nothing to page, so hiding both is safe. With more than 10 they stay.
7. **Test churn.** All three session test files pin titles, subtitles, tones and toggles that the redesign removes. The Edit Session label becomes "Edit session" and "Add Exercise" becomes "Add exercise". They will be rewritten, not patched.
8. **Markup ratchet.** It is at its ceiling now. New page markup has to live in kit components, as in pass 1.
9. **Mouse-click focus ring on tabs (E.2).** Trigger classes are already `focus-visible:` only. Radix focuses the trigger in `onMouseDown`, and Chrome then matches `:focus-visible` only when the previous focus was keyboard-visible *(inferred)*. Needs a browser check. If it reproduces, the fix is to stop the programmatic focus from showing a ring after a pointer press, not to remove the ring.

### Open questions

1. **Show/hide prefs (risk 5).** Drop the three session prefs and `useSessionLayout`, or keep honouring them in the new layout?
2. **Session template delete rule (risk 4).** Keep "delete while unfilled" for session templates (today's behaviour), or match the case tab (filled only)?
3. **Card or no card around lists.** Today the Sessions, Assessments and Files tables sit directly in the column with a 12px cell inset, while cards use 16px. Wrap the tables in the same card for one inset value (E.4), or leave them bare?
4. **Below 768, A.5 and F.3 together** mean the session view shows "Back to sessions", previous and next, plus an "Edit session" button and a More menu. Is a two-row header acceptable there, or should previous and next move into the More menu on phones?
5. **Payment pill in the session heading line (B.1).** It uses the payment total from the session request, which is already loaded when the session opens. No new request. Confirm the pill should also show on the list rows. It can't without a per-session fetch; the case payload has no payment field (same limit as pass 1, decision 3). I'll assume list rows have no payment.
