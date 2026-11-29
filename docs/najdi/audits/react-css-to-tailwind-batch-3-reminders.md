# CSS → Tailwind, batch 3: physio WhatsApp reminders (`reminders-skin.css`)

Track: [react-css-to-tailwind-recon.md](react-css-to-tailwind-recon.md) (appendix D2, `spa/styles/reminders-skin.css`).
Branch `work/from-play`, nothing committed or staged. Date: 2026-11-28/29.
Scope: `resources/js/spa/styles/reminders-skin.css` and the components that print its classes. The kit agent had already
deleted the dead `.tl-feature-lock__footnote` rule (ceiling 159/83); this batch builds on that.

**Result:** every styling rule of the skin is now Tailwind. The file keeps only the page's variable blocks and two
`@custom-variant`s (styling_rules 159 → 0, hex 83 → 0 as the guard counts them). No visual change: 0 px against the locked
baseline on every reminders shot, 0 px on a HEAD-vs-candidate pair check that adds the states the baseline does not hold
(rows, cards, open timeline, upcoming day groups, pagination, hover/focus, the lock screen without a plan), and a
property-by-property computed-style comparison of every element under `.rm-page` (normal, touch-emulated and
reduced-motion). Details in section 4.

## 1. Who prints these classes

- `.rm-*`: only `components/physio/reminders/RemindersView.tsx` (and now its split files). `app/` only has the strings
  `rm-up-` / `rm-past-` as API row keys (not classes).
- `.tl-feature-lock*`: only the reminders lock screen. The other locked screens (`FeatureLock.tsx`, Analysis,
  InsightStatGrid) use their own Tailwind and never printed these classes, so no other physio route was affected.
- The skin is imported only by `styles/physio.css`.

## 2. What changed (files)

| File | Change |
|---|---|
| `resources/js/spa/styles/reminders-skin.css` | 1,242 → 105 lines, 164 → 5 rule blocks. Left: the Filament `--physio-*` / `--tl-panel-*` tokens on `.rm-page` (light + dark), the page's `--rm-*` steps (light + dark), the touch `--rm-touch: 44px` block, and `@custom-variant rm-cards` / `rm-phone` (the `rm-page` container queries, inclusive `max-width` like the old `@container` rules). The selectors drop `.tl-feature-lock` (see decision D4). |
| `components/physio/reminders/remindersClasses.ts` (new, 275 lines) | All the utilities, as named constants / small cva helpers (same pattern as `lib/booking/classes.ts`). |
| `components/physio/reminders/RemindersView.tsx` | 452 → 167 lines: state, query, layout only. |
| `RemindersHeader.tsx`, `RemindersLocked.tsx`, `RemindersToolbar.tsx`, `RemindersList.tsx`, `ReminderItem.tsx`, `RemindersEmpty.tsx` (new, 18-150 lines) | Split out of the old 452-line view (architecture rule 1); markup, props, events, `aria-*`, `data-*`, ids and text unchanged. |
| `pages/physio/RemindersPage.test.tsx` | One assertion: it compared the chip's full `className` to `'rm-chip rm-chip--teal'`; it now compares the `rm-chip*` hook names (the chip also carries utilities now). Same intent, same values. |
| `styles/tokens.css` | New commented "Physio WhatsApp reminders (batch 3)" `@theme inline` block: 16 colours (`physio-text`, `physio-muted`, `physio-border`, `physio-surface`, `physio-surface-muted`, `physio-table-head`, `physio-table-hover`, `physio-primary`, `physio-primary-hover`, `physio-primary-soft-bg`, `physio-primary-border-soft`, `physio-primary-tint`, `tl-panel-input-bg/-text/-border`, `tl-panel-accent-contrast`) and 2 radii (`physio-sm` → `var(--physio-radius-sm)`, `rm-pill` → `999px`, used 4 and 6 times). Removed the batch-0 `--shadow-rm` (its only users now use the exact `[box-shadow:var(--rm-shadow)]`, decision D6). |
| `lib/cn.ts` | The 16 colour and 2 radius names added; `rm` removed from the shadow list (dead with `--shadow-rm`). |
| `tests/Unit/Architecture/styling-source-ceilings.php` | `reminders-skin.css` 159/83 → **0/0**. |

Hook class names kept (no CSS; tests or the variable block read them): `rm-page` (variable scope), `rm-page__title`, `rm-tabs`,
`rm-range`, `rm-range__opt`, `rm-filter`, `rm-filter--alert`, `rm-chip`, `rm-chip--<tone>`, `rm-bar`, `rm-bar__seg`,
`rm-toggle`, `rm-action`, `rm-item` (also the row-hover selector), `rm-tracker`, `rm-step`, `rm-step--reached`, `rm-group`,
`tl-feature-lock__title`, `tl-feature-lock__badge`. All other `rm-*` / `tl-feature-lock*` names were removed after a grep of
`resources/js` (incl. tests) and `app/` (only element ids `rm-search`, `rm-detail-*`, `rm-read-note`, `tl-feature-lock-title`
remain, unchanged).

