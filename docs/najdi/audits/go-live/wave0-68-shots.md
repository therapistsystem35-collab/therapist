# Wave 0 item 1: the 68 C1 state shots

Verdict: PASS. All 68 shots were captured and are identical to baseline-2 at 0 px.

## Method
- Build: `final-4` (merged tree without brand blue), booted from its `document.html`.
- Harness: `states-c1.mjs` as fixed by lane S0a at 00:51. I did not edit it.
- Command: `capture.mjs --portal patient --route home|case-detail --c1 --build final-4 --boot document.html`, through `run-locked.sh capture`.
- Diff: `diff.mjs baseline-2 <shots> --subset`. The capture also produced the other C1 states of both routes (120 shots in all). All 120 are identical.
- Shot names come from the 68 `missing` entries of `diffs/final-full/summary.json`. The full list is in `react-css-to-tailwind-screens/diffs/w0-68/summary.json`.

## Shot list (count per state)
| route / state | shots |
|---|---:|
| case-detail closed-download-disabled | 4 |
| case-detail closed-download-hover | 2 |
| case-detail closed-no-pain | 8 |
| case-detail closed-with-pain | 8 |
| case-detail exercises-modal | 8 |
| case-detail exercises-modal-empty | 4 |
| case-detail exercises-modal-hover-link | 2 |
| home cards-actionable | 8 |
| home cards-closed-out | 8 |
| home cards-hover-approve | 2 |
| home cards-hover-decline | 2 |
| home cards-hover-past-record | 2 |
| home guardian-notices | 8 |
| home notice-dismiss-hover | 2 |

## Counts
| | |
|---|---:|
| Listed missing | 68 |
| Captured | 68 |
| Identical (0 px) | 68 |
| Different / size mismatch | 0 / 0 |
| Re-captures needed | 0 |

## What S0a changed in the harness
Only the selectors, from removed classes to the `data-pt` hooks (diff saved as `diffs/w0-68/harness-states-c1.diff`):
- Home: `.pt-guardian-banner`, `.pt-care-team-notice*`, `.pt-therapist-card--*`, `.tm-btn--*` became `[data-pt="guardian-banner"]`, `[data-pt="notice"]`, `[data-pt="therapist-card"]` with `btn-primary`, `tag` and `empty-state` hooks. The hover steps for approve, decline and past-record use the new selectors.
- Case detail: `.cd-case-download-btn` became `[data-pt="report-link"]`. The exercises modal uses `[data-pt="modal"]` and `[data-pt="exercise-row"]` hooks.
- No state step, API override or width list changed, so the shots are the same states as baseline-2.

## Note
Brand blue changes Patient colours on purpose, so this proof is valid only against the pre-brand-blue build. Shots and diff images were deleted.
