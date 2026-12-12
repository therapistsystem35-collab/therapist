# CSS → Tailwind, batch 6: Booking (`styles/booking-public.css`)

Branch `work/from-play`, 2026-11-28/29. Nothing committed. Scope: `styles/booking-public.css` → Tailwind in `pages/booking`,
`shells/booking`, `shells/BookingLayout.tsx`, `lib/booking`, and the two booking-only `components/common/Booking*.tsx`.

## Cascade note

`booking-public.css` was already layered (`@layer base` and `@layer components`), so every utility already beat it. The trap is the
other way round. An unvariant utility at a call site (for example `w-full`) used to beat all of a `tlb-*` rule's variants on that
property (`sm:`, `:hover`, `:active`). Once those variants become utilities they sort after the call site's plain class and would win.
I checked every call site for that: tailwind-merge drops the same-variant duplicates, and where a call-site utility overrode a
hover/state colour (the error-summary link's `text-tl-text`, the consent row's `border-tl-danger`), the state classes are overridden
explicitly (`hover:text-tl-text`) or left out (`bookingChoiceClass(…, invalid)`).

## Result

| | before | after |
|---|---:|---|
| `booking-public.css` styling rules (ceiling) | 171 | **23** |
| `booking-public.css` hex (ceiling) | 14 | **2** |
| `booking-public.css` lines | 1,359 | 331 |
| `booking-*.css`, raw / gzip | 289,798 / 43,465 B | 308,117 / 46,077 B (see note) |

"Before" is `storage/app/css-b0/step2` (the batch-0 scoping build, before my edits); "after" is `storage/app/css-b0/b56-4`. The
booking sheet scans the same sources as the auth and public sheets, so the after figure also holds batch 5 and the other agents'
batches 2-4 kit/token work. It is not the batch-6 delta alone.

Screenshot diff, b56-4 against the locked baseline, `--subset`: **booking 168/168 identical**, 0 different, 0 size mismatch, 0
missing (21 routes and steps × en/ar × 4 widths). First run 02:05 (`b56-booking-4`), re-run `b6-booking-final` (result in the final report).
**Public 24/24 identical** (same document; reported in batch 5).

## What changed, per file

- `styles/booking-public.css`:
  - The token block gained the state colours the old rules mixed inline, as srgb `color-mix` exactly as written: 21 colours
    (`--tl-focus-ring`, `--tl-primary-ring(-strong)`, `--tl-primary-tint(-strong)`, `--tl-primary-disabled`,
    `--tl-danger-deep/-ink/-edge`, `--tl-locale-*`, `--tl-flag-bg`, `--tl-pill-border`, `--tl-day-*`,
    `--tl-swatch-beyond-border`) and 7 shadows. Tailwind's `/45` opacity modifier mixes in oklab, which would shift the colours.
  - Its own `@theme` gained the matching names.
  - All `tlb-*`/`tl-nav__locale*` component rules that React alone draws were deleted.
  - Kept: see "Left as CSS".
- `lib/booking/classes.ts` (new): every booking part as a named class string, or a cva + `cn` helper where it has variants:
  - buttons: `bookingButtonClass(variant, className)` with primary, danger, secondary and danger-quiet;
  - links, tap target, action bar, spinner, label, input;
  - alerts: `bookingAlertClass(tone, className)`;
  - pill, h1, part, meta, chips, chip and its input;
  - status icon, panel;
  - choice: `bookingChoiceClass(className, invalid)`, its icon, input and stretch;
  - calendar nav, grid and day (`bookingDayClass(kind, {today, past})`), swatches;
  - summary row, term and value; slot bar; progress; continue note; link field; flag; country button; form; Turnstile; checking label.
- `shells/BookingLayout.tsx`: 260 → 92 lines. The switcher moved to `shells/booking/BookingLocaleSwitcher.tsx`, the head card to
  `shells/booking/BookingHeaderCard.tsx`, and `BookingLink` to `shells/booking/BookingLink.tsx`. Each is converted, and `BookingLayout`
  re-exports `BookingLink` and `LOCALE_SWITCH_EVENT`, so the imports keep working.
- `shells/booking/*` (ActionBar, Calendar, ContinueNote, CountryPicker, Heading, OfflineNotice, SummaryBar, BusySection),
  `pages/booking/screens/*` (Code, Details, Done, Landing, Location, Manage, Review, Status, Taken, Time, parts),
  `components/common/BookingButton.tsx`, `BookingCountryButton.tsx`: now use the helpers.
  - Template-literal class strings became `cn()`. `BOOKING_H1` now holds the h1 utilities.
  - `BookingActionBar` lost its `className` prop. Its only use passed the CSS-less `tlb-continue`.