## 3. How the CSS was mapped (the non-obvious parts)

- **Container queries.** `.rm-page` is `@container/rm-page`; `rm-cards:` = `@container rm-page (max-width: 54rem)`,
  `rm-phone:` = `(max-width: 30rem)`. Declared in `reminders-skin.css` (physio sheet only). Tailwind's `@max-[54rem]/rm-page`
  is `width < 54rem` (exclusive), so it was not used.
- **Specificity quirks kept.** `.rm-page__header .rm-tabs { align-self: flex-end }` beat the phone `.rm-tabs { align-self: stretch }`,
  so the tabs are `self-end` only. The tab hover colour beat the active colour (`.rm-tabs__tab:hover` 0,2,0 > `--active` 0,1,0),
  so the active tab keeps `[&:hover]:text-physio-text`; the range/filter actives did not lose to hover, so their hover
  classes are only on the inactive variant. Filter-count tone order (warn > alert > active) and step tone order
  (waiting > problem > reached) follow the old source order.
- **Descendant/sibling rules → classes on the element** (`.rm-table th/td`, `td small`, `.rm-search input`, `.rm-pagination p/button`,
  `.rm-detail > td`, `.rm-group th`). State selectors became props (active tab/range/filter, current page, open toggle,
  step state, hint tone). Kept as selectors: `[tbody+tbody>tr:first-child>&]` (the row/group divider), `[.rm-item:hover_&]`
  (row hover, plus `rm-cards:` reset), `[.rm-step+&]:before:` (timeline connector), `aria-expanded:`, `disabled:`,
  `data-[busy=true]:`.
- **Hover** is `[&:hover]:` everywhere (the old rules had no `(hover: hover)` guard). Coarse pointer is `touch-only:`
  (same media query). `@media (max-width: 639px)` → `upto-639:`, `(min-width: 768px)` → `md:`.
- **Exact values over near-equivalents** (each found by the computed-style comparison, all invisible, all fixed):
  `[border:0]` where the CSS had `border: 0` (`border-0` leaves style/colour); `[justify-self:end]` (`justify-self-end`
  emits `flex-end`); `[box-shadow:var(--rm-shadow)]` / `[box-shadow:var(--physio-shadow-card)]` (`shadow-*` adds four
  transparent layers); `[transform:translateY(-50%)]` / `[transform:rotate(180deg)]` (not `translate`/`rotate`);
  `[clip:rect(0,0,0,0)]` for the visually hidden parts (not `sr-only`, which uses `clip-path`); `text-(length:--physio-font-*)`
  (font-size only).
