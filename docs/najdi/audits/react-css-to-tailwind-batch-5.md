# CSS → Tailwind, batch 5: Auth (`pages/auth/login.css`)

Branch `work/from-play`, 2026-11-28/29. Nothing committed. Scope: `pages/auth/login.css` → Tailwind in `components/auth/*` (and the
auth-only `components/common/icons/custom/LoginIcons.tsx`). `shells/AuthLayout.tsx` and `pages/auth/AuthScreen.tsx` (the kit frame of
2FA, activate, confirm password, email verify) had no rules in `login.css` and were not changed.

## Result

| | before | after |
|---|---:|---|
| `login.css` styling rules (ceiling) | 117 | **0** |
| `login.css` hex (ceiling) | 19 | **0** |
| `login.css` lines | 971 | 162 (tokens, keyframes, two html/body toggles) |
| lazy `login-*.css` chunk, raw / gzip | 19,736 / 4,391 B | **7,030 / 1,818 B** |
| `auth-*.css`, raw / gzip | 258,792 / 38,311 B | 284,445 / 42,555 B (see note) |
| `public-*.css`, raw / gzip | 258,794 / 38,312 B | 284,447 / 42,556 B (see note) |

"Before" is `storage/app/css-b0/step2` (the batch-0 scoping build, 13:44, before any batch-5 edit at 14:30). "After" is
`storage/app/css-b0/b56-4` (01:47). The auth, booking and public sheets scan the same sources (they share one document, see
`styles/auth.css`), so the after figure also holds the booking utilities from batch 6 and the other agents' kit/token work
of batches 2-4 that was in the tree. The login chunk figure is batch 5 alone.

Screenshot diff (b56-4 against the locked baseline, `--subset`, 0 px threshold): **auth 72/72 identical**, **public 24/24
identical** (0 different, 0 size mismatch, 0 missing). Runs and diffs were deleted afterwards.

## What changed, per file

- `pages/auth/login.css`: every styling rule removed. Kept:
  - `body.auth-theme-gradient` and `html/body.tl-fit-viewport`. `useAuthDocument` toggles these on `<html>`/`<body>`. A component cannot put utilities on them. The guard does not count them (class-toggled html/body rules).
  - The `.tl-login` token block (the 23 `--login-*` variables as they were), plus the new tokens the utilities need: `--login-notice-edge`, `--login-home-border`, `--login-home-surface`, `--login-heartbeat`, eight `--login-shadow-*`, `--login-gradient`, `--login-glow`, and `--login-motif-back/mid/front` (the three SVG data URIs, verbatim).
  - The token-only overrides of the logo crop under `max-width: 480px` and `.tl-login--fit` under `max-height: 720px` / `640px`. They are custom-property-only rules.
  - The five `@keyframes` (Q3).
- `styles/tokens.css`: a new commented `@theme inline` block, "Auth and booking (batches 5 and 6)", at the end of the
  `@theme inline` area, with 4 colours (`login-heartbeat`, `login-home-border`, `login-home-surface`, `login-notice-edge`) and 8 shadows
  (`login-card`, `login-danger-focus`, `login-focus`, `login-home`, `login-home-focus`, `login-home-hover`, `login-ring-2`,
  `login-ring-3`). Targeted Edit only.
- `lib/cn.ts`: the same 12 names added to the twMerge `shadow` and `color` lists. Targeted Edit only.
- `components/auth/authClasses.ts` (new, 102 lines): named class strings for the page root, the motif layers, the home pill, the card, the
  logo, the title/tagline/context, the form, the footer and its links, the field icon, the Turnstile block, and the field input
  (`cva`, variants `icon`, `password`, `otp`, `error`).
- `components/auth/AuthShell.tsx`: the root, layers, page, home pill, card, header and banners now use utilities.
- `components/auth/AuthField.tsx`: the group, label, wrap (`group/auth-field`), input (cva), eye toggle, row and error line now use
  utilities. The internal prop `inputClassName` (its only caller passed `tl-login__input--otp`) became `otp?: boolean`.
- `components/auth/AuthSubmitButton.tsx`: the button, its text variant (Resend), the inner, label, loader and heartbeat (md/sm) now
  use utilities.
- `components/auth/AuthTurnstile.tsx` (new): the Turnstile block that `LoginView` and `ForgotPasswordView` each drew. It is the same DOM;
  undefined `id`/`data-sitekey` are not rendered.
- `components/auth/LoginView.tsx`, `RecoveryViews.tsx`: use the constants and `AuthTurnstile`. `RecoveryViews.tsx` went from 220 to
  214 lines. It was already over 200 before this batch and was not split.
- `components/common/icons/custom/LoginIcons.tsx`: the ECG underlay and trace classes became utilities. Only the auth components
  import it.
- `pages/auth/LoginPage.tsx`: comment only.
- `tests/Unit/Architecture/styling-source-ceilings.php`: `login.css` 117/19 → 0/0 (targeted Edit, only this entry).

