# WhatsApp: Twilio to Meta Cloud API, Recon and Phase 2

Phase 1 (recon, read only): 2026-10-31. Phase 2 (build): 2026-10-31, approved with the decisions in section A, built on `booking-appointment`. Not committed, not deployed.

Recon ran on branch `booking-appointment` at `b32f5499`. That branch is 442 files ahead of `main` (merge base `442cb3a9`), and several WhatsApp files exist only on it. Section 0 lists them.

## A. Decisions (approved 2026-10-31)

| # | Question | Decision |
|---|---|---|
| Q1 | Base branch | All Phase 2 work on `booking-appointment`. Nothing touches, merges into or branches from `dev` or `main` until Najdi says so. Booking parts are in this phase |
| Q2 | Status tracking | `whatsapp_messages` table with forward-only statuses, plus the `reminder.delivery_failed` audit |
| Q3 | Variable 6 text | Today's order: location phone, then therapist phone. The contact button opens the therapist's WhatsApp first |
| Q4 | Link code expiry | 7 days after the appointment day |
| Q5 | Arabic half | Western digits. Levantine month names from a fixed map (كانون الثاني … كانون الأول), not Carbon `ar`. AM/PM as صباحاً / مساءً |
| Q6 | booking_confirmed "new patient" | `booking_requests.patient_type = new` |
| Q7 | Password reset OTP language | `en`. Changed later the same day: `verification_code` exists in English only, so the booking OTP is `en` too (see A2) |

Extra instructions:

1. The Meta channel converts a bare Lebanese local number (what `formatOrBlank()` returns for 7/8 digits) with `normalizeLebaneseLocal()` for the send only. Nothing is written back to the database.
2. The reminder settings preview matches the new Meta message in this phase.
3. Twilio keeps working behind `WHATSAPP_PROVIDER` for rollback. Twilio cleanup (section 9) is a separate phase after cutover is stable.
4. Booking OTP: `verification_code`, always `en` (superseded the "request locale" instruction, see A2). The job keeps `locale` with default `en` only so payloads already queued still unserialize; it is not used for the send. Booking stays open under Meta without a Twilio SID.
5. `booking_confirmed`: new patients only, queued job dispatched after commit from `AcceptBookingRequestAction`, same params and buttons as `appointment_reminder` from the same builder. The "Nothing goes to the patient" comment and the booking spec are updated (spec v1.7).
6. Binding order: `MESSAGE_CHANNEL=log` first, otherwise `WHATSAPP_PROVIDER` picks Twilio or Meta.

## A2. Approved Meta template names (2026-10-31)

All language code `en`. The names live only in `WhatsAppTemplate::metaName()`, so a rename is a one-line change there.

| Enum case | Approved name | Used by |
|---|---|---|
| `AppointmentReminder` | `appointment_reminder` | Clinic reminders |
| `AppointmentReminderPrivate` | `appointment_reminder_private` | Private session reminders |
| `SubscriptionExpiry` | `subscription_expirysubscription_reminder___` | Therapist subscription expiry (the real approved name, exactly as written) |
| `LoginReady` | `login_ready` | Account created with a password |
| `AccountLocked` | `account_locked` | Login lockout |
| `AccountActivation` | `account_activation` | Patient and therapist activation |
| `VerificationCode` | `verification_code` | Password reset OTP and booking OTP, **English only** |
| `BookingConfirmed` | `booking_confirmed` | Accepted new online booking patients |

Change to the plan: `verification_code` exists in English only. Both OTPs always send `en`, never the booking request locale. Twilio keeps its per-language booking OTP SIDs for rollback.

## B. What Phase 2 built (as built, differences from section 10)

