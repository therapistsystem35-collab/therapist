# Online Booking: Edge Case Matrix (spec section 19)

Written in T14, 2026-10-04, updated in T15 for spec v1.6 (file number flow, no booking messages). Each edge case of the spec catalogue and the test that proves it. Test files are under `tests/Feature/Domains/Booking/` unless a path says otherwise. Concurrency tests are in `tests/Concurrency/BookingConcurrencyTest.php`.

| # | Case | Where it is proved |
|---|---|---|
| 1 | Same slot at the same moment: direct confirms up to capacity, unverified new patients all pending | Concurrency (capacity 1 and 3, codes off and on, direct, mixed), AvailabilityRulesTest, CreateBookingRequestTest |
| 1b | Capacity lowered under existing bookings | EdgeCaseSweepTest |
| 1c | Partial overlaps counted at every moment | AvailabilityRulesTest (edge 1c) |
| 1d | Location changed after picking a time | PublicBookingFlowTest (clears the date and time) |
| 1e | Tampered location id | PublicBookingFlowTest, CreateBookingRequestTest (CLOSED) |
| 1f | Booked at A, picks B at the same time | AvailabilityRulesTest (edge 1f), CreateBookingRequestTest, Concurrency (two locations) |
| 2 | Double click or refresh on submit | CreateBookingRequestTest, DirectConfirmTest, PublicBookingFlowTest (double submit) |
| 3 | Manual appointment fills a slot with requests pending | ManualBookingCapacityWarningTest, BookingRequestsSheetTest |
| 4 | Accept after the slot time passed | AcceptBookingRequestTest (edge 4), BookingJobsTest |
| 5 | Accept twice or in two tabs | AcceptBookingRequestTest, Concurrency (parallel accepts) |
| 6 | Accept and expiry at the same time | BookingJobsTest (edge 6), Concurrency (accept against reject) |
| 7 | Block over pending requests | BookingHoursAndBlocksTest, BookingRequestsSheetTest (reject all) |
| 8 | Working hours changed after requests exist | BookingRequestsSheetTest (edge 8) |
| 9 | Location deleted or not offered with pending requests | BookingRequestsSheetTest (edge 9) |
| 10 | Subscription locked out with pending requests, nothing sent | BookingJobsTest (void sweep), BookingNotificationsTest, ManageLinkTest (voided text) |
| 11 | Booking disabled with pending requests | BookingRequestsSheetTest (edge 11), EdgeCaseSweepTest |
| 12 | Practice time zone changed | EdgeCaseSweepTest, AvailabilityTimeTest |
| 13 | DST gap or overlap | AvailabilityTimeTest |
| 14 | Family members share one phone, each with their own file number | AcceptBookingRequestTest (link and dependent), DirectConfirmTest (guardian dependent), FileNumberFlowTest (edge 50) |
| 15 | Returning patient whose number changed: no match, continues as new | EdgeCaseSweepTest, ReturningPatientMatcherTest |
| 16 | New patient whose phone belongs to a user | AcceptBookingRequestTest (choice required, link, dependent) |
| 17 | "Continue as a new patient" mid flow | PublicBookingFlowTest (re-validates the slot, keeps the phone) |
| 18 | Slot fits returning but not new | AvailabilityRulesTest (edge 18), PublicBookingFlowTest |
| 19 | OTP not delivered (codes on) | BookingOtpDeliveryTest, BookingOtpSendTest, PublicBookingRedesignTest (clinic phone on the code step) |
| 20 | OTP pumping (codes on) | BookingOtpSendTest, BookingPhoneServiceTest |
| 21 | Patient at the upcoming limit | CreateBookingRequestTest, DirectConfirmTest, PublicBookingFlowTest |
| 22 | Phone at the strike limit or blocklisted | CreateBookingRequestTest, StrikesAndBlocklistTest |
| 23 | Cancel inside the cutoff | ManageLinkTest (edge 23) |
| 24 | Manage link after the appointment | ManageLinkTest (edge 24) |
| 25 | Old slug after a slug change | PublicBookingFlowTest (301) |
| 26 | Old slug after a link reset | PublicBookingFlowTest (no longer active) |
| 27 | Confirm close to the start: the normal reminder logic, no booking message | BookingNotificationsTest (same reminder as a manual appointment) |
| 28 | Confirm well before the start: the normal reminder later | BookingNotificationsTest |
| 29 | Reminder send fails after confirm: as for any appointment | tests/Feature/Domains/Appointments/AppointmentReminderTest.php |
| 30 | Therapist email fails | BookingNotificationsTest |
| 31 | Daily cap: unverified requests never count; holds (codes on) count and release | AvailabilityRulesTest (edge 31), RejectBookingRequestTest, BookingJobsTest |
| 32 | Booking for a child | EdgeCaseSweepTest, AcceptBookingRequestTest |
| 33 | Request flood on one link, 1 pending per phone, 3 submits per IP per day | EdgeCaseSweepTest, CreateBookingRequestTest, PublicBookingFlowTest |
| 34 | Portal patient, therapist booking off | PatientPortalBookingTest |
| 35 | Chosen patient soft deleted before accept | AcceptBookingRequestTest (edge 35) |
| 36 | Plan patient limit on accept | AcceptBookingRequestTest (edge 36) |
| 37 | Existing overlapping appointments | AvailabilityRulesTest (edge 37) |
| 38 | Cancel while the reminder is delivered | ManageLinkTest (edge 38) |
| 39 | Appointment hard deleted | ManageLinkTest (edge 39), BookingModelRelationsTest |
| 40 | Missed marked 10 days after the end | StrikesAndBlocklistTest (edge 40) |
| 41 | Returning patient (file match) confirmed at submit, nothing sent | DirectConfirmTest, FileNumberFlowTest, BookingNotificationsTest |
| 42 | Returning slot fills before submit | DirectConfirmTest |
| 43 | File soft deleted before submit: nothing created, counts as a miss | DirectConfirmTest |
| 44 | Phone of another therapist's patient only | DirectConfirmTest, ReturningPatientMatcherTest |
| 45 | Two returning patients, last place | DirectConfirmTest, Concurrency (edge 45) |
| 46 | Therapist emails off | BookingNotificationsTest (edge 46) |
| 47 | Directly confirmed appointment edited | DirectConfirmTest, BookingRequestsSheetTest |
| 48 | Wrong file number with a known phone | FileNumberFlowTest (identical answers), ReturningPatientMatcherTest |
| 49 | File number of another therapist's patient | FileNumberFlowTest, ReturningPatientMatcherTest, DirectConfirmTest |
| 50 | Child booked with the parent phone and the child file number | FileNumberFlowTest, ReturningPatientMatcherTest |
| 51 | Brute force on file numbers: lock per phone and per IP | FileNumberFlowTest |
| 52 | Two new patients request the same time | FileNumberFlowTest, CreateBookingRequestTest, Concurrency (codes off) |
| 53 | Accept when the time filled meanwhile | FileNumberFlowTest, AcceptBookingRequestTest, Concurrency (parallel accepts) |
| 54 | Manage page after a reject or an expiry | ManageLinkTest |
| 55 | Second request while one is pending | PublicBookingFlowTest, CreateBookingRequestTest |

Section 22.13 (the T15 file number flow and no-message mode) is FileNumberFlowTest, BookingExtrasTest, BookingNotificationsTest and tests/Feature/Domains/Therapists/TherapistPhotoTest.php. Section 22.12 (calendar tests) is covered by BookingRequestsSheetTest ("Online booked" class and flag on `getCalendarEvents()` events, manual ones without it). Section 22.3 (concurrency and the lock proof) is in tests/Concurrency, with the lock removed proof recorded in the T6 recon.
