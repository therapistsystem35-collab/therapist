# Batch J — Quiet public-site transfer (design-locked)

**Date:** 2026-10-31  
**Goal:** Move marketing/public pages to React **without redesign** — same CSS, same class names, same layout, same i18n/SEO.  
**Constraint:** Parallel agents own panel batches (**G–I** / Admin). Public work must **not** touch `resources/js/app` panel shell, `react-theme.css` accents, or shared SPA primitives unless coordinated.

**Live rule until flip:** Blade remains production. React public builds in a **shadow** entry; cut over per-route only after parity checks pass.

---

## 1. Why this is different from panel SPA

| Panel `/app` | Public site |
|--------------|-------------|
| New UI parity with Filament Pattern A | **Pixel-preserve** existing marketing |
| `react-theme.css` + `tl-*` tokens | **Keep** `public/css/filament/public/*.css` (+ `public-home.css`, contact picker) as-is |
| Session JSON API | Mostly static + contact/waitlist posts + blog reads |
| Manrope / panel chrome | Manrope + **Literata** + **IBM Plex Arabic** (RTL) — already in public CSS |

**Do not** restyle public pages onto the panel theme. That *is* a design break.

---

## 2. Inventory (freeze set)

### Pages in scope

| Surface | Blade / CSS today | Notes |
|---------|-------------------|--------|
| Home `/{locale}/home` | `home.blade.php` + `home.css` + `public-home.css` + `waiting-list.css` | Largest; hero LCP; waitlist form |
| About | `about.blade.php` + `about.css` + shared `home.css` | |
| Policies | `policies.blade.php` + `policies.css` + `home.css` | |
| Contact | `contact.blade.php` + `contact.css` + phone-picker CSS | POST form |
| Blog index / category / article | `blog/*` + `blog.css` | Dynamic content |
| Waitlist | partial + `POST /waiting-list` | Embedded on home |

### Out of scope (stay Blade)

- Exercise share `/e/{token}`
- Feeds / sitemap / signed blog preview / media
- Webhooks (Whish, Twilio)
- Public Filament panel (already empty)

### Asset freeze list (copy or reference — do not “clean up” mid-port)

```
public/css/filament/public/{home,about,policies,contact,blog,waiting-list}.css
public/css/public-home.css
public/css/public/contact-phone-picker.css
public/Images/**  (homepage.webp, spin-images, …)
public/fonts/manrope/** + ibm-plex-sans-arabic/**
lang/**/public/**  (seo + page strings)
resources/views/public/**  (source of truth for markup until flip)
```

---

## 3. Save / embed / export — three artifacts (do these first)

Do this **before** any React markup. Artifacts live under something like:

`docs/[09] Sweid/react-conversion/public-freeze/`  
(or `storage/app/public-freeze/` if binaries are large — keep screenshots out of git if needed; commit HTML + CSS checksums).

### A. Design freeze pack (“export”)

1. **Checksum manifest** of every CSS/image/font in the freeze list (`sha256` + path).
2. **CSS snapshot copy** of the freeze CSS files into `public-freeze/css/` (immutable baseline).
3. **Route matrix:** locale (`en`/`ar`) × page × desktop/mobile viewport sizes.

### B. Rendered HTML golden (“save”)

For each route × locale, capture **server-rendered Blade HTML** (authenticated as guest):

```bash
# example — exact tooling flexible
php artisan tinker --execute="echo view('public.about', [...])->render();"
# or curl -H 'Accept-Language: …' https://staging/{locale}/home > golden/en-home.html
```

Store:

- Full document HTML (or body + critical head links)
- Note CSP nonce / Vite hashes as **strip-before-diff** noise

These goldens are the markup contract for JSX conversion.

### C. Visual baseline (“embed” reference)

- Full-page screenshots: home / about / policies / contact / blog index / one article — **en + ar**, desktop (1280) + mobile (390).
- Optional: Playwright/Chromium script checked into `tests/Browser/Public/` later for regression.

**“Embed” option for gradual cutover:** keep Blade as the live document and only mount small React islands where needed (waitlist/contact). Prefer **full-page shadow React** for marketing pages once CSS is shared — islands still force dual maintenance. Use islands only if a single form must ship early.

---

## 4. Quiet transfer architecture

### Separate from panel SPA

| Concern | Choice |
|---------|--------|
| Vite entry | **New** e.g. `resources/js/public/main.tsx` + `resources/css/public-site.css` (imports freeze CSS **verbatim**) |
| Blade host | `resources/views/public-spa.blade.php` (or per-route) — **not** `spa.blade.php` / `#react-root` panel |
| Router | Own React router **or** Laravel serves one URL → one React page (simpler SEO) |
| Theme | **No** `react-theme.css` / panel `tl-*` for marketing chrome |
| URL | Keep `/{locale}/home`, `/about`, … — same routes; swap view/controller when green |

