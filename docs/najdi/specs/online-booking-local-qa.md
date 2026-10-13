# Online booking: local QA by hand

For trying the whole feature on your local dev environment (Docker, WSL). Nothing here sends a real message: TheraLink sends patients no booking messages at all (spec v1.6), the optional WhatsApp code goes to a log file, and email goes to the log. You run the migrate and the seeder yourself. Written 2026-10-04 for branch `booking-appointment`, updated for T15 (file number flow, no booking messages).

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
BOOKING_OTP_ENABLED=false
MESSAGE_CHANNEL=log
MAIL_MAILER=log
BOOKING_PHONE_HASH_KEY=<a long random value>
BOOKING_MANAGE_TOKEN_KEY=<a different long random value>
BOOKING_IP_HASH_KEY=<a third long random value>
AVATARS_DISK=public
```

Generate each key with:

```bash
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

- The two keys must differ from each other and from `APP_KEY`. Neither has a fallback: the booking pages throw "... is not set" without them.
- `BOOKING_OTP_ENABLED=false` is the default: no code step anywhere. Set it to `true` only to test the optional code for new patients (section 7, last block).
- `MESSAGE_CHANNEL=log` keeps WhatsApp messages (the optional code, the normal appointment reminders) in a log file. `MAIL_MAILER=log` does the same for the therapist emails. `BOOKING_ENABLED=true` turns the whole feature on; it is `false` by default everywhere else.
- `AVATARS_DISK=public` stores therapist photos under `storage/app/public/avatars/` locally. Run `docker exec myproject-app-1 php artisan storage:link` once if it was never run.
- Therapist photos need PHP GD with JPEG and WebP. The local `Dockerfile` has them since T15: rebuild the app image once (`docker compose -f docker-compose.yml -f docker-compose.local.yml build app`) and recreate the containers.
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

This applies every pending migration, including the booking ones. T15 adds four: `booking_requests.phone_verified`, dropping the intake columns, `booking_link_visits` and `therapist_photos`. To see what it would run first:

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
- one returning patient, Layla Demo, with the phone `71 555 001` and the file number `DEMO-LAYLA`;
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

## 6. Where to find the messages

Patients get no booking messages: the done screen and the manage link page are the only answer they see. Accepted and directly confirmed appointments get the normal appointment reminder, which goes to the `messages` log like any manual appointment:

```bash
docker exec myproject-app-1 sh -c 'tail -n 5 storage/logs/messages-*.log'
```

Only with `BOOKING_OTP_ENABLED=true`: the "Send code" step queues a job (the queue container must be running) and the code is `"1"` inside `variables` of the last `message.logged` line:

```
message.logged {"to":"*********001","content_sid":null,"variables":{"1":"123456"}}
```

Therapist emails (new request, direct booking, patient cancelled) are in `storage/logs/laravel.log` (look for the subject lines). In-app notices appear in the notification bell of the demo therapist.

To see what the slot engine offers for a day without the browser: `docker exec myproject-app-1 php artisan booking:slots <therapistId> <locationId> <Y-m-d>`.

## 7. Checklist

Do each block three times: **desktop** (a normal window), **phone width** (browser devtools device mode, 390 px wide, check there is no sideways scrolling and the tap targets are easy to hit) and **Arabic** (`?lang=ar`: text right to left, buttons and the back arrow on the correct side, phone numbers and the manage link still read left to right, Arabic wording sounds right). Tick each line in each mode.

### Public flow (`/book/DMXP-7K2R`)

- [ ] Landing: therapist photo or initials, "New patient" and "Returning patient" choices, the "Next available" line with a day and a time, the locations line says "available at 2 locations".
- [ ] Location step: both clinics listed with address, next available day, directions link where there is one. Choose one.
- [ ] Time step: month calendar (the day-off block 7 days out is greyed and not clickable), times grouped Morning / Afternoon / Evening, session length and "Beirut time" shown. Rami's waiting request at Hamra 10:00 on day +2 does **not** take the time: it is still offered (pending requests hold nothing).
- [ ] Step count: "Step 1 of 4" on the time step with two locations, "Step 1 of 3" with one; the code step adds one only with codes on and a new patient.
- [ ] Returning patient: choose "Returning", pick a time, then "Find your file": phone `71 555 001` and file number `DEMO-LAYLA` (try `demo-layla` with spaces too). Review shows "La***a D.", never the full name. Submit: **confirmed at once**, the done page says "Your appointment is confirmed", shows Add to Google Calendar, Add to calendar (.ics), the manage link with Copy link, and Call and WhatsApp the clinic. Nothing appears in the `messages` log for the booking itself.
- [ ] Wrong file number, wrong phone, a file of another therapist: the same "We couldn't find a file with these details." with "Continue as a new patient". The page never says which part was wrong.
- [ ] Lock: five misses with the same phone (or ten from the browser with different phones) lock the file option for an hour: only "Continue as a new patient" and the clinic phone remain, even for the right number.
- [ ] Continue as a new patient after a miss: the phone stays, only the name is asked; a time that no longer fits the longer first visit sends you back to the time step.
- [ ] New patient: name and phone `71 555 003`, no code. Review, submit: "Request sent. The clinic will contact you to confirm." with the manage link. Refresh the done page: same screen.
- [ ] A second request from `71 555 003` while the first waits: "You already have a request waiting for this clinic. The clinic will contact you."
- [ ] Two new patients (two browsers) asking for the same time at Hamra: both are saved as pending.
- [ ] A slot that was just taken by a confirmed booking (book the same time in a second tab as returning) shows "This time was just taken" with other times.
- [ ] Wrong or old link: `http://localhost:8080/book/not-a-real-link` shows one neutral "link no longer active" page.

