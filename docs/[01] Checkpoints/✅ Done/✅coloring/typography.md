# TheraLink — Typography (Manrope)

**Date:** 2026-10-03  
**Authority face:** [Manrope](https://fonts.google.com/specimen/Manrope) (self-hosted)  
**Token source:** [`public/css/filament/shared/manrope.css`](../../../public/css/filament/shared/manrope.css)

---

## Type roles

| Role | Weight | Size | Utility / mapping |
|------|--------|------|-------------------|
| Dashboard / page H1 | 700 | 28px | `.tl-type-dashboard`, panel page titles |
| Patient / person name | 600 | 16px | `.tl-type-name`, list + profile names |
| Section | 600 | 15px (14–16 band) | `.tl-type-section`, section card / PCD titles |
| Body | 400 | 14px (14–15 band) | `.tl-type-body`, panel root default |
| Labels | 500 | 12px (12–13 band) | `.tl-type-label`, stat/meta labels |
| Numbers / stats | 600–700 | inherit size | `.tl-type-stat`, KPI values |

CSS variables: `--tl-type-*-size` / `--tl-type-*-weight` / `--tl-font-sans`.

---

## Where Manrope is wired

| Surface | How |
|---------|-----|
| Admin / Physio / Patient | `->font('Manrope', …, LocalFontProvider::class, …)` on each PanelProvider |
| Auth (`login.css`) | `@import` shared `manrope.css` + `font-family: var(--tl-font-sans)` |
| HTTP errors | same via `errors.css` |
| Public marketing | already `--tl-font: Manrope` in `home.css` |
| Chart.js (analysis / admin analytics / AI usage) | `Chart.defaults.font.family = 'Manrope, …'` |

---

## Intentional exceptions (do not “fix”)

| Surface | Face | Why |
|---------|------|-----|
| Public “Getting Started” | **Literata** | One marketing display accent |
| Public Arabic (`/ar/*`) | **IBM Plex Sans Arabic** | Manrope file is Latin-only |
| PDF / Dompdf exports | **DejaVu Sans** + **Amiri** | Dompdf cannot use Manrope WOFF2 safely |
| Mail HTML | **Arial / Helvetica** | Email client safe stack |
| Mono (codes / confirm strings) | `ui-monospace` / `font-mono` | Not a brand face |

---

## Smoke checklist

- [ ] Physio dashboard greeting is Manrope 700 / 28px  
- [ ] Patients list name column is Manrope 600 / 16px  
- [ ] Case detail PCD section titles ~15px / 600  
- [ ] Pattern A modal text inherits Manrope  
- [ ] Admin + Patient page H1s match dashboard role  
- [ ] Login / forgot-password use Manrope (not system UI)  
- [ ] Public home EN = Manrope; AR headings/body = IBM Plex where RTL  
- [ ] Getting Started section still Literata  
- [ ] Export PDF still DejaVu/Amiri (unchanged)

---

## Follow-ups

1. Rebuild Vite panel asset when Node is available (`npm run build`) so `public/build/assets/filament-panel-*.css` `--font-sans` matches Manrope (source already updated in `resources/css/filament-panel.css`). Filament runtime font does **not** depend on that build — `LocalFontProvider` loads `manrope.css` directly.  
2. Opportunistic page CSS: replace leftover size literals with `--tl-type-*` when touching files.  
3. Optional later: delete unused Inter WOFF2 under `public/fonts/filament/filament/inter/` after confirming nothing references it.
