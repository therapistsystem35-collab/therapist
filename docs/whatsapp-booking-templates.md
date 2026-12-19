# WhatsApp templates for online booking

Submit these four templates in Meta WhatsApp Manager. Category: **Utility**. Language: **English (en)**; each template carries an English half and an Arabic half, the same way the appointment reminder does.

These go to **new patients only**. A patient who booked as returning gets no booking message.
A changed or cancelled notice waits 5 minutes and sends only the final state (at once within 2 hours of the appointment).

Keep `BOOKING_PATIENT_UPDATES=false` until all four show **Active**. Then set it to `true` and restart the queue worker.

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

## `booking_time_proposed` (NEEDS META APPROVAL)

Utility, language `en`, English then Arabic. Per half: therapist display name, the time asked for, the time proposed.

```text
Hello, {{1}} proposed {{3}} instead of {{2}} for your appointment. Please confirm or decline.

مرحباً، اقترح {{4}} موعد {{6}} بدلاً من {{5}}. يرجى التأكيد أو الرفض.
```

Button (URL): `Answer · الرد` → `https://theralink.cloud/booking/{{1}}`

Sample values: Dr. Lara Haddad, Nov 4, 2026, 10:00 AM, Nov 5, 2026, 11:30 AM, د. لارا حداد, 4 تشرين الثاني 2026 10:00 صباحاً, 5 تشرين الثاني 2026 11:30 صباحاً
