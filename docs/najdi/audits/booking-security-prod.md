# Booking security, pre-production audit (Phase 1, read-only)

Branch: `booking-appointment`. Date: 2026-10-13.

Scope: the four items in the Phase 1 request (trusted proxies, PHONE_HAS_FILE disclosure, submit rate limit, ip_hash). Nothing in the repo was changed except this file. No tests were run. No database, VPS, Traefik, Cloudflare or DNS was accessed. Anything the repo cannot show is listed under "Confirm before Phase 2".

## Summary

1. **Trusted proxies.** `trustProxies(at: '*')` is correct only for the documented setup (Traefik on the VPS, no Cloudflare proxy in front, and Traefik overwrites `X-Forwarded-For` from clients). Behind a Cloudflare proxy, `$request->ip()` returns a Cloudflare edge address, so every booking limit is shared across users. The `'*'` setting also trusts `X-Forwarded-For` from any peer that can reach PHP-FPM. Four facts decide the final config (see "Confirm before Phase 2").
2. **PHONE_HAS_FILE.** The refusal is a documented design decision (spec line 270), and the proposed change reverses it. It is feasible without a migration. It has to ship with a cap on pending rows created from file phones, because those rows would count toward the link pause at 30.
3. **Submit limit.** The 3-per-IP-per-day counter is spent by every request that passes honeypot, Turnstile and validation, including failed file matches, slot taken, and PHONE_HAS_FILE. Counting only created requests is feasible. A per-phone counter is needed alongside it. The file-match and OTP limits key on the same IP and carry the same proxy risk.
4. **ip_hash.** Two writers, no reader that queries it. An HMAC switch needs a new key set on the VPS before deploy. It needs no backfill and rewrites no existing row. The raw IP is already stored in `audit_logs.ip_address` for every booking, so hashing this column does not remove raw IPs from the database.

## Confirm before Phase 2

These are the facts the repo cannot show. Each one changes a config or a decision.

| # | Question | Why it matters | How to get it |
|---|---|---|---|
| Q1 | Is the Cloudflare proxy (orange cloud) on for `theralink.cloud` and `staging.theralink.cloud`, or is DNS only at Hostinger? | Decides between Setup A and Setup B in 1.5. | Cloudflare DNS page (proxy status column), or `dig +short theralink.cloud` and compare with Cloudflare's published ranges. |
| Q2 | Traefik static config on the VPS: the `websecure` entrypoint's `forwardedHeaders` (`insecure`, `trustedIPs`), Traefik version, and whether Traefik overwrites or appends `X-Forwarded-For`. | Decides whether `ip()` is the real client in Setup A. | SSH to the VPS, read the Traefik static config and `docker-compose.traefik*.yml` (untracked overlay). |
| Q3 | Docker subnet of the production and staging networks. | This is the CIDR Laravel must trust, because PHP-FPM sees nginx as `REMOTE_ADDR`. | `docker network ls` then `docker network inspect <name>`. Expected names (derived from `deploy.yml` container names and the staging `name:` key, not confirmed): `therapist_therapist` and `therapist-staging_therapist-staging`. |
| Q4 | Does `docker-compose.traefik.yml` (or `.staging.yml`) publish any `ports:` for `app` or `nginx`? | Any published PHP or nginx port makes `'*'` spoofable from outside. | Read the overlay on the VPS. |
| Q5 | Is there any other layer in front (Hostinger hosting proxy, WAF, CDN)? | Each layer can change the chain. | Hostinger panel, plus the DNS check in Q1. |
| Q6 | Is `BOOKING_OTP_ENABLED` on in production? | Decides whether OTP limits are live today. | Production host env (`.env.production` in the repo is a placeholder). |
| Q7 | Product decision: do you accept a pending row on a file phone that the therapist sees, instead of a refusal (item 2)? | Reverses spec line 270. | Your call. |
| Q8 | Product decision: are the new limit values in item 3 acceptable, and is 3 per IP per day kept (spec 15.2)? | Changes a spec number if moved. | Your call. |

## 1. Trusted proxies

### 1.1 Current config

`bootstrap/app.php:25-31`:

```php
$middleware->trustProxies(
    at: '*',
    headers: Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_HOST
        | Request::HEADER_X_FORWARDED_PORT
        | Request::HEADER_X_FORWARDED_PROTO,
);
```

There is no `config/trustedproxy.php`, and no `TRUSTED_PROXIES` variable in any env example.

How Laravel and Symfony handle this (checked against the vendored code):
- With `'*'`, Laravel trusts only the direct peer, `REMOTE_ADDR` (`vendor/laravel/framework/src/Illuminate/Http/Middleware/TrustProxies.php:83-84`, `:119-123`).
- Symfony reads `X-Forwarded-For`, drops the trusted hops, and returns the entry nearest the server that is not trusted (`vendor/symfony/http-foundation/Request.php:840-849`, `:2195-2236`).
- So `ip()` is whatever the last untrusted hop wrote into the header. The result is correct only if the edge overwrites client-supplied values, or appends the address it actually received from.
- This Symfony version has no `setTrustedHeaderName`, so a `CF-Connecting-IP` header cannot be read directly. Cloudflare setups need the `X-Forwarded-For` route (see 1.5).

### 1.2 What the repo shows about production and staging

- **Edge: Traefik on the VPS.** `docs/[11] Deployment/staging steps.md:33-37` ("Traefik on the VPS sees Host: staging.theralink.cloud, then sends traffic to staging nginx"), `:600` ("host-network Traefik"), and `docs/[11] Deployment/traefik-reverb-labels.example.yml` (`websecure`, `letsencrypt`). The Traefik overlay files (`docker-compose.traefik.yml`, `docker-compose.traefik.staging.yml`) are untracked and VPS-local (`.github/workflows/deploy.yml`, `deploy-staging.yml`). Their contents are not in the repo.
- **Chain in the repo:** client, then Traefik (VPS), then `nginx` container (`docker/nginx/production.conf`, `staging.conf`: listens on 80, sets no `set_real_ip` or forwarded-header handling, `fastcgi_pass app:9000`), then `app` (PHP-FPM).
- **No ports published in prod or staging.** `docker-compose.prod.yml` and `docker-compose.staging.yml` have no `ports:` on `app` or `nginx`, so PHP-FPM is reachable only from the compose network.
- **Local dev.** `docker-compose.local.yml:53-54` publishes nginx on `${APP_PORT:-8080}`. The browser's peer is then the Docker gateway, with no forwarded headers.
- **Cloudflare.** No proxy configuration appears in the repo. Cloudflare is used for R2 storage, AI and Turnstile only (`.env.example`, `.env.production.example`, `.env.staging.example`). The staging doc says DNS may be in Cloudflare or Hostinger (`staging steps.md:71-74`). The proxy status is unknown (Q1).
- **CI.** `tests.yml` and `e2e.yml` have no proxy settings.
- **Dockerfiles.** `Dockerfile` and `Dockerfile.prod` have no proxy or trust settings. `docker/php/www.conf` sets only `clear_env = no`.