| Area | Files |
|---|---|
| Config | `config/services.php` (`whatsapp_provider`, `meta_whatsapp`), `.env.example`, `env/.env.example` |
| Binding | `AutomationServiceProvider`: log → `LogMessageChannel`, else `meta` → `MetaWhatsAppChannel`, else `TwilioWhatsAppChannel`. Boot refuses an unknown provider anywhere, and `meta` in production without token, phone number ID or app secret |
| Message shape | `Automation/Enums/WhatsAppTemplate` (plain enum; `metaName()` holds every approved name, `LANGUAGE = 'en'`), `DTO/WhatsAppTemplateMessage` (with `verificationCode()`, always `en`), `DTO/MessageContext`, `MessageData` gains optional `template` and `context` (every existing call and test fake still works) |
| Meta send | `Channels/MetaWhatsAppChannel`, `Clients/MetaGraphWhatsAppClient` behind `Interface/Clients/IMetaWhatsAppClient`, `Exceptions/MetaWhatsAppApiException`, `Support/WhatsAppRecipientNumber` (strip `whatsapp:`, Lebanese local → +961, refuse non E.164), `Support/WhatsAppProvider` |
| Twilio | `WhatsAppChannel` renamed `TwilioWhatsAppChannel`, otherwise unchanged. `MessageDeliveryException::providerRejected()` covers both providers |
| Message log | migration `2026_10_31_000001_create_whatsapp_messages_table`, `Models/WhatsAppMessage`, `Repositories/WhatsAppMessageRepository` (forward only, failed is final), `Policies/WhatsAppMessagePolicy` (admin read only; the domain guard needs a Policies folder once a domain has Models) |
| Webhook | `GET`/`POST /webhooks/meta/whatsapp`, `Http/Middleware/VerifyMetaWebhookSignature`, `Http/Controllers/Webhooks/MetaWhatsAppWebhookController`, `Support/MetaWebhookPayload` (drops message text before queueing), `Jobs/ProcessMetaWhatsAppWebhookJob` (encrypted), `Actions/ProcessWhatsAppStatusAction`, `Events/WhatsAppMessageFailed` → `Appointments/Listeners/RecordFailedReminderDeliveryListener` (`reminder.delivery_failed`), CSRF exemption, `throttle:meta-webhook` 600/min |
| Auto-reply | `Actions/HandleInboundWhatsAppMessageAction` (once per sender per 24 h via `Cache::add`, retried on the next message if the send failed, reactions ignored, inbound text never read), `Interface/Support/IInboundSenderContactResolver` → `Appointments/Services/InboundSenderTherapistContactResolver` (users by `phone_normalized`, own file or active guardian, non cancelled appointment from 30 days ago on, nearest upcoming first), `lang/en|ar/whatsapp.php`, audit `whatsapp.inbound_autoreplied` |
| Builder | `Appointments/Support/AppointmentWhatsAppMessageBuilder` returns `DTO/AppointmentWhatsAppMessage` (Twilio map byte for byte as before, Meta body with the Arabic half, button codes, slot kinds for audit). `Support/LevantineArabicDate`. Reminder service and template resolver use it; the resolver no longer needs a SID under Meta |
| Links | migration `2026_10_31_000002_create_appointment_link_codes_table` (also stores the location the message was built with), `Models/AppointmentLinkCode`, `Enums/AppointmentLinkPurpose`, `Interface/Repositories/IAppointmentLinkCodeRepository` + repository, `Services/AppointmentLinkCodeService` (HMAC under APP_KEY, 22 chars, sha256 stored), `Actions/ResolveAppointment{Map,Contact}LinkAction`, `Support/AppointmentLinkDetails`, `Http/Controllers/PublicSite/AppointmentLinkController`, `resources/views/appointment-links/show.blade.php` (bilingual), `lang/en|ar/appointment_links.php`, `throttle:appointment-links` 30/min/IP, `Http/Middleware/PrivatePageHeaders` (noindex, no-referrer, no-store; shared with the booking public and manage pages, which run it inside `BookingPublicPage` so the `BOOKING_ENABLED` 404 stays booking-only; the headers guard allows only it and `ApplySecurityHeaders`), `theralink:prune-appointment-link-codes` daily 03:30 |
| Callers | reminders, subscription expiry, login ready (`login`), account locked, both activations (`ActivationWhatsAppVariables::metaMessage()`), password reset and booking OTP (both `verification_code` in `en`), all with `template:` next to the unchanged Twilio fields |
| Booking | `Booking/Jobs/SendBookingConfirmedWhatsAppJob` (Meta only, skipped under Twilio and when admin WhatsApp is off, sent to the request phone and name), dispatched from `AcceptBookingRequestAction::accepted()` after commit; audit `booking_request.confirmation_whatsapp_sent`; spec v1.7 |
| Preview | `components/appointment-reminder-preview.blade.php` shows one bilingual bubble (address only, Levantine date, map and contact buttons), the language toggle is gone, `ManagesPhysioSettingsReminders` sends the Arabic sample and the location phone → therapist phone order. Text is the approved Meta template verbatim: header "Appointment Reminder · تذكير بالموعد", footer "Automated message · رسالة تلقائية", buttons "Map · الخريطة" and "Therapist · المعالج", `*bold*` values drawn bold, the ━━━━━━━━━━ divider; private drops the location lines and the map button and says "Please be ready on time." / "يرجى الاستعداد في الموعد المحدد." |
| Audit | `AuditActionCatalog`, `ActivityLabels`, `ActivityPresenterRegistry`: `reminder.delivery_failed`, `whatsapp.inbound_autoreplied`, `booking_request.confirmation_whatsapp_sent` |
| Styles | `public/css/filament/Physio/Pages/settings.css` (button rows), `resources/css/booking-public.css` gains `@source '../views/appointment-links'` (needs the usual Vite build on deploy) |

Tests (scoped to this change, run 2026-10-31 in `myproject-app-1` with `APP_ENV=testing`): new files `MetaWhatsAppChannelTest`, `MetaWhatsAppWebhookTest`, `AppointmentWhatsAppMessageTest`, `AppointmentLinkRoutesTest`, `MetaWhatsAppBookingTest`, `WhatsAppMetaTemplatesTest` (54 tests). Changed: `BookingOtpDeliveryTest` (renamed channel), `ActivationScaffoldingTest` (renamed channel), `AuditPresentationTest` (new booking event), `FileNumberFlowTest` (an accepted new patient now gets `booking_confirmed`, spec v1.7). All scoped areas green; full suite not run.

Not done, on purpose:

1. Twilio cleanup (section 9).
2. No real Meta call was made. Every Graph call in tests is faked.
3. ~~The subscription expiry audit records the Twilio name whichever provider sent it.~~ Fixed: the sent and skipped audit entries name the template of the bound provider (`theralink_subscription_expiry` or `subscription_expirysubscription_reminder___`).

## 0. Branch facts that shape Phase 2

These files exist on `booking-appointment` and **not** on `main`:

| File | What it does |
|---|---|
| `app/Domains/Automation/Channels/LogMessageChannel.php` | `MESSAGE_CHANNEL=log` writes messages to a log (staging only) |
| `app/Domains/Automation/AutomationServiceProvider.php` (changed) | On `main` it is `bind(IMessageChannel, WhatsAppChannel)`. On the branch a closure picks Log or WhatsApp and refuses `log` in production |
| `config/services.php` (changed) | `message_channel` key and the two booking OTP SIDs exist only on the branch |
| `app/Domains/Automation/Support/WhatsAppVariableSanitizer.php` | Shared variable cleaner. On `main` the logic is private inside `AppointmentReminderService` |
| `app/Domains/Booking/**` (OTP job, OTP template, accept action, token service, contact links) | All online booking code |

**Decided (Q1):** Phase 2 was built on `booking-appointment`, booking parts included. The original recommendation (a branch from `main`) is kept below for the record only.

## 1. Every WhatsApp send today

All sends go through one interface, `IMessageChannel::send(MessageData): void` (`app/Domains/Automation/Interface/Channels/IMessageChannel.php`). `MessageData` carries `to`, `body`, `variables` (Twilio `{{n}}` map) and `contentSid`. Only `WhatsAppChannel` talks to Twilio. Nothing returns a message ID.

There are exactly 8 `new MessageData(...)` sites (`grep -rn "new MessageData" app`):

