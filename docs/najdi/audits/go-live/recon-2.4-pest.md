# Wave 1 item 2.4: the 5 failing Pest Feature tests (lane W3-pest)

Source: `docs/najdi/audits/react-full-flow-phase-a-recon.md` section 4.1 to 4.4. Pre-approved at 00:40 ("The Pest fixes are approved as in the A1 recon").
All five are test problems. One small app change was needed (`Exercise::newFactory()`), with no behaviour change for users.
Worktree: `.worktrees/w3-pest` (identical to s0 before the edits). Patches apply on s0 (`git apply --check` passed for all five).

| Test | Cause | Fix | Commit that explains it | Patch | After |
|---|---|---|---|---|---|
| LoginSpaTest "hands the login page the maintenance notice" | `MaintenanceModeRepository` memoises `enabled` in a scoped binding, so the 2nd `GET /login` in one test still saw `false`. The expected text was also wrong: backend sends `MaintenanceModeService::BLOCKED_MESSAGE` | `->forget()` after each save, expect `BLOCKED_MESSAGE` | No commit changed it on purpose. Constant and test text both came in with `53cc6b42a`; the test never matched. Same pattern as `MaintenanceModeLoginTest` | `w3-pest-LoginSpaTest.patch` | 16 passed alone |
| PhysioAssignedTemplatesTest "rejects a nested answer..." | Test sent a flat list to a `select` field. Backend then does `(string) $raw` and returns 500 instead of 422 (`SurveyJsTemplateMapper:620`) | Recon option (a), the fixture: the flat-array case now uses a real `multiselect` field created in the test | None (test bug) | `w3-pest-PhysioAssignedTemplatesTest.patch` | 8 passed alone |
| PhysioSessionExercisesTest "can switch the exercise..." | Test switched to an exercise owned by a random therapist; `isAssignableByPhysio` correctly refuses it | Test creates the "other" and "free" exercises with `user_id` = the owner | None (test bug) | `w3-pest-PhysioSessionExercisesTest-switch.patch` | that test passes alone |
| PhysioSessionExercisesTest "only accepts exercises..." | `Exercise` uses `HasFactory` but no `ExerciseFactory` exists | New `database/factories/ExerciseFactory.php` (same attributes as the inline create in `SessionExerciseFactory`) plus `newFactory()` on `Exercise` (the class-name guess fails for the `Domains` namespace, same as `SessionExercise` does) | None (missing factory) | `w3-pest-PhysioSessionExercisesTest-only-accepts.patch` | that test passes alone |
| PhysioSettingsTest "returns the WhatsApp reminder preview data" | `partialMock()` of a `final` class, which Mockery cannot do. After that was fixed a second problem showed: the test compared `EncryptedId::encode()` output, which is randomised per call | Real plan via `assignTherapistBasicAutomationPlan($user)`; compare the decoded id instead | `final` class and test both predate any intent to change; no commit explains it | `w3-pest-PhysioSettingsTest.patch` | 8 passed alone |

## Notes
- The two PhysioSessionExercisesTest patches are independent (the switch test uses an inline helper, not the new factory). Applied alone, each fixes its own test; the other still fails until both are applied.
- The PhysioSettingsTest fix has a second change the A1 recon did not list (the random EncryptedId compare). It is still test only, inside the same approved fix.
- No visible UI or copy change anywhere. Maintenance wording in the test was changed to the backend's real text, not the other way round.
- Backend 422 hardening for 4.1 (type-aware `AssignTemplateRules::fillRules`) was NOT done. The recon rated it a robustness gap (500 instead of 422 for a hand-made API call, not reachable from the SPA). Recommendation for decisions-1: do it as a separate later change.

## Proof
- Throwaway container from image `therapist-system-app:latest`, network `myproject_therapist`, worktree mounted at `/var/www/html`, main `vendor` and `.env` read-only. Env printed inside the container: `DB_DATABASE=therapist_testing_w3pest`, `PEST_DB_DATABASE=therapist_testing_w3pest`, `APP_ENV=testing`. The dev DB `therapist` was never used (and `Tests\TestCase` plus `assertSafeTestDatabase` abort on any non-`therapist_testing*` name). Run script: scratchpad `pestrun.sh`, always through `run-locked.sh pest`.
- Before: the 4 files gave 40 tests, 5 failed, 35 passed (exactly the 5 in `run1.failed`).
- After: the same 4 files with all 5 patches applied: **40 passed (403 assertions)**.
- Full suite not run (orchestrator does that at integration).
