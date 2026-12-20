# Online booking test: case brief

Expected result is the text after the case number. If a case needs waiting or data that cannot be created through the screens, mark it BLOCKED with the reason. Do not invent a result.

Main therapist link: DMXP-7K2R. Second therapist link (isolation): 9CPN-3T5U.

- A3 One location is selected automatically. A location with no times is disabled.
- A4 Changing location clears the chosen date and time.
- A6 A manual calendar appointment removes that time online.
- A7 Going back keeps the entered data.
- B1 Invalid number and not allowed country are rejected.
- B2 Correct code passes. 5 wrong codes and the code stops working.
- B3 Expired code is rejected.
- B4 Resend waits 60 seconds. Too many sends are limited.
- C1 New patient gets "request sent" after OTP, and it is not confirmed on the calendar.
- C2 The slot is held while pending.
- C3 Therapist sees the request, the email and the in app notification.
- C4 Accept as new patient: appointment appears with the "Online booked" badge.
- C5 Accept and link to an existing patient: no duplicate patient.
- C6 Reject with a reason: slot becomes free, patient message is logged.
- D1 Returning patient with matching phone books directly and shows on the calendar.
- D2 A phone with more than one file offers the right choices with names masked.
- D3 "Someone new" goes to pending.
- D4 Unknown phone goes to pending and reveals nothing.
- D5 A patient of another therapist is never matched.
- D6 Booking changes no existing patient data.
- E1 Two browsers take the last slot: one succeeds, the other sees "This time was just taken".
- E2 Double click on submit creates one booking.
- E3 Daily limit and upcoming appointment limit show a clear message.
- E4 Blocked phone gets a generic message with no reason.
- F1 Manage link shows the booking.
- F2 Cancel before the cutoff frees the slot.
- F3 Inside the cutoff there is no cancel button.
- F4 A past booking says it has passed.
- F5 Reminder is scheduled once.
- G1 One new and one returning booking in Arabic: right to left, no English left over.
- G2 One of each at 390px: nothing cut off or overlapping.
