# Public site design freeze (Batch J0)

Regenerate anytime CSS/i18n/markup baselines change:

```bash
php artisan public:freeze
```

| Artifact | Purpose |
|----------|---------|
| `MANIFEST.md` / `checksums.sha256` | SHA-256 of CSS, fonts, key images, `lang/*/public` |
| `css/` | Immutable CSS snapshots (design lock) |
| `golden/` | Normalized Blade HTML (en/ar × home/about/policies/contact) |
| `ROUTE-MATRIX.md` | Locale × page × viewport checklist |
| `screenshots/` | Optional visual binaries (gitignored) |

**J1 preview:** `/__react/{locale}/{page}` — on when `APP_ENV=local` or `PUBLIC_REACT_PREVIEW=true`. Blade marketing stays production.
