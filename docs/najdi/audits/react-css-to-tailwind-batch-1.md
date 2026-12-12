# CSS → Tailwind, batch 1: dead CSS and the logo loader

Track: [react-css-to-tailwind-recon.md](react-css-to-tailwind-recon.md) (section D3, batch plan G1 row 1). Branch `work/from-play`, nothing committed.
Scope: the two dead SPA rules from D3 and `LogoLoader` + `logo-loader.css` (user decision Q8: delete both). The seven dead
site rules in `spa/styles/site/home.css` are out of scope (the public site is not touched) and stay.

## What changed

| File | Change |
|---|---|
| `resources/js/spa/components/common/loading/LogoLoader.tsx` | deleted (only user: the dev-only `/_components` showcase) |
| `resources/js/spa/components/common/loading/logo-loader.css` | deleted (10 styling rules, 1 `@keyframes`; only importer was `LogoLoader.tsx`) |
| `resources/js/spa/pages/_dev/ComponentsShowcase.tsx` | removed the `LogoLoader` import and its `<LogoLoader />` in the loaders section |
| `resources/js/spa/styles/patient-shell.css` | deleted `[data-portal="patient"] .pshell-account-menu__form` (was line 843) |
| `resources/js/spa/styles/reminders-skin.css` | deleted `.tl-feature-lock__footnote` (was line 1198) |
| `tests/Unit/Architecture/styling-source-ceilings.php` | removed the `logo-loader.css` entry and the `LogoLoader.tsx` `css_imports` line; lowered two ceilings (below) |
| `tests/Unit/Architecture/InlineStylesGuardTest.php` | removed `components/common/loading/LogoLoader.tsx` from `inlineStyleAllowedFiles()` (its "the allowed list names files that still hold an inline style" test fails on a deleted file otherwise) |

There was no barrel or index file exporting `LogoLoader`.

Not touched: the public site has its own copy of the loader. `resources/js/site/marketing/home/HomeHero.tsx` defines a local
`LogoLoader()` that prints `tl-logo-loader*` classes styled by `spa/styles/site/home.css:3503-3589`. It does not import the deleted
component or sheet, so it is unaffected.

The `kit.loading` translation key that `LogoLoader` used stays, because nine other components still use it.

## Proof the deleted rules were dead (re-run 2026-11-28)

- `pshell-account-menu__form`, `tl-feature-lock__footnote`: a repo-wide `grep -rIl` (excluding `node_modules`, `vendor`, `.git`,
  `storage` and the two stale checkouts `.worktrees/`, `.merge-play/`) finds them only in the CSS files themselves and in the
  recon docs. That covers `resources`, `app`, `tests`, `lang`, `routes` and `config`.
- No class builder can produce them: there is no `` `pshell-account-menu__${…}` `` or `` `tl-feature-lock__${…}` `` template
  anywhere in `resources/js` or `app`. `RemindersPage.test.tsx` reads other `tl-feature-lock__*` classes (`__title`, `__badge`),
  never `__footnote`.
- `LogoLoader` / `logo-loader` / `tl-logo-loader` outside `spa/styles/site/` and `resources/js/site/`: only the deleted files, the
  showcase, and the two test lists above.

## Ceilings (styling-source-ceilings.php)

| File | styling_rules | hex |
|---|---|---|
| `spa/components/common/loading/logo-loader.css` | 10 → entry removed | 0 → entry removed |
| `spa/styles/patient-shell.css` | 140 → 139 | 2 → 2 |
| `spa/styles/reminders-skin.css` | 160 → 159 | 84 → 83 (the rule's `#6b7280` fallback) |
| `css_imports`: `spa/components/common/loading/LogoLoader.tsx` | 1 → line removed | |

## Built CSS

Built CSS changes only by the deleted rules (atom diff of `css-b0/step2`, the batch-0 build, against `css-b0/b2-kit-1`):

- `physio-*.css`: the 3 `.tl-feature-lock__footnote` declarations are gone.
- `patient-*.css`: the 2 `.pshell-account-menu__form` declarations are gone.
- `logo-loader.css` was not in any production sheet. Its only importer was the dev showcase, and the manifest had no chunk for it,
  so no production sheet changes there.

Batches 1 and 2 were verified with the same build (`storage/app/css-b0/b2-kit-1`). Byte sizes per sheet are in the batch 2 report.

## Verification

- `tsc --noEmit`: 10 errors, the same 10 as HEAD in the same 6 files (`diff` of the sorted error lists is empty).
- `StylingSourceGuardTest`, `InlineStylesGuardTest`, `CssReachabilityGuardTest`: 12 passed (before the other agents' auth work changed
  `login.css`).
- Screenshots (build `b2-kit-1`, locked baseline, `--subset`, 0-px threshold): physio `reminders`, all 36 shots, 0 different
  (it includes the `locked` state that renders `.tl-feature-lock`). Patient shell: all 144 patient shots (every route, state,
  theme, locale and width) 0 different. The other portals are in the batch 2 report (one all-portal run).

## Decisions

1. `InlineStylesGuardTest.php` was edited (architecture test, allowed by the track rules) to drop the deleted file from its allow
   list. Without that edit its stale-entry test would fail.
2. The site's own `LogoLoader` copy (`HomeHero.tsx` + `site/home.css`) stays: the public site is out of scope, and it is live
   production markup.