- **Block axis.** Tailwind 4.1 has no block-logical utilities, so `margin/padding/inset-block-*`, `inline-size`, `block-size`
  map to `mt/py/top/w/h` (identical in the app's only writing mode). Inline-axis logical properties stay logical
  (`ms-`, `pe-`, `ps-`, `start-`). Borders on the block axis use the literal `[border-block-start:…]` / `[border-block-end:…]`.

## 4. Verification

Builds: `storage/app/css-b0/b3-rm-4` (final; kept). Captures through `scratchpad/capture.sh`; the pair check uses a copy of
the harness capture (`scratchpad/rmcheck/capture-x.mjs` + `capture-x.sh`, same two capture slot locks, `--workers 3`) that
adds crafted reminders rows and an optional computed-style dump; it only compares HEAD build vs candidate build, never the
baseline.

| Check | Result |
|---|---|
| Reminders route vs locked baseline (`diff.mjs baseline runs/b3-rm-4 --subset`): 24 default (3 themes × en/ar × 4 widths) + empty, error, locked | **36 / 36 identical, 0 px** |
| Pair check, HEAD build (`scratchpad/build-head`) vs b3-rm-4, 17 crafted states (past list with all chip tones, alerts, paused notice, pagination; open timelines; first/last page; upcoming with day groups; locked without plan; hover row/tab/filter/range/toggle/name/action/lock button; keyboard focus tab/filter/page), widths 390/768/1024/1280/1440, colored/white/dark, en/ar | **172 / 172 identical, 0 px** (0 failed or unstable shots) |
| Computed styles, every element and `::before/::after` under `.rm-page`, HEAD vs b3-rm-4: past-open, upcoming, locked-none, past-last, past-first (all widths/themes/locales), plus touch-emulated (`Emulation.setTouchEmulationEnabled`; `--rm-touch` 44px confirmed) and `prefers-reduced-motion: reduce` runs | 176 dumps per side. Only difference left: `background-position` serialises `0px 0px` (old `background:` shorthand) vs `0% 0%` (Tailwind sets `background-color` only) on row cells, group heads, tabs, filters and toggles; no element has a background image, so the position has no effect. Everything else, including touch and reduced motion, is identical. |
| Whole physio portal vs locked baseline (final check) | **814 / 814 identical, 0 px** (492 default + 322 state shots, all physio routes, themes, locales, widths) |
| `RemindersPage.test.tsx` (CI=true) | before 9/9, after 9/9 |
| tsc | 10 errors, the 10 pre-existing ones (same 6 files); none in touched files |
| `StylingSourceGuardTest` | reminders entry passes at 0/0. The run fails only on `patient/profile.css` (another agent's file in progress) |
| `CssReachabilityGuardTest` | pass |

Problems found on the way and fixed (none shipped): (1) the active tab, range option and current page looked wrong on the
first candidate: `cva` concatenates, so base and variant colours both landed and stylesheet order decided; every cva
output now goes through `cn()` like the kit. (2) Under reduced motion, `motion-reduce:**:before:[transition:none]!`
created empty `::before/::after` boxes on every descendant (Tailwind's `before:` adds `content: var(--tw-content)`),
which moved layout by up to 24px; replaced with arbitrary `[&_*::before]:` variants that add no `content`. The screenshot
harness does not emulate reduced motion, so only the computed-style comparison caught this.

Built CSS: the physio sheet is 404,448 B raw / 58,619 B gzip in b3-rm-4 (HEAD 603,033 / 86,448). That build also holds
other agents' in-progress work and batch 0's scoping, so the difference is not this batch alone. By atoms
(context, selector, declaration): 683 atoms with `.rm-*` / `.tl-feature-lock*` selectors are gone from the sheet; the only
removed variable atoms are the `.tl-feature-lock` copies and the `:is(.rm-page, .tl-feature-lock)` dark selector (D4).

## 5. Left as CSS, and why

Only variables and variants, no styling rules: the `--physio-*` / `--tl-panel-*` / `--rm-*` blocks (light, dark, coarse
pointer) and the two `@custom-variant`s. They are theme tokens scoped to `.rm-page` (dark values per theme, a media-query
override for touch); moving them to `tokens.css` would put them in every portal's sheet. No rule was put back.

## 6. Decisions made (no questions asked, as approved)

- D1. Container variants `rm-cards` / `rm-phone` declared in `reminders-skin.css`, not `app.css`: they are page-specific and
  the physio sheet is the only one that loads them (unknown variants are ignored elsewhere).
- D2. `RemindersView` split into seven files plus `remindersClasses.ts` to respect the 200-line component rule (it was
  already 452 lines). `remindersClasses.ts` is a class module (275 lines), like `lib/booking/classes.ts`.
- D3. The test that compared a chip's full `className` now compares its `rm-chip*` hook names.
- D4. The variable blocks select `.rm-page` only (they also selected `.tl-feature-lock`, which always sits inside
  `.rm-page` with identical values); the lock section lost the now-unused `tl-feature-lock` class.
- D5. Block-axis properties use physical utilities (no Tailwind 4.1 block-logical utilities); inline-axis stay logical.
- D6. Exact computed values over Tailwind near-equivalents where they differ (section 3), and the batch-0 `--shadow-rm`
  name removed once nothing used it.
- D7. Colours that were `var(--x, #fallback)`: the fallbacks were dropped (the variables are always defined on `.rm-page`).
- D8. Theme handling: colored and white share the light values, dark overrides the variables, so no `colored:`/`white:`
  utilities were needed; the one dark-only rule (lock card shadow) is `dark:[box-shadow:none]`.

## 7. Not done / not verified

- The `background-position` serialisation difference above is accepted, not fixed (it would need the `background` shorthand as an arbitrary property on every element that had it, for no rendered change).
- The baseline holds no reminder rows, so rows/cards/timeline/pagination/hover/focus are proven by the HEAD-vs-candidate pair check, not by the locked baseline.
- A full Vitest run was not done (only the reminders test file). No Pest run beyond the two architecture guards.
- The `cn.ts`/`tokens.css` removal of the unused `shadow-rm` name happened after build b3-rm-4; it removes a name nothing
  uses, so it cannot change output, but it is not in the screenshotted build. No rebuild was made for it.
- Environment note for the coordinator: the renderer container has a 1 GiB memory limit (`docker stats`) while builds run
  with `--max-old-space-size=4096`; one queued build took 62 minutes in swap during this batch.
