# Online booking audit matrix

Date: 2026-12-12. Branch: work/from-play. Read only audit of the code. The only file written is this one.

Spec: `docs/najdi/specs/online-booking-spec.md` (v1.8). Lifecycle in section 9, edge catalogue in section 19.

Result key: **OK** = code does what the spec says and a test names the case. **BUG** = code does the wrong thing or leaves a real gap. **MISSING** = the spec has no rule and the code has none either. **UNTESTED** = code matches the spec but no test names the case, or the behaviour depends on UI or infrastructure I did not run.

How tests were matched: a test counts for an edge only if its name or comment says `edge N`. Rows that cite a test file without an edge number were matched by file name and topic, and I did not read those test bodies. A case with no named test shows as UNTESTED. Treat that as "no named test", not "no test".

---

## 1. Request status changes and expiry

Spec 9.2 allows `pending` to go to accepted, rejected, expired, cancelled_by_patient or void. Nothing else. Final statuses never change.

| Case | Should happen | Code | Test | Result |
|---|---|---|---|---|
| Transition table | Only the spec 9.2 moves; final statuses frozen | `BookingRequestStatus::allowedTransitions()` `Enums/BookingRequestStatus.php:317-341`; each action checks `canTransitionTo` under the row lock | `tests/Unit/Domains/Booking/BookingRequestStatusTest.php` | OK |
| Expiry time | Pending expires at min(created + window, slot start) | `CreateBookingRequestAction.php:487-489` | `BookingJobsTest.php:30, 43` | OK |
| Expiry sweep | Every 5 min, idempotent, lock then row, one audit | `ExpireBookingRequestsAction.php:199-203, 233-267`; `BookingRequestExpiry.php:385-425` | `BookingJobsTest.php:30-110` | OK |
| Scheduler not running | Pending past expiry must not look live anywhere; decisions still close it | Live filters on `expires_at > now`: `BookingRequestSheetService.php:60,80`, `BookingRequestRepository.php:128-135`, `BookingOccupancyRepository.php:55-79`. Decisions call `expireIfDue` first: `AcceptBookingRequestAction.php:72`, `RejectBookingRequestAction.php:62`, `CancelBookingRequestByPatientAction.php:226`. Manage page shows expired for a late pending: `BookingManageLinkService.php` (pending branch) | No test runs the sweep off; `BookingJobsTest.php:201` covers the flag off | Live views OK. Stale rows remain in two readers, see BUG-3 and BUG-8. Result: BUG (3) |
| Accept between expiry and job | Refused as expired, nothing accepted, expiry written once | `AcceptBookingRequestAction.php:72-74` (expires, returns EXPIRED, commits nothing else) | `AcceptBookingRequestTest` edge 4 | OK |
| Accept and expiry at once | One wins under the lock | Same therapist lock in `AcceptBookingRequestAction.php:55` and `ExpireBookingRequestsAction.php:235` | `BookingJobsTest.php:136` (edge 6) | OK |
| Reject after expiry | Counted as expired, not rejected | `RejectBookingRequestAction.php:62-63` | `RejectBookingRequestTest` | OK |
| Patient cancel after expiry | Shown as expired | `CancelBookingRequestByPatientAction.php:226-227` | `ManageLinkTest` | OK |
| Void (subscription locked out) | Pending voided, patient sees "not accepting online bookings" | Sweep `ExpireBookingRequestsAction.php:207-221`, lock-out check `:211`. Manage view for VOIDED | `BookingJobsTest.php:165,180` (edge 10) | OK when the job runs. See BUG-3 |
| Void and therapist told | Spec 12.1 and 19.10 say nothing to the patient. Therapist not mentioned | `close()` writes void with no notice (`ExpireBookingRequestsAction.php:250-265`) | `BookingNotificationsTest.php:190` | OK (decision D6) |
| Expired notice to therapist | In-app only, when `notify_expired` is on | `BookingTherapistNotifier.php:190-198` | `BookingNotificationsTest.php:465-500` | OK, but only when the sweep runs or a decision meets the row. See BUG-3 |
| Expiring-soon nudge | Once per request, in-app | `NudgeExpiringBookingRequestsAction.php:509-563` | `BookingNotificationsTest.php:419-460` | OK |
| Booking flag off | Job exits, pending stay actionable | `ExpireBookingRequestsJob.php:458-460`; accept has no gate check (`AcceptBookingRequestAction.php:55-64`); recheck skips `enabled` (`AvailabilityService.php:228`) | `EdgeCaseSweepTest` edge 11 | OK |

