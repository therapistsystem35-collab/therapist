# Case Info Card Redesign — Implementation

## Step 0 findings (current state before editing)

- `resources/views/filament/physio/patients/cases/detail.blade.php` had **three** separate grids
  under Case Info, not one: the read-only view's single `.pcd-case-info-grid` (9 cells, including
  the pain-map thumbnail at the old row 3/cols 3-4), and the edit-mode variant's **two** grids —
  `.pcd-case-info-grid--readonly` (Status/Body area/Severity/Timeline, non-editable) and
  `.pcd-case-info-grid--edit` (Case type/Cause/Diagnosis/Notes, editable inputs). Edit mode never
  rendered the pain-map thumbnail at all, so Step 2 (side panel) only applies to the read-only
  view.
- `.pcd-case-info-field--wide` was `grid-column: span 2` — half-width in the old 4-col grid, not
  full-width. In the old layout Notes and the pain-map thumbnail each took one half of row 3,
  together filling it. This is why the recon described the thumbnail as "row 3, cols 3-4."
- Pain-map thumbnail figures (`pain-map-thumbnail.blade.php` / `painMap.css`) rendered at
  45×60px per view.

## Step 1 — Grid restructure

- `.pcd-case-info-grid` desktop breakpoint (`@media (min-width: 768px)`) changed from
  `repeat(4, minmax(0,1fr))` to `repeat(3, minmax(0,1fr))`. Mobile default (`repeat(2,...)`)
  unchanged.
- Read-only view: Timeline's standalone cell removed from row 1; its markup now renders inside
  a new `.pcd-case-info-field--stacked` cell alongside Diagnosis (Diagnosis block, then Timeline
  block, stacked vertically with `gap: 10px`). Row 1 = Status/Body area/Severity, Row 2 =
  Case type/Cause/Diagnosis+Timeline.
- Edit mode: Timeline moved out of `.pcd-case-info-grid--readonly` (now just
  Status/Body area/Severity, 3 cells) into `.pcd-case-info-grid--edit`, stacked below the
  Diagnosis textarea in the same `--stacked` cell (still rendered as read-only text — there's no
  timeline-editing UI, so this is a relocation only).
- `.pcd-case-info-field--wide` changed from `grid-column: span 2` to `grid-column: 1 / -1` —
  Notes now genuinely spans the full row's column count (mobile or desktop) instead of relying on
  a sibling field to fill the other half. Verified this class has no other consumers in the repo.
- Breakpoint decision: kept the existing `768px` breakpoint rather than introducing a new one —
  it already separated "phone" from "tablet/desktop" for this card, and reusing it means the
  side-panel collapse (Step 2) stays in sync with the grid's column-count change.

## Step 2 — Pain map side panel

- New wrapper `.pcd-case-info-layout` (flex) added around the grid + pain-map panel in the
  read-only view only (edit mode has no thumbnail). Mobile-first: `flex-direction: column` by
  default (panel stacks below the grid, full width, separated by a `border-top`); at
  `min-width: 768px`, `flex-direction: row` (grid `flex: 1; min-width: 0` on the left, panel
  fixed `width: 150px; flex-shrink: 0` on the right, separated by a `border-left` + `20px`
  padding instead of the top border).
- Panel markup: `.pcd-pain-map-panel` wraps a new static label (`.pcd-pain-map-panel__label`,
  "Pain map", styled like the existing `.pcd-info-k` convention) above the existing
  `pain-map-thumbnail` partial — the partial itself, its click behavior
  (`wire:click="openPainMapModal"`), and its own empty/populated caption ("Pain map" /
  "Not yet assessed" below the figures) are unchanged.
- Figure size bumped from 45×60px to **46×84px** per view in `painMap.css`
  (`.pcd-pain-map-thumb__figure`) — noticeably larger, still fits comfortably in the 150px panel
  width (2 figures × 46px + 8px gap = 100px).

## Step 3 — Tests

- Confirmed no existing test asserts on `.pcd-case-info-grid` markup, field count/order, or CSS
  classes (`PainMapTest.php` only exercises Livewire component behavior via `openPainMapModal` /
  `savePainMap` / `clearPainMapPoints`, no HTML/class assertions). No test changes were needed.

## Test results

Full suite, Docker PHP 8.4 container (`php artisan test`), run twice:

- Run 1: **2724 passed, 3 skipped** (14880 assertions), 317.39s
- Run 2: **2724 passed, 3 skipped** (14880 assertions), 322.49s

Counts match exactly across both runs. No failures.

## Files changed

- `resources/views/filament/physio/patients/cases/detail.blade.php`
- `public/css/filament/Physio/Patient/patientCaseDetail.css`
- `public/css/filament/Physio/Patient/painMap.css`