### 1.3 What `$request->ip()` returns

| Setup | Peer PHP sees (`REMOTE_ADDR`) | `X-Forwarded-For` at PHP | `ip()` today | Correct? |
|---|---|---|---|---|
| A. Traefik on VPS, no Cloudflare proxy (the documented setup) | nginx container | `<real client>` (Traefik overwrites client values, its documented default for untrusted peers, to confirm in Q2) | real client | Yes, if Q2 confirms overwrite |
| B. Cloudflare proxy on, Traefik does not trust Cloudflare | Traefik sees the Cloudflare edge; PHP sees nginx | `<cloudflare edge>` (Traefik overwrites) | Cloudflare edge address | **No.** Every user served by one edge shares a bucket. A 3-per-day submit limit can then block a whole area |
| C. Cloudflare proxy on, Traefik trusts Cloudflare ranges, Laravel still `'*'` | nginx | `<client>, <cloudflare edge>` (Cloudflare appends the client, Traefik appends the edge) | Cloudflare edge address (the edge is not trusted by Laravel) | **No.** Same as B |
| D. Local dev (`docker-compose.local.yml`) | Docker gateway | none | gateway address, the same for every browser | No, but it is dev only. Per-IP limits cannot be tested locally |
| E. Any future direct route to PHP-FPM or nginx (a published `ports:`) | that peer | anything the client sends | the client's own forged value | **No.** `'*'` trusts `X-Forwarded-For` from any direct peer |

Setup E is not reachable today (Q4 would confirm that). It is still the reason `'*'` should go.

### 1.4 Every limiter and log keyed on `$request->ip()`

Found by grepping `->ip()`, `getClientIp`, `REMOTE_ADDR`, `ip_address` and `ip_hash` across `app/`, `routes/`, `config/` and `bootstrap/`.

**Rate limits that key on the IP (through `BookingRateLimits::ipHash` unless noted):**

| Limit | Value | Where it is set | Where it is spent |
|---|---|---|---|
| Submit | 3 per IP per 24 h | `BookingRateLimits.php:30`, `:158-161` | `CreateBookingRequestAction.php:104-111` (public), `:155-162` (portal; IP from `Filament/Patient/Pages/BookAppointment.php:147`) |
| Slot listing | 60 per IP per minute | `BookingRateLimits.php:28`, `:150-153` | `BookingPublicController.php:249`, `Filament/Patient/Pages/BookAppointment.php:247` |
| Manage link | 30 per IP per minute | `BookingRateLimits.php:37`, `:108-111` | `BookingManageController.php:37`, `:72`, `:94` |
| OTP send (per IP) | 10 per IP per hour | `BookingRateLimits.php:26`, `:133-144` | `SubmitBookingDetailsAction.php:64`, `:92` → `BookingOtpService.php:44-72` |
| File-match failures (per IP, all therapists) | 10 failures per IP per hour | `BookingRateLimits.php:34`, `:86-101` | `SubmitBookingDetailsAction.php:68-70`, `:118`; `CreateBookingRequestAction.php:311`, `:329`; `BookingPublicController.php:418`, `:728` |
| Turnstile `remoteip` (a score input, not a limit) | n/a | n/a | `CreateBookingRequestAction.php:92`, `SubmitBookingDetailsAction.php:53`, `VerifyTurnstileTokenAction.php`, `Middleware/VerifyTurnstile.php:30` |
| Contact form, per IP | 20 per day | `Providers/PublicIntakeServiceProvider.php:26-27`, `:45-46` | the same file |
| Waiting list, per IP | 10 per hour | `Providers/PublicIntakeServiceProvider.php:52-53` | the same file |
| Login, per IP and per email+IP | route defaults | `Providers/FortifyServiceProvider.php:117-134` | Fortify |
| PDF exports (guests only, else user id) | 10 per minute | `Providers/AppServiceProvider.php:335-342` | route middleware, `Providers/Filament/PatientPanelProvider.php:82` |
| Exercise JSON (guests only, else user id) | 60 per minute | `Providers/AppServiceProvider.php:346-353` | `routes/web.php:111-131` |
| Route throttles for guests | `throttle:30,1`, `throttle:60,1`, `throttle:contact`, `throttle:waiting-list` | `routes/web.php:28`, `:49`, `:56`, `:60-69` | route middleware |

The public booking routes (`routes/web.php:144-176`) have **no** route-level throttle. Every booking limit is inside an Action or controller, so it runs only after the page loads.

**Logs and stored rows that record the IP:**

- `AuditLogService.php:43` writes `ip_address => Request::ip()` for every audit row. This includes `booking_request.created` (`CreateBookingRequestAction.php:393-410`), so the raw booking IP is in `audit_logs` today.
- `Core/Auth/Services/LoginAttemptService.php:137`, `Core/Auth/Services/DeviceDetectionService.php:140,153` (device fingerprints, sessions), `Core/Auth/Listeners/IndexAuthenticatedSessionForRevocationListener.php:38`, `Core/Auth/Services/PasswordRecoveryService.php:149,207`, `Http/Controllers/Auth/PasswordRecoveryController.php:50`, `Http/Controllers/Auth/ActivateAccountController.php:43`, `Core/Auth/Controllers/ResetPasswordController.php:38-45`, `Domains/PatientPortal/Services/AccountActivationService.php:362-380`.
- `Domains/PublicIntake/Submissions/*` stores `ip_address` on contact submissions (`ContactController.php:59`).
- `Http/Controllers/PublicSite/WaitingListController.php:46` stores `ip_address` on `waiting_list_entries`, which has a **unique** index on the raw IP (`database/migrations/2026_08_21_170000_add_waiting_list_uniqueness.php:45`). One waiting-list entry per IP, ever. With carrier NAT, that blocks other patients on the same address.
- `Core/Auth/Services/LoginIdempotency.php:19` reads `ip()`. I did not read it in depth.