## 2. Two people, one slot, double submit, double accept, capacity above 1

| Case | Should happen | Code | Test | Result |
|---|---|---|---|---|
| Same slot, direct confirms (edge 1, 45) | First N confirmed, rest see "taken" with next slots | One advisory lock per therapist first: `CreateBookingRequestAction.php:226`, `BookingLockService.php:499-510`. Re-check under the lock: `BookingConfirmationService.php:73-76` | `DirectConfirmTest` edges 45, 47 | OK |
| Same slot, new patients (edge 52) | Both pending, both show "Same time", nothing takes capacity when OTP is off | Pending path skips the holds: `CreateBookingRequestAction.php:338`, holds only with `phone_verified`: `BookingOccupancyRepository.php:55-79` | `BookingRequestsSheetTest` ("Same time") | OK |
| Capacity 1 accept race (edge 53) | Second accept blocked, "time is now full" | Re-check in `AcceptBookingRequestAction.php:89-91`, lock `:55` | `AcceptBookingRequestTest` edge 53 | OK |
| Double submit same key (edge 2) | Same request returned, no second appointment | Replay check after the lock: `CreateBookingRequestAction.php:273-278` | `PublicBookingFlowTest` edge 2 | OK |
| Double submit, new key, new patient | Second gets the "Request sent" answer, nothing created | `ALREADY_PENDING` via `CreateBookingRequestAction.php:343-364`, `disguised()` at `:422-427` | `NeutralPublicAnswersTest` | OK |
| Double accept (edge 5) | Second sees "already handled" | Status check under row lock `AcceptBookingRequestAction.php:57-68` | `AcceptBookingRequestTest` edge 5 | OK |
| Capacity above 1 (edge 1c) | Overlap counted at every moment | `AvailabilityService.php:387-472` (`peakOccupancy` in `:591`) | `AvailabilityRulesTest` edge 1c | OK |
| Capacity lowered with pending (edge 1b) | Existing kept, pending over new capacity show conflict | Conflict computed live: `BookingRequestSheetService.php:140-165` | None named | UNTESTED |
| Limit counters give places back | Failed submit does not use a place | `limited()` and `giveBack()`: `CreateBookingRequestAction.php:117-236`; `BookingRateLimits.php:245-269` | `BookingSubmitLimitsTest` | OK |

## 3. Therapist changes with pending requests

