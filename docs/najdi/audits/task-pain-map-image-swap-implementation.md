# Pain Map Image Swap — Implementation

Replaces the hand-drawn SVG body outline with `public/Images/pain_image.png` (combined
front/back chart). Points use percentage-based coordinates (`x`/`y` as 0–1 fractions of the
image bounding box) with absolutely-positioned marker dots.

## Step 0 decision

**Combined image confirmed.** `pain_image.png` is a single asset with anterior and posterior
figures side-by-side (391×346 px — see Problem 2 below). The `view` column on
`injury_pain_points` was **dropped** via migration
`2026_07_31_000002_drop_view_from_injury_pain_points_table.php`.

## Files touched (initial swap)

### Schema
- `database/migrations/2026_07_31_000002_drop_view_from_injury_pain_points_table.php`

### Domain layer
- `app/Domains/Injuries/DTO/SavePainMapData.php` — point shape `{x, y, severity}` only
- `app/Domains/Injuries/Models/PainPoint.php` — removed `view` from fillable
- `app/Domains/Injuries/Services/PainMapService.php` — dropped `view` enum validation
- `app/Domains/Injuries/Repositories/PainPointRepository.php` — insert without `view`
- `app/Domains/Injuries/Interface/Repositories/IPainPointRepository.php` — updated docblock
- `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` — `addPoint(float $x, float $y, string $severity)`

### UI
- **Deleted** `resources/views/filament/physio/patients/partials/pain-map-figure.blade.php`
- `resources/views/filament/physio/patients/partials/pain-map-modal.blade.php` — image overlay editor
- `resources/views/filament/physio/patients/partials/pain-map-thumbnail.blade.php` — image overlay thumbnail
- `public/css/filament/Physio/Patient/painMap.css` — marker dots + image overlay layout
- `resources/views/filament/physio/patients/cases/detail.blade.php` — pain map panel moved to standalone right-side card (`pcd-case-info-row`)
- `public/css/filament/Physio/Patient/patientCaseDetail.css` — row layout for case info + pain map panel

### Tests (initial)
- Updated: `PainMapServiceTest`, `PainPointRepositoryTest`, `SavePainMapActionTest`, `PainMapTest`, `ClosedCaseMutationGuardTest`

---

## Follow-up fix — click handler + image resolution (2026-07-31)

### Problem 1 — click handler (root cause confirmed)

**Not** the reference-file `e.target !== img` bug — our implementation already used
`event.target.closest('.pcd-pain-map-editor__canvas')` and never gated on `e.target === img`.

**Actual root cause:** the modal dialog carries `wire:click.stop`, which calls
`stopPropagation()` during the bubble phase. The pain-map `@script` registered its click
delegate on `document` in the **bubble** phase (default). Clicks inside the modal never
reached that listener, so `$wire.call('addPoint', …)` never ran and the count stayed at
"0 points marked".

**Fix applied:**
- Register the delegate in the **capture** phase: `document.addEventListener('click', handler, true)`
  so it runs before `wire:click.stop` can suppress bubbling.
- Gate on `#pain-map-overlay` container (`closest`), not on the `<img>` element as `e.target`.
- Compute coordinates from `#pain-map-image` `getBoundingClientRect()` regardless of which
  child registered as the target (image and marker layer both have `pointer-events: none`).
- Reject out-of-bounds clicks (`x`/`y` outside 0–1) instead of clamping.
- Call `$wire.call('addPoint', x, y, currentSeverity)` explicitly.

**Files changed:** `pain-map-modal.blade.php`

**Verification:** feature test confirms `addPoint` → `savePainMap` → DB persist → thumbnail +
modal reload with matching `--pm-left`/`--pm-top` coordinates.

### Problem 2 — image resolution

**Actual file dimensions:** `391 × 346` px (PNG, 8-bit RGBA).

The editor displays the image at up to **480 px** wide (`max-width: 480px` in `painMap.css`;
modal dialog max-width 720 px). On a 2× retina screen that implies a comfortable source width
of **~960–1440 px** for a sharp render. At 391 px source, the browser upscales ~1.2× at 1× DPR
and ~2.4× at 2× DPR — softness is expected; CSS/JS cannot recover detail that is not in the
source pixels.

**No unintended downscale-then-upscale in code:** the `<img>` has no conflicting `width`/`height`
attributes; CSS is `width: 100%; height: auto;` only. No build step touches this asset.

**Action needed:** replace `public/Images/pain_image.png` with a **≥1200 px wide** (ideally
1200–1600 px) version of the same chart. Code change alone cannot fix this.

---

## Tests added (follow-up)

- `tests/Unit/Views/PainMapClickHandlerTest.php` (3) — capture-phase script invariants, CSS
  `pointer-events: none` on image/markers, propagation simulation proving bubble listeners fail
  when `wire:click.stop` fires.
- `tests/Feature/Filament/Physio/PainMapTest.php` (+2) — production markup wiring inside
  `wire:click.stop` dialog; full addPoint → save → reload round trip with coordinate assertions.

### Full suite (Docker PHP 8.4, `docker compose exec -T app php artisan test --colors=never`)

| Run | Passed | Failed | Skipped | Assertions |
|-----|--------|--------|---------|------------|
| Before follow-up fix | 2724 | 0 | 3 | 14877 |
| After follow-up run 1 | **2729** | **0** | **3** | **14915** |
| After follow-up run 2 | **2729** | **0** | **3** | **14915** |

Identical counts both post-fix runs (+5 tests net: 3 unit + 2 feature).

---

## Undo button (2026-07-31)

Adds an "Undo" control that removes only the most-recently-added in-memory point (no save until
"Save" is clicked, same as today).

### Implementation

- **`PatientCaseDetail::undoLastPoint()`** — closed-case guard via `assertCaseOpenForMutation()`,
  `array_pop()` on `$painMapPoints`, no-op when empty (no error), dispatches `pain-map-undo` on
  success (mirrors `clearPainMapPoints` → `pain-map-cleared`; `addPoint` does not dispatch).
- **`pain-map-modal.blade.php`** — "Undo" ghost button in the actions row, placed **before**
  "Clear all" and "Save" (`Undo | Clear all | Save`). Text label only (matches sibling buttons;
  no icon — smallest diff).
- **JS** — `$wire.on('pain-map-undo', …)` removes the last `.pcd-pain-map-marker` from the
  `#pain-map-overlay` marker layer (canvas is `wire:ignore`, so client-side sync is required).
- **Point counter** — already bound to `count($painMapPoints)` in the modal actions row (outside
  `wire:ignore`); updates automatically on Livewire re-render after `undoLastPoint`.

### Decisions

| Decision | Choice |
|----------|--------|
| Button placement | Actions row, left of "Clear all" |
| Empty-state UX | **No-op guard** in PHP (button stays enabled; no error on empty undo) — smaller diff than a disabled state |

### Tests added

- `PainMapTest` (+3): undo removes last of three points; empty undo is no-op; closed-case guard.

### Full suite (Docker PHP 8.4)

| Run | Passed | Failed | Skipped | Assertions |
|-----|--------|--------|---------|------------|
| Before undo | 2729 | 0 | 3 | 14915 |
| After undo run 1 | **2732** | **0** | **3** | **14923** |
| After undo run 2 | **2732** | **0** | **3** | **14923** |

Identical counts both runs (+3 tests net).