### 1.5 Proposed `trustProxies` per setup

Pin the values. Do not default them from an env var that can be missing: if `TRUSTED_PROXIES` is empty, Laravel trusts nothing and every visitor's `ip()` becomes the nginx container address. That shares one bucket across the whole site (3 booking submits per day total).

**Setup A: Traefik on the VPS, no Cloudflare proxy (matches current docs).**

```php
$middleware->trustProxies(
    at: ['<docker subnet of the production network from Q3>'],   // e.g. '172.x.y.0/24', pinned, not env-derived
    headers: Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_HOST
        | Request::HEADER_X_FORWARDED_PORT
        | Request::HEADER_X_FORWARDED_PROTO,
);
```

Staging uses its own subnet. The config is the same, so it can read the subnet from one config value per environment, or both subnets can be listed.

Why this is better than `'*'`: only peers inside the compose network can supply `X-Forwarded-*`. The nginx container is the only peer that reaches PHP today, so behavior is the same, and a future published port no longer gives spoofable headers.

**Setup B: Cloudflare proxy on, in front of Traefik.** Requires Q1 = yes.

```php
$middleware->trustProxies(
    at: [
        ...<Cloudflare IPv4 and IPv6 ranges from cloudflare.com/ips-v4 and /ips-v6, pinned in a config file>,
        '<docker subnet from Q3>',
    ],
    headers: /* same four headers as Setup A */,
);
```

Also required in Traefik's static config (VPS, Q2): `entryPoints.websecure.forwardedHeaders.trustedIPs` must list the same Cloudflare ranges. Otherwise Traefik overwrites Cloudflare's header with the edge address and Laravel cannot recover the client.

Cloudflare appends the client address to `X-Forwarded-For`. With both hops trusted, Symfony drops them and returns the client, and a client-supplied `X-Forwarded-For` value stays on the left and is ignored. This is a sketch: confirm with a request through the real edge.

Failure mode: the Cloudflare list needs refreshing. A stale list makes new edges untrusted, and they become the `ip()`. That fails closed (the limit is too tight), not open.

**Setup D: local dev.** No change needed. Every browser shares the gateway address, so do not rely on per-IP limits in local manual testing.

### 1.6 Files, tests, risks

**Files to change (Phase 2):**
- `bootstrap/app.php:25-31`: new `at`.
- A small config file for the Cloudflare ranges (new), if Setup B.
- `.env.production.example`, `.env.staging.example`: document the subnet variable, and say the value is required.
- `docker/nginx/production.conf` and `staging.conf`: no change needed. Optional: add `proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;`, which is already the default in Traefik. Do not add it without Q2.
- VPS only (not in the repo): Traefik `forwardedHeaders.trustedIPs` for Setup B.

**Tests to add:**
- A feature test that sends `X-Forwarded-For: 198.51.100.7` from a trusted `REMOTE_ADDR` and asserts `ip()` is `198.51.100.7`.
- A spoof test: `X-Forwarded-For: 203.0.113.99, 198.51.100.7` from the trusted peer. The rightmost untrusted value, `198.51.100.7`, must win.
- An untrusted-peer test: the same headers from `REMOTE_ADDR` outside the trusted list must give the peer address, not the header value.
- A Cloudflare test (Setup B only): a chain of client, Cloudflare edge, nginx.

**Risks:**
- A wrong or empty `at` value gives one shared bucket for the whole site (see the warning above). Add a boot-time check, or a test that fails when the list is empty.
- Setup B depends on a list that changes. Add a scheduled reminder or a check against the published list.
- Confirm Q2 before any change. If Traefik appends instead of overwriting, the chain may differ from Setup A, and the test above will show it.

## 2. PHONE_HAS_FILE disclosure

### 2.1 Trace

| Step | Location | What it does |
|---|---|---|
| Decision | `Domains/Booking/Actions/CreateBookingRequestAction.php:226-228` | After the strike check (`:218-220`), before idempotency (`:232-237`), pending limit (`:243`), upcoming limit (`:249`), link pause (`:253`) and slot check (`:299`). Gated by `! $portal && patientType === New`. Calls `ReturningPatientMatcher::phoneHasFile`. Returns `PHONE_HAS_FILE`. Writes nothing. |
| Matcher | `Domains/Booking/Services/ReturningPatientMatcher.php:60-63` | Owner (`users.phone_normalized`) with a non-deleted patient of this therapist, or an active guardian link. |
| DTO | `Domains/Booking/DTO/CreateBookingRequestResult.php:55-58` | `PHONE_HAS_FILE = 'phone_has_file'`. No fields. |
| Controller | `Http/Controllers/PublicSite/BookingPublicController.php:754-755` | Renders `booking.has-file` with `notice(..., 'has_file')`. Only the public `submit` action has this branch. |
| View | `resources/views/booking/has-file.blade.php` | Title and lead, a "Book as returning patient" button (POST to `booking.public.details.returning`, `routes/web.php:159`), and the clinic phone for family members. |
| Translations | `lang/en/booking.php:152-158`, `lang/ar/booking.php:152-158` | The `has_file` block: "This number is already linked to a file at this clinic…". |
| Portal | none | The portal path is never gated (`! $portal`). It cannot return this result. |
| Pending sheet | none | Nothing writes PHONE_HAS_FILE to the sheet. Because no row is created, the sheet never sees it. |
| Spec | `docs/najdi/specs/online-booking-spec.md:270` | Documents this screen as an intentional enumeration surface, limited by the submit limiter. |

Current behavior: the screen itself says the number has a file at this clinic. Anyone can ask, one submit at a time, whether an LB phone has a file with this therapist. Today each IP gets 3 tries a day (item 3).

The details step does not call this check. `SubmitBookingDetailsAction` never reaches `phoneHasFile`. The check runs only at review submit.

