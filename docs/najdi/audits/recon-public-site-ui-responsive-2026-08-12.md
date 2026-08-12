# Public Site UI / Responsive Recon - 2026-08-12

Scope: recon only for public `/about`, `/contact`, and `/home`. No Blade/CSS/JS implementation changes were made.

Local preview checked through `http://127.0.0.1:8080` where available. Browser automation was not available in the workspace/container, so viewport ranges below are derived from the served markup plus CSS breakpoints and geometry.

## Issue 1 - Sticky header overlaps hero heading on `/about`

### Root cause

The shared public nav is `position: fixed` with `z-index: 100`, so it is removed from normal document flow and will cover page content whenever that content scrolls underneath it. `/about` adds initial hero top padding to clear the fixed nav at page load, but that padding only protects the top-of-page state; it does not prevent the fixed nav from overlaying the hero heading during manual scroll.

### File(s) / selector(s) involved

- `resources/views/public/about.blade.php:29` includes the shared nav partial.
- `resources/views/partials/public-nav.blade.php:3` renders `<header class="tl-nav" data-public-nav>`.
- `public/css/filament/public/home.css:439-458` sets `.tl-nav { position: fixed; top: calc(12px + env(safe-area-inset-top)); z-index: 100; ... }`.
- `public/css/filament/public/about.css:25-30` sets `.tl-about-main` with `padding-top: 0` and only `scroll-margin-top`.
- `public/css/filament/public/about.css:107-114` sets `.tl-about-hero` top padding for initial fixed-nav clearance.

### Viewport range where it reproduces

Expected at any viewport where the page can scroll under the fixed header. It is most visible on desktop widths just above the mobile-nav breakpoint, including about `1086px`, and should also be possible at `1167px`, `1429px`, and full desktop. At `351px`, `847px`, and `857px`, the nav switches to compact mobile styles at `max-width: 1080px`, but it remains fixed, so content can still pass underneath while scrolling.

### Shared root cause

Shares the same shared-header positioning root cause as Issue 4. `/about` and `/contact` both include `partials.public-nav` and both load `public/css/filament/public/home.css` for the nav.

### Proposed minimal fix

Decide whether the public nav should remain fixed while allowing content underneath, or whether public pages should preserve a non-overlap zone. If non-overlap is desired, the smallest shared fix is to adjust the public nav/page offset strategy centrally rather than patching `/about` alone.

## Issue 2 - Inconsistent audience-card border colors on `/about`

### Root cause

The three audience cards are not using one consistent top-border color. The base audience-card selector sets all cards to blue, then `nth-child(2)` and `nth-child(3)` override the second and third card to green.

### File(s) / selector(s) involved

- `resources/views/public/about.blade.php:228-250` renders the "Solo therapists", "Growing practices", and "Multi-therapist clinics" cards inside `.tl-about-audience__cards`.
- `public/css/filament/public/about.css:496-498` sets `.tl-about-audience__cards .tl-about-card { border-top: 3px solid var(--tl-about-blue); }`.
- `public/css/filament/public/about.css:500-506` overrides cards 2 and 3 with green top borders.

### Viewport range where it reproduces

The color mismatch exists at all tested widths because these selectors are not breakpoint-scoped. It is especially obvious at `847px`, `857px`, and `351px` because the card grid wraps from three columns to two columns at `max-width: 1080px` and to one column at `max-width: 768px`.

### Shared root cause

Does not share a root cause with the sticky-header issues. This is a local `/about` audience-card CSS override.

### Proposed minimal fix

Remove the `nth-child` top-border overrides or change them to the same chosen token as the base rule. Keep one source of truth for `.tl-about-audience__cards .tl-about-card` border color.

## Issue 3 - Mobile hamburger menu on `/contact` shows wrong content

### Root cause

Not reproduced in the current local served `/contact` markup. The `/contact` mobile drawer renders the expected links: Home, About Us, Policies, Contact Us, and Sign in. The reported labels "Patient / Appointments / Records / Sessions / Reports / Therapist" do not appear in the served `/contact` page content, except unrelated copy saying "Therapist accounts...".

Those reported labels do exactly match the `/about` hero connection map, not a homepage carousel and not the shared nav drawer.

### File(s) / selector(s) involved

- `resources/views/public/contact.blade.php:26` includes the shared nav partial.
- `resources/views/partials/public-nav.blade.php:38-50` renders the mobile nav drawer with the expected public-site links.
- `public/js/filament/public/public-nav.js:4-21` selects `[data-public-nav]`, `[data-nav-toggle]`, and `[data-nav-menu]`, then toggles `hidden`.
- `public/css/filament/public/home.css:2350-2509` defines the mobile-nav breakpoint and drawer styling at `max-width: 1080px`.
- The reported non-nav labels are rendered by `resources/views/public/about.blade.php:78-104`.
- Their mobile stacked visual treatment is controlled by `public/css/filament/public/about.css:678-826`.