| Case | Should happen | Code | Test | Result |
|---|---|---|---|---|
| Manual appointment fills the slot (edge 3) | Confirm step, pending shows conflict, accept disabled | Live conflict `BookingRequestSheetService.php:140-165`. Capacity probe in manual save: `BookingCapacityProbeService.php` | `ManualBookingCapacityWarningTest`, `BookingRequestsSheetTest` edge 3 | OK |
| Block created over pending (edge 7) | Prompt: reject in bulk or keep | Backend preview and "reject all" at `CreateBlockAndRejectRequestsAction.php:352-367`, preview `BookingBlockImpactService.php:401-442`. Keep path is `CreateBookingBlockAction` alone | No test names edge 7 | UNTESTED |
| Working hours changed (edge 8) | Requests kept, conflict if outside hours | Live conflict `BookingRequestSheetService.php:140-165` | `BookingRequestsSheetTest` edge 8 | OK |
| Location removed or not offered (edge 9) | Conflict, accept blocked, reject allowed | `conflictFor` returns CONFLICT_LOCATION `BookingRequestSheetService.php:140-147`. Accept refuses through `isSlotAvailable` with message "This time is now full" (`AcceptBookingRequestAction.php:89-91`) | `BookingRequestsSheetTest` edge 9 | BUG (5): right block, wrong message |
| Booking turned off | Pending still actionable, page closed | `AvailabilityService.php:228` skips `enabled` on recheck; `BookingOpenGate` not used by accept | `EdgeCaseSweepTest` edge 11 | OK |
| Subscription locked out (edge 10) | Void by sweep, patient told | Void in sweep (see section 1). Accept while locked out goes through `isSlotAvailable` and says "This time is now full" (lock-out check in `AvailabilityService::load()`) | `BookingJobsTest.php:165` | OK for void. Accept message BUG (5) |
| Daily cap reached on accept (edge 31) | Accept blocked, row conflict | Cap counted in the re-check: `AvailabilityService.php:399` via `isSlotAvailable` | `AvailabilityRulesTest` edge 31 | OK. Message says "full" not "daily cap" (BUG 5) |
| Upcoming limit per phone at accept | Spec 15.3 checks limits at submit. Accept re-checks slot and patient only | Accept path has no limit check: `AcceptBookingRequestAction.php:89-100`, `BookingConfirmationService.php:169-181`. The limit is only at submit: `CreateBookingRequestAction.php:354`. A phone with a pending new-patient request and file-matched direct confirms can end above the limit | None | BUG (1) |
| Phone blocked or at strike limit with a pending request | Spec 14.5.2: block leaves the request for reject or expiry | Accept has no standing check. `BookingPhoneStanding` is read only at submit (`CreateBookingRequestAction.php:311`, `SubmitBookingDetailsAction.php:165`) | `BookingBlocklistTest` (accept cases not read) | BUG (4) / decision D2 |
| Patient record removed (edge 35) | Never restored silently | `AcceptBookingRequestTest` edge 35; resolver `BookingPatientResolver.php` `optionsFor` | `AcceptBookingRequestTest` edge 35 | OK |
| Plan patient limit (edge 36) | Accept aborted, stays pending | `BookingPatientResolver.php` `restore()` and `create()` catch `PatientLimitExceededException`; thrown rollback `AcceptBookingRequestAction.php:96-98` | `AcceptBookingRequestTest` edge 36 | OK |
| Pending phone not owned by patient (edge 16) | Accept modal requires choice | `BookingPatientResolver.php` `optionsFor` ACCOUNT branch | None named | UNTESTED |
| Location soft deleted and manage link | Booking still shows where | `BookingManageLinkService.php` `location()` uses `withTrashed` | None named | UNTESTED |
| Time zone change (edge 12) | Same date and time, label unchanged | `timezone_snapshot` stored on the request: `CreateBookingRequestAction.php:505` | `EdgeCaseSweepTest` edge 12 | OK |
| DST (edge 13) | Gap skipped, overlap once | `AvailabilityService.php:505-516` | `AvailabilityTimeTest` edge 13 | OK |
| Notes on a pending request when it closes | Name and phone purged 30 days after close | `PurgeBookingRequestDataAction.php` | `BookingJobsTest.php:241-355` | OK |

## 4. After confirmation: cancel, reschedule, missed, strikes, reminders