### 2.2 Proposal: same result for every new-patient submit, therapist sees the note

Behavior: a new-patient submit with a phone that has a file goes through the normal path, creates a normal pending row, and returns `PENDING`. The patient sees the normal "request sent" screen. The therapist's pending sheet shows "This number already has a file here: P-xxxx".

Implementation choice: derive the note at read time from the existing matcher. This needs no migration. The alternative is a `phone_has_file` boolean snapshot on `booking_requests`. I recommend the read-time derivation, because the sheet already calls the matcher per row (`reachableFileNames`).

What changes:

| Area | File | Change |
|---|---|---|
| Action | `CreateBookingRequestAction.php:222-228` | Remove the early return. Keep the file check out of the decision. The new-patient path continues to the pending limit, upcoming limit, link pause, slot check and `createPending`. The pending limit and link pause still apply to file phones. |
| DTO | `CreateBookingRequestResult.php:55-58` | Remove the `PHONE_HAS_FILE` constant (or keep it unused for one release). |
| Controller | `BookingPublicController.php:754-755` | Remove the case. `PENDING` already renders the done page. |
| View | `resources/views/booking/has-file.blade.php` | Delete. |
| Translations | `lang/en/booking.php:152-158`, `lang/ar/booking.php:152-158` | Delete the `has_file` block. |
| Matcher | `Domains/Booking/Interface/Services/IReturningPatientMatcher.php`, `Services/ReturningPatientMatcher.php` | Add `reachableFileNumbers(int $therapistId, string $comparablePhone): array`, returning `file_no` for this therapist only, same rule as `reachableFileNames`. |
| Sheet read model | `Domains/Booking/Services/BookingRequestSheetService.php`, `row()` | Add `ownerFileNo` for new-patient rows. Existing `needsChoice` already covers the phone-owner case. |
| Sheet view | `resources/views/filament/physio/livewire/booking-requests-sheet.blade.php:56-60` | Add the hint "This number already has a file here: P-xxxx". Escape the value. |
| Accept dialog | same blade, `:125-140` | No change. It already offers only "Link to existing" and "Create as dependent" when the owner has an account, so a new record cannot be created for a file phone by mistake. |
| Audit (optional) | `CreateBookingRequestAction.php:393-410` | Add `'phone_has_file' => true` to `new_values`. It is a boolean, not a phone or name. |
| Notifications | none | `BookingNotificationService::requestCreated` (`:23-26`) notifies the therapist only. Nothing is sent to the phone owner. |

Patient-visible difference from today: a returning patient who picks "new" by mistake gets "request sent" and no longer gets the "Book as returning" button. The therapist sees the note. This is a product consequence to accept or reject (Q7).

### 2.3 Returning-patient path is unaffected

- `matchFile` runs before the strike check (`CreateBookingRequestAction.php:209-215`). The PHONE_HAS_FILE check is gated on `patientType === New`, so the returning branch never reaches it.
- `SubmitBookingDetailsAction` does not call `phoneHasFile` at all.
- The portal (`executeForPortal`, `! $portal` gate) never reaches it.
- Existing returning-patient tests (`FileNumberFlowTest`, the "book as returning patient" test in `PhoneHasFileTest.php`) do not depend on the new-patient branch.

I checked the code only. Phase 2 must run those tests to confirm.

### 2.4 Files, tests, risks

**Tests to change:**
- `tests/Feature/Domains/Booking/PhoneHasFileTest.php:56-67`: "refuses a new patient on the phone of this therapist patient", currently expects `PHONE_HAS_FILE` and zero requests. Becomes: `PENDING`, one row, `patient_id` null, `phone_owner_user_id` set.
- `PhoneHasFileTest.php:69-78`: same change for the guardian case.
- `PhoneHasFileTest.php:110-122`: "spends the three per IP per day submit limit ... when refusing", currently expects four `PHONE_HAS_FILE`-or-limited statuses. Becomes `PENDING` x3 then `RATE_LIMITED`, with the new counting from item 3.
- `PhoneHasFileTest.php:124-140` and the rest of the file (`:140-end`): the has-file screen assertions (Arabic and English text, "Book as returning patient", the clinic buttons). They become "request sent" assertions, and the has-file text must be absent.
- `tests/Feature/Domains/Booking/CreateBookingRequestTest.php:454-466`: status `PHONE_HAS_FILE` becomes `PENDING`.
- `tests/Unit/Domains/Patients/Services/PatientLinkExistingUserTest.php` mentions "already linked" only in a test name. No change expected.

**Tests to add:**
- A file phone's new-patient submit returns the same result class and the same `array_keys` as a normal submit (extend the existing comparison at `CreateBookingRequestTest.php:454`).
- The sheet shows `P-xxxx` for this therapist's file, and never for another therapist's file.
- The file phone's pending row counts toward the pending limit and the link pause.
- The public done page for a file phone is byte-identical to a normal done page, except for the request id and the CSRF token.

**Risks:**
1. **Pending rows from file phones.** Each one counts toward the link pause at 30 live pending requests (`CreateBookingRequestAction.php:253`). A script with cheap phones could pause the link for every patient. The per-phone and per-IP caps in item 3 are the mitigation, and they must ship with this change.
2. **Therapist noise.** Each row triggers the therapist's "request received" notice.
3. **Spec reversal.** `online-booking-spec.md:270` and the tests encode the refusal on purpose. This needs your sign-off (Q7). Update the spec in the same change.
4. **Accidental duplicate file.** The accept dialog already prevents this (see the table above). Keep it.
5. **Timing.** The new path does DB writes, as a normal request does. That is the point: it removes the difference between the two answers. Do not reintroduce an early return.

## 3. Submit rate limit

### 3.1 What spends the counter

`BookingRateLimits::attemptSubmit` (`BookingRateLimits.php:158-161`, key `booking-submit:ip:<hash>`, 3 per 86400 s) is called at `CreateBookingRequestAction.php:106` (public) and `:157` (portal), after honeypot (`:87`), Turnstile (`:92`) and `validate` (`:98-102`).