Panel agents keep owning `/app/**`. Public entry must not import AppShell / FormModal / panel Query defaults unless a form truly needs them (prefer fetch + existing JSON waitlist/contact endpoints).

### Markup port rule (no redesign)

1. Convert Blade → JSX **mechanically**: same tags, same classes, same structure.
2. Replace `@lang` / `__()` with the same keys via a small i18n loader (JSON export of `lang/*/public/*` or Laravel-provided `window.__PUBLIC_I18N__` from Blade host).
3. Replace `asset()` with same public paths.
4. Replace `@csrf` forms with existing POST endpoints + CSRF cookie/header (same as SPA client pattern, or classic form POST).
5. Keep JSON-LD, canonical, hreflang in the **Blade host** `<head>` initially (SEO-safe); move to React Helmet/`<head>` only after parity.

### CSS port rule

1. Point the public Vite/CSS entry at the **same files** (or freeze copies).
2. **Forbidden in J:** Tailwind restyle, token remaps, “while we’re here” spacing tweaks, merging into `react-theme.css`.
3. Any CSS bugfix = fix in the shared CSS file used by **both** Blade and React until Blade dies.

### Data / writes

| Action | Approach |
|--------|----------|
| Contact POST | Keep `ContactController@store`; React posts same fields + CSRF |
| Waitlist POST | Keep `WaitingListController` JSON/XHR behavior |
| Blog lists/articles | Thin JSON read API **or** SSR props injected by Laravel into the host Blade (`@json($article)`) — prefer **props injection** first to avoid redesigning blog cards around a new resource shape |

---

## 5. Phased plan (quiet)

| Phase | Work | Exit |
|------:|------|------|
| **J0** ✅ Freeze | `php artisan public:freeze` → `public-freeze/` checksums + CSS snapshots + HTML goldens; screenshots optional (see `screenshots/README.md`) | Manifest + goldens committed |
| **J1** ✅ Shadow shell | Vite `resources/js/public/main.tsx` + `public-spa.blade.php` + `/__react/{locale}/{page}` (local or `PUBLIC_REACT_PREVIEW`) | CSS loads; empty outlet OK |
| **J2** Static pages | About → Policies → Contact (read) — JSX from goldens, shared nav/footer components extracted **by cut-paste**, not redesign | Visual diff ≤ tolerance vs screenshots |
| **J3** Home | Port sections in order (nav → hero → … → waitlist); waitlist last | Same |
| **J4** Blog | Index/category/show with injected props or read API; keep `blog.css` | Same + pagination/TOC behavior |
| **J5** Writes | Contact + waitlist wired; Pest feature tests | No double-submit / CSRF regressions |
| **J6** Flip | Per-route: Laravel returns React host instead of classic Blade; remove `?react=1` | Blade views deleted only after soak |
| **J7** Cleanup | Drop duplicate Blade; keep freeze pack until one release later | |

**Parallelism:** J0–J1 can run while **I** finishes — only add files under `resources/js/public/**`, `resources/css/public-site.css`, freeze docs, and optional preview routes. Do not edit panel `App.tsx` / `react-theme.css`.

---

## 6. Parity gates (do not flip without)

1. **CSS checksum** still matches freeze (or intentional shared fix documented).
2. **Class-list diff:** golden HTML classes ⊆ React DOM classes for main landmarks (hero, nav, footer, sections).
3. **Screenshot diff** (en + ar, desktop + mobile) under agreed threshold.
4. **SEO head** still present: title, description, canonical, hreflang, OG/Twitter, JSON-LD.
5. **RTL:** `dir="rtl"` + IBM Plex path on `ar` unchanged.
6. **Forms:** contact + waitlist success/error paths match Blade.
7. **Perf:** homepage LCP image still preloaded; no accidental blocking of waiting-list CSS strategy without equivalent.

---

## 7. What “embed” means in practice (pick one)

| Mode | When to use |
|------|-------------|
| **A. Shadow full page (recommended)** | Whole page React behind preview flag; Blade live until J6 |
| **B. Blade host + React island** | Only if one widget (waitlist) must ship early; rest stays Blade |
| **C. iframe embed of React preview** | Avoid — SEO and height issues; use only for internal design review if needed |

Default: **Mode A**.

---

## 8. Explicit non-goals

- No public redesign, no new marketing components library.
- No merging public into `/app` panel router.
- No Sanctum; same-origin CSRF for posts only.
- No forcing `react-theme.mdc` onto Literata/marketing sections.
- Exercise-share and webhooks stay Blade.

---

## 9. Suggested first PR (J0 only)

1. Add this plan (done) + `public-freeze/MANIFEST.md` with file list + checksum script (`php` or `sha256sum`).
2. Commit CSS freeze copies **or** generate checksums without duplicating large binaries.
3. Script: dump HTML goldens for `en/home`, `ar/home`, about, policies, contact (blog optional in J0).
4. Do **not** add React public entry until J0 is reviewed.

After J0, J1 can proceed without blocking panel cutover.