| Case | Should happen | Code | Test | Result |
|---|---|---|---|---|
| Patient cancels pending (spec 13.5.1) | Cancelled, hold released, therapist in-app | `CancelBookingRequestByPatientAction.php:208-257`; notice `BookingTherapistNotifier.php:137-140` | `ManageLinkTest` | OK |
| Patient cancels accepted inside cutoff (edge 23) | No button, contact clinic | `BookingManageLinkService.php` `canCancelAppointment` from `cancel_cutoff_hours` | `ManageLinkTest` edge 23 | OK |
| Patient cancels accepted before cutoff | Cancelled, reminder cleared, therapist emailed | `CancelAppointmentByPatientAction.php:369-392`; `AppointmentService::cancelByPatient` `:413-426` | `BookingNotificationsTest.php:216` | OK |
| Cancel race with reminder send (edge 38) | Claim survives | `reminderService->invalidateKeepingClaim` `AppointmentService.php:413-426` | None named | UNTESTED |
| Repeat cancel | Success, no second event | `CANCELLED` with `wasAlreadyCancelled` `CancelAppointmentByPatientAction.php:362-367` | `ManageLinkTest` | OK |
| Therapist marks missed in window (edge 22, 40) | Strike, within 7 days of end | `SyncStrikeForAppointmentAction.php:448-491`; `SyncBookingStrikeListener.php:600-618` | `StrikesTest.php:45-99` | OK |
| Missed after window (edge 40) | No strike, status change kept | `withinWindow` `SyncStrikeForAppointmentAction.php:494-500` | `StrikesTest.php:88` | OK |
| Moved off missed | Strike removed | `SyncStrikeForAppointmentAction.php:487-490` | `StrikesTest.php:63` | OK |
| Manual appointment marked missed | No strike | `SyncStrikeForAppointmentAction.php:448` | `StrikesTest.php:128` | OK |
| Hard delete (edge 39) | Strike removed and audited, request stays accepted | `RemoveStrikeForDeletedAppointmentAction.php:549-579` | `StrikesTest.php:151-181` | OK |
| Strike limit (edge 22) | Generic blocked message, no direct confirm | `BookingPhoneStanding.php:314-318` | `StrikesTest` | OK |
| Reminder armed for confirmed or accepted (edge 27, 28) | Same as manual appointment | `AppointmentService::create()` calls `reminderService->arm` `AppointmentService.php:53-135` | `BookingNotificationsTest.php:150` | OK |
| Reminder send fails (edge 29) | Failure to `failed_jobs`, appointment stays | Normal reminder path, not booking code | None named | UNTESTED |
| Reschedule of an online booking | Badge stays, source kept | `AppointmentRepository::update()` strips `source` (spec 15.5.4) | `EdgeCaseSweepTest` / `AppointmentSourceOfTruthTest` (file name only) | UNTESTED by edge name |
| Appointment hard deleted, request link (edge 39) | Request set to null, stays accepted | FK `set null` on `booking_requests.appointment_schedule_id` | `StrikesTest` | OK |

## 5. Messages: who gets what, and failures

