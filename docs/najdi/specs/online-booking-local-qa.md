# Online booking: local QA by hand

For trying the whole feature on your local dev environment (Docker, WSL). Nothing here sends a real message: WhatsApp goes to a log file and email goes to the log. You run the migrate and the seeder yourself. Written 2026-10-04 for branch `booking-appointment`.

Ports and names below follow `docker-compose.local.yml`: the site is on `http://localhost:8080`, the app container is `myproject-app-1`, the queue worker is `myproject-queue-1`.

## 1. Before you start

1. You are on `booking-appointment` (`git branch --show-current`).
2. Build the front end once, so the Tailwind booking pages and the panels have their CSS (the build output is not tracked in git):

   ```bash
   npm run build
   ```

   Or keep `npm run dev` running while you test. Without a build the public booking pages show unstyled.
3. Make a backup of the dev database first (the migrate below changes its schema):

   ```bash
   docker exec myproject-postgres-1 pg_dump -U therapist therapist > ~/therapist-before-booking-qa.sql
   ```

## 2. Environment lines

Put these in your local `.env` (not `.env.production`). `.env` is read by the app and the queue containers at start.

```
BOOKING_ENABLED=true
MESSAGE_CHANNEL=log
MAIL_MAILER=log
BOOKING_PHONE_HASH_KEY=<a long random value>
BOOKING_MANAGE_TOKEN_KEY=<a different long random value>
```

Generate each key with:

```bash
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

- The two keys must differ from each other and from `APP_KEY`. Neither has a fallback: the booking pages throw "... is not set" without them.
- `MESSAGE_CHANNEL=log` is what keeps WhatsApp messages (the OTP code, request received, accepted, rejected) in a log file. `MAIL_MAILER=log` does the same for the therapist emails. `BOOKING_ENABLED=true` turns the whole feature on; it is `false` by default everywhere else.
- The public pages have a bot check. For local use set Cloudflare's always-pass test keys (see the comment in `.env.example`): `TURNSTILE_SITE_KEY=1x00000000000000000000AA` and `TURNSTILE_SECRET_KEY=1x0000000000000000000000000000000AA`.
- Containers read `.env` when they start, so recreate them after editing it:

  ```bash
  docker compose -f docker-compose.yml -f docker-compose.local.yml up -d app queue scheduler
  ```

  and clear the config cache:

  ```bash
  docker exec myproject-app-1 php artisan config:clear
  ```

  Check `docker exec myproject-app-1 php artisan tinker --execute="echo config('services.message_channel'), ' ', var_export(config('booking.enabled'), true);"` prints `log true`.

## 3. Migrate the dev database

This applies every pending migration, including the booking ones (the last three are the v1.2 schema delta, the request `locale` column and the nullable `phone_e164`). To see what it would run first:

```bash
docker exec myproject-app-1 php artisan migrate --pretend
```

Then run it:

```bash
docker exec myproject-app-1 php artisan migrate
```

## 4. Seed the demo data

`BookingDemoSeeder` is not part of `db:seed`. It refuses to run when `APP_ENV=production`, stops with a message if a key is missing, and writes only rows it creates (it never updates or deletes anything; running it twice writes nothing the second time).

```bash
docker exec myproject-app-1 php artisan db:seed --class=BookingDemoSeeder
```

It creates:

- a therapist `booking.demo@example.test`, password `password`, booking enabled, link `DMXP-7K2R`, with the Starter plan when that plan exists (otherwise it warns and carries on);
- two offered locations: **Demo Clinic Hamra** (capacity 1) and **Demo Clinic Verdun** (capacity 2);
- weekly working hours, 09:00 to 17:00 every day at both locations, so each of the next 14 days has slots;
- one whole day block (label "Demo day off") 7 days from today at all locations;
- one returning patient, Layla Demo, with the phone `71 555 001`;
- two pending requests: Rami Demo (new patient, phone `71 555 002`) at Hamra on day +2 at 10:00, and Layla Demo (returning) at Verdun on day +3 at 11:00.

At the end the seeder prints the login, the public link and the two manage links. Keep that output: manage links are never written to the logs (they are masked as `/booking/[token]`).

## 5. URLs

| What | URL |
|---|---|
| Public booking link (English) | `http://localhost:8080/book/DMXP-7K2R` |
| Same, Arabic (sets the language cookie) | `http://localhost:8080/book/DMXP-7K2R?lang=ar` and `?lang=en` to switch back |
| Manage links of the two seeded requests | printed by the seeder, `http://localhost:8080/booking/<token>` |
| Therapist login | `http://localhost:8080/login` with `booking.demo@example.test` / `password` |
| Appointments page (calendar, Booking requests sheet) | `http://localhost:8080/physio-dashboard/appointments` |
| Booking tab (settings) | `http://localhost:8080/physio-dashboard/settings?section=booking` |
| Patient portal booking (see note) | `http://localhost:8080/patient-dashboard/book-appointment` |

Note on the portal: the demo patient has no email, so she cannot sign in. To check the portal page, give that patient a portal login the way you normally do (activation from the patient profile) and sign in as her. The link "Book an appointment" then shows on her home page.

## 6. Where to find the OTP code and the messages

The "send code" step queues a job, so the queue container must be running. The WhatsApp message goes to the `messages` log, one file per day:

```bash
docker exec myproject-app-1 sh -c 'tail -n 5 storage/logs/messages-*.log'
```

Look for the last `message.logged` line. The code is `"1"` inside `variables`:

```
message.logged {"to":"*********001","content_sid":null,"variables":{"1":"123456"}}
```

