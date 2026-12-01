# Brand blue: full proof (2026-11-30)

**Result: every changed pixel is a blue change.** 2,712 shots (all portals, themes, locales, widths and element states).

- Before: build `final-4` (merged tree without brand blue), captured fresh, 2,712 shots (15 physio problems = the known `GET /api/physio/booking-requests` fixture gap).
- After: `baseline-3` (build of the old `s0`, brand blue included).
- Rule: a changed pixel counts as blue when its colour before or after is in hue 170-260, or a blue change sits within 4 px (coloured anti-aliasing fringes).

| | Shots |
|---|---:|
| Compared | 2,712 |
| Identical | 2,329 |
| Changed, blue only | 378 (Patient 345, Physio 33) |
| Changed with other pixels | 5 |
| Size mismatch / missing | 0 / 0 |

The 5 shots with other pixels:
- `patient/profile__picker-nationality__colored__{ar,en}__390`: 1 pixel each, rounding (240,242,243 to 240,241,243).
- `patient/notifications__{white__white,empty__colored,error__colored}__ar__1440`: the toolbar was 4 px shorter in `baseline-3`. A third capture of the current build matched the "before" layout, and all 28 Patient notification shots then differed from "before" in blue only. So this is a capture flake in `baseline-3`, not a brand blue change. Arabic Patient notifications is unstable between runs.

Admin: no changed shot. Auth, booking, public: no changed shot.
The 68 Wave 0 shots: proven earlier, 68/68 at 0 px (`wave0-68-shots.md`).
Temporary captures were lost in a later reboot; the numbers above were read before that.
