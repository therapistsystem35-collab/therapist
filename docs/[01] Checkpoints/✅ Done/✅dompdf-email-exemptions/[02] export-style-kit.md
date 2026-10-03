# DomPDF export style kit

Shared partials live under [`resources/views/exports/partials/`](../../../resources/views/exports/partials/).

## Accents (do not unify)

| Audience | Accent | Reports |
|----------|--------|---------|
| Clinical (physio/admin) | `#1a56db` | `patient-record`, `case-report`, `therapist-export-case-report` |
| Patient portal | `#0ea5e9` | `patient-case-report`, `patient-session-report` |
| Ops / finance | `#1a6b9e` | `analytics-report`, `income-statement-report` |

## Logo widths

| Audience | CSS `.logo` width |
|----------|-------------------|
| Clinical / patient | `180px` (matches `ExportLogoHelper::DISPLAY_WIDTH`) |
| Ops | `160px` |

## Partials

| Partial | Use |
|---------|-----|
| `base-styles` | `@include` inside `<style>` — reset, body, header border accent, section-title, tables, muted/empty, footer CSS |
| `arabic-text` | Clinical trio only — Amiri `@font-face` + `.arabic-text` / `.arabic-text--mixed` |
| `document-header` | `@component` with slot = right column (`clinic-info` or `header-right`) |
| `footer-confidential` | Table footer (clinical / patient) |
| `footer-fixed` | Fixed bottom footer (analytics / income) |
| `logo` | Existing base64 logo img |

## Example

```blade
<style>
    @include('exports.partials.base-styles', [
        'accent' => '#1a56db',
        'bodyFontSize' => '13px',
        'logoWidth' => '180px',
    ])
    @include('exports.partials.arabic-text')
    {{-- view-specific CSS below --}}
</style>

@component('exports.partials.document-header', ['rightClass' => 'clinic-info'])
    <div class="clinic-name">TheraLink Team</div>
    ...
@endcomponent

@include('exports.partials.footer-confidential', [
    'right' => 'Generated '.now()->format('M d, Y \\a\\t H:i'),
])
```