- `lib/cn.ts`: the booking colour, shadow and radius names (`brand-control`, `brand-card`) were added to the twMerge lists. Targeted Edit.
- `tests/Unit/Architecture/styling-source-ceilings.php`: `booking-public.css` 171/14 → 23/2 (only this entry).
- `lib/booking/mobile.test.ts`: see the next section.

Class names kept as plain hooks (tests or the harness read them): `tlb-tap`, `tlb-chip`, `tlb-day`, `tlb-day--open`,
`tlb-day--off`, `tlb-cal-grid`, `tlb-actionbar`, `tl-nav__locale-trigger`, `is-open`, `is-active`, and all `data-*` attributes.

Dead code removed (nothing renders or reads it):
- the `[data-turnstile-submit] [data-label-…]` display rules: React renders only one of the two labels;
- the three `@media (scripting: none)` rules: without scripts there is no React DOM;
- `.tl-nav__locale-menu[hidden]`: preflight's `[hidden]{display:none!important}` does the same;
- `.tlb-avatar {box-shadow:none}`: a no-op;
- the `.tlb-actionbar .tlb-btn*` width rules: they equal the primary button's own widths, and only primary buttons sit in action bars;
- `.tlb-form`;
- the class names `tlb-times`, `tlb-continue`, `tlb-country`, `tl-nav__locale--bar` and `tl-nav__locale-option-label`, which had no CSS.

## Why `lib/booking/mobile.test.ts` changed

Two of its tests read the text of `booking-public.css` to check rules that are now utilities in the markup, and one used a
fixed 1,200-character window that the longer class strings overran. Each change checks the same thing in the new place.
No check was removed or loosened.

1. "keeps the main action of every step in the sticky action bar": it took `html.split('data-booking-actionbar')[1].slice(0, 1200)`
   and looked for the step's button marker. The button's class string is now longer than 1,200 characters, so the marker fell
   outside the window. The window is now the bar's own content, `.split('</div>')[0]`. The bar holds no `<div>`, so this is exactly
   the bar. The assertion (each step's main action is inside the bar) is unchanged.
2. "sticks the bar to the bottom…": it checked the CSS rule `.tlb-actionbar { position: sticky; bottom: 0; …
   env(safe-area-inset-bottom) }` and `@media (min-width: 40rem) { .tlb-actionbar { position: static`. It now reads the bar's class
   list in the rendered HTML and checks `sticky`, `bottom-0`, `pb-[calc(0.75rem+env(safe-area-inset-bottom))]` and `sm:static`: the
   same four facts, where they now live. The `class="tlb-actionbar…" data-booking-actionbar` regex is unchanged.
3. "…footer links at least 44px tall": it checked `.tlb-tap { min-height: 2.75rem }` in the CSS. It now checks that every element
   carrying the `tlb-tap` hook also carries `min-h-11` (2.75rem). The `tlb-tap` count (≥ 2) is unchanged.
4. "keeps every calendar day 44px wide on a 320px screen…": it checked the `@media (max-width: 359.98px) { .tlb-cal-grid { width:
   calc(100% + 1.5rem)` rule. It now checks that the table's class carries `below-360:w-[calc(100%+1.5rem)]` (`below-360` is
   `@media (max-width: 359.98px)`). The other two assertions (the grid hook, ≥ 28 days) are unchanged.
5. "shows a visible ring on the logo and the language switch":
   - Logo: `.tl-nav__logo` stays CSS (see below), so its `:focus-visible` CSS check is unchanged.
   - Switch: its `outline: 3px solid` CSS check became a check that the trigger's class carries `focus-visible:outline-3`.
   - The trigger regex changed from `class="tl-nav__locale-trigger"` (exact) to `class="tl-nav__locale-trigger …"`, because the hook
     is now followed by utilities.

`design.test.ts` was not changed. It still passes, including its CSS assertions on `scroll-padding-block-end` (kept, base layer) and
the absence of the old `.tlb-times:has(…)` rule.

## Decisions

- **Hover**: the old hover rules were inside `@media (hover: hover)`, so plain `hover:` is exact. Where a hover rule beat a later state
  rule by source order, the selector is made exclusive so Tailwind's variant order cannot flip it:
  - `hover:not-disabled:not-aria-disabled:` on primary and danger buttons;
  - `hover:[&:not(:has(:checked),[data-chosen=true],:has(:disabled))]:` on choice cards;
  - `hover:not-aria-[current=true]:` on calendar days;
  - `can-hover:[&:hover]:outline-none` on locale options, which sorts after `focus-visible:` as the old rule did.
- **"Checking…" button**: the old cascade gave it the 38% disabled fill (a later rule overrode the "full colour" rule), opacity 1
  and the progress cursor. That is kept: `data-[turnstile-state=checking]:opacity-100 …:cursor-progress` over the `aria-disabled` face.