The same file receives "request received", "accepted" and "rejected" messages (variable 6 is the manage link, shown masked). Therapist emails (new request, direct booking, patient cancelled) are in `storage/logs/laravel.log` (look for the subject lines). In-app notices appear in the notification bell of the demo therapist.

To see what the slot engine offers for a day without the browser: `docker exec myproject-app-1 php artisan booking:slots <therapistId> <locationId> <Y-m-d>`.

## 7. Checklist

Do each block three times: **desktop** (a normal window), **phone width** (browser devtools device mode, 390 px wide, check there is no sideways scrolling and the tap targets are easy to hit) and **Arabic** (`?lang=ar`: text right to left, buttons and the back arrow on the correct side, phone numbers and the manage link still read left to right, Arabic wording sounds right). Tick each line in each mode.

### Public flow (`/book/DMXP-7K2R`)

- [ ] Landing: therapist name and initials, "New patient" and "Returning patient" choices, the locations line says "available at 2 locations".
- [ ] Location step: both clinics listed with address, next available day, directions link where there is one. Choose one.
- [ ] Time step: day strip (the day-off block 7 days out is greyed and not clickable), times grouped Morning / Afternoon / Evening, session length and "Beirut time" shown. At Hamra (capacity 1) the 10:00 slot on day +2 is missing because Rami's request holds it. At Verdun (capacity 2) 11:00 on day +3 is still offered (one place taken, one free).
- [ ] Phone step: enter `71 555 003`, send code, find the code in the log (section 6), enter a wrong code once (error), then the right one. The page never says whether the number belongs to a patient.
- [ ] Identity, new patient: enter a name, continue.
- [ ] Intake step: all fields optional, "Skip for now" works, pain area is a checklist.
- [ ] Review: summary, cancellation policy line, consent checkbox required, submit.
- [ ] Done (new patient): "Request sent, waiting for approval", the manage link is shown. Refresh the page: same screen.
- [ ] Returning patient: start again, choose "Returning", verify phone `71 555 001`, pick "Layla D." (masked name), review, submit. The booking is **confirmed at once** (no therapist step) and the done page says so.
- [ ] A slot that was just taken (book the same time in a second tab) shows "This time was just taken" with other times.
- [ ] Wrong or old link: `http://localhost:8080/book/not-a-real-link` shows one neutral "link no longer active" page.

### Manage link (`/booking/<token>`)

- [ ] Open a seeded manage link: status "waiting for approval", details, "Cancel request" button, clinic phone link.
- [ ] Cancel: confirmation step, then the "cancelled" notice. The pending placeholder on the therapist calendar disappears and the slot is free again.
- [ ] Open the manage link of the confirmed returning booking: "Cancel appointment" is offered outside the 12 hour cutoff.
- [ ] A made up token shows the "gone" page, and so does a bare uuid.

### Therapist screens, signed in as the demo therapist

- [ ] **Booking tab**: the status card at the top (the "Accept online bookings" switch, the "Your booking page" line, the link (a random code) with Copy link, Share on WhatsApp and Reset link; the switch stays disabled with a reason until every offered location has hours; switch it off and on: the public link then shows the "closed" page with the clinic phone), "Where and when" (a card per location with Offered online, the weekly hours and a Quick fill menu with Copy to all days and Weekdays 9 to 5), session lengths, "Add time off", and under "More options" (closed on load) notice, horizon, response window, cancel cutoff, buffer, start times, capacity, daily limit, no-show limit, "Email me about online bookings" and blocked numbers. Changes in the form show one "Save changes" bar at the bottom; Discard puts everything back. Setting descriptions are in the (i) icons. Reset the link: the old link shows "no longer active".
- [ ] **Calendar**: the two pending requests are faded, dashed placeholders titled "... (request)", not draggable. Clicking one opens the requests sheet. The legend lists "Booking request waiting" and "Online booked".
- [ ] **Booking requests sheet**: button shows the count (2 at the start). Each row has name, phone, location, time, new/returning, conflict warnings if any, Accept and Reject. Accept Rami: the placeholder becomes a normal appointment with the **Online** badge in the calendar and the "Online booked" row in the detail modal. Reject Layla's request with a reason: the log gets the rejection message with your reason.
- [ ] **Calendar badge**: the confirmed returning booking from the public flow shows the Online badge too, in week, month agenda and the detail modal.
- [ ] **Manual booking capacity warning**: add an appointment at Hamra on the day and time of a still pending request (or of an online appointment). The modal says "This time is already full for online booking", offers "Change the time" and "Save anyway", and Save anyway saves it. Turn booking off in the Booking tab: the same save goes through with no warning.
- [ ] **Notifications**: in-app notices for each new request, direct booking and patient cancel. Emails appear in `laravel.log` and not at all when the toggle is off.
- [ ] **Strikes**: mark an online appointment as no show (Missed) after its time (change its date to the past through the calendar or the database): the patient profile shows a strike. Moving it off Missed removes the strike.
- [ ] **System Activity** (admin panel): the actor filter has "System" and "Patient"; booking events done through the public link appear under Patient.

### Both languages and the flag

- [ ] Every public page above in Arabic: RTL layout, language switch link back to English, no raw translation keys like `booking.something`.
- [ ] Set `BOOKING_ENABLED=false`, recreate the containers, `config:clear`: the public link and manage links return 404, the Booking tab, requests sheet, calendar placeholders and the patient "Book an appointment" link are gone, the calendar behaves as before.

## 8. Cleaning up

The seeder only adds rows and refuses to run twice. To start over, restore the backup from section 1 (`psql` into the `therapist` database from `~/therapist-before-booking-qa.sql`), or delete the demo therapist from the admin panel and run the seeder again. When you are done, set `BOOKING_ENABLED=false` again in `.env` and recreate the containers.
