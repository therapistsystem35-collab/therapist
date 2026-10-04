# T15 resume status

Branch `booking-appointment`. Base of the T15 work: `c49ef1fa`. Previous session committed it as `10f3fdb2` and `26afa497` (HEAD when this file was written). This session adds only uncommitted changes. No git write command is run (no add, commit, stash, checkout, reset, push).

Source prompt: "T15 BUILD: FILE NUMBER FLOW, NO BOOKING MESSAGES, FULL CLEANUP" (spec `online-booking-spec.md` v1.6, section 24 row T15). The previous session ended on its usage limit while updating the spec for intake removal.

Evidence below is `git diff c49ef1fa HEAD` plus a read of the files named. Statuses: DONE, PARTIAL (what is missing), NOT STARTED.

## Step 0: state check, DONE (this file is the record)

The previous session wrote no Step 0 report. Findings re-derived:
- Backup `~/backups/t15-wip-1849.patch` + `t15-untracked-1849.tgz` rebuilt on `c49ef1fa` in a scratch dir is byte for byte equal to `26afa497` (4627 files, 0 differences). Both commits are on `origin/booking-appointment`.
- 190 files changed in `c49ef1fa..HEAD`: 32 added, 19 deleted, 139 modified.
- Dev DB (read only, `therapist`): 37 patients, 0 without a file number, 0 soft deleted. All 37 are `DEMO-*` numbers, so none match the generated `P-0000` shape; the matcher compares typed upper case as given, so they work.

## Part 1: Returning patient file number flow, DONE

| Item | Status | Evidence |
|---|---|---|
| 1 Read `PatientFileNoRepository`, report format and uniqueness | DONE | Format `P-` + 4 digit zero padded, next number under `pg_advisory_xact_lock` (`app/Domains/Patients/Repositories/PatientFileNoRepository.php`). Unique index `patients_file_no_unique` on `patients.file_no`. Dev DB null count: 0 of 37. |
| 2 Phone and file number after date and time, trimmed, case insensitive, `P-` optional | DONE | `app/Domains/Booking/Support/BookingFileNumber.php`, `resources/views/booking/details.blade.php`, `BookingPublicController` |
| 3 Server side match under the lock, own row or dependent via active guardian link, direct confirm through `BookingConfirmationService`, masked name on review | DONE | `Actions/SubmitBookingDetailsAction.php`, `DTO/BookingDetailsData.php`, `DTO/BookingDetailsResult.php`, `Services/ReturningPatientMatcher.php`, `Support/BookingNameMasker.php`, `Support/BookingPatientName.php`, `Services/BookingConfirmationService.php` |
| 4 One neutral no match message, Try again and Continue as a new patient | DONE | `SubmitBookingDetailsAction`, `lang/*/booking.php`, `FileNumberFlowTest` |
| 5 5 per phone hash per therapist per hour, 10 per IP per hour, hour lock | DONE | `Support/BookingRateLimits.php` |
| 6 No file numbers or phones in logs, audit or request row; audit records method | DONE | `Support/WritesBookingAudit.php`, `Core/Audit/*` (`AuditActionCatalog`, `ActivityLabels`, `ActivityPresenterRegistry`), `FileNumberFlowTest` |
| 7 File number on Physio profile with copy button and in the patient portal | DONE | `resources/views/filament/physio/patients/profile.blade.php:320`, `resources/views/filament/patient/pages/therapist-detail.blade.php:47`, `book-appointment.blade.php` |

## Part 2: New patient, no OTP by default, DONE

| Item | Status | Evidence |
|---|---|---|
| 1 `booking.otp_enabled`, `BOOKING_OTP_ENABLED` default false | DONE | `config/booking.php`, `.env.example`, `SessionPhoneResolver`, `CreateBookingRequestAction:202`, `BookingPublicController` |
| 2 Name and phone, Turnstile, honeypot, libphonenumber, allowlist, 1 pending per phone, 3 per IP per day, flood pause, blocklist and strikes | DONE | `CreateBookingRequestAction`, `BookingRateLimits`, `BookingPhoneService` |
| 3 `phone_verified` column, holds only when true | DONE | migration `2026_10_05_000001_add_phone_verified_to_booking_requests_table.php`, `BookingOccupancyRepository:47`, `BookingRequest` model |
| 4 Done screen copy, edge 55 | DONE | `resources/views/booking/done.blade.php`, `lang/*/booking.php` |

## Part 3: No booking messages, DONE