- **Reduced motion**: the base `:is(.tlb-btn, .tlb-choice, .tlb-chip, .tlb-day):active { transform:none !important }` became
  `motion-reduce:active:[transform:none]` on the button, the only part that moves on `:active`. The generic
  `[data-portal=booking] *` reduced-motion rule stays. The base `overflow-wrap:anywhere` list lost `.tlb-btn, .tlb-choice`; those
  now carry `wrap-anywhere`.
- **Busy spinner border**: tailwind-merge drops an earlier `border-e-transparent` when a later all-sides border colour arrives, so the
  secondary and danger-quiet busy variants repeat `aria-busy:after:border-e-transparent` after their colour, as the CSS did.
- **Locale trigger padding**: the original is physical (`0 0.8rem 0 0.75rem` in both directions). `LogicalDirectionClassGuardTest`
  rejects `pr-`/`pl-` in `.tsx`, and logical classes would mirror it in Arabic, so it is the arbitrary property
  `[padding:0_0.8rem_0_0.75rem]` with a comment.
- **Radii**: `999px` → `rounded-full` (Tailwind's `calc(infinity*1px)`). Both render as a pill on every booking element, and the
  screenshots are identical. This is the only computed-value difference my style diff reports, and it is listed there as equivalent.
- `.tlb-summary > div`, `dt` and `dd` now get their classes on the elements `SummaryList` renders, not through descendant selectors.

## Left as CSS, and why (23 styling rules, 2 hex)

- **Drawn by the server's first paint too**: `app/Domains/Booking/Presentation/BookingDocumentShell.php` prints these class names
  before React mounts. `BookingLayout` uses the same names so React replaces the shell with no shift, and
  `tests/Feature/Domains/Booking/BookingReactHostTest.php` asserts them. Converting them would need a PHP change (rule 4).
  - Rules: `.tlb-gutter`, `.tl-nav__logo` with its two `:focus-visible` rules, `.tlb-wordmark`, `.tlb-headcard`,
    `.tlb-headcard--ghost`, `.tlb-ghost-line` (×3), `.tlb-ghost-pill`, the `sm` block (`.tlb-headcard`, `--ghost`, `.tlb-card`),
    `.tlb-band`, `.tlb-skeleton`, plus the `tlb-pulse`/`tlb-spin` keyframes.
  - The 2 remaining hex are the `#fff` of `.tlb-wordmark` and of the header logo's focus ring.
- **Base layer, global document rules**: `html[data-portal=booking]` and its `body` (with the `sm` background); `::selection`;
  `:is(h1, h2, p, dd, label)` overflow-wrap; the generic reduced-motion `*` rule. These are `<html>`/`<body>` and element-wide rules;
  no component owns those elements.
- **`[data-portal='booking'] .tlb-country--picker button[role='combobox']`** (unlayered): it restyles the trigger of the shared kit
  component `FlagSearchableSelect` (used by other portals), which takes no trigger `className`. Reproducing it at the call site would
  need a kit prop, and the kit is off limits to me. `BookingCountryPicker` keeps the `tlb-country--picker` class for it.

## Tests and checks

- `tsc --noEmit`: only the 10 pre-existing errors in the same 6 files.
- Vitest (CI=true) `pages/auth`, `pages/booking`, `lib/booking`, `shells/booking`: **18 files, 176/176 passed**.
  - Before my booking edits, `design.test.ts` "country picker" timed out twice at load ~11. It passed on every later run, including
    under the conversion.
- Architecture: styling guards pass. The full suite fails the same 11 tests as HEAD. Against the HEAD run, the
  DesignSystemContract "page-only prefixes" items fell from 124 to 3 (all booking `tlb-*` hits gone; the remaining
  `error-summary` hit is the pre-existing `data-error-summary`). The "layout allowlist" items fell from 488 to 292 with no new
  booking items. The raw-`<button>` item of the locale switcher only moved file (BookingLayout.tsx → BookingLocaleSwitcher.tsx).
- `LogicalDirectionClassGuardTest` passes (see the padding decision).
- Computed-style diff (`scratchpad/b56/styldiff.mjs`, HEAD build vs b56-4, every element and pseudo-element, default + forced
  hover/active/focus/focus-visible/focus-within + attribute states such as disabled, aria-busy, aria-invalid, checked, aria-current,
  aria-expanded, data-chosen, busy choices and turnstile checking, transitions off), all 21 booking routes and steps, en and ar, at
  320, 390 and 1440 wide: results are in the final report. The `rounded-full`/999px equivalence and the running spinner's rotation (read a
  few milliseconds apart in the two pages) are treated as equal.
- Not verified by a picture: hover/focus states. The harness has no booking states; the style diff covers them instead.
