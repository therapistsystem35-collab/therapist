# Online Booking: Edge Case Matrix (spec section 19)

Written in T14, 2026-10-04. Each edge case of the spec catalogue and the test that proves it. Test files are under `tests/Feature/Domains/Booking/` unless a path says otherwise. Concurrency tests are in `tests/Concurrency/BookingConcurrencyTest.php`.

| # | Case | Where it is proved |
|---|---|---|
| 1 | Same slot at the same moment, up to capacity | Concurrency (capacity 1 and 3, pending, direct, mixed), AvailabilityRulesTest |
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
| 10 | Subscription locked out with pending requests | BookingJobsTest (void sweep) |
| 11 | Booking disabled with pending requests | BookingRequestsSheetTest (edge 11), EdgeCaseSweepTest |
| 12 | Practice time zone changed | EdgeCaseSweepTest, AvailabilityTimeTest |
| 13 | DST gap or overlap | AvailabilityTimeTest |
| 14 | Family members share one phone | AcceptBookingRequestTest (link and dependent), DirectConfirmTest (guardian dependent) |
| 15 | Returning patient whose number changed | EdgeCaseSweepTest |
| 16 | New patient whose phone belongs to a user | AcceptBookingRequestTest (choice required, link, dependent) |
| 17 | Returning switched to new mid flow | PublicBookingFlowTest (no file, Someone new) |
| 18 | Slot fits returning but not new | AvailabilityRulesTest (edge 18), PublicBookingFlowTest |
| 19 | OTP not delivered | BookingOtpDeliveryTest, BookingOtpSendTest, PublicBookingFlowTest (clinic phone on the code step) |
| 20 | OTP pumping | BookingOtpSendTest, BookingPhoneServiceTest |
| 21 | Patient at the upcoming limit | CreateBookingRequestTest, DirectConfirmTest, PublicBookingFlowTest |
| 22 | Phone at the strike limit or blocklisted | CreateBookingRequestTest, StrikesAndBlocklistTest |
| 23 | Cancel inside the cutoff | ManageLinkTest (edge 23) |
| 24 | Manage link after the appointment | ManageLinkTest (edge 24) |
| 25 | Old slug after a slug change | PublicBookingFlowTest (301) |
| 26 | Old slug after a link reset | PublicBookingFlowTest (no longer active) |
| 27 | Confirm inside the reminder window | BookingNotificationsTest, tests/Feature/Domains/Appointments/ReminderSendNowAndWindowTest.php |
| 28 | Confirm outside the reminder window | BookingNotificationsTest, ReminderSendNowAndWindowTest |
| 29 | WhatsApp send fails after confirm | BookingNotificationsTest |
| 30 | Therapist email fails | BookingNotificationsTest |
| 31 | Daily cap by holds, then rejects | AvailabilityRulesTest (edge 31), RejectBookingRequestTest, BookingJobsTest |
| 32 | Booking for a child | EdgeCaseSweepTest, AcceptBookingRequestTest |
| 33 | Request flood on one link | EdgeCaseSweepTest, CreateBookingRequestTest |
| 34 | Portal patient, therapist booking off | PatientPortalBookingTest |
| 35 | Chosen patient soft deleted before accept | AcceptBookingRequestTest (edge 35) |
| 36 | Plan patient limit on accept | AcceptBookingRequestTest (edge 36) |
| 37 | Existing overlapping appointments | AvailabilityRulesTest (edge 37) |
| 38 | Cancel while the reminder is delivered | ManageLinkTest (edge 38), ReminderSendNowAndWindowTest |
| 39 | Appointment hard deleted | ManageLinkTest (edge 39), BookingModelRelationsTest |
| 40 | Missed marked 10 days after the end | StrikesAndBlocklistTest (edge 40) |
| 41 | Returning patient confirmed at submit | DirectConfirmTest, BookingRequestsSheetTest |
| 42 | Returning slot fills before submit | DirectConfirmTest |
| 43 | Chosen file soft deleted before submit | DirectConfirmTest |
| 44 | Phone of another therapist's patient only | DirectConfirmTest, ReturningPatientMatcherTest |
| 45 | Two returning patients, last place | DirectConfirmTest, Concurrency (edge 45) |
| 46 | Therapist emails off | BookingNotificationsTest (edge 46) |
| 47 | Directly confirmed appointment edited | DirectConfirmTest, BookingRequestsSheetTest |

Section 22.12 (calendar tests) is covered by BookingRequestsSheetTest ("Online booked" class and flag on `getCalendarEvents()` events, manual ones without it). Section 22.3 (concurrency and the lock proof) is in tests/Concurrency, with the lock removed proof recorded in the T6 recon.
