# DomPDF & transactional email — engine exemption policy

**Status:** Intentional contract (not open UI debt).  
**Guard:** [`tests/Unit/Architecture/InlineStylesGuardTest.php`](../../../tests/Unit/Architecture/InlineStylesGuardTest.php)  
**Export kit:** [`[02] export-style-kit.md`](./[02]%20export-style-kit.md)

## Hard rule

Never migrate DomPDF exports, appointment print views, or transactional HTML mail to Tailwind utilities, Vite CSS, or linked stylesheets. DomPDF and major email clients will break or strip styling.

## Exempt paths (inline `style=""` / `<style>` allowed)

| Path pattern | Engine |
|--------------|--------|
| `resources/views/exports/**` | DomPDF |
| `resources/views/filament/**/appointments/*-print.blade.php` | DomPDF |
| `resources/views/filament/**/appointments/partials/pdf-header.blade.php` | DomPDF |
| `resources/views/mail/**` | HTML email clients |

## Dynamic runtime allowlist (core UI)

These remain allowed outside exempt paths:

- Alpine `x-cloak` fallback: `style="display: none;"`
- Interpolated metrics: `width` / `height` / `min-height` / `background` with `{{ ... }}`
- Pure CSS custom properties: `style="--sidebar-width: 16rem;"`

Hardcoded colors, margins, borders, fonts in panel Filament views are **forbidden**.

## Appointment print vs export kit

- **Exports** use the shared DomPDF kit under `exports/partials/` (see kit doc).
- **Appointment day/week/month print** keep their own CSS files loaded via `file_get_contents` + `pdf-header` partial. Do not force them onto the export kit.

## Mail

Only `mail/contact-form-received.blade.php` is a fully branded HTML email today. Keep its Arial / `#207FBF` tokens local — do **not** merge with DomPDF DejaVu accents.
