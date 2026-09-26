# Settings Page Layout Recon

Date: 2026-09-12
Scope: Profile tab, CSS/layout only.
Files examined:
- `resources/views/filament/physio/pages/settings.blade.php`
- `public/css/filament/Physio/Pages/settings.css`
- `public/css/filament/Admin/Pages/settings.css` (reference)
- git history for both Physio files (15 commits)


## How we got here

The original layout (commit `bf19fbe4`) used a two-column CSS grid for the Profile tab:

```
.tm-settings-workspace--profile
  grid-template-columns: minmax(0, 1fr)  minmax(17.5rem, 21rem)
  (activated at @container main >= 52rem)

  Left column (tm-settings-main)
    article.tm-settings-card  — Profile form

  Right column (tm-settings-rail, 17.5–21rem)
    article.tm-settings-card  — Currency
    article.tm-settings-card  — Practice time zone
    article.tm-settings-card  — Storage
    article.tm-settings-card  — Devices
```

That sidebar was intentional: Currency, Timezone, Storage, and Devices were all compact "reference" cards that fit naturally in a narrow rail alongside the wider profile form.

This session removed the two-column workspace entirely and replaced it with a single-column flex stack of full-width `tm-settings-sheet` sections. The sidebar cards were folded into two new lower sheets (Practice, Account). The structural intent was sound, but two layout side-effects were introduced.


## Problem 1 — Profile sheet: form fields stretch too wide

The Profile sheet now spans the full panel width (no column constraint). Inside it, the form uses:

- `tm-grid tm-grid--profile-names` — `grid-template-columns: repeat(2, minmax(0, 1fr))` — 4 name fields in 2 columns
- `tm-grid tm-grid--profile-contact` — starts at `1fr`, expands to `repeat(2, minmax(0, 1fr))` at `@container main >= 40rem` — Email + Phone

Both grids use `1fr` columns, so at a wide panel (1000-1400px+) every text input stretches to 500-700px wide. At that width, input boxes look disproportionate and the form area as a whole reads as having dead horizontal space to the right, because inputs that wide feel empty rather than filled.

In the old layout, the profile form sat in a constrained left column, so the same grid always rendered at a sensible width without stretching.

There is a pre-existing precedent in this codebase for capping form width on a wide panel: the Security tab uses `.tm-settings-main--narrow { max-width: 34rem }`. Admin settings uses equal-flex columns so each column is naturally ~50% of the panel width.

The root cause is the absence of a `max-width` on the profile form body now that it sits in a full-width sheet.


## Problem 2 — Practice section: pane save buttons at different vertical positions

The `tm-settings-sheet__split` at `>= 44rem` renders as `repeat(2, minmax(0, 1fr))` — correctly equal-width columns. The column widths are fine.

The visual imbalance is in height, not width:

- Currency pane: pane-head (title + short lede) + one text input + save button. About 5 lines of content.
- Practice time zone pane: pane-head + one select + a long hint paragraph that wraps to 3 lines + save button. About 8 lines of content.

Both panes are `flex-direction: column; gap: 0.65rem` with `align-items: stretch`. The save button in each pane sits directly below its last field with `margin-top: 0.15rem`. Because the timezone pane is taller, its save button sits lower than the Currency save button — the two action rows are at different vertical positions. This makes the pair look uneven.

The `.tm-settings-sheet__actions` rule already uses `justify-content: flex-end` (button right-aligned). The fix is to push the actions to the bottom of each pane with `margin-top: auto` when the pane is inside a `tm-settings-sheet__split`.


## Problem 3 — Profile form section labels changed style

The original `.tm-settings-form-section__label` was styled as a proper uppercase micro-label (`font-size: 0.72rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: var(--physio-muted)`). The current override in `.tm-settings-workspace--profile` changes it to a plain sentence-case label:

```css
.tm-settings-workspace--profile .tm-settings-form-section__label {
    font-size: 0.8125rem;
    font-weight: 600;
    letter-spacing: 0;
    text-transform: none;
    color: var(--physio-text, #0f172a);  /* dark, same as heading */
}
```

This makes the "Personal details" and "Contact information" labels look like sub-headings rather than section separators. It also creates a visual hierarchy clash — the section label and the input labels (`tm-label`) are now almost the same weight and color. This is not a breaking issue, but it reduces visual hierarchy.


## Existing conventions the fix must match

From Admin settings (`public/css/filament/Admin/Pages/settings.css`):
- Cards use `border-radius: 1rem; border: 1px solid #e5e7eb; padding: 1.05rem 1.1rem` — slightly larger padding than the current Physio sheet (`0.9rem 1rem`). Not a blocker, just context.
- Two-column card grid uses `flex: 1 1 0` on each column, so columns are equal-width at `>= 1024px`. No hard `max-width` on the outer grid; width is controlled by the column flex share.
- Within each card, `settings-page__fields` goes 1-col → 2-col at `@media (min-width: 768px)`.
- Admin uses `@media` not `@container` — consistent with the current Physio tab using `@container settings-profile`.

From Physio CSS conventions:
- No Tailwind responsive utilities in panel CSS. Raw `@media` and `@container` only.
- Container query name on the workspace: `container-name: settings-profile` on `.tm-settings-workspace--profile`.
- Physio uses `@container main` for queries that respond to the page content area (`.fi-page-content` is the container-name: main root).

The Contact grid `@container main (min-width: 40rem)` rule is still active and references `main`, not `settings-profile`. That means if the panel's content area is >= 40rem the contact row goes 2-column. At < 40rem it stays 1-column. That behavior is correct and should not be touched.


## Proposed Phase 2 fixes

These are read-only observations. Phase 2 is subject to approval.

**Fix A — Cap the profile form body width**

Add `max-width` to `.tm-settings-sheet__body` when it is inside the profile workspace, to stop form fields from stretching beyond a comfortable reading width. The security tab uses `34rem`; the profile form has 4 name fields in a 2-col grid and 2 contact fields in a 2-col grid, so it needs more room — `42rem` is a reasonable ceiling (roughly 672px). If the panel is narrower the form simply uses 100%.

```css
/* in settings.css, inside the --profile block */
.tm-settings-workspace--profile .tm-settings-sheet__body {
    max-width: 42rem;
}
```

No blade change required.

**Fix B — Push pane save buttons to the bottom of each pane in a split**

When a pane is inside `tm-settings-sheet__split`, the pane is already `flex-direction: column`. Adding `margin-top: auto` to the actions inside that context makes every pane's save button sit at the pane's bottom edge — aligning the two buttons at the same vertical position regardless of content height difference.

```css
.tm-settings-sheet__split .tm-settings-sheet__actions {
    margin-top: auto;
}
```

No blade change required.

**Fix C — Restore section label micro-style (optional)**

Remove the `.tm-settings-workspace--profile .tm-settings-form-section__label` override that flattens the hierarchy, or dial it back to keep `text-transform: none` but restore `color: var(--physio-muted)` so section labels read as secondary markers rather than headings. Not strictly required, but it restores the visual rhythm.

Scope: 3 CSS rule additions only. No HTML, no PHP, no backend, no tests.