| # | Send site | Twilio env (config key under `services.twilio.`) | Variables built | `to` format | Kill switch? |
|---|---|---|---|---|---|
| 1 | Appointment reminder, `app/Domains/Appointments/Services/AppointmentReminderService.php:346` via `SendAppointmentReminderJob` | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID` (clinic) / `..._PRIVATE_TEMPLATE_SID` (private), picked by `AppointmentReminderTemplateResolver.php:26-44` | Clinic: 1 recipient name, 2 date `M j, Y`, 3 time `g:i A`, 4 therapist display name, 5 `address — maps URL`, 6 contact phone. Private: 1 to 4 same, 5 contact phone. Built at `:805-832`, sanitized at `:849-860` | `+E164` from `AppointmentReminderRecipientResolver` (patient, else first guardian) | Yes |
| 2 | Subscription expiry, `app/Domains/Subscriptions/Services/SubscriptionExpiryService.php:358` via `SendSubscriptionExpiryWhatsAppJob` | `TWILIO_WHATSAPP_SUBSCRIPTION_EXPIRY_TEMPLATE_SID` | 1 therapist name | raw `users.phone` | Yes |
| 3 | Patient activation, `app/Domains/Automation/Services/NotificationDispatcher.php:57` | `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` via `ActivationWhatsAppVariables` | 1 bare activation token (button builds `/activate/{{1}}`) | raw `users.phone`, else first guardian's | Yes |
| 4 | Therapist activation, `app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php:53` | same activation SID | 1 bare activation token | raw `users.phone` | Yes |
| 5 | Login ready, `app/Core/Auth/Actions/SendLoginReadyMessageAction.php:55` | `TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID` | 1 **full URL** `config('app.url').'/login'` | raw `users.phone` | Yes |
| 6 | Account locked, `app/Core/Auth/Jobs/DispatchAccountLockoutNotificationJob.php:55` | `TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID` | none | `'whatsapp:'.phone` | **No** (by design, tested) |
| 7 | Password reset OTP, `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:59` | `TWILIO_WHATSAPP_OTP_TEMPLATE_SID` | 1 six-digit code | `'whatsapp:'.phone` | **No** (by design, tested) |
| 8 | Booking OTP (branch only), `app/Domains/Booking/Jobs/SendBookingOtpJob.php:57` | `TWILIO_WHATSAPP_BOOKING_OTP_TEMPLATE_SID_EN` / `_AR`, picked by `BookingOtpTemplate::sid()` | 1 six-digit code | `'whatsapp:'.e164` | n/a (gated by `booking.otp_enabled`) |

The kill switch is `AdminSettingService::areWhatsAppRemindersEnabled()` (admin System Settings). It does not depend on the provider and stays as it is.

Other Twilio-shaped details found:

1. `WhatsAppChannel.php:44` falls back to the activation SID when `contentSid` is null, and `:86-93` pulls `{{1}}` out of `body` when `variables` is empty. These are legacy paths. No current caller relies on them (all 8 pass `contentSid`).
2. `WhatsAppChannel.php:35` refuses the Twilio sandbox number.
3. `AppointmentReminderService::classifyFailureReason()` (`:576-595`) matches message strings and checks `getPrevious() instanceof TwilioException` to label a failure `provider_rejected`. That label goes into `reminder.failed_final` audit rows.
4. `AppointmentReminderTemplateResolver::resolve()` **throws when the Twilio SID is empty**. `BookingOtpService.php:54-60` closes booking when the booking SID is empty. Under Meta both checks would fail as soon as the Twilio SIDs are removed, so they must become provider-aware.
5. `SendBookingOtpJob` stores `contentSid` in its encrypted payload. Jobs queued before the switch keep the Twilio SID.
6. Queue throttle `appointment-reminders` is 25/sec keyed `twilio-whatsapp` (`app/Providers/AppServiceProvider.php:326-331`). That is well under Meta's default throughput (80 msg/s), so it can stay. Only the key name is Twilio-specific.
7. `SystemMessageBuilder.php:162` tells the admin to "check Twilio configuration" when therapist activation fails.
8. `TWILIO_FROM_NUMBER` (`services.twilio.from`) is not read anywhere in `app/`.
9. Only two files import the Twilio SDK: `WhatsAppChannel` and `AppointmentReminderService` (for the `instanceof`). `twilio/sdk` is 8.11.6.

## 2. Twilio status callback and inbound webhook

**Neither exists.** There is no route, controller, `statusCallback` parameter, `MessageSid` handling or signature validator anywhere in `app/`, `routes/`, `config/` or `bootstrap/`. `WhatsAppChannel` does not pass `statusCallback` to `messages->create()` and drops the returned message.

"Sent" today means "Twilio accepted the API call". Only these fields record it:

| What | Where it is written |
|---|---|
| `appointment_schedules.reminder_sent_at` | `AppointmentReminderRepository::markSentIfCurrent()` after a successful API call |
| `subscription_expiry_whatsapp_deliveries.status` (`queued/processing/sent/skipped/failed`), `sent_at`, `failed_at` | `SubscriptionExpiryService` / `SendSubscriptionExpiryWhatsAppJob` |
| `audit_logs` actions such as `reminder.sent`, `reminder.failed_final`, `patient.portal_activation_sent`, `therapist.activation_message_sent`, `*.login_ready_message_sent`, `user.account_lockout_notified`, `password_recovery.otp_sent`, `therapist.subscription_expiry_whatsapp_sent` | each send site |

Analytics count `reminder.sent` and `patient.portal_activation_sent` (`app/Core/Audit/Repositories/AuditLogRepository.php:176, 206, 222`) for the admin WhatsApp usage card and the physio "reminders sent" sheet.

So the Meta status webhook has **nothing to map onto**. It would be new behaviour. See Q2 and 7.4.

## 3. Variable 6 (contact phone), and the location fields

**Today variable 6 prefers the clinic location phone, then the therapist's phone.** `AppointmentReminderService::formatClinicContactPhoneVariable()` (`:882-901`):

1. `therapist_locations.phone` of the appointment's location (or the therapist's default location), formatted by `PhoneDisplayFormatter`
2. else `users.phone` of the therapist
3. else the text `Contact your clinic`

Private appointments use the same function with no location, so variable 5 there is always the therapist phone. `TherapistLocation::reminderContactPhoneLine()` repeats the same order for the settings preview.

Fields:

| Data | Column | Notes |
|---|---|---|
| Therapist phone | `users.phone` (therapist user) | Canonical E.164 by the phone-flow decision (`phone-number-flow-production-report.md`) |
| Clinic phone | `therapist_locations.phone` | **Not normalized.** Location phones were exempted from E.164. Any format is possible |
| Clinic address | `therapist_locations.address` (text) | Legacy `therapist_profiles.clinic_address` was migrated into locations |
| Map URL | `therapist_locations.maps_url` (2048) | Pasted link. Takes precedence over coordinates |
| Coordinates | `therapist_locations.latitude`, `longitude` (decimal 10,7) | Fallback. `ClinicLocationLinkResolver::coordinateUrl()` builds `https://www.google.com/maps/search/?api=1&query=lat,lng` |
| Which location | `appointment_schedules.therapist_location_id`, else `TherapistLocationService::defaultLocationForTherapistUser()` | `AppointmentReminderService::resolveClinicLocation()` |