| Item | Status | Evidence |
|---|---|---|
| 1 Patient WhatsApp sends, templates, service, job, views, keys, tests removed | DONE | Deleted in `10f3fdb2`/`26afa497`: `BookingPatientMessageService`, `SendBookingPatientMessageJob`, `BookingMessageNotConfiguredException`, the four `BookingRequest*` events; template keys removed from `config/services.php`. Repo grep for the removed names finds only the "class does not exist" assertions in `BookingNotificationsTest`. |
| 2 `sendNowAndMarkSent()`, send time method, reminder window rule removed; reminder byte identical | DONE | `AppointmentReminderService`: 145 lines removed. Diff against merge base with dev (`afb21588`) shows only the T8 sanitizer extraction (`maxLength: null`, reminder output unchanged) and the T6 `invalidateKeepingClaim`. Both reminder mode tests are in the full suite run. |
| 3 OTP send only behind the flag, therapist email and in-app kept | DONE | `BookingOtpService`, `BookingTherapistNotifier`, `BookingNotificationSubscriber` |
| 4 Pending sheet WhatsApp (wa.me, prefilled, locale) and Call (tel:) | DONE | `Support/BookingContactLinks.php`, `Support/BookingMessageText.php`, `booking-requests-sheet.blade.php` |
| 5 Manage page texts per status with Call and WhatsApp | DONE | `resources/views/booking/manage.blade.php`, `DTO/ManageLinkView.php` |
| 6 Reject and expiry send nothing | DONE | `RejectBookingRequestAction`, `ExpireBookingRequestsAction`, `BookingNotificationsTest` |

## Part 4: Still open from earlier passes, DONE

| Item | Status | Evidence |
|---|---|---|
| 1 Intake removed entirely | DONE in code, PARTIAL in docs | Code: migration `2026_10_05_000002_drop_intake_from_booking_tables.php`; `BookingIntake`, intake and identity views, `IntakeTest` deleted; no `intake` match left in booking code, views, lang, config, factories, seeder or routes (remaining matches are tests that assert intake is gone, and the unrelated `PublicIntake` domain). Docs: spec still mentions intake in 27 places, see Finish. |
| 2 Hidden Booking tab settings, columns and defaults kept | DONE | `UpdateBookingSettingsAction`, `UpdateBookingSettingsData`, `physio-settings-booking-tab.blade.php`, `BookingSettingsTabTest`, `BookingSettingsActionsTest` |
| 3 Therapist photo | DONE | migration `2026_10_05_000004_create_therapist_photos_table.php`, `Therapists/Support/TherapistPhotoProcessor.php`, `TherapistPhotoService`, `UpdateTherapistPhotoAction`, `RemoveTherapistPhotoAction`, `PhysioProfilePhoto`, `TherapistPhotoController`, `config/filesystems.php` (`r2_avatars`, `avatars_disk`), `TheraLinkUiAvatarsProvider`, `BookingHeaderComposer`, `TherapistPhotoTest` |
| 4 Extras: QR PNG/SVG, calendar links, WhatsApp the clinic, Next available, link visits line | DONE | `BookingQrCode`, `BookingCalendarEvent`, `BookingContactLinks`, `BookingLinkStatsService`, `BookingLinkVisitRepository`, migration `2026_10_05_000003_create_booking_link_visits_table.php`, routes `booking.calendar`, `landing.blade.php` (`next_available`), tab view "This month" line, `BookingExtrasTest` |

## Part 5: Clean code across the booking domain, DONE

| Item | Status | Evidence / missing |
|---|---|---|
| 1 Dead classes, bindings, views, CSS, keys, factory states, tests removed | DONE | Previous session scan removed `clinic_phone_line`, `errors.consent`, the dropped views and CSS. Re-checked by grep in this session. |
| 2 Provider and allowlist | DONE | `BookingServiceProvider` (84 lines changed), `tests/Unit/Architecture/Support/cross-domain-category-e-allowlist.php` |
| 3 Pint, static analysis | DONE (Pint) / N/A (analysis) | Pint ran on every changed PHP file, 3 fixes. No PHPStan, Larastan or Psalm config exists in the repo. Pint is re-run at the end on this session's files. |
| 4 Docs updated | DONE | Done: `online-booking-local-qa.md`, `online-booking-staging-qa-checklist.md`, `online-booking-edge-case-matrix.md`, spec v1.6.1 (this session). Overnight log T15 section appended with the real counts. Earlier manifests still list removed items (left as history, see Questions). |

## Tests, DONE

