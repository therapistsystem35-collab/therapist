# Last CSS conversion progress

- `styles/booking-public.css` — classified: 2 rules convert; token/theme/base/keyframe rules stay; server-first-paint selectors stay because replacing them requires prohibited PHP changes; DONE 2026-12-12: both rules are utilities on the `BookingShell` root and deleted from the CSS; the reduced-motion rule has its exact-match comment.
- `styles/booking.css` — classified: portal entry/source directives plus one token definition; all stay; next: none.
- `pages/auth/login.css` — classified: token definitions, allowed `html`/`body` toggles, and keyframes only; all stay; next: none.
- `styles/auth.css` — classified: portal entry/source directives plus one token definition; all stay; next: none.
- `styles/admin.css` — classified: token definitions and one keyframe only; all stay; next: none.
- `styles/physio.css` — classified: token definitions only; all stay; next: none.
- `styles/reminders-skin.css` — classified: custom variants and token definitions only; all stay; next: none.
- `styles/patient.css` — classified: portal entry/source directives, animation token definitions, and keyframes only; all stay; next: none.
- `styles/patient-shell.css` — classified: exact-match CSS; stays because an unlayered selector is required to preserve the existing focus-ring specificity; DONE: exact-match comment added.
- `styles/patient/case-detail.css` — classified: 1 rule converts; DONE: rule is now the `in-data-[portal=patient]:` variant on `DialogOverlay`; the file holds a comment only.
- `styles/patient/therapist-detail.css` — classified: token definitions only; all stay; next: none.
- `styles/public.css` — classified: public SPA entry/source directives plus one token definition; all stay (it is not a public-site sheet exception); next: none.
- `components/common/canvas/survey/surveyjs-physio.css` — classified: 3 permitted server-generated section-header rules and 1 SurveyJS internal font token; all stay; next: none.

- Verification (2026-12-12): tsc 0 errors; Vitest 309/309 files, 2,496 passed, 1 skipped; build passes, budget check fails on `home` CSS (pre-existing); pixels 286/286 identical, 0 missing. See final-report.md.
