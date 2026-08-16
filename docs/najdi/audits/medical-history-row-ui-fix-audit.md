# Medical History Inline Row UI Fix — Audit

Phase 1 read-only recon. **No code changes made.** Await explicit sign-off before Phase 2 implementation.

**Date:** 2026-08-15
**Scope:** Inline add/edit row UI (Chronic Conditions, Allergies, Surgical History, Rehabilitation, Medications) on the physio patient chart's Medical History page.
**Related prior recon:** [physio-medical-history-lazyload-recon-2026-08-03.md](physio-medical-history-lazyload-recon-2026-08-03.md) (same page, different concern — lazy-loading rehab/surgical record lists on tab switch, already implemented; not touched by this task).

---

## 1. File map

One Filament Page backs all five (six, counting Documents) tabs — **not** five separate Livewire components.

| Role | Path | Lines |
|---|---|---|
| Page class | `app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php` | 1648 |
| Medications trait | `app/Filament/Physio/Patients/Concerns/ManagesPatientMedications.php` | — |
| Main Blade view | `resources/views/filament/physio/patients/folders/medical-history.blade.php` | 1145 |
| Medications partial | `resources/views/filament/physio/patients/partials/medications-section.blade.php` | 154 |
| Scoped CSS (page-specific) | `public/css/filament/Physio/Patient/patientMedicalHistory.css` | 130 |
| Shared CSS (all physio pages, incl. `.pcd-btn*` row-action buttons) | `public/css/filament/Physio/Patient/patientCaseDetail.css` | — (loaded globally via `STYLES_AFTER` hook) |
| Design tokens | `public/css/filament/Physio/physio-panel.css` | 1–29 |

Route: `/physio-dashboard/patients/medical-history` (panel `physio-dashboard`, page slug `patients/medical-history`).

Tab → model → Actions:

| Tab | Row markup location | Model | Actions |
|---|---|---|---|
| Chronic Conditions | `medical-history.blade.php:99-234` | `MedicalHistory` (chronic_disease filled) | `CreateMedicalHistoryAction` / `Update…` / `Delete…` |
| Allergies | `medical-history.blade.php:270-405` | `MedicalHistory` (allergies filled) — **same table/model as Chronic**, split by which column is non-null | same as above |
| Rehabilitation | `medical-history.blade.php:445-610` | `PreviousRehabilation` | `CreateRehabilitationAction` / … |
| Surgical History | `medical-history.blade.php:652-813` | `SurgicalHistory` | `CreateSurgicalHistoryAction` / … |
| Medications | `partials/medications-section.blade.php` (`@include`d at `medical-history.blade.php:840`) | `MedicationHistory` | `CreateMedicationAction` / … |

---

## 2. Shared partial vs. duplicated markup — **confirmed duplicated, not shared**

There is **no shared Blade component/partial for the row itself.** Four of the five tabs (Chronic, Allergy, Rehab, Surgical) are hand-copy-pasted `<tr>` blocks inline in one 1145-line Blade file. Medications is split into its own file, but only for organization — its row markup is still independently written, not reused from/by the other four.

Practical effect: **the row markup is not simply "shared" — it has already drifted** across tabs in ways beyond the visual issues you flagged:

- **Chronic / Allergy** (identical to each other): 3 editable fields (name, since date, notes), all wrapped in `.mh-field-stack`, both name and notes get an `<x-ui.char-limit-hint>`.
- **Rehab**: 5 editable fields (condition, treatment type, duration, clinic, notes). Only **condition** and **notes** get a char-limit hint — treatment type/duration/clinic have a `maxlength` attribute and server-side validation but no visible counter.
- **Surgical**: similar shape to Rehab (name, hospital, surgeon, notes) with the same partial-hint-coverage gap.
- **Medications**: no `.mh-field-stack` wrapper at all, no `<x-ui.char-limit-hint>` anywhere, **no Notes/textarea field exists** — the closest field is a plain text input bound to `frequency` with placeholder "Notes / allergies…", which is misleading (see §5).

Busy-state wiring for Save/Cancel also diverges:
- Chronic/Allergy/Rehab/Surgical **edit** rows: Alpine `x-data` (page-level, on the outer `.mh-page` div) with `runWire('updateSubmitting', () => $wire.update())`.
- Chronic/Allergy **add** rows: plain Livewire `wire:loading.attr`/`wire:target` (not the Alpine helper).
- Rehab/Surgical **add** rows: Alpine `runWire('saveSubmitting', ...)`.
- Medications (both add and edit): pure Livewire `wire:loading.attr="disabled"` + `wire:target`, no Alpine involvement.

