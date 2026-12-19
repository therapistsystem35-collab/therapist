# WhatsApp templates for online booking

Submit these templates in Meta WhatsApp Manager. `booking_time_proposed` needs Meta approval (edited), en + ar. Category: **Utility**. Language: **English (en)**; each template carries an English half and an Arabic half, the same way the appointment reminder does.

These go to **new patients only**. A patient who booked as returning gets no booking message.
A changed or cancelled notice waits 5 minutes and sends only the final state (at once within 2 hours of the appointment).

Keep `BOOKING_PATIENT_UPDATES=false` until all five (`booking_accepted`, `booking_changed`, `booking_rejected`, `booking_cancelled`, `booking_time_proposed`) show **Active**. With the flag off, `booking_time_proposed` is not sent either. Then set it to `true` and restart the queue worker.

Button URLs are dynamic. In Meta, choose "Visit website" then "Dynamic".

## `booking_accepted`

Body:

```text
Hello {{1}},

Your appointment is confirmed.

Date: {{2}}
Time: {{3}}
Therapist: {{4}}
Clinic: {{5}}
Address: {{6}}

To book next time, find your booking code in your patient portal.

———

مرحباً {{7}}،

تم تأكيد موعدك.

التاريخ: {{8}}
الوقت: {{9}}
المعالج: {{10}}
العيادة: {{11}}
العنوان: {{12}}

للحجز في المرة القادمة، تجد رمز الحجز في بوابة المريض.

TheraLink
```

Buttons:

1. `Directions · الاتجاهات` → `https://theralink.cloud/map/{{1}}`
2. `Manage booking · إدارة` → `https://theralink.cloud/booking/{{1}}`

Sample values: Rami Khoury, Nov 4, 2026, 10:00 AM, Dr. Lara Haddad, Hamra Clinic, Hamra Street, Beirut / رامي خوري, 4 تشرين الثاني 2026, 10:00 صباحاً, Dr. Lara Haddad, عيادة الحمرا, شارع الحمرا، بيروت

No file number and no booking code (HUS-90): no message carries either. If an older version of this template with 14 variables was already submitted, submit this 12 variable version as a new version before turning `BOOKING_PATIENT_UPDATES` on.

## `booking_changed`

The "confirmed appointment moved" notice. It is sent when a confirmed appointment of a new patient gets a new date, time or place. It is not the proposed time offer (that is `booking_time_proposed`).

Body:

```text
Hello {{1}},

Your appointment time has changed.

Date: {{2}}
Time: {{3}}
Therapist: {{4}}
Clinic: {{5}}
Address: {{6}}

———

مرحباً {{7}}،

تم تغيير موعدك.

التاريخ: {{8}}
الوقت: {{9}}
المعالج: {{10}}
العيادة: {{11}}
العنوان: {{12}}

TheraLink
```

Buttons:

1. `Directions · الاتجاهات` → `https://theralink.cloud/map/{{1}}`
2. `Manage booking · إدارة` → `https://theralink.cloud/booking/{{1}}`

Sample values: Rami Khoury, Nov 4, 2026, 10:00 AM, Dr. Lara Haddad, Hamra Clinic, Hamra Street, Beirut / رامي خوري, 4 تشرين الثاني 2026, 10:00 صباحاً, Dr. Lara Haddad, عيادة الحمرا, شارع الحمرا، بيروت

## `booking_rejected`

Body:

```text
Hello {{1}},

We could not accept your booking request.

Date: {{2}}
Time: {{3}}
Therapist: {{4}}
Reason: {{5}}

———

مرحباً {{6}}،

تعذّر قبول طلب الحجز.

التاريخ: {{7}}
الوقت: {{8}}
المعالج: {{9}}
السبب: {{10}}

TheraLink
```

Buttons:

1. `View request · عرض` → `https://theralink.cloud/booking/{{1}}`

Sample values: Rami Khoury, Nov 4, 2026, 10:00 AM, Dr. Lara Haddad, Time no longer available / رامي خوري, 4 تشرين الثاني 2026, 10:00 صباحاً, Dr. Lara Haddad, الموعد لم يعد متاحاً

## `booking_cancelled`

Body:

```text
Hello {{1}},

Your appointment has been cancelled.

Date: {{2}}
Time: {{3}}
Therapist: {{4}}

———

مرحباً {{5}}،

تم إلغاء موعدك.

التاريخ: {{6}}
الوقت: {{7}}
المعالج: {{8}}

TheraLink
```

Buttons:

1. `View booking · عرض` → `https://theralink.cloud/booking/{{1}}`

Sample values: Rami Khoury, Nov 4, 2026, 10:00 AM, Dr. Lara Haddad / رامي خوري, 4 تشرين الثاني 2026, 10:00 صباحاً, Dr. Lara Haddad

## `booking_time_proposed` (needs Meta approval (edited), en + ar)

Utility, language `en`, English half then Arabic half, five variables per half (10 in all), in the order of `booking_changed`. Sent when the therapist proposes a new time to a new patient. Header (text): `Time Change Request · طلب تغيير الموعد`. Footer: `Automated message · رسالة تلقائية`.

Body:

```text
Hello {{1}}, the therapist suggested a new time for your appointment request.

Date: {{2}}
Time: {{3}}
Therapist: {{4}}
📍 Location: {{5}}

Tap Accept to confirm this time, or Reject to cancel your request. Please reply as soon as possible. If we don't hear from you in time, the request will be rejected.

Thank you, TheraLink Team
____________________
مرحباً {{6}}، اقترح المعالج وقتاً جديداً لطلب موعدك.

التاريخ: {{7}}
الوقت: {{8}}
المعالج: {{9}}
📍 المكان: {{10}}

اضغط قبول لتأكيد هذا الموعد، أو رفض لإلغاء طلبك. يرجى الرد في أسرع وقت. إذا لم نتلقَّ ردك في الوقت المناسب، سيتم رفض الطلب.

شكراً لكم، فريق TheraLink
```

No number of hours appears in the text: the answer time limit lives in config (`booking.proposal_expiry_hours`), not in Meta.

Buttons (two URL buttons, no Directions, no phone button). The only button variable is the manage token, sent as a URL button parameter (`sub_type` url, index 0 and 1), never a full URL:

1. `Accept | قبول` → `https://theralink.cloud/booking/accept/{{1}}`
2. `Reject | رفض` → `https://theralink.cloud/booking/reject/{{1}}`

Opening either link changes nothing: the page shows the proposal with that choice highlighted and the patient taps once to confirm.

| Var | English half | Arabic half | Meaning |
| --- | --- | --- | --- |
| name | {{1}} | {{6}} | patient first name as typed on the booking page |
| date | {{2}} | {{7}} | the new date (`Nov 5, 2026` / `٥ تشرين الثاني ٢٠٢٦`, Arabic-Indic digits) |
| time | {{3}} | {{8}} | the new time (`11:30 AM` / `١١:٣٠ صباحاً`) |
| therapist | {{4}} | {{9}} | `Dr. Lara Haddad` / `د. لارا حداد` |
| location line | {{5}} | {{10}} | `place, address · clinic phone`, address cut at 120 characters |

Every variable goes through `WhatsAppVariableSanitizer` (line breaks and tabs become a space, 200 character cap, a fallback when empty). Arabic half values are wrapped in a Unicode isolate. The original time is not in the message: the manage page shows both times.

## `verification_code`

Authentication category, language `en`, English only. Sent by the booking OTP job to a new patient. Built by `WhatsAppTemplateMessage::verificationCode()`.

Body: `Your verification code is {{1}}.` ({{1}} is the code.)

Buttons: one copy-code button. Its parameter is the same code (button 0).

## `booking_confirmed`

Utility, language `en`. Sent by `SendBookingConfirmedWhatsAppJob` to a new patient after the therapist accepts. It is the appointment reminder layout built by `AppointmentWhatsAppMessageBuilder`: 12 body variables, 1 to 6 English half, 7 to 12 Arabic half. Per half: name, date, time, therapist, address, clinic phone. Arabic half values are isolated. (A private layout, `appointment_reminder_private`, has 5 per half and is not used for bookings.)

Buttons:

1. `Directions` → `https://theralink.cloud/map/{{1}}`
2. `Contact` → `https://theralink.cloud/contact/{{1}}`

Button parameters are the map code and the contact code from `AppointmentLinkCodeService`.