| Event | Patient gets | Therapist gets | Send fails | Code | Test | Result |
|---|---|---|---|---|---|---|
| New pending request | Nothing | Email (if on) and in-app | Job tries=1, error reported, no retry, no failed_jobs row for the notice | `NotifyTherapistOfBookingRequestJob.php:29, 43-46`; `BookingNotificationSubscriber.php:385, 398-405` | `BookingNotificationsTest.php:76, 106, 291, 327` | BUG (2) |
| Confirmed directly | Nothing (done screen and manage link only) | Email and in-app | Same listener, no retry | `BookingNotificationSubscriber.php:386`, `BookingTherapistNotifier.php:101-103` | `BookingNotificationsTest.php:135` | BUG (2) |
| Accepted, new patient | `booking_confirmed` WhatsApp (Meta only) | In-app and email | Permanent error: failed at once and therapist told. Retryable: 3 tries, then failed | `SendBookingConfirmedWhatsAppJob.php:119, 126`; `AcceptBookingRequestAction.php:140-142` | `BookingNotificationsTest.php:175`, `MetaWhatsAppBookingTest` | OK |
| Accepted, new patient, admin WhatsApp off | Nothing | Nothing (only a log line) | Skipped silently | `SendBookingConfirmedWhatsAppJob.php:91-93` | None named | Decision D1 |
| Accepted, returning | Nothing | Email and in-app | n/a | `BookingConfirmationService` / `BookingNotificationsTest.php:135` | OK | OK |
| Rejected, expired, voided | Nothing (manage page shows status) | Expired notice in-app; rejected: none | n/a | `BookingTherapistNotifier.php:190-198` | `BookingNotificationsTest.php:190, 465` | OK |
| Patient cancels pending | Nothing | In-app only | n/a | `BookingTherapistNotifier.php:137-140` | `BookingNotificationsTest.php:359` | OK |
| Patient cancels appointment | Nothing | Email (if on) and in-app | Queued mail, retries declared in test | `BookingTherapistNotifier.php:106-108, 228-262` | `BookingNotificationsTest.php:216, 291, 327` | OK |
| Link paused (edge 33) | Nothing | In-app once per 6 hours | Cache add | `BookingTherapistNotifier.php:116-132` | `BookingLinkPauseTest` | OK |
| Email queue failure (edge 30) | Nothing | Booking unaffected | Queued | `BookingNotificationsTest.php:291` | `BookingNotificationsTest` edge 30 | OK |
| OTP code | Code by WhatsApp | n/a | 3 tries with backoff, then failed_jobs, code scrubbed | `SendBookingOtpJob.php:31, 38, 59-62, 64-82` | `BookingOtpSendTest` | OK |
| OTP not delivered (edge 19) | Clinic phone shown as fallback | n/a | Resend after cooldown | UI | None named | UNTESTED |

## 6. Security and anti abuse

| Case | Should happen | Code | Test | Result |
|---|---|---|---|---|
| Bots (Turnstile, honeypot) | Checked before any work | `CreateBookingRequestAction.php:98-106`; `SubmitBookingDetailsAction.php:55-63` | `BookingSubmitLimitsTest`, `PublicBookingFlowTest` | OK |
| Submit rate limits | 30 per IP per day created, 5 per phone per day created, 90 attempts per IP per hour | `BookingRateLimits.php:189-226`; `config/booking.php` | `BookingSubmitLimitsTest` | OK |
| Slot listing limit | 180 per IP per minute | `BookingRateLimits.php:181-183` | `BookingSubmitLimitsTest` | OK |
| Route throttle | 120 per IP per minute on public routes | `routes/booking.php:44, 70` | None named | UNTESTED |
| File-number guessing per phone | 5 failures per therapist and phone per hour, then locked | `BookingRateLimits.php:99-126`; `SubmitBookingDetailsAction.php:152-161`; `CreateBookingRequestAction.php:445-456` | `FileNumberFlowTest` edge 51 | OK |
| File-number guessing per IP | 10 failures per IP per hour across therapists, then locked. Shared carrier IPs share this | `BookingRateLimits.php:104-126` | `FileNumberFlowTest` edge 51 | Decision D3 |
| Locking a real patient | Stranger can lock a patient's file option for an hour with 5 wrong numbers | Same counter as above | `FileNumberFlowTest` | Decision D3 |
| Phone enumeration | Same answer whether the phone exists or not | Neutral answers: `CreateBookingRequestAction.php:265`, `:387-389`, `:422-427`; `SubmitBookingDetailsAction.php:158-161` | `NeutralPublicAnswersTest` edges 21, 48, 55 | OK, with disclosure while codes are off (spec 15.4.1.4) |
| Code abuse (OTP pumping) | Country allowlist, per phone and per IP limits, 60 s cooldown, 5 tries per code | `BookingOtpService.php:279-311, 328, 335`; `BookingRateLimits.php:147-176`; `config/booking.php` allowlist defaults to `*` | `BookingOtpVerifyTest`, `BookingOtpRulesV18Test` | OK. Production refuses `*` with codes on (`BookingConfigGuard`) |
| Code brute force | 5 attempts, then the code is dead | `BookingOtpService.php:328-352` | `BookingOtpVerifyTest` | OK |
| Manage token | 48 characters, HMAC, stored as hash only | `BookingTokenService.php:15-55` | `BookingManageTokenTest` | OK |
| Manage token brute force | Infeasible at 48 characters; route throttle | `routes/booking.php:70` | None | UNTESTED |
| Cross therapist access (edge 49) | Not visible, not decided | `BookingRequestPolicy.php:38-44`; `AcceptBookingRequestAction.php:60`; `RejectBookingRequestAction.php:57`; `DeleteBookingBlockAction.php:29` | `BookingCrossTenantTest` | OK |
| Patient portal scope | Only own visible patients | `CancelAppointmentByPatientAction.php:318-327, 347` | None named | UNTESTED |
| Logs and audit | No phone, file number, code or token | `SendBookingOtpJob.php` (`scrub`, `writeLog`); `BookingConfirmationService.php:125-141` | `AuditPresentationTest`, `BookingOtpSendTest` (by name) | OK |