Today's variable 5 (clinic) is `address — URL` from `ClinicLocationLinkResolver::reminderLocationLine()`. The Meta template wants **address text only**, and the link moves to the map button.

**`/contact/{code}` reverses the order** (therapist WhatsApp first, clinic phone second). That makes sense, because a clinic landline cannot take a WhatsApp chat. Q3 asks whether the **text** in variable 6 should keep today's order (location first). I recommend keeping it, so the visible number does not change for existing patients.

## 4. Phone normalization

1. `App\Domains\Users\Support\PhoneE164Normalizer` (`app/Domains/Users/Support/PhoneE164Normalizer.php`) is the one normalizer. `formatOrBlank()` returns E.164 for international input, but for a **bare 7/8-digit Lebanese number it returns the bare local form**, not E.164. `normalizeLebaneseLocal()` and `normalizeInternationalE164()` always return E.164.
2. Reminders are the only sender that validates: `AppointmentReminderRecipientResolver::validPhone()` requires `^\+[1-9]\d{6,14}$` after `formatOrBlank()`. A bare-local stored number gets no reminder.
3. Sends 2 to 5 pass `trim(users.phone)` unchanged. Sends 6 to 8 prefix `whatsapp:`.
4. `WhatsAppChannel` adds `whatsapp:` when it is missing.
5. Booking normalizes its own way (`BookingPhone`, `BookingPhoneFormatter`, `BookingContactLinks::whatsApp()` builds `wa.me/<digits>`, branch only).
6. Display formatting is `App\Domains\Patients\Support\PhoneDisplayFormatter`.

For Meta, `to` must be the international number. The plan normalizes **inside the Meta channel**: strip `whatsapp:`, run `formatOrBlank()`, require the same E.164 regex as reminders, send digits only, and throw `MessageDeliveryException` when the number is not E.164. That gives every send the reminder gate without touching the callers.

## 5. Language preference

**No user, patient or therapist language field exists.** The only stored locale is `booking_requests.locale` (`string(5)`, default `en`, branch only, migration `2026_10_04_000002`). The public site language comes from the `tl_locale` cookie (`PublicLocale::fromCookie()`), and `BookingOtpTemplate::locale()` uses the request's `app()->getLocale()`.

Proposal for `verification_code`:

1. **Booking OTP:** ~~keep `BookingOtpTemplate::locale()` and pass it into the job.~~ Superseded: `verification_code` is English only, so it always sends `en` (section A2).
2. **Password reset OTP:** default `en`. The forgot-password pages are outside the `{locale}` prefix. If they later read `tl_locale`, use that. No new column.

The other templates are single `en` templates with an Arabic half built in, so they need no language choice.

## 6. account_activation vs login_ready

Both are live, and they are mutually exclusive per account creation:

| Path | Trigger | Template |
|---|---|---|
| Admin creates a therapist **without** a password | `CreateTherapistWithSubscriptionAction.php:221` dispatches `TherapistAccountCreated` → `SendTherapistActivationMessageListener` (queued, 1 try) | activation |
| Admin creates a therapist **with** a password | `CreateTherapistWithSubscriptionAction.php:218` | login_ready |
| Admin resends therapist activation | `ResendTherapistActivationAction` (Filament `AdminTherapistProfileTab`) | activation |
| Patient portal enabled / identity handoff / guardian transfer | `AccountActivationService::sendPatientActivation()` (callers: `PatientPortalService.php:323`, `SavePatientPortalIdentityWithHandoffAction.php:118`, `TransferGuardianPortalAccessAction.php:91`) → `PatientPortalAccountCreated` event (`AccountActivationService.php:337`) → `SendActivationMessageListener` → `NotificationDispatcher` | activation |
| Admin creates a **new** patient user **with** a password | `AdminCreatePatientAction.php:308` | login_ready |

The activation token is `Str::random(64)` (alphanumeric), expires in 48 h, and the URL is `/activate/{token}`. Under Meta the button suffix is the bare token, which matches what `{{1}}` is today.

login_ready under Meta: the button base is fixed to `https://theralink.cloud/`, so the suffix is `login`. It no longer comes from `APP_URL` (see risk R6).

## 7. Booking OTP and password reset OTP today

| | Password reset | Booking (branch) |
|---|---|---|
| Code | `random_int(100000, 999999)`, Bcrypt hash in `users.otp_code`, expiry in `otp_expires_at`, attempts in `otp_attempts` (`PasswordRecoveryService.php:163-172`) | `random_int`, hash in the booking OTP table via `BookingOtpService::issue()` (`:44-90`) |
| Dispatch | `DispatchPasswordResetOtpJob::dispatch(...)->afterResponse()`, 1 try | `SendBookingOtpJob::dispatch(e164, code, contentSid)->afterCommit()`, encrypted, 3 tries, backoff 10/30 s |
| On failure | clears the OTP fields and rate limiter, audits `password_recovery.whatsapp_delivery_failed` | scrubs the code from errors, ends in `failed_jobs` |
| Template | one SID, `{{1}}` = code | one SID per locale |