### Viewport range where it reproduces

Current local `/contact`: not reproducible at the relevant mobile range (`max-width: 1080px`, including `351px`, `847px`, and `857px`) based on served markup and CSS. The About connection-map labels are present on `/about` at all widths and become a vertical mobile/tablet list at `max-width: 768px`.

### Shared root cause

No confirmed shared root cause with the sticky-header issues. The z-index part also does not reproduce from current CSS: the drawer is inside `.tl-nav`, and `.tl-nav` has `z-index: 100`, while the contact hero/title has no competing z-index.

### Proposed minimal fix

Do not change code until this is reproduced from the same environment as the screenshot. First verify whether the screenshot was actually from `/about`, from a stale deployment/cache, or from a page with stale compiled assets; if the z-index overlap is reproduced elsewhere, fix it in the shared nav layer rather than in `/contact`.

## Issue 4 - Sticky header overlaps scrolled form content on `/contact`

### Root cause

Same fixed-header behavior as Issue 1. The shared `.tl-nav` is fixed and overlays normal document content. `/contact` reserves top space only in the hero for the initial page state; the form section and aside content are normal scrolling content, so the fixed nav can cover text such as the "Safety and privacy" block when scrolled to that position.

`/contact` has `scroll-margin-top` on inputs and alerts, but those only help when the browser scrolls a focused/anchored control into view. They do not prevent arbitrary scroll positions from placing the aside copy behind the fixed header.

### File(s) / selector(s) involved

- `resources/views/public/contact.blade.php:26` includes the shared nav partial.
- `resources/views/partials/public-nav.blade.php:3` renders the shared `.tl-nav`.
- `public/css/filament/public/home.css:439-458` sets the fixed nav and `z-index: 100`.
- `public/css/filament/public/contact.css:13-17` sets `.tl-contact-main { padding-top: 0; overflow: clip; }`.
- `public/css/filament/public/contact.css:28-36` gives the hero initial fixed-nav clearance.
- `resources/views/public/contact.blade.php:296-304` renders the "Safety and privacy" aside block.
- `public/css/filament/public/contact.css:390-408` styles the aside/info blocks.
- `public/css/filament/public/contact.css:169-175` and `329-333` define `scroll-margin-top` only for controls/alerts.

### Viewport range where it reproduces

Expected wherever `/contact` has enough vertical scroll for the aside/form content to pass under the fixed nav. The reported `1429x667` case is consistent with the two-column layout because `.tl-contact-grid` remains two columns above `1080px`; it should also be possible at `1167px` and full desktop. At `847px`, `857px`, and `351px`, the grid stacks at `max-width: 1080px`, but the nav remains fixed, so ordinary scroll-under overlap remains possible.

### Shared root cause

Confirmed shared root cause with Issue 1: both pages use `partials.public-nav`, and both rely on the same `.tl-nav` fixed positioning from `public/css/filament/public/home.css`.

### Proposed minimal fix

Address this together with Issue 1 in the shared public-nav/page offset model. If the intended behavior is "content never passes under the nav", make the header participate in layout or add a shared top-safe scroll/content strategy; do not add a one-off contact-only patch unless the design intentionally differs by page.

## Issue 5 - Missing connector line between preview cards on `/home`

### Root cause

The connector exists in the markup as `.tl-ph-handoff__thread`, but homepage responsive CSS hides it at `max-width: 960px`. At the same breakpoint, the handoff layout changes from absolute-positioned cards to a two-column grid, so at `857px` the two cards remain side by side but the connector and ambient dots are hidden.

### File(s) / selector(s) involved

- `resources/views/public/home.blade.php:121-152` renders the connector SVG `.tl-ph-handoff__thread`, path, endpoints, and pulse.
- `resources/views/public/home.blade.php:154-170` renders the two preview cards.
- `public/css/public-home.css:353-370` styles the connector SVG/path for desktop.
- `public/css/public-home.css:396-407` absolutely positions the desktop cards to match the SVG path.
- `public/css/public-home.css:1193-1247` switches the hero scene to a tablet/mobile two-column grid and hides `.tl-ph-handoff__thread` and `.tl-ph-handoff__ambient`.
- `public/css/public-home.css:1520-1532` stacks the cards to one column only at `max-width: 380px`.

### Viewport range where it reproduces

Connector visible above `960px`, including `1167px`, `1429px`, and full desktop. Connector hidden at `960px` and below, including `857px`, `847px`, and `351px`. The awkward mid-width gap specifically occurs from `381px` through `960px`, where the cards are still side by side but the connector is removed.

### Shared root cause

Does not share a root cause with the sticky-header issues. This is homepage-only responsive CSS.

### Proposed minimal fix

Align the connector visibility breakpoint with the card layout breakpoint. Either keep a simplified connector for the `381px-960px` two-column card layout, or hide it only once the cards truly stack.
