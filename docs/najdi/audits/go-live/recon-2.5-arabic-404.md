# Recon 2.5: Arabic 404 (decision for you, nothing changed)

Sources: `react-full-flow-phase-a-recon.md` §3 and §3.1, the preview shots in `react-css-to-tailwind-screens/phase-a-404-preview/` (English, Arabic cookie, injected `rtl`), and a re-read of the code tonight.

## 1. What the user sees today

There are two different 404 pages.

| Where | Page | English | Arabic |
|---|---|---|---|
| Any unknown URL on the site host (guest or signed in, any role) | Standalone "spine puzzle" page, `site/errors/notFound/NotFoundPage.tsx`, from `errors.404` | "This page pulled a muscle." | Same English text. `<html lang="ar">` (cookie is honoured) but no `dir`, so it stays LTR. About 20 `not_found.*` keys in `lang/ar/errors.php` are English copies on purpose ("Production's 404 is English"). |
| Unknown path inside the Admin, Physio or Patient SPA (`path: '*'` in `router.tsx`) | `ErrorState kind="not_found"` (kit page) | "Page not found" (kit catalog) | Already Arabic: `kit.error_state.not_found_title` = "الصفحة غير موجودة". Follows the locale and `dir`. Admin is English only by scope. |

Role difference on the standalone page: only the button. Guest sees "Back to home" (public home, locale-aware). A signed-in user sees "Back to dashboard" and a hidden-until-JS "Go back". The copy has no per-portal text.

Fallback path: when the renderer is down, `SitePage.php:125-129` serves `public/build/errors/404.html`. It is prerendered with `en`/`ltr` hard-coded (`prerender.ts:89-90`), so it is English in every case.

Other error pages (400 to 429 except 404) already follow the locale and `dir`. 500/502/503 are prerendered English and served by nginx when PHP is down (nginx cannot read the cookie).

## 2. Findings from the preview (Arabic cookie, `dir="rtl"` injected)

- The server already sends `lang="ar"` with the cookie. No backend change is needed for the locale.
- No horizontal overflow at 390, 768, 1024 or 1440 px. Card and stretch grids mirror on their own. The SVG spine, tray and figure should not mirror (correct).
- Four physical-CSS problems in `resources/js/spa/styles/site/not-found.css`: `.nf-card` padding `40px 48px 40px 40px` (about line 109), `.nf-game__tip-icon` `margin-right` (471), `.nf-stretch__toggle` `margin-left: -6px` (653) and the mobile `margin-left: 0` (1420), `.nf-stretch__panel` `text-align: left` (676).
- With real Arabic text: the full stop and "0 of 6 in place" counter need a `<bdi>`/LTR wrapper (digits stay Latin).

## 3. Options

### A. Keep English everywhere (production parity, today)
- Change: none. Optionally fix the stale line in `ErrorState`-less docs. Cost: zero. Risk: zero.
- Downside: an Arabic user who mistypes a URL on the site host sees an English page with `lang="ar"` (a small a11y mismatch: screen readers pronounce English with the Arabic voice).
- Cheap improvement inside A (no visible change): set `lang="en"` for the 404 when the page is English. Not recommended, it breaks the "cookie is honoured" behaviour and the test.

### B. Always Arabic (not recommended)
- Wrong for English users. Listed only for completeness. Same file set as C without the locale branch.

### C. Follow the locale (English page for English, Arabic page and RTL for Arabic)
Exact change:
1. `lang/ar/errors.php` `not_found.*`: replace the ~20 English copies with Arabic (code, heading, message, back_to_home, back_to_dashboard, go_back, spine_title, game_help, game_bone(s), game_tip, game_keys, shuffle, stretch_toggle, stretch_title, seconds, done, restart, 4 steps with name and text). Existing Arabic that can be reused: `kit.error_state.not_found_description`, `errors.actions.*`. The rest is NEW Arabic wording and needs your approval (proposal only, I did not write it). Keep the hand-filled Latin `:count` and `:seconds`.
2. `resources/js/renderer/registry/errors.ts:23`: drop `htmlDir: false` so `dir="rtl"` is emitted.
3. `not-found.css`: the four physical properties above to logical ones (`padding-inline`, `margin-inline-end`, `margin-inline-start`, `text-align: start`). Zero change for English.
4. `NotFoundPage.tsx`: wrap the counter and the sentence-final text in `<bdi>`/`dir="ltr"` where Latin digits sit in Arabic text; update the "English in both languages" comments (also in `errors.ts` and `lang/ar/errors.php`).
5. Tests that pin today's behaviour: `tests/Feature/Errors/ErrorPagesBuildTest.php:38-54` (asserts `lang="en"` and no `dir=`) and `resources/js/renderer/prerender.test.ts:65` (`htmlDir: false`). Both need updating, and `NotFoundPageTest` if it asserts the English copy under `ar`.
6. Prerender fallback (renderer down): either accept English there (simplest, rare path) or prerender a second `404.ar.html` and pick it in `SitePage.php:126` from the locale (backend change, frozen area, needs your OK).
7. Admin and the in-SPA 404: no change (already locale-aware).

Effort: about half a day including screenshots at four widths. Risk: low. It is one page, and English stays 0 px if step 3 uses logical properties only. The Arabic wording is the only blocker.

## 4. Recommendation

Option C only if you want it for go-live and will approve the Arabic wording. Otherwise stay on A: it is correct, matches production, and Arabic users who hit the standalone page are rare (the SPA 404 is already Arabic where users actually are). If C, do it as its own patch after go-live, steps 2 to 5 first (zero change for English), then the Arabic strings once you approve them.

Tonight: no change made.