| Outcome | Spends the counter? | Why |
|---|---|---|
| Honeypot filled | no | returns at `:87` |
| Turnstile failed | no | returns at `:92-94` |
| Invalid input (consent, date, time, key, file number, name) | no | returns at `:98-102` |
| Rate limited | no | `RateLimiter::attempt` does not hit when limited |
| **PENDING** (created) | **yes** | |
| **CONFIRMED** (direct, created) | **yes** | |
| **PHONE_HAS_FILE** | **yes** | the test at `PhoneHasFileTest.php:110-122` relies on this |
| **FILE_NOT_FOUND** (failed match) | **yes** | |
| **SLOT_UNAVAILABLE** | **yes** | |
| PENDING_LIMIT, UPCOMING_LIMIT, LINK_PAUSED, BLOCKED, CLOSED, NOT_VERIFIED | **yes** | |
| REPLAYED | **yes** | |

Portal submits share the same counter per IP. Several patients on one IP (carrier NAT) share the 3.

The details step (`SubmitBookingDetailsAction`) has no submit counter. It spends the OTP limits and the file-match failure counter instead (item 3.3).

### 3.2 Proposal: count only created requests, add a per-phone limit

Two changes:

1. **Count only created requests** (`CreateBookingRequestResult::created()`, `CreateBookingRequestResult.php:75-78`, already returns true for CONFIRMED and PENDING). Check before the transaction, record after a successful result. For atomicity, either accept a small overshoot under concurrency (different therapists are not serialized by the therapist lock), or pre-spend and `Cache::decrement` on any non-created outcome. Phase 2 must test which.
2. **Per-phone limit** inside `decide()`, after the session phone is resolved (the phone is not in the request data before that). Two keys:
   - `booking-submit:phone:<therapistId>:<phone_hash>`: created requests only.
   - `booking-submit:phone-any:<phone_hash>`: created requests across all therapists.

Suggested values, in `config/booking.php` (new section), with the current constants as defaults:

```php
'submit_per_ip_per_day' => env('BOOKING_SUBMIT_PER_IP_PER_DAY', 3),        // unchanged: spec 15.2
'submit_per_phone_per_therapist_per_day' => 2,
'submit_per_phone_per_day' => 5,
'submit_attempts_per_ip_per_hour' => 30,   // NEW: loose cap on every attempt reaching decide(), so guessing is still bounded
```

Keep 3 per IP per day as the default, because it matches spec 15.2. Raising it to 5 is a spec change (Q8). If carrier NAT causes support complaints, raise it there.

The current constants (`BookingRateLimits.php:24-41`) are hard-coded. Moving them to config keeps today's numbers as defaults and lets environments tune them.

### 3.3 File-match and OTP limits: same problem?

Yes, in part. They count failures or sends per IP, so they inherit item 1. They also have a second issue that item 3's change does not touch.

**File-match failure counter.**
- Counted on each failure only (`hitFileMatchFailure`, `BookingRateLimits.php:97-101`), per phone per therapist (5 per hour) and per IP across therapists (10 per hour).
- **IP key:** with carrier NAT, ten wrong file numbers from one patient lock every patient on that address for an hour. Inherits the item 1 risk.
- **Phone key:** anyone who knows a patient's phone number can lock that phone at that therapist for an hour, with five wrong file numbers and no proof of possession. This is a targeted denial of the returning path. It is a design choice, not a bug. Decide whether to keep it (Q8).
- Not affected by the submit-counter change, because it already counts failures on its own. Under the new submit counting, failed matches no longer spend the submit counter, so the file-match counter is the only brake on guessing. That is 240 guesses per day per IP, and 120 per phone per day at one therapist. Acceptable if you keep the phone key.

**OTP limits** (`BookingRateLimits.php:121-145`, `BookingOtpService.php:44-72`):
- Per phone: 3 per hour (`otpPhoneKey`), 60-second cooldown (`otpCooldownKey`).
- Per IP: 10 per hour (`otpIpKey`). Inherits item 1.
- No daily cap per phone. The hourly cap allows 72 codes per phone per day.
- The send is counted before the job is dispatched (`hitOtp` at `:72`), so a failed dispatch still counts. That is the safe direction.
- Verify (`BookingOtpService::verify`) has no IP limit. It relies on 5 attempts per code and 3 codes per hour per phone. Acceptable.
- OTP is off by default (`config/booking.php:35`). Whether it is on in production is Q6.

Suggested OTP addition: a per-phone daily cap (for example 6), in the same config section.

### 3.4 Files, tests, risks

**Files to change (Phase 2):**
- `app/Domains/Booking/Support/BookingRateLimits.php`: new keys and checks; constants moved to config.
- `app/Domains/Booking/Actions/CreateBookingRequestAction.php`: `:104-111`, `:155-162` (IP check); per-phone check and post-success record inside `decide()` (`:169`) around `:226` and `:304`.
- `app/Filament/Patient/Pages/BookAppointment.php` (portal submit path, IP from `:147`): verify the portal's submit is covered by the same counting.
- `config/booking.php`: new `submit_*` and `otp_per_phone_per_day` keys.
- `tests/Pest.php`: no change expected.

**Tests to add or change:**
- `PhoneHasFileTest.php:110-122` (see item 2).
- New: a failed match (FILE_NOT_FOUND) does not spend the per-IP created counter. A created request does.
- New: the per-phone-per-therapist limit blocks the third created request for the same phone at one therapist, and a different therapist still accepts it.
- New: the global per-phone limit blocks across therapists.
- New: `submit_attempts_per_ip_per_hour` blocks after 30 attempts, including failed matches.
- Concurrency: extend `tests/Concurrency/BookingConcurrencyTest.php` to check that two concurrent submits from one IP do not both succeed past the limit.

**Risks:**
- The concurrency overshoot described in 3.2 (if you choose the simple option).
- The loose attempt cap (30 per hour per IP) is a new limit. It can block a large family on one address. Keep it generous.
- Changing the counting changes the meaning of "3 per IP per day" from "3 attempts" to "3 bookings". Say so in the spec.

## 4. IP hash

### 4.1 Writers and readers

Writers (the only two places that write the column):
- `Domains/Booking/Actions/CreateBookingRequestAction.php:390`, in `createPending` (pending rows, public and portal).
- `Domains/Booking/Services/BookingConfirmationService.php:113`, the create branch of `confirm()` (direct-confirm rows).

