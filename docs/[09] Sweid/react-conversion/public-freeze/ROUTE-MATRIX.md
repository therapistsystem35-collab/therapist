# Public freeze — route × locale × viewport matrix

Used for HTML goldens (J0) and screenshot baselines (manual / later CI).

| Page | EN | AR | Desktop 1280 | Mobile 390 |
|------|----|----|--------------|------------|
| Home | `/en/home` | `/ar/home` | required | required |
| About | `/en/about` | `/ar/about` | required | required |
| Policies | `/en/policies` | `/ar/policies` | required | required |
| Contact | `/en/contact` | `/ar/contact` | required | required |
| Blog index | `/en/blog` | `/ar/blog` | J0 optional | J0 optional |
| Blog article | `/en/blog/{slug}` | `/ar/blog/{slug}` | J4 | J4 |

**RTL:** `ar` routes must keep `dir="rtl"` and IBM Plex Arabic.

**Preview (J1):** `/__react/{locale}/{page}` where `page` ∈ `home|about|policies|contact` — gated by `PUBLIC_REACT_PREVIEW` or `APP_ENV=local`.