So even "Save/Cancel button placement" fixes need to be applied to functionally-inconsistent markup, not just visually-inconsistent markup.

**Reusable pieces that already exist and are shared (generic, not row-specific):**
- `<x-ui.char-limit-hint>` — `resources/views/components/ui/char-limit-hint.blade.php`
- `<x-loading.busy-button>` — `resources/views/components/loading/busy-button.blade.php`
- `<x-physio.icon>` — icon glyphs
- Shared CSS class names (`.mh-inp`, `.mh-field-stack`, `.mh-notes`, `.pcd-btn`, `.pcd-row-actions`) — names are shared, but the HTML around them is copy-pasted per tab.

---

## 3. Current CSS relevant to row layout

**Column widths** are set via inline `style="width:...px"` on `<th>` elements in the Blade markup, not in CSS — inconsistent between tabs (Chronic/Allergy use `#`=40px / trailing actions=180px; Rehab/Surgical use the same two but leave middle columns auto-width with no explicit alignment to their headers, which is the "columns don't align" issue you flagged).

**Header style** (`patientMedicalHistory.css:56`):
```css
.mh-table th { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; color: #9CA3AF; padding: 8px 12px; text-align: left; border-bottom: 1px solid #f3f4f6; }
```
All headers are `text-align: left`, including the actions column — but the actions column's buttons are right-aligned (`.pcd-row-actions { justify-content: flex-end }`), so header label and cell content don't align there either.

**Notes textarea** (`patientMedicalHistory.css:65`):
```css
.mh-notes { min-width: 140px; resize: vertical; }
.mh-field-stack { display: grid; gap: 4px; }
```
That's the entire sizing rule — no `height`/`min-height`. The visible size comes only from the HTML `rows="2"` attribute, present on every textarea across Chronic/Allergy/Rehab/Surgical. Confirms your "undersized relative to 2000-char limit" observation — 2 rows (~60-90 chars visible) vs. a 2000-char field.

**Save/Cancel spacing** (from globally-loaded `patientCaseDetail.css`):
```css
.pcd-row-actions { display: inline-flex; align-items: center; justify-content: flex-end; gap: 6px; }
.pcd-btn { border-radius: 8px; border: none; padding: 7px 16px; line-height: 1; }
.pcd-btn--compact { padding: 5px 12px; font-size: 11px; }
```
6px gap between Save/Cancel, no margin separating the button group from the last input field's cell — matches your "tight against the last input field" observation.

**Responsive** (`patientMedicalHistory.css:72-80`) — raw `@media (max-width: 768px)`, no Tailwind utility classes, consistent with project convention:
```css
@media (max-width: 768px) {
  .mh-table-wrap { overflow-x: auto; }
  .mh-table { min-width: 640px; }
  .mh-table--rehab { min-width: 900px; }
  .mh-table--surgical { min-width: 900px; }
}
```

---

## 4. Character limits — confirmed source, no risk of accidental change if left untouched

Verified directly in `app/Domains/Patients/Requests/StoreMedicalHistoryRecordRequest.php:9-13`:
```php
public const NAME_MAX_LENGTH = 500;
public const NOTES_MAX_LENGTH = 2000;
public const TABLE_NOTES_PREVIEW_LENGTH = 80;
```

| Tab | Field | Displayed limit | Constant |
|---|---|---|---|
| Chronic / Allergy | Name | 500 | `StoreMedicalHistoryRecordRequest::NAME_MAX_LENGTH` |
| Chronic / Allergy | Notes | 2000 | `StoreMedicalHistoryRecordRequest::NOTES_MAX_LENGTH` |
| Rehabilitation | Condition | 255 | `PatientMedicalHistory::REHAB_CONDITION_MAX_LENGTH` (page class, L64) |
| Rehabilitation | Notes | 2000 | `PatientMedicalHistory::REHAB_NOTES_MAX_LENGTH` (L72) |
| Surgical History | Name | 255 | `PatientMedicalHistory::SURGICAL_NAME_MAX_LENGTH` (L74) |
| Surgical History | Notes | 2000 | `PatientMedicalHistory::SURGICAL_NOTES_MAX_LENGTH` (L80) |
| Medications | Name / Dosage / Frequency | 255 each | inline `'max:255'` in `ManagesPatientMedications.php`, no named constant |