### Manage link (`/booking/<token>`)

- [ ] Open a seeded manage link: "Waiting for the clinic", "Request sent. The clinic will contact you to confirm.", details, "Cancel request", Call and WhatsApp the clinic.
- [ ] Cancel: confirmation step, then the "cancelled" notice.
- [ ] Open the manage link of the confirmed returning booking: "Cancel appointment" outside the 12 hour cutoff, Add to Google Calendar opens a filled Google Calendar page, the .ics file imports into a calendar at the right time.
- [ ] After the therapist rejects a request: "The clinic couldn't confirm this time. Please book another time or contact the clinic." with Call, WhatsApp and "Book another time". The reject reason is not shown.
- [ ] A made up token shows the "gone" page, and so does a bare uuid.

### Therapist screens, signed in as the demo therapist

- [ ] **Profile settings**: upload a phone photo (portrait, taken sideways): it shows upright, square, as the panel avatar (top right) and on the public booking page header. Remove it: initials again.
- [ ] **Patient profile** (Layla Demo): the header shows "File DEMO-LAYLA" with a Copy button.
- [ ] **Booking tab**: status card (switch, "Your booking page" line, the link with Copy link, Share on WhatsApp, QR code Download PNG and Download SVG, Reset link, and the "This month: N visits to your link, N bookings and requests from it." line), "Where and when", session lengths, "Add time off", and under "More options": notice, horizon, cancel cutoff, buffer, capacity and "Email me about online bookings". The daily limit, no-show limit, max upcoming per number, response window, start time spacing, intake switch and blocked-number controls are gone. Scan the PNG QR code with a phone: it opens the booking link.
- [ ] **Calendar**: pending requests are faded, dashed placeholders, not draggable. The legend lists "Booking request waiting" and "Online booked".
- [ ] **Booking requests sheet**: each row has WhatsApp and Call. WhatsApp opens `wa.me` with "Hi Rami, this is ...'s clinic about your booking request for ..." (Arabic for a request made on the Arabic page). Two requests for the same time show "Same time". Accept one at capacity 1: the other turns into a conflict and only Reject works. Reject: nothing is sent; the reject dialog says the patient is not messaged.
- [ ] **Calendar badge**: the confirmed returning booking shows the Online badge in week, month agenda and the detail modal.
- [ ] **Manual booking capacity warning**: add an appointment at Hamra at the time of a confirmed online appointment: "This time is already full for online booking", "Save anyway" saves it. A waiting (unverified) request alone does not trigger the warning.
- [ ] **Notifications**: in-app notices for each new request, direct booking and patient cancel. Emails appear in `laravel.log`, and not at all when the toggle is off.
- [ ] **Strikes**: mark an online appointment as no show (Missed) after its time: the patient profile shows a strike. Moving it off Missed removes the strike.
- [ ] **System Activity** (admin panel): booking events done through the public link appear under Patient; a direct confirm shows "verification: file_number"; no phone or file number appears in any booking event.

### Optional code (only with `BOOKING_OTP_ENABLED=true`)

- [ ] New patient: after name and phone, "Enter the code" with six boxes and the resend countdown; the code is in the `messages` log (section 6). After the code the review opens; the request is saved with `phone_verified` true and holds its time (a second verified request for the same time at Hamra gets "This time was just taken").
- [ ] Returning patient: still phone and file number, no code.

### Both languages and the flag

- [ ] Every public page above in Arabic: RTL layout, language switch link back to English, no raw translation keys like `booking.something`.
- [ ] Set `BOOKING_ENABLED=false`, recreate the containers, `config:clear`: the public link and manage links return 404, the Booking tab, requests sheet, calendar placeholders and the patient "Book an appointment" link are gone, the calendar behaves as before.

## 8. Cleaning up

The seeder only adds rows and refuses to run twice. To start over, restore the backup from section 1 (`psql` into the `therapist` database from `~/therapist-before-booking-qa.sql`), or delete the demo therapist from the admin panel and run the seeder again. When you are done, set `BOOKING_ENABLED=false` again in `.env` and recreate the containers.
