# Morning report: master run

Date 2026-12-01, branch `work/from-play`. All steps S1 to S8 are finished. Nothing is committed, staged or pushed. The VPS, production and the normal dev database were not touched, and the queue container was not restarted.

## 1. Commit plan
At the top of `progress.md`: 8 code commits and 1 docs commit, with patches, messages, a copy-paste block and the checks.

## 2. Done and proven

| Step | Result | Proof |
|---|---|---|
| S1 overnight patches | queue wait, guard entries (2), therapist detail applied | guards 6 failed / 115 passed before and after, same hits; therapist detail 0 px |
| S2 wave 0 | brand blue and the 68 missing shots | 68/68; 2,712 shots: 2,329 identical, 378 blue only, 5 explained |
| S3 freeze and baseline | `.worktrees/s0-r2`, new `baseline-3r` (old one kept) | two runs; 9 unstable shots settled by a third |
| S4 guard recon | `guard-failures.md` | nothing fixed |
| S5 CSS scoping | raw CSS: Admin 356 to 295 KB, Patient 432 to 304, Physio 431 to 423 | 0 px, 0 style differences |
| S5 case modal | CSS moved to utilities | 0 px; breakpoint widths 96/96 |
| S5 book appointment | CSS file deleted | 0 px; widths 60/60 |
| S5 profile pickers | CSS file deleted | 0 px; extra hover/focus check, 768 element states, 0 differences |
| S5 settings skin | CSS file deleted | 944/944 shots identical; field-state check 1,848 element states, 0 differences; widths 330/330 |
| S6 Arabic coverage | `i18n-coverage.md` | nothing applied |
| S7 performance | `perf-recon.md` | 93 pages, mobile and desktop |

Final tests on the finished tree:

| Check | Result |
|---|---|
| tsc (both configs) | 0 errors |
| Vitest | 2,496 passed, 1 skipped, 0 failed |
| Pest (Browser suite excluded) | 5,993 passed, 35 skipped, 6 failed: the same architecture guards as before |

Final screenshots by portal, all 0 px against `baseline-3r` (known flaky shots matched on the second run or a recapture):
- Auth, booking, share links: captured on the finished tree, 264/264.
- Physio: captured on the finished tree. Patient: captured after the last patient change.
- Admin: captured after the case modal change. Later changes did not alter the Admin stylesheet.

There was no single capture of all 2,712 shots on the finished tree.

### Problems found in the lanes and fixed before keeping them
| Lane | Problem | Fix |
|---|---|---|
| case, settings | `max-[767px]` does not include 767 px, the old CSS did | inclusive `upto-*` variants |
| book appointment | three literal colours broke the token guard | tokens with the same values |
| settings | the select arrow turned grey on Profile and Reminders | muted-text selector now skips field parts |

The third one was found by the computed-style check, which I ran before the screenshots finished.

## 3. Not done or reverted
No lane was reverted.

| Item | Why |
|---|---|
| `patient-shell.css` leftover (1 rule) | unlayered on purpose; needs kit changes |
| `login.css` leftover | no counted rules left |
| The 6 guard failures | recon only, as asked |
| Arabic wording, `i18n-patient-auth` | waits for your approval; not all 18 login strings are ready |
| Performance "Phase 1" as written | `claude/react-full-performance-prompt.md` does not exist; I used my own setup |
| Crash screen Arabic | not rendered |
| Categories table-row hover below 701 px | cannot run there, in the old build either |
| Browser test suite | excluded from Pest, as usual |

## 4. Your decisions (`decisions-1.md`)
D1 guards, D2 Arabic wording, D3 Arabic 404, D4 recreate the queue container, D5 Redis AOF, D6 items from main, D7 budget limits. Five budget lines still fail, as before.

The queue fix works only after the queue service is recreated (D4).

## 5. Performance (`decisions-2.md`)
First fix to approve: physio case, session and documents pages download the survey library (360 KB gzip) before any template is opened. They are the three slowest pages on mobile (4.8 to 5.8 s on my slowed setup).

## 6. Verifier findings
No verifier was run. This prompt said one agent and no sub-agents. If you want an independent review, ask for it before committing.

## 7. Renderer memory
Restored to 1 GiB / 2 GiB on 2026-12-01 at 08:14 EET; checked.

## 8. Time lost to waiting (approximate)

| On what | Time |
|---|---|
| Screenshot captures per lane | 20 to 75 minutes each |
| Session restart at 22:53 | the first baseline capture had to start again |
| Settings capture restarted after the arrow fix | a few minutes |
| Final Vitest and Pest | about 30 minutes |
| Performance run | about 35 minutes |

## Left on disk
- Worktrees: all kept.
- Builds: `storage/app/css-b0/r2-*` (ignored by git).
- Arabic issue screenshots: `i18n-shots/patient/per-issue/` (19 files, ignored by git). Delete them after your review.
- Temporary lane screenshots: deleted. Baselines, logs and `perf.json` kept.