These are display-only concerns for this task — Phase 2 must not touch any of these constants/rules, only the markup that renders the `# / N` hint and the textarea it sits next to.

---

## 5. Read-mode Notes rendering (outside the edit row) — already inconsistent

| Tab | Truncation | Limit | Mechanism |
|---|---|---|---|
| Chronic / Allergy | `PatientMedicalHistory::formatNotesPreview()` (page class) → `Str::limit($notes, TABLE_NOTES_PREVIEW_LENGTH)` | 80 chars | PHP helper method |
| Rehabilitation | inline `Str::limit($record->notes, 40)` directly in the Blade view | 40 chars | inline in view, bypasses the page's own helper |
| Surgical History | inline `Str::limit($record->notes, 40)` | 40 chars | same as Rehab |
| Medications | hardcoded `—` always rendered | n/a | **no notes/comments field is actually persisted or displayed** for medications |

`.mh-notes-preview` CSS has no `overflow`/`line-clamp` rule — truncation is 100% PHP-side; the only way to see the untruncated value today is the native `title="..."` hover tooltip (not tap-accessible on mobile, no click affordance).

**This means the request's "add expand/collapse for long notes" needs a decision on scope**: today there is no consistent notes-preview behavior to extend — Chronic/Allergy, Rehab/Surgical, and Medications each do something different (80-char helper, 40-char inline, or nothing). Recommend Phase 2 unify read-mode truncation length/mechanism across all four tabs with notes as part of this fix, using the same expand toggle as the edit-mode textarea, rather than only touching the edit-mode textarea and leaving three different read-mode behaviors in place. Flagging for your call at sign-off — this is slightly beyond "redesign the edit row" but leaving it would mean the new expand/collapse pattern doesn't match how notes are already previewed in the table.

---

## 6. Existing expand/collapse pattern found — recommend reusing this one

Found on the **Case Detail** page (same physio patient chart, same `pcd-*` CSS namespace already loaded on Medical History, since `patientCaseDetail.css` is loaded globally on every physio page):

- **Blade**: `resources/views/filament/physio/patients/cases/detail.blade.php:305-366` (trigger) + `resources/views/filament/physio/patients/partials/case-text-preview-modal.blade.php` (the reveal surface)
- **CSS**: `patientCaseDetail.css:1207-1220` — `.pcd-case-block__body--clamp` (single-line ellipsis truncation, `.tm-modal` shell for the popup)
- **Mechanism**: Alpine state on the page's root `x-data` (`caseTextPreviewOpen`, `caseTextPreviewTitle`, `caseTextPreviewBody`) with `openCaseTextPreview(title, body)` / `closeCaseTextPreview()`, triggered by a small eye-icon button next to the truncated text; opens a small modal showing the full value via `x-text`.

**This is a modal, not an inline expand** — it doesn't match your stated preference ("inline expand preferred over a modal, to stay consistent with... inline-edit UI pattern"). It's the closest *existing* precedent in the codebase, but Phase 2 will need to build a genuinely new inline expand/collapse (e.g. `max-height` transition + "Show more"/"Show less" text toggle) rather than reuse this one as-is, since reusing it would mean adding a modal back into a page whose whole design principle is "no full-page edit forms" / stay inline. Suggest keeping the same **naming convention** ("Show more"/"Show less", matching the "Show all (N more)" wording already used in `resources/views/filament/physio/pages/finance/partials/categories-section.blade.php:88-105`) even though that finance pattern reveals rows, not text, so it's not directly copyable either — it's just the existing verbal convention worth matching.

One dead-code pattern was found and should **not** be used as a reference: `resources/views/filament/shared/notification-inbox.blade.php:106-149` has a `toggleExpand($id)` / `.notif-item__message--truncated` pattern with no matching CSS anywhere in the codebase and no other file includes this Blade partial — it appears unwired/orphaned.

**Conclusion: no existing inline (non-modal) expand/collapse component exists in the codebase today.** Phase 2 will need to build one from scratch (Alpine `x-data` per row: a boolean + `max-height`/line-clamp CSS toggle), scoped to `patientMedicalHistory.css`, following the project's existing raw-CSS convention. This is a small addition, not a big lift, but worth being explicit that it's new, not reused.