Meta `verification_code` (Authentication category) needs the code as the body parameter **and** as the button parameter (`sub_type: url`, index 0). Both jobs already hold the plain code, so only the channel payload changes.

## 8. Existing tests that cover WhatsApp

Global safety: `tests/TestCase.php:57-63` binds a no-op `IMessageChannel`, so no test reaches Twilio.

| Area | File (test count) |
|---|---|
| Channel unit (duck-typed Twilio client) | `tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php` (`describe('WhatsAppChannel')`) |
| Reminders | `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` (34), `Support/AppointmentReminderTestHelpers.php` (`RecordingAppointmentReminderChannel`), `tests/Unit/Domains/Appointments/Services/AppointmentReminderTemplateResolverTest.php` (11), `WhatsAppVariableSanitizerTest.php` (4), `PracticeTimezoneChangeRearmTest.php`, `tests/Feature/Console/ReconcileStuckReminderClaimsCommandTest.php` |
| Subscription expiry | `tests/Feature/Console/SendSubscriptionExpiryWhatsAppCommandTest.php` (15) |
| Activation | `tests/Feature/Domains/Therapists/TherapistActivationMessageTest.php` (11), `PatientActivationLinkTest.php` (14), `PatientActivationResendTest.php`, `PatientActivationConfirmTest.php`, `tests/Feature/Auth/UnifiedActivationLifecycleTest.php` (11), `tests/Feature/Filament/Admin/TherapistDetailsActivationResendTest.php`, `PatientCreationActivationMessageTest.php`, `PhaseEGuardianLifecycleTest.php`, `GuardianPortalAccessTransferTest.php`, `PatientPortalSecurityPassTest.php` |
| Kill switch | `tests/Feature/Auth/WhatsAppKillSwitchGatedPathsTest.php` (6), `WhatsAppKillSwitchUnaffectedPathsTest.php` (2) |
| Lockout / reset | `AccountLockoutNotificationTest.php` (6), `PasswordResetTest.php` (18), `tests/Unit/Core/Auth/PasswordRecoveryNoEmailTest.php` |
| Booking OTP (branch) | `BookingOtpDeliveryTest.php` (asserts `WhatsAppChannel` is bound when not `log`), `BookingOtpSendTest.php` (16), `Support/OtpTestHelpers.php` (`OtpRecordingChannel`), `BookingNotificationsTest.php`, `FileNumberFlowTest.php`, `BookingJobsTest.php` |
| Usage analytics | `RemindersSentAnalyticsTest.php`, `TherapistWhatsAppUsageServiceTest.php`, `AuditLogRepositoryWhatsAppUsageTest.php`, `AuditLogRepositoryAutomatedWhatsAppTest.php`, `TherapistDetailsWhatsAppUsageTest.php` |
| Phone | `tests/Unit/Domains/Users/Support/PhoneE164NormalizerTest.php` (8) |
| Architecture | `tests/Unit/Architecture/Support/CrossDomainImportScanner.php` knows `IMessageChannel` |

About 15 test files implement `IMessageChannel` with anonymous or named fakes whose `send()` returns `void`. **Changing the interface signature would break all of them.** The plan keeps `send(): void` for that reason.

## 9. Twilio code removable after cutover (later phase, not now)

1. `app/Domains/Automation/Channels/WhatsAppChannel.php` (rename to `TwilioWhatsAppChannel` in Phase 2, delete later)
2. `services.twilio.*` keys and all `TWILIO_*` env entries in `.env.example` and `env/.env.example`
3. `MessageData::$contentSid` and the Twilio `variables` map, once every caller sends only the Meta template
4. `ActivationWhatsAppVariables::activationTemplateSid()`, `AppointmentReminderTemplateResolver` SID lookup, `BookingOtpTemplate::sid()`/`reportMissing()` env-key text
5. `TwilioException` import and branch in `AppointmentReminderService::classifyFailureReason()`
6. `composer remove twilio/sdk`
7. `WHATSAPP_PROVIDER` switch and `twilio` branch in the provider binding
8. Twilio tests: the `WhatsAppChannel` block in `ActivationScaffoldingTest`, SID assertions in `AppointmentReminderTemplateResolverTest`
9. Wording: `SystemMessageBuilder.php:162`, throttle key `twilio-whatsapp`, comments in `config/services.php` and `WhatsAppVariableSanitizer`
10. Keep `Twilio` in `ExpenseCategorySeeder`, since Twilio still bills the number.

---

## 10. Phase 2 plan, file by file

Principle: Twilio stays byte for byte as today. A second `IMessageChannel` implementation is selected by `WHATSAPP_PROVIDER`. Callers describe **which template and which values**. Each channel turns that into its own wire format.

### 10.1 Config and binding

| File | Change |
|---|---|
| `config/services.php` | Add `whatsapp_provider` = `env('WHATSAPP_PROVIDER', 'twilio')` and a `meta_whatsapp` block: `access_token`, `phone_number_id`, `waba_id`, `api_version` (default `v26.0`), `verify_token`, `app_secret`, `base_url` (`https://graph.facebook.com`), `timeout` |
| `.env.example`, `env/.env.example` | Add the 7 keys from the brief with empty secrets |
| `app/Domains/Automation/AutomationServiceProvider.php` | Bind `IMessageChannel` with a closure: `twilio` → `TwilioWhatsAppChannel`, `meta` → `MetaWhatsAppChannel`. Bind `IMetaWhatsAppClient` → `MetaGraphWhatsAppClient`. In `boot()`, when the provider is `meta` in production, fail fast if the token, phone number ID or app secret is empty (same style as the existing `log` guard). On the booking branch, `log` still wins first (12.1) |

### 10.2 Provider-neutral message description (Automation domain)

