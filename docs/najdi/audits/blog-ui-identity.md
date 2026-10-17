# Blog UI identity audit (Step 0)

Date: 2026-10-17 · Branch: `play` · Sources: `public/css/filament/public/home.css` (shared token layer for every public page), `about.css`, `public/css/public-home.css` (home-only closing CTA), `partials/public-nav`, `partials/public-footer`, `home/about/contact/policies` Blade.

The public site has one token layer: `:root` in `home.css`. Every public page loads `home.css` first and then a page file. `blog.css` loads after `home.css` through `layouts/blog.blade.php`, so **the blog can use the variables directly**. No hard-coded palette is needed.

## Colour tokens (use the variable, never the hex)

| Role | Variable | Value |
|---|---|---|
| Primary brand blue | `--tl-blue` / `--tl-blue-dark` / `--tl-blue-deep` | `#1A6B9E` / 84% mix with text / 68% mix |
| Secondary brand green | `--tl-green` / `--tl-green-dark` | `#4CAF93` / 72% mix |
| Body text / navy | `--tl-text`, `--tl-navy` | `#1F2A37` |
| Secondary text | `--tl-text-secondary` | `#6B7280` |
| Surface | `--tl-surface` | `#FFFFFF` |
| Page tint | `--tl-page-bg` | `#EBF5EE` |
| Pale tints | `--tl-pale-blue`, `--tl-pale-green`, `--tl-section-tint-blue/green` | 8–10% brand mixes on surface |
| Border | `--tl-border` | `rgba(31,42,55,.10)` |
| Input border | `--tl-input-border` | text-secondary 26% on surface |
| Danger | `--tl-danger` | `#DC2626` |
| Hero cream / ink | `--hero-cream`, `--marketing-ink` | `#FAF9F6`, `#0F172A` |
| Footer navy | `--tl-footer-bg` = `--hero-grad-1` | `#0A1F2E` |
| Solid section fills | `--tl-section-solid-blue`, `--tl-section-solid-green`, `--tl-on-solid` | cream text ≥ 4.5:1 |

Headings in `main` are **brand blue** (`--tl-blue`); body copy is ink/gray. Dark title bands use cream.

## Typography

- UI, headings, body: **Manrope**, weights 400–700 (variable), `--tl-font`. Arabic: **IBM Plex Sans Arabic** (`--tl-font-ar`); `html[dir="rtl"]` swaps `--tl-font`.
- **Literata** is declared in `home.css` (regular + italic, self-hosted). It is part of the site, so it is the article-body serif for English only. Arabic body uses IBM Plex Sans Arabic.
- Scale (about page, the reference): h1 `clamp(2rem, 4.2vw, 3.25rem)` / 600 / -0.02em / 1.12; h2 `clamp(1.625rem, 3.5vw, 2.25rem)` / 600 / -0.025em / 1.2; h3 `clamp(1.0625rem, 1.8vw, 1.25rem)` / 600; lead `clamp(.9375rem, 1.6vw, 1.0625rem)` / 1.7–1.82; eyebrow .78–.8125rem / 600–800 / uppercase tracking .08–.17em (none in RTL). `text-wrap: balance` on headings, `pretty` on paragraphs.

## Layout

- Container: `width: min(100%, 1220px)` with section padding `clamp(20px, 5vw, 72px)` inline (about); home uses 1120/1180.
- Section rhythm: `.tl-section` `clamp(74px,10vw,116px)` block; about uses compact `clamp(2.5rem, 5vw, 3.5rem)`.
- Hero (about): padding-top `calc(var(--tl-nav-clearance) + 1.25rem)`, 135° gradient `--tl-pale-green` → green 18% on surface, `overflow: hidden`, dark text.
- Nav: floating fixed pill (`--tl-nav-clearance` = 12px + safe-area + 56px). First section clears it. `html` has `scroll-padding-top: var(--tl-nav-scroll-clearance)`.
- Breakpoints actually used: 380, 520, 600/640, 767/768, 900, 1023/1024, 1080, 1119/1120.
- Radius: buttons 12px; cards 28px (`.tl-card`); about radius 12px; pills 999px.
- Shadows: `--tl-shadow` (0 28 80 /.14), `--tl-shadow-soft` (0 18 40 /.10), button shadows use brand rgba.
- Cards (`.tl-card`): 1px `--tl-border`, radius 28px, white→gray gradient, `--tl-shadow-soft`, padding 24px.

## Buttons (only these three exist)

`.tl-btn` base: min-height 50px, padding 0 22px, radius 12px, 700 .95rem Manrope, hover `translateY(-1px)`.
- `--primary`: blue fill, white text. Secondary: green fill, white text. Ghost/nav: blue fill.
- Closing CTA (`.tl-close`, from `public-home.css`): centered, max 36rem, h2 `clamp(1.75rem,4vw,2.35rem)` blue, lead 1.025rem secondary, actions flex-wrap gap .75rem, secondary is outlined blue; stacks under 640px.

## Links, focus, selection

- Body links blue (`--tl-blue`), except buttons. Selection `#1A6B9E` on white.
- Global focus: `:focus-visible { outline: 3px solid rgba(76,175,147,.48); outline-offset: 4px }`.
- Skip link `.tl-skip-link` (in `public-nav`), moves to `#main-content`.
- Motion: smooth scroll only under `prefers-reduced-motion: no-preference`.

## RTL

`dir` on `<html>`; font swap through `html[dir="rtl"]`; `inset-inline-*`, `padding-inline-*`, `margin-inline` used throughout; eyebrow tracking removed in RTL.

## Gaps found in the existing blog CSS (fixed in this overhaul)

The previous `blog.css` used off-palette values (`#075985`, `#102a43`, `#f7fafc`, `#eef8ff`, amber focus ring), its own container width, radius 14/18px and no card hover/focus treatment, so it did not match the site. It also had no mobile category scroller, no TOC column, no table scroll box and no RTL-safe overflow handling.

## Rules for the blog

1. Use the variables above. Where a derived value is needed, define a `--tl-blog-*` alias in `blog.css` that points at a site variable.
2. Only `.tl-btn` + `--primary/--secondary` buttons; closing CTA mirrors `.tl-close`.
3. Logical properties only; no `left`/`right`.
4. Nav and footer partials are unchanged.
