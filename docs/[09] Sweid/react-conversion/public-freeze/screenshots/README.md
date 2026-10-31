# Screenshots (visual baseline)

Binaries are **not** required in git. Capture locally or in CI and keep next to this folder:

Naming: `{locale}-{page}-{desktop|mobile}.png`  
Examples: `en-home-desktop.png`, `ar-contact-mobile.png`

| Viewport | Width | Height |
|----------|------:|-------:|
| desktop | 1280 | 800+ (full page) |
| mobile | 390 | 844+ (full page) |

Capture guest sessions against **live Blade** URLs (not `/__react` until J2+ parity).

Regenerate after intentional shared CSS fixes; update freeze checksums in the same change.