Readers:
- No query filters on `ip_hash`. `grep` for `where…ip_hash` in `app/`, `database/` and `tests/` returns nothing.
- `Domains/Booking/Actions/AcceptBookingRequestAction.php:104` passes `$request->ip_hash` into `BookingConfirmationInput`. `ip_hash` appears only once in `BookingConfirmationService` (`:113`), so `confirmExisting` never writes it. The value is read and then dropped on accept.
- `Domains/Booking/Models/BookingRequest.php:72` lists it as fillable.
- `database/factories/BookingRequestFactory.php:63` writes `bin2hex(random_bytes(32))`.

Separate from the column: `ipHash()` (`BookingRateLimits.php:43-46`) also produces the rate-limit key material used in Redis. Changing `ipHash()` changes both the column and every counter key.

Callers of `ipHash()` (all would throw if the key is missing): `BookingPublicController.php:249, 418, 728`; `BookingManageController.php:37, 72, 94`; `CreateBookingRequestAction.php:104, 155`; `SubmitBookingDetailsAction.php:64`; `Filament/Patient/Pages/BookAppointment.php:247`; `Console/Commands/BookingTestOtpCommand.php:43`.

Column: `database/migrations/2026_10_03_000006_create_booking_requests_table.php:96`, `char(64) nullable`. HMAC-SHA256 hex is 64 characters, so the width fits.

### 4.2 Proposal: HMAC with its own key

Same pattern as `phone_hash` (`BookingPhoneService.php:153-164`):

```php
// config/booking.php
'ip_hash_key' => env('BOOKING_IP_HASH_KEY'),

// BookingRateLimits::ipHash()
public static function ipHash(?string $ip): string
{
    $key = (string) config('booking.ip_hash_key');

    if ($key === '') {
        throw new RuntimeException('BOOKING_IP_HASH_KEY is not set. Set it in .env before using online booking.');
    }

    return hash_hmac('sha256', (string) ($ip ?? ''), $key);
}
```

- Its own key, not `BOOKING_PHONE_HASH_KEY` and not `APP_KEY`, the same reasoning as `config/booking.php:63-64`.
- No fallback, the same as the phone key.

### 4.3 Existing rows

- **Nothing needs rewriting.** The old values are plain SHA-256 digests of raw IPs. No code compares them. They are only written and copied.
- **No backfill is possible.** The raw IP is not stored in `booking_requests`, so a digest cannot be recomputed. Any "migrate" step would have to null the column, which is destructive and needs your approval. I recommend leaving old rows as they are.
- **Mixed values are harmless.** Old and new digests never meet in a comparison.
- **Redis counters** keyed on the old digest expire within 24 hours (the longest window). Rotating `BOOKING_IP_HASH_KEY` later resets all counters once.
- **No real user data is rewritten** by this proposal. It changes future writes only. I did not query the dev or prod database, so I cannot give row counts.

### 4.4 Files, tests, risks

**Files to change (Phase 2):**
- `config/booking.php`: `ip_hash_key`.
- `app/Domains/Booking/Support/BookingRateLimits.php:43-46`: `ipHash()`.
- `.env.example`, `.env.production.example`, `.env.staging.example`, `env/.env.example`, `env/.env.testing.example`: `BOOKING_IP_HASH_KEY=` with a comment.
- `tests/Pest.php:29-32` (the env block that sets `BOOKING_MANAGE_TOKEN_KEY`): add a test key here. The concurrency workers use the same block, per `docs/najdi/specs/online-booking-overnight-log.md:114`.
- `docs/najdi/specs/online-booking-staging-qa-checklist.md:7`: add the key to the list.
- `docs/najdi/specs/online-booking-spec.md`: the phone-hash and rate-limit sections.

**Tests to add:**
- `ipHash()` is not equal to `hash('sha256', $ip)` and changes when the key changes.
- `ipHash()` throws when the key is empty.
- A direct-confirm row and a pending row both store a 64-character value equal to `ipHash($ip)`.
- The booking pages (`/book/{slug}`, the slot listing, the manage link) still load with the test key set.

**Risks:**
1. **Deploy order (the main risk).** `ipHash()` is called on every booking page, the slot listing, and the manage link. If the key is missing on the VPS when the code deploys, booking breaks site-wide with a 500. The deploy workflows (`.github/workflows/deploy.yml`, `deploy-staging.yml`) do not check env values. Set the key on the VPS first, or add a pre-deploy check.
2. **The raw IP stays in the database.** `AuditLogService.php:43` writes `ip_address` for every booking audit row (`booking_request.created`, `CreateBookingRequestAction.php:393-410`). Hashing this column does not remove raw IPs. Decide separately whether `audit_logs.ip_address` should be hashed, truncated or expired. That is a larger change, and I would not bundle it.
3. **Plain SHA-256 of IPv4 is reversible.** The IPv4 space is about 4 billion values, so anyone with the column can recover addresses. The HMAC fixes that for this column. The same plain SHA-256 is used for the contact and waiting-list limiter keys (`PublicIntakeServiceProvider.php:26`, `:53`). Those keys are only in Redis, so the risk is lower. Note it, do not change it in this pass.
4. **Retention.** `PurgeBookingRequestDataAction.php:54` nulls `full_name` and `phone_e164` but not `ip_hash` or the audit rows. Out of scope here, but relevant to the same question.
5. **Doc drift.** The comment at `BookingRateLimits.php:11-12` says "the named limiters in BookingServiceProvider use the same numbers". `BookingServiceProvider` defines no limiters. Fix the comment in the same change.

## Other findings (outside the four items)

- **`'*'` trust** (1.3, setup E). The main reason to change it, even if Cloudflare is not in use.
- **Booking routes have no throttle** (`routes/web.php:144-176`). Every booking limit runs only inside an Action, after the page renders.
- **Waiting list unique on raw IP** (1.4). One entry per address, ever. This affects the same carrier-NAT population as the booking limits.
- **Booking docs and spec** say the submit limit is "3 per IP per day" (spec 15.2, `CreateBookingRequestAction.php:50`). Item 3 changes what counts toward it.
- **`online-booking-status-audit.md:120`** says "No submit limits". That is out of date: the submit limit exists and is tested. The line should be corrected.