---

## 7. Design tokens — note two divergences from the PRD reference values in your request

Tokens are centrally defined in `public/css/filament/Physio/physio-panel.css:1-19`:
```css
.fi-panel-physio {
    --physio-primary: #207fbf;
    --physio-border: #e5e7eb;
    --physio-surface: #ffffff;
    --physio-radius-card: 0.875rem;   /* = 14px */
}
```

Two things worth flagging before Phase 2 touches this CSS:

1. **Card radius**: your request cites `12px` as the standard; the actual token is `0.875rem` = **14px**. `patientMedicalHistory.css` currently hardcodes `border-radius: 12px` on `.mh-card`/`.mh-tabs` as a literal number (not `var(--physio-radius-card)`), which matches your `12px` reference but not the token file's actual value. Not asking you to resolve the token/practice mismatch as part of this task — just noting it so Phase 2 doesn't introduce a *third* value by accident. Recommend Phase 2 keep using the existing literal `12px` (matches current visual + your stated reference) rather than switching to `var(--physio-radius-card)` (would visually shift to 14px, out of scope for a row-layout fix).
2. **Input border color**: your request cites `#D1D5DB` for input borders. `.mh-inp` (used by all five tabs' inputs) currently uses `border: 1px solid #e5e7eb` — not `#D1D5DB`. `#D1D5DB` does appear elsewhere in `patientCaseDetail.css` for a few hover/border states, but is not what Medical History inputs use today. Recommend Phase 2 leave `.mh-inp`'s border color as-is (`#e5e7eb`, matching the rest of this page's card border) rather than introducing `#D1D5DB`, since changing it would be a colour change beyond "column alignment / sizing / spacing" and beyond this task's stated scope ("don't introduce new colors" — changing an existing element's color to a *different* existing token elsewhere in the codebase is a gray area worth your explicit call, not an assumption on my part).

Primary color `#207fbf` and surface `#ffffff`/border `#e5e7eb` are used consistently and match your reference exactly — no issue there.

---

## Summary of decisions needed before Phase 2 (sign-off checklist)

1. **Confirmed**: no shared partial exists — Phase 2 will edit 5 separate markup blocks (4 inline in `medical-history.blade.php`, 1 in `medications-section.blade.php`). Per your rules, this means separated commits per tab (or per file), not one shared-partial commit.
2. **Flag for your call**: worth extracting a shared Blade partial/component for the row after this fix (not doing it now, per your instruction) — the markup is >80% identical across 4 of 5 tabs and has already drifted (missing char-limit hints on secondary fields, three different busy-state wiring approaches, three different notes-truncation lengths). A shared partial would prevent re-drift.
3. **Needs your decision**: should read-mode Notes truncation (§5, currently 80/40/none across tabs) also be unified as part of this fix, or left alone and only the edit-mode textarea gets the new expand/collapse? Recommend unifying, since the new inline-expand pattern is most useful exactly where notes are already being clipped.
4. **Needs your decision**: Medications tab has no Notes/textarea field at all today (§2, §5) — the `frequency` input's "Notes / allergies…" placeholder is misleading but there's no long-text field to apply an expand/collapse to. Confirm scope: does "apply the same fixed row design to all five tabs" mean Medications gets the same *column alignment / spacing / Save-Cancel* treatment (yes, clearly in scope) while the Notes-expand feature simply doesn't apply to Medications (no notes field exists), or is adding a notes field to Medications something you want raised separately (out of scope for a UI-only task — would need a migration/model change, flagging only so it's not silently skipped without you knowing why)?
5. **Confirmed**: no existing inline (non-modal) expand/collapse pattern exists to reuse — Phase 2 builds a small new one (Alpine boolean + CSS max-height/line-clamp toggle per row), consistent with the project's existing "Show more/Show less" wording convention.
6. **Confirmed no risk**: character-limit constants (500/2000/255 etc.) are cleanly separated from the row-markup/CSS that will be touched — no chance of accidentally changing a limit while fixing layout.
7. **Recommend leaving alone** (not introducing your PRD's literal `12px`/`#D1D5DB` reference values where they diverge from what's actually in the codebase today) — see §7. Will follow whichever you prefer at sign-off.
