# React CSS → Tailwind: batch 4, patient profile (profile.css)

Status: converted; **proven at 0 px** (build b4-prof-2: 24/24 identical; see the update at the end). Nothing committed.

## Changes
- `styles/patient/profile.css`: ceilings 216 rules / 168 hex → **100 / 106**. Removed: page frame + header, identity/password cards (main, toggle header, icon, title, subtitle, chevron, collapse), form/grid/fields/labels/hints/errors, all `.pt-input` rules (+select arrow, select-empty, date indicator, textarea, password padding, input-wrap), primary button + actions + busy wrapper, reminders card + switch + knob, appearance card, theme selector root/label/dropdown/trigger/chevron (+960/767/640 rules), phone/nationality pickers (wrapper, trigger, flag, dial, name, placeholder, local number, error, 430 rules), dark: date indicator, primary button, trigger, flag shadow, `.pt-prof-main *` (replaced by a 1-rule spinner equivalent), and a dark placeholder rule that never matched (pseudo-elements inside `:is()`). Dark blankets narrowed to the classes still printed (specificity unchanged).
- New `components/patient/profile/profileClasses.ts` (class constants). Touched: `ProfileScreen.tsx`, `ProfileCard.tsx` (dead `iconClassName` prop removed), `ProfileThemeSelect.tsx`, `FlagSelect.tsx` (`buttonClass` → `invalid` prop).
- Tokens: `--pt-prof-*` light + dark sections in `patient-tokens.css`; `@theme inline` block in `tokens.css`; names in `cn.ts`.

## Left as CSS (harness never renders them)
Guardian banner, identity selector, danger zone, phone-transfer modal, `.pt-prof-btn` base/cancel/danger, spinner, eye button, picker panels/search/options, theme menu/items/swatches, `.pt-section-hint` (also used by CaseDetailPage), reduced-motion rule, `.pt-prof-page` tag/svg dark blankets (narrowed). `pt-prof-page`, `phone-country-input`, `nationality-select` stay as hooks for these.

## Verification
- Build b4-prof-1 (before two fixes): patient/profile 24 shots, 14 identical, 10 different = all dark (textarea placeholder colour). Fixed: production's dark placeholder rule never matched, so placeholders stay #94a3b8 in dark.
- Computed-style probe (HEAD vs b4-prof-1, 13/16 viewports, incl. opened password card, theme menu, both picker panels): remaining real diff was the phone search box at ≤767px (14→16px); fixed by deleting the narrowed rule (at HEAD it lost to `font: inherit`). Invisible diffs accepted: select background-position/size/repeat in dark (no image), the hidden E.164 input, transparent shadow layers, 0-width border colours.
- b4-prof-2 capture + diff: **not yet read**.
- Guards: StylingSourceGuard, CssReachability, LogicalDirection pass. Vitest ProfilePage.test: 11/11 before; after: run died under machine load (no tests ran), **not re-run**. tsc: OOM-killed under load, **not verified**.

## Update 2026-11-29 03:07 (orchestrator): 0-px proof for build b4-prof-2
- Build `storage/app/css-b0/b4-prof-2` contains both fixes: the dark placeholder token and the deleted @767 phone-search rule.
- Capture `runs/b4-prof-2`: the patient `profile` route, every shot the harness has for it (24).
- `node diff.mjs baseline runs/b4-prof-2 --subset`: **24 compared, 24 identical, 0 different, 0 size mismatch → PASS (0 px).**
- Not rerun here: `ProfilePage.test.tsx` and tsc. Both are covered by the final step's full Vitest and tsc runs (see the final report).