| File | Change |
|---|---|
| `app/Domains/Automation/Enums/WhatsAppTemplate.php` (new) | Cases: `AppointmentReminder`, `AppointmentReminderPrivate`, `SubscriptionExpiry`, `LoginReady`, `AccountLocked`, `AccountActivation`, `VerificationCode`, `BookingConfirmed`. Methods `metaName()` (exact approved names) and `defaultLanguage()` |
| `app/Domains/Automation/DTO/WhatsAppTemplateMessage.php` (new) | `template`, `language` (`en`/`ar`), `bodyParameters` (list<string>, in order), `buttonParameters` (array<int index, string>) |
| `app/Domains/Automation/DTO/MessageData.php` | Add optional `?WhatsAppTemplateMessage $template = null` and `?MessageContext $context = null` (a type plus an ID, for example `appointment`/123, used for status tracking). Defaults keep every existing call and test fake valid |
| `app/Domains/Automation/Support/WhatsAppVariableSanitizer.php` | Reuse for Meta body params. Its rules (no newlines or tabs, at most 4 spaces in a row) are exactly Meta's parameter rules. Cap Meta params at the default 200, and for reminders keep `maxLength: null` on the Twilio side only |

### 10.3 Channels and client

| File | Change |
|---|---|
| `app/Domains/Automation/Channels/WhatsAppChannel.php` → `TwilioWhatsAppChannel.php` | Rename only (keep a `class_alias` or update the 3 test references). Ignores `$template` |
| `app/Domains/Automation/Channels/MetaWhatsAppChannel.php` (new) | Requires `$data->template` (throws `MessageDeliveryException` "template not set" otherwise). Normalizes `to` (section 4). Sanitizes params, builds the Graph payload (`messaging_product: whatsapp`, `type: template`, `template.name`, `language.code`, `components`: body params, then one `button` component per index with `sub_type: url`). Calls the client, then records the returned `wamid` through `IWhatsAppMessageRepository` (10.6). On a Graph error, reports `whatsapp.send_failed` like today and throws `MessageDeliveryException` with a `MetaWhatsAppApiException` as previous |
| `app/Domains/Automation/Interface/Clients/IMetaWhatsAppClient.php` (new) | `sendTemplate(array $payload): string` (returns the wamid), `sendText(string $to, string $body): string` |
| `app/Domains/Automation/Clients/MetaGraphWhatsAppClient.php` (new) | `Http::withToken()->timeout()->post("{base}/{version}/{phone_number_id}/messages")`. Parses `messages[0].id` and maps `error.code`/`error.error_subcode` into the exception. Never logs the token |
| `app/Domains/Automation/Exceptions/MetaWhatsAppApiException.php` (new) | Holds the Graph code, subcode and trace ID |
| `app/Domains/Automation/Exceptions/MessageDeliveryException.php` | Add `providerRejected(): bool` (true when previous is `TwilioException` or `MetaWhatsAppApiException`) so `classifyFailureReason()` stops importing Twilio |
| `app/Domains/Automation/Channels/LogMessageChannel.php` (branch) | Also log `template->template->metaName()` and language. No variables in production, as today |

### 10.4 Callers: build the Meta template next to today's variables

Each caller keeps setting `variables` and `contentSid` (rollback), and adds `template:`.