## Files read

Deployment: `Dockerfile`, `Dockerfile.prod`, `docker-compose.yml`, `docker-compose.local.yml`, `docker-compose.prod.yml`, `docker-compose.staging.yml`, `docker/nginx/production.conf`, `docker/nginx/staging.conf`, `docker/nginx/host-8080.conf`, `docker/php/www.conf`, `docker/app-healthcheck.sh`, `docker/entrypoint.sh` (grepped), `.github/workflows/deploy.yml`, `deploy-staging.yml`, `tests.yml`, `e2e.yml` (grepped), `docs/[11] Deployment/*` (grepped, plus `staging steps.md` sections on DNS, Traefik and reverb), `.env.example`, `.env.production.example`, `.env.staging.example`, `.env.production` (placeholder), `env/*` (grepped).

App: `bootstrap/app.php`, `config/booking.php`, `app/Domains/Booking/**` (Actions, Services, Support, DTO, Models, Listeners, plus the relevant lines of the sheet service), `app/Http/Controllers/PublicSite/BookingPublicController.php` (submit and notice paths), `BookingManageController.php` (grepped), `app/Providers/AppServiceProvider.php`, `FortifyServiceProvider.php`, `PublicIntakeServiceProvider.php`, `app/Core/Audit/Services/AuditLogService.php`, `app/Core/Security/Actions/VerifyTurnstileTokenAction.php` (grepped), `app/Core/Auth/Middleware/VerifyTurnstile.php` (grepped), `routes/web.php` (booking and throttle lines), `resources/views/booking/has-file.blade.php`, `resources/views/filament/physio/livewire/booking-requests-sheet.blade.php` (relevant lines), `lang/en|ar/booking.php` (`has_file` block).

Tests: `tests/Feature/Domains/Booking/PhoneHasFileTest.php`, `CreateBookingRequestTest.php` (relevant lines), `tests/Pest.php` (env block).

Vendor: `vendor/symfony/http-foundation/Request.php` (trusted-proxy handling), `vendor/laravel/framework/.../TrustProxies.php`.

Specs and audits: `docs/najdi/specs/online-booking-spec.md` (line 270, phone hash, booking tables), `online-booking-overnight-log.md`, `docs/najdi/audits/online-booking-status-audit.md`.

## Not checked

- Production and staging hosts, Traefik, Cloudflare and DNS (not reachable from the repo).
- Local or production databases (no queries run).
- Test suite (no runs).
- `Core/Auth/Services/LoginIdempotency.php`, `BookingConcurrencyTest.php` and the Traefik overlay on the VPS (read only by grep or not at all).

## Deploy order (BOOKING_IP_HASH_KEY)

Added in Phase 2. Do this before deploying the Phase 2 code to staging and to production, in this order:

1. Generate one long random value per environment, different from the other two booking keys and different between staging and production: `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`.
2. Add `BOOKING_IP_HASH_KEY=<value>` to `/root/therapist-staging/.env.staging` and to `/root/therapist/.env.production` on the VPS. Do not copy it into the repo.
3. Check it is set before the deploy runs: `docker compose --env-file .env.staging -f docker-compose.staging.yml config | grep BOOKING_IP_HASH_KEY` (and the production equivalent). An empty value counts as missing.
4. Deploy. The deploy workflows (`.github/workflows/deploy.yml`, `deploy-staging.yml`) do not check env values, so nothing stops a deploy without the key.

If the key is missing when the code goes live, every booking page, the slot listing and the manage link return a 500 (`BOOKING_IP_HASH_KEY is not set`), because `ipHash()` throws on purpose. Setting the key and running `php artisan config:clear` in the app container fixes it with no data change. The same applies to a local `.env`: add the key there before opening the booking pages.

The deploy also needs `BOOKING_PHONE_HASH_KEY` and `BOOKING_MANAGE_TOKEN_KEY` on the host, as before. `.env.production.example` and `.env.staging.example` now list all three.

## Phase 2 result

Built on branch `booking-appointment`. Nothing committed or pushed. Items 2, 3 and 4 as approved, plus the two extras in 3B: the upcoming bookings setting and the one pending request rule. Item 1 (trusted proxies) is untouched; `bootstrap/app.php` was not changed.

### Final limit values (`config/booking.php`)

| Key | Value | Counts |
|---|---|---|
| `submit_created_per_ip_per_day` | 10 | created requests and bookings per IP per day, given back on any other outcome |
| `submit_per_phone_per_day` | 5 | created requests per phone per day, across all therapists |
| `submit_attempts_per_ip_per_hour` | 30 | every submit past the form checks, never given back |
| `otp_per_phone_per_hour` | 3 | sends per phone per hour (unchanged) |
| `otp_per_phone_per_day` | 6 | sends per phone per day (new) |
| `otp_per_ip_per_hour` | 10 | sends per IP per hour (unchanged) |
| `slots_per_ip_per_minute` | 60 | slot listing (unchanged) |
| `manage_per_ip_per_minute` | 30 | manage link (unchanged) |
| `file_match_fails_per_phone_per_hour` | 5 | failed matches (unchanged) |
| `file_match_fails_per_ip_per_hour` | 10 | failed matches (unchanged) |
| `route_throttle_per_minute` | 120 | route backstop on `/book/*` and `/booking/*` per IP (new) |
| Upcoming bookings per patient (`max_upcoming_per_phone`) | 2 (1 to 10) | set on the Booking tab, default 2 |

### What UPCOMING_LIMIT counts

Unchanged from before this work, and still the same for the public link and the portal. `countUpcomingOnlineForPhone()` counts accepted booking requests for the phone, this therapist only, whose appointment is scheduled, has source online booking, and starts in the future. Direct confirms count. Manual appointments do not. Cancelled and past appointments do not.

### Files changed

