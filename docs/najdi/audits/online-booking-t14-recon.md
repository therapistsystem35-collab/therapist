# Online Booking T14 Recon: Hardening

Date: 2026-10-04. Spec v1.2.1 section 19, 21, 7.3, 20, and the T14 row of section 24.

## Inputs

1. The 47 edge cases of section 19 and the tests written by T1 to T13.
2. The audit catalog, labels and presenter, the System Activity page and its actor filter.
3. The public pages, the manage pages and the three therapist emails in both languages.

## Work done

1. **Edge case sweep.** A matrix (`online-booking-edge-case-matrix.md`) maps every edge case to its test. Five had no direct test and got one (`EdgeCaseSweepTest`): 1b capacity lowered, 12 time zone change, 15 changed number, 32 booking for a child, 33 request flood. Edge 33 also exposed a missing behavior: the spec says the therapist is notified when a link pauses, and T6 and T8 only blocked. A `BookingLinkPaused` event now sends an in-app notice, at most once every 6 hours.
2. **Audit presentation (spec 21).** All 19 events are registered in the catalog, labels and presenter, each with its own sentence. Two gaps found and fixed in shared code: (a) a patient acting through a link has no user row and was shown as "TheraLink (automatic)". The presenter now shows "Patient" from `actor_type`, and the System Activity actor filter splits "System" from "Patient" (System no longer includes patient events). (b) Redaction: booking events drop phone, hash, intake and identity fields from the displayed details even if a writer put them in the payload, as a second lock behind the allowlists.
3. **Arabic and RTL.** Tests prove: every English key has an Arabic one and the reverse, for the pages and the emails; placeholders match between the languages; every key the views use, including the ones built at run time, exists in both; all 11 public and manage pages render `dir="rtl"`, `lang="ar"` and Arabic text with no raw key showing; the stylesheet uses only logical properties (no physical left or right margins, padding, offsets or alignment); the language switch keeps the cookie; the Arabic email renders right to left.
4. **Staging QA checklist** (`docs/najdi/specs/online-booking-staging-qa-checklist.md`) for the parts no test can reach: a real phone and in-app browsers, real WhatsApp templates, layout by eye, the scheduler clock.
5. **Spec.** Section 26 (v1.2.2) records the places where the build chose a form the spec left open. No rule changed.

## Not done, on purpose

1. No visual check of any page: no browser exists in the build environment. Layout, spacing, the calendar badge and the placeholder styling are unverified by eye.
2. The Arabic wording is machine written by me and needs a native read.
3. No Meta template exists, so no real WhatsApp message has been sent or can be tested.