| Caller | Meta template and params |
|---|---|
| `AppointmentReminderService::buildReminderVariables()` (`:805`) | Extract into a new `app/Domains/Appointments/Support/AppointmentReminderMessageBuilder.php` that returns both the Twilio map (unchanged) and the Meta message. Clinic: 1 name, 2 date en, 3 time en, 4 therapist, 5 `address` only (`therapist_locations.address` or `Clinic location`), 6 contact phone (today's order), 7 to 12 the same values with date and time via `Carbon::locale('ar')->translatedFormat()` (Q5: digits). Buttons: 0 = map code, 1 = contact code. Private: 1 to 5 plus 6 to 10, button 0 = contact code |
| `AppointmentReminderTemplateResolver` | Under `meta`, return metadata without requiring a SID, so `resolve()` no longer throws. `templateName` in audit becomes the Meta name |
| `AppointmentReminderService::classifyFailureReason()` | Use `providerRejected()`. Add `meta_template_not_set` |
| `AppointmentReminderService::auditReminderContentVariables()` | Also redact the Meta params (same per-slot masks for 7 to 12) |
| `SubscriptionExpiryService.php:358` | `SubscriptionExpiry`, body `[name, name]` |
| `SendLoginReadyMessageAction.php:55` | `LoginReady`, button 0 = `login` (path only) |
| `DispatchAccountLockoutNotificationJob.php:55` | `AccountLocked`, no params |
| `NotificationDispatcher.php:57`, `SendTherapistActivationMessageAction.php:53` | `AccountActivation`, button 0 = bare token. Put this in `ActivationWhatsAppVariables::metaMessage($token)` |
| `DispatchPasswordResetOtpJob.php:59` | `VerificationCode`, language `en` (section 5), body `[code]`, button 0 = code |
| `SendBookingOtpJob` + `BookingOtpService` (branch, after merge) | Add `public readonly string $locale = 'en'` to the job (the default keeps queued payloads valid). Under `meta`, `issue()` no longer needs a SID to stay open |

### 10.5 Map and contact links (new, Appointments domain)

| File | Change |
|---|---|
| migration `create_appointment_link_codes_table` (new) | `id`, `appointment_schedule_id` FK cascade, `purpose` (`map`/`contact`), `code_hash` char(64) unique, `expires_at`, `last_used_at`, timestamps. Unique (`appointment_schedule_id`, `purpose`) |
| `app/Domains/Appointments/Models/AppointmentLinkCode.php` (new) | Model |
| `app/Domains/Appointments/Interface/IAppointmentLinkCodeRepository.php` + `Repositories/AppointmentLinkCodeRepository.php` (new) | `upsertForAppointment()`, `findValidByHash()` |
| `app/Domains/Appointments/Services/AppointmentLinkCodeService.php` (new) | `codeFor(appointment, purpose)`: HMAC-derived like `BookingTokenService::forRequest()` (`hash_hmac('sha256', "appt-link|{purpose}|{appointment_id}", APP_KEY)`, base64url, 22 chars = 128 bits). The same appointment always gives the same code, so reminder retries and `booking_confirmed` reuse one row. Only the sha256 hash is stored. `expires_at` = appointment date + 7 days (Q4). The code is not reversible to an ID or a phone |
| `app/Domains/Appointments/Actions/ResolveAppointmentMapLinkAction.php`, `ResolveAppointmentContactLinkAction.php` (new) | Map: location `patientFacingUrl()` (maps_url, else coordinates) → redirect. Else return view data (address, display phone). Contact: therapist `users.phone` → `wa.me/<digits>`. Else location phone normalized with `formatOrBlank()` → `wa.me`. Else view with the clinic phone as a `tel:` link and the address |
| `app/Http/Controllers/PublicSite/AppointmentLinkController.php` (new) | `map()`, `contact()`. Unknown or expired → the same neutral 404 page (no difference between "never existed" and "expired") |
| `resources/views/public/appointment-link.blade.php` (new) | Small bilingual page: address, phone, no IDs |
| `routes/web.php` | `GET /map/{code}`, `GET /contact/{code}`, `where('code','[A-Za-z0-9_-]{22}')`, middleware `web`, `throttle:appointment-links`, plus the same no-index, no-referrer and no-store headers `BookingPublicPage` applies (reuse the header part, not the `BOOKING_ENABLED` 404) |
| `app/Providers/AppServiceProvider.php` | `RateLimiter::for('appointment-links')`: 30/min per IP |
| `app/Console/Commands/PruneAppointmentLinkCodesCommand.php` + `routes/console.php` | Daily delete where `expires_at < now()` |

### 10.6 Message log, status webhook and inbound auto-reply (Automation domain)

| File | Change |
|---|---|
| migration `create_whatsapp_messages_table` (new) | `id`, `provider` (`meta`), `provider_message_id` (wamid, unique), `template`, `recipient_hash` (sha256 of E.164), `recipient_masked`, `context_type`, `context_id`, `status` (`accepted/sent/delivered/read/failed`), `error_code`, `error_title`, `sent_at`, `delivered_at`, `read_at`, `failed_at`, timestamps. Index (`context_type`,`context_id`). No phone and no body stored |
| `app/Domains/Automation/Models/WhatsAppMessage.php`, `Interface/Repositories/IWhatsAppMessageRepository.php`, `Repositories/WhatsAppMessageRepository.php` (new) | `recordAccepted()`, `applyStatus()`, which only moves forward (`sent < delivered < read`). `failed` always wins |
| `app/Http/Controllers/Webhooks/MetaWhatsAppWebhookController.php` (new) | `verify()`: if `hub.mode=subscribe` and `hash_equals(verify_token, hub.verify_token)`, return `hub.challenge` as plain text, else 403. `receive()`: through middleware, dispatch `ProcessMetaWhatsAppWebhookJob` with the decoded body and return 200 at once |
| `app/Http/Middleware/VerifyMetaWebhookSignature.php` (new) | `X-Hub-Signature-256` = `sha256=` + `hash_hmac('sha256', raw body, META_APP_SECRET)`, compared with `hash_equals`. 401 when missing or wrong. Raw body via `$request->getContent()` |
| `routes/web.php` | `GET`/`POST /webhooks/meta/whatsapp`, `throttle:meta-webhook` (generous, for example 600/min) |
| `bootstrap/app.php` | Add `webhooks/meta/whatsapp` to `validateCsrfTokens(except:)` next to `whish/callback/*` |
| `app/Domains/Automation/Jobs/ProcessMetaWhatsAppWebhookJob.php` (new) | Loops over `entry[].changes[].value`. `statuses[]` → `ProcessWhatsAppStatusAction`. `messages[]` → `HandleInboundWhatsAppMessageAction`. Skips anything whose `metadata.phone_number_id` is not ours |
| `app/Domains/Automation/Actions/ProcessWhatsAppStatusAction.php` (new) | `applyStatus()`. On `failed` for an `appointment` context: audit `reminder.delivery_failed` with the Meta error code. `reminder_sent_at` is **not** cleared (no automatic resend; Q2) |
| `app/Domains/Automation/Actions/HandleInboundWhatsAppMessageAction.php` (new) | `Cache::add('wa:autoreply:'.sha256(from), 1, 24h)` (Redis is the store in prod). If the key already exists, stop. Otherwise look up a patient or guardian user by `'+'.from` with a scheduled appointment from 30 days ago to any future date (nearest first), take that therapist's `users.phone`, and send a free-form bilingual text through `IMetaWhatsAppClient::sendText()` (allowed: the sender opened the 24 h window). Text lives in `lang/en|ar/whatsapp.php`. Never echo the inbound text, and never store it |
| `app/Domains/Automation/Services/InboundSenderContactResolver.php` (new) | The lookup above, behind an interface, so tests and DDD layering stay clean |
| `app/Core/Audit/Support/AuditActionCatalog.php`, `ActivityLabels.php`, `ActivityPresenterRegistry.php` | Register `reminder.delivery_failed` and `whatsapp.inbound_autoreplied` |

### 10.7 Booking hook (document only)

`booking_confirmed` would be sent from `AcceptBookingRequestAction::accepted()` (`app/Domains/Booking/Actions/AcceptBookingRequestAction.php:127-131`). It runs inside `DB::transaction`, so the send must be a queued job dispatched `->afterCommit()` (same pattern as `SendBookingOtpJob`). "New patient" needs a definition (Q6): either `booking_requests.patient_type === BookingPatientType::New`, or "the request had no `patient_id` and `BookingPatientResolver::resolve()` created a file". Params are the same as the reminder: the same builder, plus `booking_requests.locale` if the Arabic half should lead. The comment at `:129` ("Nothing goes to the patient (spec 12)") would change, along with the spec.

### 10.8 Tests to add (scoped runs only, per your preference)

1. `MetaWhatsAppChannel`: payload shape per template (snapshot of `components`), `whatsapp:` stripping, non-E.164 refusal, wamid recorded, Graph error → `MessageDeliveryException` with `providerRejected()`.
2. Provider binding: default `twilio`, `meta`, production guard.
3. Reminder builder: 12 and 10 params, Arabic date and time, address with no URL, button codes, Twilio map unchanged (existing tests stay green).
4. Link routes: redirect with `maps_url`, with coordinates only, fallback page, contact to therapist, to clinic, page; expired and unknown → 404; throttle; no ID or phone in the HTML.
5. Webhook: verify OK and wrong token; bad or missing signature → 401; status forward-only; failed → audit; inbound auto-reply once per 24 h; therapist number only on a match.
6. Login ready suffix `login`, activation suffix token, OTP body and button both carry the code.

## 11. Cutover steps

Before:

1. Meta: the system user token has `whatsapp_business_messaging` and `whatsapp_business_management` on WABA `1847330349596877`. The app is subscribed to the WABA (`POST /{waba_id}/subscribed_apps`). The webhook URL `https://theralink.cloud/webhooks/meta/whatsapp` is set with the verify token, and the `messages` field is subscribed.
2. All 8 templates show **Approved** in `en` under the exact names in section A2 (including `subscription_expirysubscription_reminder___`). Every button's base URL is `https://theralink.cloud/map/`, `/contact/`, `/activate/`, `https://theralink.cloud/`.
3. Phase 2 deployed with `WHATSAPP_PROVIDER=twilio` (no behaviour change for Twilio sends; `booking_confirmed` stays off under Twilio), the Meta env keys filled in, `php artisan migrate` run (`whatsapp_messages`, `appointment_link_codes`) and the Vite build done (the link page uses `booking-public.css`). The map and contact routes and the webhook work from this point, whatever the provider.

Switch:

4. Set `WHATSAPP_PROVIDER=meta` → `php artisan config:cache` → restart the queue workers (`docker/queue-workers.sh` processes) and `schedule:work`. Workers keep the old config until they restart.
5. Smoke test on production with your own numbers: forgot password (OTP), lock an account (5 wrong passwords), a test appointment with a reminder due in a few minutes (check both buttons), a login-ready by creating a test patient with a password. Watch `whatsapp_messages` go `accepted → delivered → read`. Send a message to +1 757 600 0073 and check the auto-reply.
6. Watch `system_errors` (`whatsapp.send_failed`) and `reminder.failed_final` for 24 h.

Rollback:

7. Set `WHATSAPP_PROVIDER=twilio` → `config:cache` → restart workers. The Twilio sender +1 984 371 2599 and its SIDs must stay configured until cleanup. Messages sent through Meta stay sent. Rows in `whatsapp_messages` and link codes are harmless. Map and contact buttons already delivered keep working because the routes do not depend on the provider.

## 12. Risks

| # | Risk | Mitigation |
|---|---|---|
| R1 | Param count or order mismatch → Graph error 132000, every send of that template fails | Payload snapshot tests per template, smoke test each template before relying on it |
| R2 | The reminder text changes for patients (bilingual, link moves to buttons) | Intended. Settings preview (`appointment-reminder-preview.blade.php`) and `TherapistLocation::formattedReminderLocationLine()` still show the Twilio form; update the preview in Phase 2 or accept the gap |
| R3 | Queued `SendBookingOtpJob` payloads carry a Twilio SID at switch time | Minutes-long window. Meta channel uses `template`, and the job default `locale='en'` covers old payloads |
| R4 | Template SID guards (`AppointmentReminderTemplateResolver::resolve()`, `BookingOtpService`) fail under Meta once Twilio SIDs are removed | Make them provider-aware in Phase 2 (10.4). Keep the SIDs until cleanup anyway |
| R5 | Bare-local or legacy phones on `users.phone` (sends 2 to 7 never validated) | The Meta channel refuses non-E.164 with a clear error instead of messaging a wrong country. Same outcome reminders already have |
| R6 | Button base URLs are fixed to `theralink.cloud`, so staging cannot test buttons (they open production, where staging codes or tokens do not exist) | Test buttons on production with a test appointment. Staging keeps `MESSAGE_CHANNEL=log` |
| R7 | Token expiry or revocation (Graph code 190) stops all sends | Use a never-expiring system user token. Alert on `whatsapp.send_failed` with code 190. Rollback is one env change |
| R8 | New number quality and messaging limits (starts at a low daily limit of unique recipients) | The fixed-time reminder batch can exceed a new number's tier. Check the tier in WhatsApp Manager before cutover; keep the 25/s throttle |
| R9 | Webhook spoofing or replay | HMAC check on the raw body, forward-only status updates, wamid unique |
| R10 | Auto-reply leaks the therapist number to a stranger | Only when the sender phone exactly matches a patient or guardian with a recent or upcoming appointment, and only that appointment's therapist |
| R11 | Map and contact codes enumerable or long-lived | 128-bit codes, hash only stored, throttled, expire 7 days after the appointment, 404 is the same for unknown and expired |
| R12 | Merge conflict with `booking-appointment` (`AutomationServiceProvider`, `config/services.php`, `MessageData`) | Keep Phase 2 changes to those three files small, and resolve by hand when merging (12.1 below) |

### 12.1 Merge note for the booking branch

Obsolete since Q1: everything is on `booking-appointment`. The binding order (`MESSAGE_CHANNEL=log`, then `WHATSAPP_PROVIDER`) is built, and `BookingOtpDeliveryTest` asserts `TwilioWhatsAppChannel`.

## 13. Open questions

All seven were answered on 2026-10-31; see section A. Still open after Phase 2:

1. ~~**Preview button labels**~~: resolved, the preview now carries the approved template text.
2. **Local `.env`:** the Meta details were pasted into `.env` as plain notes (`WABA ID: …`), which dotenv cannot parse, so the local queue and scheduler containers restart in a loop. They need to become `META_WA_*` lines (section 10.1).