---

## Missing or uncertain cases I found

| # | Case | Finding | Result |
|---|---|---|---|
| M1 | Upcoming-per-phone limit at accept | Not checked. Covered in BUG-1 | BUG |
| M2 | Blocked phone's pending request can still be accepted | Covered in BUG-4 and D2 | BUG |
| M3 | Accept uses the name typed by the requester for the patient WhatsApp greeting, not the name confirmed in the dialog | `SendBookingConfirmedWhatsAppJob` reads `$request->full_name`. `AcceptBookingRequestAction` never writes `full_name`. `BookingConfirmationService.php:189-195` | BUG-6 |
| M4 | Two pending rows for one phone while the sweep is stopped | The one-pending limit only counts live rows, so a second request can be created while the first is past its expiry but not swept. BUG-7 | BUG |
| M5 | Patient-facing "Accepted, no WhatsApp because admin WhatsApp is off" | The patient is silent and the therapist is not told | Decision D1 |
| M6 | Therapist is not told a request was voided | Spec is silent. Decision D6 | Decision |
| M7 | Accept has no look at the daily cap message | Says "full" | BUG-5 |

---

## Bugs by severity

**Medium**

1. **BUG-1, upcoming limit not checked at accept.** A new-patient pending request and direct confirms for one phone can push that phone past `max_upcoming_per_phone`. Example: phone P has a file here. P submits a new-patient request (pending, allowed, spec 7.2 item 2). P then books with its file and gets direct confirms up to the limit. Accepting the pending request makes one more upcoming online booking than the setting allows. Code: `AcceptBookingRequestAction.php:89-100`, `BookingConfirmationService.php:169-181`; the limit is only checked at submit in `CreateBookingRequestAction.php:354`.
2. **BUG-2, therapist notices are not retried.** `NotifyTherapistOfBookingRequestJob` has `$tries = 1` (`:29`) and swallows exceptions (`:43-46`). A failure loses the in-app notice for a new request, and for a request email the email too, with no retry and no `failed_jobs` row. Confirmed, cancelled and expired notices go through `BookingNotificationSubscriber::safely()` (`:398-405`), which only reports. The request still appears on the sheet, so this is a missed alert, not a lost booking.
3. **BUG-3, expiry and void depend on the scheduler.** `ExpireBookingRequestsJob` runs every 5 minutes (`routes/console.php:144-148`) and exits when `booking.enabled` is off (`ExpireBookingRequestsJob.php:458`). If it stops, pending rows past expiry stay `pending` in the database. Patient pages and decisions still give the right answer, because they check the time. But voids (locked-out subscriptions) and the expired notice to the therapist never happen until someone acts on that row.

**Low**

