# CSS → Tailwind, batch 2: shared kit and loaders

Track: [react-css-to-tailwind-recon.md](react-css-to-tailwind-recon.md) (E5.2 kit overrides, E6 loaders, G1 row 3 "Shared kit and
loaders"). Branch `work/from-play`, nothing committed. Verified with build `storage/app/css-b0/b2-kit-1` (it also holds batch 1
and, at build time, the auth / booking agents' in-progress work).

## Summary

| Item | Result |
|---|---|
| Switch kit override (`settings-skin.css`, 5 rules) | **Converted** to the opt-in `Switch variant="settings"`; CSS deleted |
| Other kit overrides (Button, Badge, Card, Input, Textarea, …) | **Left**: every remaining one lives in a page skin or portal sheet that a later batch converts wholesale (below) |
| `page-loader.css` + `documents/critical/css-gate.css` | **Left as CSS**: the critical copy must stay, and converting the bundled copy alone inverts the cascade (below) |
| `painMap.css` | **Left as CSS**: blocked by a PHP test outside the files this track may edit (below) |
| `surveyjs-physio.css` | **Left as CSS**: its classes are printed by the server (below) |

## Switch: `variant="settings"`

Production's Settings `.switch` (44×24, an 18px shadowed thumb 4px in from the start edge) was drawn by five unlayered rules in
`spa/styles/settings-skin.css` (old lines 115-137) that restyled `ui/switch` from outside through `[data-settings-skin]
[data-slot="switch"]`. It is now an opt-in variant (Q5: the kit default is unchanged).

| File | Change |
|---|---|
| `components/ui/switch.tsx` | `// app:` optional `thumbClassName`, merged after the stock thumb classes. No other change; without it the output is byte-identical (checked with `cn`) |
| `components/common/Switch.tsx` | new prop `variant?: 'default' \| 'settings'` (default `'default'`); the classes live in `SWITCH_VARIANT_CLASSES` |
| `components/common/settings/SettingsRows.tsx` | `SettingsSwitchRow` passes `variant="settings"`. It is the only Switch inside `[data-settings-skin]` (ExercisesTab); Booking has no skin and its switches (`BookingControls`) are untouched |
| `styles/tokens.css` | `--shadow-switch-thumb: 0 1px 2px rgb(0 0 0 / 0.12)` in the literal `@theme` block (PortalTokenGuard bans `rgb()` in tsx) |
| `lib/cn.ts` | `switch-thumb` added to the shadow theme names |
| `styles/settings-skin.css` | the 5 switch rules deleted (a one-line pointer comment left in their place) |

Rule-by-rule mapping (kit classes that `cn()` drops are in brackets; every drop was checked against the real `cn`):

| CSS (deleted) | Utility | Note |
|---|---|---|
| root `[data-size=default]` width 2.75rem / height 1.5rem | `data-[size=default]:w-11 data-[size=default]:h-6` (drops `…:w-8`, `…:h-[1.15rem]`) | same `data-size` gate as the CSS |
| root `border: 0` | `border-0` (drops `border`) | |
| root `box-shadow: none` | `shadow-none focus-visible:ring-0` (drops `shadow-xs`, `focus-visible:ring-[3px]`) | the unlayered `none` also hid the focus ring; the composite of zero-size shadows draws nothing, so the ring stays hidden |
| thumb 1.125rem square | `group-data-[size=default]/switch:size-4.5` (drops `…:size-4`) | same variant as the kit, so the merge drops the kit's size |
| thumb `margin-inline-start: .25rem` | `ms-1` | logical stays logical |
| thumb `box-shadow: 0 1px 2px rgb(0 0 0/.12)` | `shadow-switch-thumb` | composed with the kit's `ring-0` (zero spread, invisible) |
| thumb `translate: 0 0` / checked `translate: 1.125rem 0` | kit `data-[state=unchecked]:translate-x-0` kept; `data-[state=checked]:translate-x-4.5 rtl:data-[state=checked]:translate-x-4.5` (drops both `±translate-x-[calc(100%-2px)]`) | the CSS moved the thumb +1.125rem in RTL too (it runs past the track's end in Arabic). Kept exactly (Q9/Q13) |
| light `[data-state=unchecked]` bg `#e5e7eb` | none needed | `--input` is `#e5e7eb` in every light theme (only `dark-theme.css` redefines it), so the kit's `data-[state=unchecked]:bg-input` already paints that exact colour. Rule deleted with no replacement |

Not covered: `size="sm"` inside the skin. The CSS thumb size was not gated on size, but no `sm` switch renders inside
`[data-settings-skin]`, so I gated it on `data-size=default` to make the merge work.

## Kit overrides left for later batches (and why)

The recon counts 272 unlayered rules restyling kit parts. After the scope changes during this batch, every remaining one sits in a
file that a later batch, or another agent, converts wholesale:

- `templates-skin.css` (Badge ×6, Button ×3, Card `data-part` ×8, …), `reminders-skin.css`, `admin.css` (Button ×6, Switch ×2,
  Input, Checkbox, Tabs, …), `panel-theme.css` (sidebar Badge, menu buttons): reassigned to other agents mid-batch (call-site className).
- Patient files (`patient-shell.css`, `styles/patient/**`): reassigned to the Patient agent.
- `login.css`, `booking-public.css`: the auth/booking agent.
- `settings-skin.css`: still mine. 39 styling rules remain. Fields (`input`, `native-select`, `textarea`, also under the
  `#location-form` dialog), labels, the `.text-muted-foreground` override (Q13), default and soft buttons, pickers (`role=combobox`),
  `phone-dial`, `radio-pill`, tables, `filter-menu-button`, `input-end` and field hints. Not done in this batch, for these reasons:
  - Each part is drawn by composite kit components (`PasswordInput`, `AffixInput`, `PhoneCountryInput`, `Select`,
    `TimezoneCombobox`, `DataTable`, `FilterMenuButton`, `SoftButton`, `DangerOutlineButton`, `SettingsRadioPills` and the page's own
    `ui/radio-pill-group` use in `RemindersPreview.tsx`). Each needs an opt-in prop threaded to every call site under the skin.
  - Most light-only colours are raw hex. They need new tokens and a `not-dark` variant (app.css has none yet).
  - Several rules beat `hover:` utilities today, and the harness captures no hover state on Settings.
  - The harness captures Settings tabs only in the first theme (Profile in all three), and never opens `#location-form`. Large
    parts could therefore not be proved 0 px.

## Loaders: `page-loader.css` and `css-gate.css` stay CSS

How the gate works (read before deciding):

1. `documents/boot.ts` runs as an inline script in `<head>` before the Vite `<link>` tags. On panel documents (admin, physio,
   patient) it appends `critical/css-gate.css` as an unlayered `<style>` and sets `html.tl-css-pending`. A 4 s timer clears the
   gate if the app never does.
2. React renders `#tl-css-gate` (`CssGate` in `ShellFrame`) and `ContentLoader` (`.tl-page-loader--inline`). `page-loader.css`,
   imported by those components, is the bundled, also-unlayered copy. It comes later in the document, so it overrides the critical
   copy by source order. For example it gives `var(--background)` instead of `#ffffff` in light, and adds the `--inline` variant
   that the critical copy lacks.
3. Auth and booking documents get no critical copy. There, only `page-loader.css` styles `CssGate`.

Why neither was converted:

- `css-gate.css` is critical CSS by design (theralink.mdc SPA UI rule 5 allows `documents/critical/`). The gate is meant to style the
  loader while the panel sheet is pending (`tl-css-pending`), so it cannot depend on Tailwind's sheet.
- Converting `page-loader.css` alone to utilities (layered) inverts the cascade. The critical rules stay in the page for its whole
  life and are unlayered, so they would then beat every utility on the same elements. `.tl-page-loader { position: fixed; inset: 0;
  z-index: 100000 }` would override `ContentLoader`'s `absolute inset-0 z-20`, so the route loader would cover the whole viewport
  instead of the shell body. Light panels would also get `#ffffff` instead of `var(--background)`. Avoiding that means rewriting the
  critical copy (scope it to `html.tl-css-pending #tl-css-gate`) and changing the pre-sheet look.
- The harness cannot prove a loader change: `capture.mjs` waits until `tl-css-pending` is gone and no `.tl-page-loader.is-active`
  exists, so the visible loader is never captured.
- `BrandMark` (also used by `SectionOverlay`) is styled by the same two files, so it stays with them.

## `painMap.css` stays CSS (blocked)

`tests/Unit/Views/PainMapArtworkTest.php` (a Pest test, not an architecture test) reads `painMap.css` and asserts that
`.pcd-pain-map-picture`, `.pcd-pain-map-editor__image` and `.pcd-pain-map-editor__markers` each hold `pointer-events: none`.
Converting the file deletes those rules, and the test fails. The track's hard rule 4 allows edits only under `resources/js/spa`, the
ceilings file and architecture tests, so I did not change that test. To unblock: move that assertion into
`components/common/canvas/pain-map/PainMapImage.test.tsx` (a `pointer-events-none` class check), or allow editing the Pest test. The
conversion itself is small: 16 rules, 2 dynamic class families already listed in `CssReachabilityGuardTest`, and the exact-className
assertions in `PainMapImage.test.tsx` that would move to `classList.contains`.

## `surveyjs-physio.css` stays CSS

Its three styled classes (`tpl-survey-section`, `__eyebrow`, `__title`) are printed as an HTML string by the server
(`app/Domains/Templates/Support/SurveyJsTemplateMapper.php:479`) and rendered by SurveyJS. Adding utilities would mean changing PHP
(not allowed: no backend changes). Its `:root { --font-family }` block is a custom-property-only block (allowed).

## Ceilings (styling-source-ceilings.php, my lines only)

| File | styling_rules | hex |
|---|---|---|
| `spa/styles/settings-skin.css` | 44 → 39 | 21 → 19 (`#e5e7eb`, `rgb(0 0 0 / 0.12)`) |

## Built CSS

The atom diff of `css-b0/step2` (the batch-0 build) against `css-b0/b2-kit-1`, counting only my changes:

- Added to **every portal sheet** that scans `components/common` (admin, physio, patient, …): the 11 Switch atoms
  (`ms-1`, `shadow-switch-thumb` ×2, `group-data-[size=default]/switch:size-4.5` ×2, `data-[size=default]:h-6`,
  `data-[size=default]:w-11`, `data-[state=checked]:translate-x-4.5` ×2, `rtl:data-[state=checked]:translate-x-4.5` ×2).
  `border-0`, `shadow-none` and `focus-visible:ring-0` already existed.
- Removed from `physio-*.css`: the 11 settings-switch declarations (and batch 1's 3 footnote declarations).
- Removed from `patient-*.css`: batch 1's 2 declarations.

Sheet sizes in bytes (raw / gzip -9). Several sheets also move by the other agents' in-progress work captured in the same build
(the auth and booking sheets, and the removal of `scale-125`, `sm:size-14`, … from `BookingLayout.tsx`), so only physio isolates
my change:

| Sheet | step2 | b2-kit-1 |
|---|---|---|
| physio | 400336 / 57618 | 399797 / 57480 |
| admin | 320266 / 45323 | 320340 / 45250 |
| patient | 429676 / 60907 | 429909 / 60882 |

## Screenshot diffs (build `b2-kit-1`, against the locked baseline)

All captures used build `b2-kit-1` against the locked baseline, with `diff.mjs --subset`, pixelmatch threshold 0.

| Run | Shots | Identical | Different |
|---|---:|---:|---:|
| `b2-settings`: physio `settings` (all 7 tabs × 4 widths, Profile × 3 themes) + physio `reminders` | 124 | 124 | 0 |
| `b2-full`: **every route of every portal**: admin 1122, physio 814, patient 144, auth 72, booking 168, public 24 | 2344 | 2303 | 41 |
| `b2-recheck`: physio `exercises` state `tab-mine` (4 shots) | 4 | 4 | 0 |

The 41 differences in `b2-full`, none from this batch:

- **40 auth shots** (`login`, `forgot-password`, `reset-password`, `verify-reset-otp`, every width and locale): always the same
  128×90 px block at the top of the login card (the logo / heartbeat mark), 11,520 px at the wider widths. The build caught the auth
  agent's in-progress `login.css` / `LoginIcons.tsx` / `AuthShell.tsx` work. Nothing of mine renders on auth pages: no Switch, and no
  loader change. Per the coordinator's instruction it is ignored for this verdict and reported here.
- **1 physio shot** `exercises__tab-mine__colored__en__1440`: 36 px on two corners of one exercise card, an element this batch
  does not touch. A re-capture of that state (`b2-recheck`) was 4/4 identical, so it was a load flake.

So: admin 1122/1122, physio 814/814 (after the re-check), patient 144/144, booking 168/168, public 24/24 at 0 px. Auth's
40 differences come from the other agent's work. Capture notes: admin ran at 6 workers before the coordinator's 3-worker rule.
The rest ran at 3 workers through `capture.sh` after a run that wrote nothing (the `LD_LIBRARY_PATH` / `set -u` bug I reported,
since fixed) was thrown away and redone.

## Tests

- `tsc --noEmit`: 10 errors, the same 10 as HEAD (sorted lists identical).
- Vitest (`CI=true`): `components/common/settings/**` (SettingsKit, SettingsCard …), `pages/physio/settings/ExercisesTab.test.tsx`,
  `components/common/loading/**` (ContentLoader, UploadProgress), `shells/PhysioShell.test.tsx` (gate), `lib/cn.test.ts`,
  `styles/portalSources.test.ts`: 8 files, 51 tests, all passed.
- Architecture (`tests/Unit/Architecture`, all 121 tests): 12 failed. 11 of them are the HEAD failures (ComponentKit:
  `Button.tsx`, `Ltr.tsx`; DataDisplayPrimitive; DesignSystemContract ×4; DesignSystemToken; PageMarkupRatchet;
  TranslationSource ×2; UiDebt). None of their messages names a file I touched. The 12th is `StylingSourceGuardTest`, which fails
  only on `pages/auth/login.css` (the auth agent's in-progress work: "down to 0, lower the ceiling"). My ceilings match.
  `ComponentKitGuardTest`, `CssReachabilityGuardTest`, `InlineStylesGuardTest` and `PortalTokenGuardTest`: no new failures.
  On a re-run at the end (2026-11-29, tree shared with the other agents), `ComponentKitGuardTest` also lists
  `common/modal/ConfirmModal.tsx`, a file I did not touch (another agent's change). `StylingSourceGuardTest` fails only on other
  agents' files (`patient/profile.css`, `reminders-skin.css` "down to …"). My ceilings (`settings-skin.css` 39/19, `patient-shell.css`
  and `reminders-skin.css` from batch 1) were correct when set; those two files have since been taken over by their new owners.

## Decisions

1. Switch looks go in an opt-in `variant` on `common/Switch` (Q5), and the thumb is reached through a new optional `// app:`
   `thumbClassName` on `ui/switch`. I did not use descendant arbitrary variants from the root, because their specificity ties
   with the stock thumb's `group-data-*` utilities and only sheet order would decide the winner.
2. `SettingsSwitchRow` opts in itself, because it is a settings-only kit row with one consumer under the skin. Pages pass no
   styling.
3. The light "unchecked = `#e5e7eb`" rule was deleted with no replacement, because it equals the kit's `bg-input` in every light
   theme.
4. The Arabic thumb overshoot was kept exactly (Q9/Q13).
5. Loaders, painMap and surveyjs-physio stay CSS for the reasons above. I made no change to the critical CSS.
6. The full capture ran admin at 6 workers. When the coordinator asked for 3 workers, I stopped it and ran the other portals at 3.
