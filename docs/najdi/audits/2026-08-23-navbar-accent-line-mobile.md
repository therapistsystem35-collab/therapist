# Mobile Navbar Accent Line Recon

Date: 2026-08-23

Scope: Phase 1 read-only recon plus this audit file. No navbar implementation changes made.

## Files inspected

- `resources/views/partials/public-nav.blade.php`
- `resources/views/partials/public-locale-switcher.blade.php`
- `public/css/filament/public/home.css`

## Navbar markup

The public navbar is rendered by `resources/views/partials/public-nav.blade.php`.

Relevant structure:

```blade
<header class="tl-nav" data-public-nav>
    <a class="tl-nav__logo" ...>
        <span class="tl-nav__logo-crop">
            <img class="tl-nav__logo-img" ...>
        </span>
    </a>

    <nav class="tl-nav__links tl-nav__links--desktop" ...>...</nav>

    <div class="tl-nav__actions">...</div>

    <button class="tl-nav__menu-button" data-nav-toggle>...</button>

    <nav id="tl-public-mobile-menu" class="tl-nav__mobile-menu" data-nav-menu hidden>
        ...
    </nav>
</header>
```

There is no Blade child element dedicated to the decorative accent/filament line. The visual is produced by CSS on `.tl-nav::before`.

## Relevant desktop CSS

Source: `public/css/filament/public/home.css`

```css
.tl-nav {
    position: fixed;
    top: var(--tl-nav-top-offset);
    left: 10%;
    z-index: 100;
    display: flex;
    align-items: center;
    justify-content: flex-start;
    gap: 16px;
    width: 80%;
    min-height: var(--tl-nav-height);
    padding: 6px 22px;
    overflow: hidden;
    isolation: isolate;
    background: #ffffff;
    border-radius: 9999px;
    box-shadow: ...;
}

.tl-nav::before {
    content: "";
    position: absolute;
    inset: -30% -8%;
    z-index: 0;
    pointer-events: none;
    background-image: url("data:image/svg+xml,...");
    background-repeat: no-repeat;
    background-position: center;
    background-size: 100% 100%;
}

.tl-nav > * {
    position: relative;
    z-index: 1;
}
```

The pseudo-element is positioned relative to `.tl-nav` itself, because `.tl-nav` is positioned. It intentionally extends outside the nav box via `inset: -30% -8%`, but desktop clips it because `.tl-nav` has `overflow: hidden` and `border-radius: 9999px`.

The SVG includes one blue-ish path:

```css
stroke='rgba(32,127,191,0.12)'
```

That path is likely the visible blue vertical accent on the right side.

There is also a desktop interaction override:

```css
.tl-nav:has(.tl-nav__locale.is-open) {
    overflow: visible;
}
```

That appears intentional so the desktop locale dropdown can escape the clipped pill.

## Relevant mobile CSS

Source: `public/css/filament/public/home.css`

```css
@media (max-width: 1080px) {
    :root {
        --tl-nav-height: 52px;
        --tl-nav-scroll-clearance: calc(var(--tl-nav-clearance) + 14px);
        --tl-hero-safe-top: calc(var(--tl-nav-clearance) + 18px);
    }

    .tl-nav {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        min-height: var(--tl-nav-height);
        padding: 4px 14px 4px 16px;
        overflow: visible;
    }

    .tl-nav__mobile-menu {
        position: absolute;
        top: calc(100% + 8px);
        right: 0;
        left: 0;
        ...
    }
}
```

There is no mobile override for `.tl-nav::before`, so the desktop `inset: -30% -8%` carries unchanged into mobile. The mobile rule also changes `.tl-nav` from `overflow: hidden` to `overflow: visible`.

No separate `right`, `top`, or `height` values exist for this accent line. Its effective desktop and mobile geometry is controlled by `inset: -30% -8%`, which means:

- top/bottom: `-30%`
- inline start/end: `-8%`
- height: nav height plus 60%
- width: nav width plus 16%

The mobile menu itself uses `right: 0`, `left: 0`, and `top: calc(100% + 8px)`, but that applies to the dropdown panel, not the accent pseudo-element.

## Root cause

The decorative nav surface lives on `.tl-nav::before`, positioned against `.tl-nav` and deliberately oversized by `inset: -30% -8%`.

On desktop, the pill clips this pseudo-element through:

```css
.tl-nav {
    overflow: hidden;
    border-radius: 9999px;
}
```

On mobile, the breakpoint changes the same `.tl-nav` to:

```css
overflow: visible;
```

That makes the oversized pseudo-element visible outside the rounded pill. Because the SVG's right-side blue path is part of the oversized background, it can poke past the right border-radius on narrow viewports.

The mobile `overflow: visible` is probably there so the absolutely positioned `.tl-nav__mobile-menu` dropdown can render outside the header pill. It should not be removed blindly without accounting for the dropdown.

## Proposed fix options

Preferred: add a mobile-scoped clipping layer for the pseudo-element while preserving menu overflow.

Possible approach:

- Keep `.tl-nav { overflow: visible; }` in the existing `@media (max-width: 1080px)` block so the mobile menu can still escape the header.
- In that same mobile block, constrain `.tl-nav::before` to the pill bounds instead of the oversized desktop inset:

```css
@media (max-width: 1080px) {
    .tl-nav::before {
        inset: 0;
        border-radius: inherit;
    }
}
```

This keeps the pseudo-element inside `.tl-nav`'s rounded shape without altering desktop behavior or the mobile dropdown positioning. Because the pseudo-element is behind all nav children (`z-index: 0`; children are `z-index: 1`), this should not affect interactions.

Alternative: restructure markup/CSS to put the decorative surface inside a clipped child layer, leaving `.tl-nav` overflow visible for menus. That is more robust if future decorative layers need oversized art, but it requires touching Blade plus CSS and has a wider implementation surface.

## Recommendation

Use the scoped mobile CSS override first. It is the narrowest fix, touches only `public/css/filament/public/home.css`, preserves desktop clipping/locale behavior, and avoids Blade changes.

Stop gate: wait for Najdi to confirm whether to proceed with the scoped mobile CSS override or the clipped child-layer restructuring.