Class names kept as plain hooks, because something reads them: `tl-login` and `tl-login--fit` (tests and the `in-[.tl-login--fit]`
variant), `tl-login__notice`, `tl-login__banner--error`, `tl-login__heartbeat`, `tl-login__button-label`, `is-loading` (Vitest),
`tl-login__footer` (on the login footer only, read by Vitest), `tl-login__resend` (Vitest), `tl-login__turnstile` and
`tl-login__logo` (screenshot harness masks), `cf-turnstile` (Cloudflare widget container).

## How the exactness was kept (decisions)

1. **Fit compaction** (`.tl-login--fit …` under `max-height`) → `in-[.tl-login--fit]:upto-h-720:` / `upto-h-640:`. I checked the
   compiled sort order: base < `upto-480:` < fit-720 < fit-640. That is the old cascade order (the fit rules had higher specificity).
2. **Plain `:hover`** (login.css had no `(hover: hover)` media) → `[&:hover]:`. Where a hover rule and a state rule set the same
   property, Tailwind's variant order differs from the old source order. In those places I made the selectors exclusive so the old winner
   still wins: `[&:hover:not(:focus)]` (input border), `[&:hover:not(:focus-visible)]` (home pill shadow), `[&:hover:not(:disabled)]`
   and `[&:hover:not(:active,:disabled)]` (button fill and lift).
3. **Loading button**: the button's loading state is computed in React (`loading` → `disabled:bg-login-accent disabled:cursor-wait`,
   merged by `cn`). The old quirk is kept: a loading, disabled Resend text button gets the accent fill.
4. **Direction-dependent input padding**: login.css keyed it on the root's `dir`, not the input's own `dir` (typed values are LTR in
   Arabic). It is now `[.tl-login[dir=ltr]_&]:` / `[.tl-login[dir=rtl]_&]:`, deliberately not `ltr:`/`rtl:`. Those also match the input's
   own `dir="ltr"`.
5. Transforms, transitions and shorthands are kept as arbitrary properties (`[transform:translateY(-1px)]`,
   `[transition:…]`, `[-webkit-font-smoothing:antialiased]`), so each utility emits only what the rule had. Font sizes use the
   `text-[…]` form (no line-height).
6. All colours are tokens. Shadows with colours are tokens. Gradients and the SVG motifs are `bg-(image:--login-*)`.
7. `.tl-login *` box-sizing was dropped: Tailwind preflight already sets it on every element and pseudo-element.

## Tests and checks

- `tsc --noEmit`: only the 10 pre-existing errors in the same 6 files; none added.
- Vitest (CI=true) `pages/auth`, `pages/booking`, `lib/booking`, `shells/booking`: **18 files, 176/176 passed** after both batches.
  At HEAD these files had no recorded failures. During the work, `lib/booking/design.test.ts` "country picker" timed out twice under
  machine load ~11, before any booking edit. It passed on reruns.
- Architecture: `StylingSourceGuardTest` and `CssReachabilityGuardTest` pass. Full `tests/Unit/Architecture`: **11 failed / 110
  passed**, the same 11 tests as HEAD (ComponentKit, DataDisplayPrimitive, DesignSystemContract ×4, DesignSystemToken,
  PageMarkupRatchet, TranslationSource ×2, UiDebt). I compared their items against the HEAD run (`pest-run1.clean`): none added for auth.
  The "pages and shells" item for the booking switcher's raw `<button>` only moved file (batch 6).
- Pest Feature `LoginSpaTest`: not run (it fails at HEAD on the maintenance notice; no PHP was touched).
- Computed-style diff (my tool, `scratchpad/b56/styldiff.mjs`): HEAD build vs candidate, every element and `::before`/`::after`, in
  the default state, under forced `:hover`/`:active`/`:focus`/`:focus-visible`/`:focus-within` (and hover+focus-visible,
  hover+active) on every interactive element, and with attribute states (disabled, aria-disabled, aria-invalid, aria-busy, checked), with
  transitions off. It ignores invisible noise: Tailwind's transparent placeholder shadows, implicit 0%/100% gradient stops, colour
  and style of zero-width borders, and properties of running animations. Result for login, forgot-password, verify-reset-otp and
  reset-password, en and ar, 390 and 1440 wide: **no differences**. Login at heights 700 and 600 (the fit compaction, which the
  900-tall harness never reaches): **no differences**. Login with reduced motion: **no differences**.
- Not covered by any comparison: the button's loading state. The tool can only fake it with a class, and the new markup reads React
  state, so it was checked by reading the code (decision 3).

## Left as CSS, and why

- `body.auth-theme-gradient`, `html/body.tl-fit-viewport`: toggled on `<html>`/`<body>` by `useAuthDocument`, out of reach of
  component utilities.
- The token block, its media overrides and the keyframes (allowed by type, Q3).