| Item | Status | Evidence / missing |
|---|---|---|
| 1 Section 22 item 13 and the v1.6 edge cases | DONE | `FileNumberFlowTest`, `BookingExtrasTest`, `BookingNotificationsTest`, `TherapistPhotoTest`, `PublicBookingFlowTest`, `StrikesAndBlocklistTest`, `SharedChangesReviewTest`, `AcceptBookingRequestTest`, `AvailabilityRulesTest` |
| 2 Mail::fake and fake channel, no booking WhatsApp ever sent | DONE | `BookingNotificationsTest` |
| 3 Full suite excluding Browser twice with matching counts | DONE | Run A: 1 failed (flaky `PublicBookingCalendarTest` title test, apostrophe in a Faker surname, test fixed to compare the escaped name), run A2 and run B on the fixed tree: 5186 passed, 8 skipped, 23588 assertions both. |
| 3 Concurrency suite once | DONE | 15 passed, 133 assertions (`phpunit.concurrency.xml`). |
| 3 `npm run build` | DONE | Passes through the Docker `vite-build` service (the host build cannot write `node_modules/.vite-temp`, root owned). |

## Finish, DONE

Branch checked (`booking-appointment`) before each test run and at the end. `online-booking-t15-manifest.md` written: 194 paths (190 in `c49ef1fa..HEAD` plus this session's uncommitted files, deleted paths included). Report given, session stopped without a commit.

## Why the infrastructure files changed in `26afa497`

| File | Change | Part | Needed by T15 |
|---|---|---|---|
| `composer.json` | `chillerlan/php-qrcode ^5.0` made a direct requirement | Part 4.4 (QR PNG and SVG) | Yes |
| `composer.lock` | Only `content-hash` changed. `chillerlan/php-qrcode` 5.0.5 and `php-settings-container` 3.3.0 were already locked at `c49ef1fa` as dependencies of `filament/filament` and `pragmarx/google2fa-qrcode`, so no package version changes | Part 4.4 | Yes, follows composer.json |
| `Dockerfile`, `Dockerfile.prod` | `libjpeg62-turbo-dev`, `libwebp-dev`, `libfreetype6-dev`, `docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype` | Part 4.3 (photo: orientation fix, square crop, 512 and 128 WebP output needs GD with JPEG and WebP) | Yes |
| `.env.example` | `BOOKING_OTP_ENABLED=false` | Part 2.1 | Yes |
| `.env.example` | `AVATARS_DISK=public`, `CLOUDFLARE_R2_AVATARS_BUCKET=` | Part 4.3 (photos never in the private documents bucket) | Yes |
| `.env.example` | comment rewording on `BOOKING_ENABLED` and the booking OTP template keys | Parts 2.1 and 3.1 | Wording only |
| `.env.example`, `config/services.php` | six `TWILIO_WHATSAPP_BOOKING_*` patient template keys removed | Part 3.1 | Yes (the removal is in `config/services.php`; `.env.example` at `c49ef1fa` had no such keys) |

## Questions for the owner (nothing reverted)

1. `config/filesystems.php` adds a `r2_avatars` disk that reuses the `CLOUDFLARE_R2_*` credentials with its own bucket `CLOUDFLARE_R2_AVATARS_BUCKET`. The prompt says R2 under `avatars/{therapist_id}/` and never the private documents bucket, so a separate bucket was the previous session's reading. Confirm a new bucket is wanted, or tell me which existing public bucket to use.
2. Production needs the Dockerfile.prod rebuild before photo upload works. Confirm that is acceptable for the release plan.
3. Earlier per task manifests (`online-booking-t13-manifest.md` and similar) still list intake and message files. Left as history. Say if they should be edited.
5. `therapist_photos` is a new table outside the booking domain. Rule 5 says no migration touches non booking tables. It only creates a new table and touches no existing one, but confirm that reading.
6. Earlier recon and audit files under `docs/najdi/audits/` mention intake for the same reason. Left as is.

## Progress log

- Resume session started: audit complete, this file written.
- Spec `online-booking-spec.md` finished (the step the previous session died on): intake removed from 5.1, 7.1, 7.2, 10, 11.1, 15.4, 16.1, 16.5, 16.9, 18, 21, 22 and decisions 5 and 13; sections 5.6 (photo) and 5.7 (extras) added; 22 item 14 added; changelog v1.6.1. Only history lines (v1.1 changelog, T5 row) still say intake, on purpose. Part 5 item 4 spec text: DONE.
- Full suite, concurrency, build, Pint on the one PHP file changed (passes), overnight log section and manifest done. Uncommitted by design.
