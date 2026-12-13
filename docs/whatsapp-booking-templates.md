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

Your file number: {{7}}
Use it with your phone number to book next time.

———

مرحباً {{8}}،

تم تأكيد موعدك.

التاريخ: {{9}}
الوقت: {{10}}
المعالج: {{11}}
العيادة: {{12}}
العنوان: {{13}}

رقم ملفك: {{14}}
استخدمه مع رقم هاتفك للحجز في المرة القادمة.

TheraLink
```

Buttons:

1. `Directions · الاتجاهات` → `https://theralink.cloud/map/{{1}}`
2. `Manage booking · إدارة` → `https://theralink.cloud/booking/{{1}}`

Sample values: Rami Khoury, Nov 4, 2026, 10:00 AM, Dr. Lara Haddad, Hamra Clinic, Hamra Street, Beirut, P-0042 / رامي خوري, 4 تشرين الثاني 2026, 10:00 صباحاً, Dr. Lara Haddad, عيادة الحمرا, شارع الحمرا، بيروت, P-0042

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