App: `Actions/CreateBookingRequestAction.php` (limited wrapper, phone counter, file check moved to the audit flag), `Actions/UpdateBookingSettingsAction.php`, `BookingServiceProvider.php` (`booking-public` limiter), `DTO/CreateBookingRequestResult.php` (PHONE_HAS_FILE removed), `DTO/UpdateBookingSettingsData.php`, `Interface/Services/IReturningPatientMatcher.php`, `Services/ReturningPatientMatcher.php` (`reachableFileNumbers`), `Services/BookingRequestSheetService.php` (`ownerFileNo`), `Support/BookingRateLimits.php` (rewritten: all limits from config, atomic created counters with refund, `ipHash` as HMAC), `Support/BookingFlowState.php` (returning-continue method removed), `Filament/Physio/Livewire/PhysioSettingsBookingTab.php`, `Http/Controllers/PublicSite/BookingPublicController.php` (PHONE_HAS_FILE case and returning-continue action removed).

Config and routes: `config/booking.php`, `routes/web.php` (throttle on both booking groups, `details.returning` route removed).

Views and lang: `resources/views/booking/has-file.blade.php` (deleted), `resources/views/filament/physio/livewire/booking-requests-sheet.blade.php`, `resources/views/filament/physio/livewire/physio-settings-booking-tab.blade.php`, new `resources/views/filament/physio/livewire/partials/booking-setting-number.blade.php`, `lang/en/booking.php` and `lang/ar/booking.php` (has_file blocks removed, pending_limit copy changed).

Env and docs: `.env.example`, `.env.production.example`, `.env.staging.example`, `env/.env.example`, `env/.env.testing.example`, `docs/najdi/specs/online-booking-spec.md` (line 270, 15.2, 15.3, settings table, changelog v1.6.3), `docs/najdi/specs/online-booking-staging-qa-checklist.md`, `docs/najdi/specs/online-booking-local-qa.md`, `docs/najdi/audits/online-booking-status-audit.md` (the outdated "No submit limits" line), this file.

Tests: `tests/Pest.php`, `tests/Concurrency/BookingConcurrencyTest.php`, `tests/Concurrency/Support/worker.php`, `PhoneHasFileTest.php` (rewritten), `CreateBookingRequestTest.php`, `BookingOtpSendTest.php`, `BookingSettingsActionsTest.php`, `BookingSettingsTabTest.php`, `FileNumberFlowTest.php`, `PatientPortalBookingTest.php`, `PublicBookingFlowTest.php`. New: `BookingSubmitLimitsTest.php`, `BookingIpHashTest.php`.

### Tests

Full Pest suite, `php artisan test --parallel --processes=4 --exclude-testsuite=Browser`, run twice in a row:

- Run 1: 5223 passed, 1 failed, 10 skipped (23946 assertions), 295 s.
- Run 2: 5223 passed, 1 failed, 10 skipped (23946 assertions), 329 s.

The one failure in both runs is `Tests\Feature\Domains\Booking\BookingPageStatusTest`, "declares the (i) styles and the quick fill menu". It asserts a selector that the committed `public/css/filament/Physio/Pages/booking-settings.css` does not contain (count 0 at HEAD). This is pre-existing and is not caused by these changes. I did not touch the stylesheet.

Concurrency suite, separately with `-c phpunit.concurrency.xml` on `therapist_testing_booking`: 18 passed, 146 assertions. Three of these are new: two simultaneous submits from one IP for the last place, two simultaneous submits for one phone across two therapists, and a place given back when the winner creates nothing.

Pint: clean on the changed files. PHP lint: clean.

### Not verified

- The Browser suite was excluded as instructed.
- Nothing was run on staging or against a real phone, Turnstile, or Redis.
- Trusted proxies (item 1) is still `'*'`. It is deferred until the VPS facts are confirmed.

### Follow-up fixes after review

**ManageLinkTest failure in one full run: root cause.** Test flakiness, not an app bug and not shared state. The test "answers one identical page for an unknown token, a malformed one and a wrong one" built the wrong token by replacing the last character of a real token with `x`. Manage tokens are 48 base64url characters of an HMAC, so the last character is uniform over 64 values. When the real token already ends in `x`, the "wrong" token is the real token and the page correctly returns 200. Measured over 200,000 generated tokens: 1 in 65 end in `x` (expected 1 in 64). That is about a 1.6% chance per run, which fits one failure in a handful of full runs.

Ruled out: `BookingManageController::show` can only answer 429 (limit), 404 (gone) or the page, and the lookup is by the SHA-256 of the exact token, so a token that differs in any character never opens a request. The new limit and ip-hash code does not touch the lookup. The route throttle and the manage limit return 429, not 200. Nothing in the test uses `Carbon::setTestNow` or a static cache. Fix: the test now picks a replacement character that differs from the real last character and asserts the wrong token is not the real one. No app code changed.

**LoginLockoutTest "6 minutes" vs "5 minutes".** The message is computed from `now()` at the request and again in the assertion, so a minute boundary between them changed the number. The test now calls `freezeTime()`. No app code changed.

**Phone place refund on a commit-time failure.** The phone place was refunded inside `decide()`, so an exception after `decide()` returned (the commit step) refunded the IP place but not the phone place. All refunds now live in one place, `CreateBookingRequestAction::limited()`. `decide()` records the phone hash it took in a small `SubmitPlaces` holder (`app/Domains/Booking/Support/SubmitPlaces.php`), and `limited()` gives back both places when the run throws or creates nothing. New test: "gives both counter places back when the commit step fails after the request was decided". With the phone refund removed it fails (`Failed asserting that 1 is identical to 0`), with it restored it passes.

**Tests, after the fixes** (`php artisan test --parallel --processes=4 --exclude-testsuite=Browser`, twice in a row; these replace the counts above):

- Run 1: 5225 passed, 0 failed, 10 skipped (23956 assertions), 347 s.
- Run 2: 5225 passed, 0 failed, 10 skipped (23956 assertions), 499 s.

`BookingPageStatusTest` is fixed by restoring one stylesheet rule in `public/css/filament/Physio/Pages/booking-settings.css`: the (i) tooltips under the location header and the "More options" header now open toward the start, because both icons sit at the end of their row. The selectors the test asserts never existed in the stylesheet's history; the test was added red in `13c7d00b`.

Random order, Booking test directory, fixed seeds 4101, 4102, 4103 (`--order-by=random --random-order-seed=<seed>`): 956 passed, 2 skipped, 0 failed each time.

Concurrency suite (`-c phpunit.concurrency.xml`, `therapist_testing_booking`), re-run after the refund change: 18 passed, 146 assertions, 0 failed.
