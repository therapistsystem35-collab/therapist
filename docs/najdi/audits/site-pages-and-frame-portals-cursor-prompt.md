# TheraLink — Site Pages + Wall-Frame Nav Portals (Final Report)

> Status: **Implemented** (with explicit caveats noted below).
> Saved: `docs/najdi/audits/site-pages-and-frame-portals-cursor-prompt.md`
> Date: Sunday, 2026-07-19

---

## What was implemented

### 1. New public pages

| Page | Route | View | CSS | Notes |
|---|---|---|---|---|
| About Us | `/about` | `resources/views/public/about.blade.php` | `public/css/filament/public/about.css` | Draft marketing copy, clearly marked for Najdi replacement. |
| Policies | `/policies` | `resources/views/public/policies.blade.php` | `public/css/filament/public/policies.css` | **Placeholder-only legal content** with a visible banner. No authoritative legal language. |

Both routes are registered in `routes/web.php` as public `Route::view()` routes under the `web` middleware.

### 2. Shared nav and footer

Created reusable partials:

- `resources/views/partials/public-nav.blade.php`
- `resources/views/partials/public-footer.blade.php`

Updated `resources/views/public/home.blade.php` to include them. The navbar now contains:

- **Logo** (`public/Images/Logo-dashboards.png`)
- **Home** → `/home`
- **About Us** → `/about`
- **Policies** → `/policies`
- **Contact Us** → `/contact`
- **Sign in** → `/login`

The footer repeats the same page links plus the copyright line.

### 3. Logo and color palette

The public landing CSS (`public/css/filament/public/home.css`) was updated to use the logo colors:

| Token | Old | New (logo-matched) |
|---|---|---|
| `--tl-blue` | `#207FBF` | `#3482B9` |
| `--tl-green` | `#4CAF93` | `#68C398` |
| `--tl-pale-blue` | `#EAF5FA` | `#E8F4FA` |
| `--tl-pale-green` | `#EAF7F2` | `#EAF8F2` |

All hardcoded `rgba(32, 127, 191, ...)` and `rgba(76, 175, 147, ...)` tints in the CSS were remapped to the new logo colors. The 3D scene palette in `public/js/filament/public/home-workspace-config.js` was also updated so the wall panels, care-path, and accents match the new brand colors.

### 4. Clickable wall-frame portals (Option A)

Implemented after the user approved proceeding with Option A:

- The three wall frames are now labelled **About** → `/about`, **Policies** → `/policies`, and **Contact** → `/contact` (left to right, matching the nav reading order).
- The wall-chapter copy card was updated to describe the new portal purpose:
  - Title: **“About, policies, contact.”**
  - Support: *“Learn about TheraLink, read our policies, or get in touch.”*
- Raycaster-based hover/click was added in `public/js/filament/public/home-workspace.js`:
  - On hover the active frame lifts forward slightly and the accent strip brightens (matte only — no new glow).
  - Clicking a frame navigates to its destination page.
  - A small drag threshold prevents navigation when the user is scrolling.
  - The cursor changes to `pointer` on hover.
  - Frame portals are disabled on mobile; the nav/footer links remain the primary path.
- The canvas receives `pointer-events: auto` only when the scene is ready (class `tl-hero__canvas--interactive`), so the rest of the hero UI remains usable.

### 5. Accessibility

The real, accessible route to every page is via the nav and footer `<a href>` links. The frame portals are an enhancement only. The wall-chapter copy card also describes the portals in real DOM text.

---

## Verification performed

| Check | Result |
|---|---|
| `php -l routes/web.php` | No syntax errors. |
| `php artisan route:list` | `/about` and `/policies` registered. `/home` remains via Filament public panel. |
| `curl http://localhost:8080/about` | HTTP 200, renders nav + content + footer. |
| `curl http://localhost:8080/policies` | HTTP 200, renders nav + placeholder banner + footer. |
| `curl http://localhost:8080/home` | HTTP 200, nav/footer updated, scene scripts present. |
| `curl http://localhost:8080/contact` | HTTP 404 (expected — contact page not yet landed). |
| `node --check` on `home-workspace.js`, `home-workspace-scene.js`, `home-workspace-config.js` | No syntax errors. |
| Static assets (CSS, JS, logo) | All return HTTP 200. |

No full PHP test suite was run per the task instructions (baseline invalid, defer to batch time).

---

## Critical caveats / remaining work for Najdi

1. **Contact page not rebuilt.** The navbar links to `/contact`, but the page still 404s in this checkout. The Track C “land contact on dev” task must still be run to bring the approved contact form into `dev`. This implementation adds the link only; it does **not** create or rebuild the contact page or its form.
2. **Policies content is placeholder only.** The policies page contains only headings, layout, and clearly-marked placeholder text. A visible banner states that content is pending legal review. Real privacy, terms, PHI, and cookie language must be written/reviewed by Najdi or counsel before publication.
3. **About copy is draft.** The About page copy is marked `[DRAFT]` for Najdi to replace with the real story/team.
4. **Frame portal mapping is arbitrary.** The left-to-right mapping About → Policies → Contact was chosen to match the nav reading order. Najdi may want a different semantic mapping or different wall-chapter copy.
5. **Deploy / batching.** This work has not been committed or pushed; Git is Najdi’s.

---

## Files changed

### New
- `resources/views/public/about.blade.php`
- `resources/views/public/policies.blade.php`
- `resources/views/partials/public-nav.blade.php`
- `resources/views/partials/public-footer.blade.php`
- `public/css/filament/public/about.css`
- `public/css/filament/public/policies.css`

### Modified
- `routes/web.php` — added `/about` and `/policies` routes.
- `resources/views/public/home.blade.php` — now includes shared nav/footer partials.
- `public/css/filament/public/home.css` — new logo nav styles, footer links, and logo-matched color palette.
- `public/js/filament/public/home-workspace-config.js` — logo-matched 3D scene colors.
- `public/js/filament/public/home-workspace-scene.js` — frame labels updated to About/Policies/Contact; panels exposed for raycasting; hover offset added.
- `public/js/filament/public/home-workspace.js` — wall-chapter copy updated; raycaster hover/click navigation added.

### Audit deliverable
- `docs/najdi/audits/site-pages-and-frame-portals-cursor-prompt.md` (this file).
