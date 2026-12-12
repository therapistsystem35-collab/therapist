# English and Arabic coverage: every React page

Date 2026-12-01. Nothing here was applied. Detail and Arabic wording are in `i18n-patient.md` (IDs P-*) and `i18n-physio.md` (IDs P1 to P9).

## Pages covered

| Area | Routes | Where audited |
|---|---|---|
| Auth (8) | login, forgot-password, verify-reset-otp, reset-password, two-factor-challenge, activate, user/confirm-password, email/verify | `i18n-patient.md` |
| Booking | `/book/{slug}/*`, `/booking/{token}` and its cancel route | `i18n-patient.md` |
| Public links | `/map`, `/contact`, `/e/{token}` | `i18n-patient.md` |
| Patient (6) | home, profile, notifications, therapist detail, case, book appointment | `i18n-patient.md` |
| Physio (20) | every panel route | `i18n-physio.md` |
| Not-found page (new) | full page, patient shell, physio shell | this file |
| Admin | all routes | not audited: Admin is English only |
| `/_components` | developer showcase | not audited: not in the production build |
| Public marketing site | not React panel pages | out of scope |

Not rendered tonight: the crash screen (`ErrorState kind="crash"`). Its copy exists in Arabic in `kit.error_state`.

## Not-found page
| Case | Result | Screenshot |
|---|---|---|
| Full page (`/no-such-page`) | Arabic, right to left. Tab title is `Login — TheraLink` (same as A4) | `i18n-shots/patient/per-issue/NF-full-page.png` |
| Inside the patient shell | Arabic. Tab title has the English suffix (same as H2) | `NF-patient-shell.png` |
| Inside the physio shell | Arabic | `NF-physio-shell.png` |

No new wording is needed.

## Issues: patient, auth, booking, public links
Screenshots are 390 px, Arabic, taken on the s0-r2 build, in `i18n-shots/patient/per-issue/` (git-ignored).

| ID | Page | Element | Screenshot | Fix (not applied) |
|---|---|---|---|---|
| A1 | two-factor, activate, confirm-password, verify-email | whole screen is English | `A1-two-factor.png`, `A1-activate.png`, `A1-confirm-password.png`, `A1-verify-email.png` | `i18n-patient-auth` patch (6 labels) plus P-A1 to P-A20 |
| A2 | the same four screens | hard-coded English sentences | same as A1 | new keys, P-A14 to P-A20 |
| A3 | auth pages | fallback error "Something went wrong. Please try again." | not rendered (needs a failed request) | new key, P-A21 |
| A4 | auth pages, map, contact | tab title `Login — TheraLink` | tab title, not visible in a page shot | server title plus P-A23 |
| A5 | forgot password after a 422 | English validation messages, raw field name | `A5-forgot-422.png` (fixture text; the real server sends its own English message) | `lang/ar/validation.php` attributes, P-A22 |
| A6 | all auth pages | logo alt text is English | `A6-login-logo.png` (alt text is not visible) | P-A13 |
| H1, T1 | patient home, therapist detail | "Physical Therapist"; sits on the wrong edge | `H1-home.png`, `T1-therapist.png` | label map, P-H1 |
| H2 | every patient page | tab title suffix "Patient Portal" | tab title | P-H2 |
| H3, N1 | home notices, notifications | titles, bodies and dates in English | `N1-notifications.png` | server: store key and parameters, P-N1 |
| PR1, PR2 | profile | nationality and country names in English | `PR-profile.png` | owner decision, P-PR1 |
| B1 | book appointment | back chevron points left | `B-book.png` | `mirrored` on the icon, X1 |
| B2 | book appointment | Latin digits and ASCII comma in the booking date | `B-book.png` | server format; confirm intent |
| B3 | book appointment | trailing dot separator on the wrong side | `B-book.png` | join in one string, X3 |
| C2, C3 | case detail | chart legend stays left; ASCII comma between exercise names | `C-case.png` | legend align; join with `، `, X2 |
| BK2 | booking summary | comma and order read awkwardly | `BK2-review.png` | `bdi` around the clinic name, X3 |
| L1 | map, contact | an English card and an Arabic card on one page | `L1-map.png`, `L1-contact.png` | owner decision: keep both or show one |
| L3 | exercise share | document `lang="en"` | `L3-share.png` | server |

Physio issues have their own per-issue screenshots in `i18n-shots/physio/`; see `i18n-physio.md` section 3.

## `i18n-patient-auth` patch
Not applied. It covers 6 of the 18 English login strings. Applying it alone leaves four screens half Arabic. It waits for approval of the other 12 (decision D2).