4. **BUG-4, accept ignores the blocklist and strike limit.** `AcceptBookingRequestAction` does not call `BookingPhoneStanding::refused()`. Spec 14.5.2 says a block leaves the request for the therapist to reject or let expire, which reads as "do not accept". Decision D2.
5. **BUG-5, accept gives the wrong reason.** When the location is closed, the subscription is locked out, or the daily cap is reached, `AvailabilityService::load` returns a closed reason and `isSlotAvailable` returns false (`AvailabilityService.php:53-62`). The accept then says "This time is now full" (`AcceptBookingRequestAction.php:89-91`). The sheet row says "location" or "slot" (`BookingRequestSheetService.php:140-165`), so the two disagree.
6. **BUG-6, wrong name in the WhatsApp greeting.** When the therapist corrects the name in the accept dialog, the patient is created with that name but the greeting uses the name the requester typed (`SendBookingConfirmedWhatsAppJob`, `$request->full_name`).
7. **BUG-7, possible duplicate pending rows.** The one-pending-per-phone limit ignores rows past their expiry that the sweep has not closed yet (`BookingPhoneLimits.php:281`). With the sweep stopped, a phone can end up with two pending rows.
8. **BUG-8, stale rows in two readers.** `BookingBlockRepository::pendingRequestsBetween` (`:79-90`) and the public-link stats count (`BookingRequestRepository.php:105`) do not filter expired rows. The block preview lists requests that have already expired. Rejecting them still reports "expired", so the harm is cosmetic and in the numbers.

No High severity bug found. Every write I traced runs under the therapist lock, and the cross-therapist checks hold.

---

## Business decisions for you

**D1. Accepted new patient, admin WhatsApp off.** Today the patient gets nothing and the therapist is not told (`SendBookingConfirmedWhatsAppJob.php:91-93`). **Recommendation:** tell the therapist in-app, reusing the existing "confirmation not delivered" notice, so they can call.

**D2. Can a blocked or struck phone's pending request be accepted?** Today, yes (BUG-4). **Recommendation:** no. Show "reject only" for those rows. The therapist already chose to block the number. This matches spec 14.5.2.

**D3. File-number lock per IP.** Ten wrong numbers per IP per hour lock every patient behind a shared carrier IP, which spec 15.2 itself notes is common in Lebanon. Five wrong numbers per phone lock a real patient out of the file option for an hour. **Recommendation:** keep the per phone lock. Raise the per IP file-match limit from 10 to about 30 an hour. Keep the "New patient" fallback, which already exists.

**D4. Dependence on the scheduler.** **Recommendation:** alert when `booking-expire-requests` has not run for 15 minutes, and fix BUG-3 by letting the sweep also run from the decision paths. Keep the job.

**D5. Returning patient with codes off.** Spec 11.2 and edge 41 say a file match confirms directly. v1.8 says it must pass a code, and with codes off it goes to pending. **Recommendation:** keep v1.8 and correct spec 11.2 and edge 41 in the doc.

**D6. Tell the therapist when a request is voided.** Today a locked-out subscription voids pending requests silently. **Recommendation:** no change. The therapist cannot act while locked out, and the void is visible on their next login.

**D7. Accept over the upcoming limit (BUG-1).** **Recommendation:** block accept with a clear message, "This patient already has the maximum number of upcoming online bookings", and leave reject available. The therapist keeps the final say through reject, and the limit still means something.

**D8. Disclosure while codes are off.** The blocked and at-limit answers reveal something about a phone (spec 15.4.1.4). **Recommendation:** keep codes on by default, which is already the case, and accept the disclosure only where the flag is off.

---

## Test run

Command (run in container, test database `therapist_testing_booking`):
`php artisan test tests/Feature/Domains/Booking tests/Unit/Domains/Booking`

Result: **exit 0. Tests: 1278 passed, 4 skipped, 0 failed (10979 assertions). Duration 421 s.**

The run is green, so the bugs above are not caught by the current suite. Where the matrix says UNTESTED, that case has no named test.
