# Blog UI verification (2026-10-17)

Method: real Chromium (Playwright) against an isolated copy of the app (separate throwaway database, local image disk, never the dev database or the R2 bucket). Screenshots are in `docs/najdi/audits/blog-ui/` (git-ignored, temporary).

## Public blog
- Overflow sweep: `/en/blog`, `/ar/blog`, category, article EN, article AR and page 2 at 320, 360, 375, 390, 414, 640, 768, 820, 834, 899, 900, 1023, 1024, 1180, 1194, 1280, 1366, 1440 and 1920 px, plus a 200% text-size pass at 640, 720 and 960 px: no horizontal page scroll, no console errors. (Landscape widths for iPad are covered by 1024, 1180, 1194 and 1366.)
- Grid 1/2/3 columns at 390/640/1024; featured post stacked at 899 and side by side at 900, image on the inline-start side in RTL.
- Article: mobile `<details>` TOC under 1024, sticky inline-end TOC column from 1024; body 17px (phone) to 19px (desktop), line-height 1.7; tables scroll inside their own region with a hint on phones.
- Category row scrolls and snaps on phones with the active item centred (EN and AR).

## Admin
- Create/edit/list/categories at 390, 1024 and 1440: no horizontal page scroll, no console errors.
- Live: slug from title on blur, amber counters (with text), checklist ticks, Publish disabled with the missing items named, search preview.

## Issues found and fixed during verification
1. Post form stayed one column: Filament wraps each group in extra grid-column elements; CSS now places those wrappers.
2. Posts list rendered as stacked cards because of a layout `Stack`; the locale badge is now the title's description line.
3. Phone list pushed Status off screen; thumbnail/title sizes and hidden actions fixed.
4. Table scroll hint was clipped inside the scroller; it is now a real element above it.
5. Blog timestamps were stored three hours off (timestamptz columns + Laravel local strings + UTC DB session): migration `2026_10_17_000004` converts them to plain timestamps like the rest of the app.

## Manual checks not automated
- Arabic input direction in the admin form (the `dir` binding is wired to the Language field; verified for English).
- Browser zoom 200% on a real device, notch safe areas and real-device iPad rotation.
