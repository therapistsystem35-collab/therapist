# Plan: WhatsApp Meta Cloud API to dev, without online booking

Phase 1, read only. Nothing is built, committed or pushed. Written 2026-10-31. Approved 2026-10-31 with the changes to D2 and D6 below.

Refs compared: origin/dev 7493ae97, play and booking-appointment both 714f8233 (same commit). Both have since moved to 66aab1b0 (removing the .ics download from the booking pages), which touches no WhatsApp file. Merge base e850ab7f. Dev is 3 commits past the merge base, and they touch only one doc and AppointmentClockTest. So every play hunk below applies to dev as written, and the only work is choosing hunks.

Target: a new branch whatsapp-meta from origin/dev. Nothing from play or booking-appointment is merged into it. Files are copied from play, or hunks are ported by hand. WHATSAPP_PROVIDER defaults to twilio, so dev behaves exactly as today until it is switched.

## 0. Decisions for you

Each has a recommendation. Phase 2 follows the recommendation unless you say otherwise.

| # | Decision | Recommendation |
|---|---|---|
| D1 | Message log | Meta sends go into `outbound_messages` with a small additive migration. No `whatsapp_messages` table on dev. Design in section 4. |
| D2 | Auto reply rows | **Approved, changed:** recorded in `outbound_messages` with template_key `auto_reply` and therapist_id null, and excluded from every analytics count and group, "All" included, and from TherapistWhatsAppUsageService. Covered by a test. |
| D3 | Reminder settings preview | Gated on the provider: dev's current Twilio preview under twilio, the Meta preview under meta. On play the preview changed for everyone, which would show therapists a message that Twilio does not send. |
| D4 | Link codes under Twilio | Kept as on play: the reminder builder writes `appointment_link_codes` rows on every reminder, even under Twilio. Nobody sees these rows, the daily prune deletes them, and the builder stays identical to play. |
| D5 | Strict CSP on /map and /contact | Left out. It needs `CSP_STRICT_REPORT_ONLY`, a key outside WHATSAPP_PROVIDER and META_*, and booking shares the code. The pages load no script. They get dev's default policy plus PrivatePageHeaders. |
| D6 | `whatsapp:test-template` | **Approved, changed (2026-11-01):** local and testing send to any number. Staging and production send only to a number in `WHATSAPP_TEST_PHONES` (comma separated, empty by default, so both refuse every number until it is set). `--local-links` runs in local and testing only. |
| D7 | `MESSAGE_CHANNEL=log` / LogMessageChannel | Left out. It is a staging tool built for booking testers and needs MESSAGE_CHANNEL and a `messages` log channel. The provider switch on dev has two branches, twilio and meta. |
| D8 | Queue moves on play | Left out: login-ready and activation-resend moving onto queues, plus SendLoginReadyWhatsAppJob and SendTherapistActivationWhatsAppJob. They change when and how those sends happen, which rule 4 forbids. Only the `template:` and `context:` arguments are ported into the existing synchronous calls. |

## 1. What dev already has

| Item | On dev | Notes |
|---|---|---|
| `outbound_messages` | Yes. Migration 2026_10_12_000006, model OutboundMessage, IOutboundMessageRepository and OutboundMessageRepository (recordAccepted, recordFailedSend, applyReceipt), OutboundMessagePolicy. | Columns: therapist_id, user_id, channel, template_key(40), provider_sid(64, unique), status, error_code(32), queued_at, sent_at, delivered_at, failed_at. |
| Twilio status callback | Yes. `POST /webhooks/twilio/status` → TwilioStatusCallbackController → ApplyTwilioStatusCallbackAction → applyReceipt. CSRF exempt via `webhooks/twilio/*`. Off unless TWILIO_STATUS_CALLBACK_ENABLED. | Unchanged by this work. |
| TherapistWhatsAppUsageService | Yes, used by AdminTherapistActivityTab. | Reads outbound_messages per therapist. Admin messaging analytics (AdminMessagingAnalyticsRepository, AdminAnalyticsSnapshotRepository) group by `template_key` and count sent_at, delivered_at and failed_at. That is why Meta rows must carry the same keys (section 4). |
| WhatsAppChannel | Yes, Twilio only, bound directly in AutomationServiceProvider. | Renamed to TwilioWhatsAppChannel. |
| MessageData | to, body, variables, contentSid, templateKey, therapistId, userId. | Gains `template` (WhatsAppTemplateMessage) and `context` (MessageContext), both nullable and last, so every existing call still compiles. |
| WhatsAppTemplateKey | Maps a Twilio content SID to activation, login_ready, otp, account_locked, reminder_clinic, reminder_private, subscription_expiry. | Gains the Meta mapping (section 4). |
| Helpers the Meta files need | PhoneE164Normalizer (formatOrBlank, normalizeLebaneseLocal, comparable), IClinicLocationLinkResolver (reminderLocationLine, patientFacingUrl), PhoneDisplayFormatter, GuardianPatient.revoked_at, LogRedactor (maskPhone, maskContact, maskSensitiveSubstrings), SystemErrorReporter, partials/favicon. | All present. No new composer package is needed: the Graph client uses the Http facade. |

`whatsapp_messages`, the Meta channel, the webhook, link codes, LevantineArabicDate and the template enum are not on dev.

## 2. Files to bring

Legend: **copy** means take play's file unchanged. **adapt** means take play's file and change what is listed. **port** means apply only the listed hunks to dev's file. **new** means written for dev.

### a. Channels, provider switch, client, DTOs, exceptions

| File | How |
|---|---|
| app/Domains/Automation/Channels/WhatsAppChannel.php → TwilioWhatsAppChannel.php | **copy** (git mv on dev, then play's content). Adds the parameter redaction on TwilioException and resolves the Twilio Client from the container. |
| app/Domains/Automation/Channels/MetaWhatsAppChannel.php | **adapt**: write through IOutboundMessageRepository instead of IWhatsAppMessageRepository, record failed Graph sends with recordFailedSend (Twilio already does this; play's Meta channel did not), and pass therapistId, userId and context (section 4). |
| app/Domains/Automation/AutomationServiceProvider.php | **adapt**: play's version without the LogMessageChannel branch, without `usesLogChannel()` and its production guard, and without the IWhatsAppMessageRepository binding. Keeps the Twilio Client singleton, the twilio/meta match, IMetaWhatsAppClient, the unknown-provider boot check and the production check for META_WA_ACCESS_TOKEN, META_WA_PHONE_NUMBER_ID and META_APP_SECRET. |
| app/Domains/Automation/Support/WhatsAppProvider.php | copy |
| app/Domains/Automation/Clients/MetaGraphWhatsAppClient.php | copy |
| app/Domains/Automation/Interface/Clients/IMetaWhatsAppClient.php | copy |
| app/Domains/Automation/Exceptions/MetaWhatsAppApiException.php | copy |
| app/Domains/Automation/Exceptions/MessageDeliveryException.php | copy (adds providerRejected() and isPermanent()). isPermanent() has no caller on dev; it is kept so play's booking jobs merge cleanly later. |
| app/Domains/Automation/Support/WhatsAppParameterRedactor.php | copy |
| app/Domains/Automation/Support/WhatsAppRecipientNumber.php | copy |
| app/Domains/Automation/Support/WhatsAppVariableSanitizer.php | copy |
| app/Domains/Automation/Enums/WhatsAppTemplate.php | copy, BookingConfirmed included (section 3) |
| app/Domains/Automation/DTO/WhatsAppTemplateMessage.php | copy |
| app/Domains/Automation/DTO/MessageContext.php | copy, BOOKING_REQUEST included (section 3) |
| app/Domains/Automation/DTO/MessageData.php | copy (adds `template` and `context`) |
| app/Domains/Automation/Support/WhatsAppTemplateKey.php | **port + new**: add `fromMetaTemplate(WhatsAppTemplate): string` and `metaNameFor(string $key): ?string` (section 4) |
| app/Domains/Automation/Support/ActivationWhatsAppVariables.php | port: `metaMessage()` |
| app/Domains/Automation/Services/NotificationDispatcher.php | port: `template:` and `context:` on the patient activation send |
| app/Core/Logging/LogRedactor.php | port only `traceWithoutArguments()` and its use in exceptionContext, **if** the redaction tests need it (stack frame arguments can carry an OTP or a name into system_errors). `maskManageLinkToken` is booking and stays out. Phase 2 runs the redaction tests without the change first and adds it only if they fail. |
| app/Core/ExceptionHandling/SystemErrorReporter.php | Same condition: port the two lines that redact the file log context and the URL only if the redaction tests need them. |

### b. Meta webhook

| File | How |
|---|---|
| app/Http/Controllers/Webhooks/MetaWhatsAppWebhookController.php | copy |
| app/Http/Middleware/VerifyMetaWebhookSignature.php | copy |
| app/Domains/Automation/Support/MetaWebhookPayload.php | copy |
| app/Domains/Automation/Jobs/ProcessMetaWhatsAppWebhookJob.php | copy |
| app/Domains/Automation/Actions/ProcessWhatsAppStatusAction.php | **adapt**: IOutboundMessageRepository::applyStatus, OutboundMessage. The event's `template` is resolved back to the Meta name (section 4). |
| app/Domains/Automation/Events/WhatsAppMessageFailed.php | copy |
| app/Domains/Automation/Actions/HandleInboundWhatsAppMessageAction.php | **adapt**: record the reply through IOutboundMessageRepository (provider meta, template_key auto_reply, no therapist, no user). Everything else as play. |
| app/Domains/Automation/Interface/Support/IInboundSenderContactResolver.php | copy |
| app/Domains/Appointments/Services/InboundSenderTherapistContactResolver.php | copy |
| app/Domains/Appointments/Providers/AppointmentsServiceProvider.php | port: the `register()` with the two bindings |
| app/Domains/Appointments/Listeners/RecordFailedReminderDeliveryListener.php | copy |
| app/Providers/AppServiceProvider.php | port three hunks: `Event::listen(WhatsAppMessageFailed::class, RecordFailedReminderDeliveryListener::class)` with its imports, and the `appointment-links` and `meta-webhook` rate limiters. Not the WhatsAppMessage policy (no such model on dev) and none of the export, photo or cache hunks. |
| routes/web.php | port: imports, the `/map` and `/contact` group, the `webhooks/meta/whatsapp` group. Nothing else. |
| bootstrap/app.php | port: `'webhooks/meta/whatsapp'` in the CSRF exceptions, and the PrivatePageHeaders `prependToPriorityList` (so a 429 keeps the private headers). Not `rum/web-vitals`, not the BookingPublicPage priority, not the trustProxies change. |
| lang/en/whatsapp.php, lang/ar/whatsapp.php | copy (auto reply text) |

### c. Template messages for the non-booking sends

| File | How |
|---|---|
| app/Core/Auth/Actions/SendLoginReadyMessageAction.php | port: META_LOGIN_PATH, `template:`, `context:` |
| app/Core/Auth/Jobs/DispatchAccountLockoutNotificationJob.php | port: `template:`, `context:` |
| app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php | port: `template: WhatsAppTemplateMessage::verificationCode()`, the redacted `$error` in the log and audit, and `ShouldBeEncrypted`. Encryption is transparent to jobs already in the queue (Laravel reads both forms) and keeps the plain code out of `jobs` and `failed_jobs`. |
| app/Domains/Subscriptions/Services/SubscriptionExpiryService.php | port: `template:`, `context:`, `whatsAppTemplateName()` and its two uses. **Not** the `subscription_ends_at <= +7 days` query filter (a performance change, unrelated). Under twilio the audit `template` stays `theralink_subscription_expiry`. |
| app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php | port: `template:`, `context:` |
| app/Domains/Appointments/Support/AppointmentWhatsAppMessageBuilder.php | copy. Twilio variables stay byte for byte what dev sends today. Phase 2 checks this with dev's existing AppointmentReminderTest left unchanged. |
| app/Domains/Appointments/DTO/AppointmentWhatsAppMessage.php | copy |
| app/Domains/Appointments/Support/LevantineArabicDate.php | copy |
| app/Domains/Appointments/DTO/AppointmentReminderTemplateData.php | copy (adds metaTemplate) |
| app/Domains/Appointments/Services/AppointmentReminderTemplateResolver.php | copy |
| app/Domains/Appointments/Services/AppointmentReminderService.php | port: the builder replaces IClinicLocationLinkResolver in the constructor, buildReminderMessage replaces buildReminderVariables and its private helpers, `template:` and `context:` on send, the Meta audit body (auditMetaBodyParameters), content_sid null under Meta, and classifyFailureReason using providerRejected(). **Not** `invalidateKeepingClaim()`: it belongs to play's cancel-path work, and its caller (AppointmentService) is not ported. |

### d. Appointment map and contact links

| File | How |
|---|---|
| database/migrations/2026_10_31_000002_create_appointment_link_codes_table.php | copy, **same filename**, so the later play → dev merge sees one migration and not two |
| app/Domains/Appointments/Models/AppointmentLinkCode.php | copy |
| app/Domains/Appointments/Enums/AppointmentLinkPurpose.php | copy |
| app/Domains/Appointments/Interface/Repositories/IAppointmentLinkCodeRepository.php | copy |
| app/Domains/Appointments/Repositories/AppointmentLinkCodeRepository.php | copy |
| app/Domains/Appointments/Services/AppointmentLinkCodeService.php | copy |
| app/Domains/Appointments/Actions/ResolveAppointmentMapLinkAction.php | copy |
| app/Domains/Appointments/Actions/ResolveAppointmentContactLinkAction.php | copy |
| app/Domains/Appointments/Support/AppointmentLinkDetails.php | copy |
| app/Domains/Appointments/DTO/AppointmentLinkTarget.php | copy |
| app/Http/Controllers/PublicSite/AppointmentLinkController.php | copy |
| app/Http/Middleware/PrivatePageHeaders.php | adapt: the docblock only (drop the booking sentences) |
| app/Http/Middleware/ApplySecurityHeaders.php | port: keep a Referrer-Policy a page already set. Without it, the global middleware overwrites PrivatePageHeaders' `no-referrer` with `strict-origin-when-cross-origin` and the code in the URL leaks in the Referer header. |
| resources/views/appointment-links/show.blade.php | **adapt**: play's page loads `resources/css/booking-public.css` and uses its `tlb-*` classes. On dev it gets a small inline `<style nonce>` (card, button, muted text) and drops `@vite`. Same markup and text otherwise. |
| lang/en/appointment_links.php, lang/ar/appointment_links.php | copy |
| config/appointment_links.php | copy (two constants, no env keys) |
| app/Console/Commands/PruneAppointmentLinkCodesCommand.php | copy |
| routes/console.php | port: the `theralink:prune-appointment-link-codes` daily 03:30 line only. Not the two booking jobs. |

### e. Reminder settings preview

| File | How |
|---|---|
| resources/views/components/appointment-reminder-preview.blade.php | **adapt** (D3): wrap dev's current markup and play's Meta markup in `@if (WhatsAppProvider::isMeta())`, or pass a `$metaPreview` flag from the concern. |
| app/Filament/Physio/Concerns/ManagesPhysioSettingsReminders.php | port: the two Arabic sample values, plus the address-only location line and the therapist-phone fallback **under Meta only**. Under twilio both helpers return what they return today. |
| resources/views/filament/physio/pages/settings/partials/reminders-panel.blade.php | port: the two `sampleAppointmentDateAr` and `sampleAppointmentTimeAr` lines |
| public/css/filament/Physio/Pages/settings.css | port the `.appt-phone__*` hunks only: `strong` in place of `span`, footer, buttons. Phase 2 checks that the Twilio preview still renders the same, because the `span` → `strong` selector change touches it. |

### f. Message log

Dev has `outbound_messages`, so Meta writes there (section 4). Play's `whatsapp_messages` migration, the WhatsAppMessage model, IWhatsAppMessageRepository, WhatsAppMessageRepository and WhatsAppMessagePolicy do **not** go to dev.

### g. Config and env

config/services.php: port only `whatsapp_provider` and the `meta_whatsapp` block. Not `message_channel`, not the booking OTP SIDs, not the `theralink` social link change. Env keys in section 6.

### New on dev (step 5)

| File | What |
|---|---|
| app/Console/Commands/WhatsAppTestTemplateCommand.php | `whatsapp:test-template {template} {phone}`. Design below. |
| tests/Feature/Console/WhatsAppTestTemplateCommandTest.php | Tests for it |
| app/Console/Commands/WhatsAppCheckTemplatesCommand.php | `whatsapp:check-templates`: read only. Fetches the WABA's templates and prints PASS or FAIL per template the app sends: exists in `en`, APPROVED, every URL button starts with `https://theralink.cloud/`, holds no `%7B`, and is the URL in `WhatsAppTemplate::buttonUrls()`. Needs META_WA_WABA_ID and a token with whatsapp_business_management. |
| database/migrations/2026_11_01_000001_add_meta_columns_to_outbound_messages_table.php | Section 5 |

`whatsapp:test-template` design:
- `{template}` is a Meta template name as approved (`appointment_reminder`, `appointment_reminder_private`, `subscription_expirysubscription_reminder___`, `login_ready`, `account_locked`, `account_activation`, `verification_code`, `booking_confirmed`). The short alias `subscription_expiry` is also accepted. An unknown name prints the list and fails.
- `{phone}` goes through WhatsAppRecipientNumber, so a bare Lebanese number works. Anything else is refused.
- It sends through MetaWhatsAppChannel directly, not the bound IMessageChannel, so it tests Meta even while WHATSAPP_PROVIDER=twilio locally.
- Sample values: reminder clinic with 12 body parameters (English half, then Arabic with LevantineArabicDate) and 2 button codes, private with 10 and 1, subscription with the name twice, login_ready with button `login`, account_activation with button `sample-activation-token`, verification_code with `123456`. Button codes are random 22-character strings that are not stored, so the buttons open the neutral 404 page.
- Outside local and testing it sends only to a number in `WHATSAPP_TEST_PHONES` (D6). The check runs before any network call.
- Prints the wamid on success and the redacted Graph error on failure. It never prints the token.
- Tests: staging and production refuse every number while the list is empty and any number not on it, send to a listed number, local and testing send to any number; refuses an unknown template, and posts the right name, language, parameter counts and buttons for each template (Http::fake).

## 3. Booking dependencies and how each is cut

Nothing in the WhatsApp slice calls into app/Domains/Booking. The coupling goes the other way: booking consumes the slice. Each point:

| Dependency | Cut on dev |
|---|---|
| `WhatsAppTemplate::BookingConfirmed` | Keep the enum case, unused. Removing it makes the enum differ from play and the later merge conflict. The test command can send it, which is harmless. |
| `MessageContext::BOOKING_REQUEST` | Keep the constant, unused, for the same reason. |
| `MessageDeliveryException::isPermanent()` | Keep. Only SendBookingConfirmedWhatsAppJob calls it. |
| SendBookingOtpJob, SendBookingConfirmedWhatsAppJob, BookingTestOtpCommand, RecordFailedBookingConfirmationListener, BookingConfirmationFailureService | Left out (Booking domain). WhatsAppMessageFailed has one listener on dev, the reminder one, and that listener returns early for any context other than `appointment`. |
| Booking OTP Twilio SIDs in config/services.php and .env | Left out |
| AppointmentWhatsAppMessageBuilder serving the booking confirmation | Nothing to cut: the builder takes the template as an argument and does not know about booking. Its docblock mentions the confirmation; that sentence stays as written to keep the file identical to play. |
| CSP strict policy (`STRICT_ROUTES` includes booking routes, Turnstile, flagcdn) | Left out (D5). /map and /contact use dev's default policy. |
| PrivatePageHeaders docblock and the BookingPublicPage priority in bootstrap/app.php | Docblock trimmed; the BookingPublicPage priority line left out. |
| appointment-links view on booking-public.css | Replaced by an inline style (2.d). |
| LogMessageChannel (its docblock talks about booking testers) | Left out (D7). |
| LogRedactor::maskManageLinkToken (the /booking/{token} path) | Left out |
| tests/Pest.php booking env and the Feature/Domains/Booking beforeEach, TestCase `therapist_testing_booking` | Left out |
| "Dr." prefix in the reminder therapist name (booking UX3, TherapistTitledName, title column migration) | Left out. On play, AppointmentWhatsAppMessageTest expects `Dr. Maya Haddad`; on dev those expectations become `Maya Haddad`. |
| WhatsAppParameterRedactionTest, the booking OTP case | That one test case is dropped. The four other cases come over. A Twilio SID string `HXbookingotpen…` in another case is renamed to a neutral value. |

## 4. Log unification design

Why: admin messaging analytics and TherapistWhatsAppUsageService read `outbound_messages` and group by `template_key`. If Meta wrote to a separate table, every chart would drop to zero at the cutover.

Migration (section 5) adds `provider`, `context_type`, `context_id`, `error_title` and `read_at`, and widens `provider_sid` to 191 (a wamid is around 60 characters, and play chose 191 for headroom).

IOutboundMessageRepository on dev:
- `recordAccepted(?string $providerSid, string $templateKey, ?int $therapistId, ?int $userId, string $providerStatus, string $provider = 'twilio', ?MessageContext $context = null): void`. The new parameters come last with defaults, so the Twilio channel call does not change. Like today, it sets sent_at at acceptance, so the analytics count stays the same across providers. A Meta row starts as `queued` (Graph's "accepted" maps there through the existing normalizeStatus).
- `recordFailedSend(string $templateKey, ?int $therapistId, ?int $userId, ?string $errorCode, string $provider = 'twilio', ?MessageContext $context = null): void`
- New: `applyStatus(string $providerSid, string $status, CarbonImmutable $at, ?string $errorCode = null, ?string $errorTitle = null): ?OutboundMessage`. Uses play's rules: a row locked for update, statuses move forward only, failed is final, and the webhook timestamp fills sent_at, delivered_at, read_at or failed_at. Returns the row only when it changed, which the failed event needs. `delivered_at` is also set on `read` when it is still empty, the way applyReceipt does it, so analytics' "delivered" stays right.
- `applyReceipt()` stays as it is for Twilio.

Template keys: `WhatsAppTemplateKey::fromMetaTemplate()` maps AppointmentReminder → reminder_clinic, AppointmentReminderPrivate → reminder_private, SubscriptionExpiry → subscription_expiry, LoginReady → login_ready, AccountLocked → account_locked, AccountActivation → activation, VerificationCode → otp, BookingConfirmed → booking_confirmed. The analytics groups need no change. `metaNameFor($key)` goes the other way, so WhatsAppMessageFailed still carries the Meta name (`appointment_reminder`) as on play, and play's booking listener keeps its contract after the later merge.

What is not carried over from `whatsapp_messages`: `recipient_hash` and `recipient_masked`. `outbound_messages` already identifies the recipient through user_id, and nothing on play reads either column. For auto replies, the audit row keeps the masked sender.

## 5. Migrations

| Migration | Effect | Risk |
|---|---|---|
| 2026_10_31_000002_create_appointment_link_codes_table (from play, same name) | New table, FK to appointment_schedules (cascade) and therapist_locations (null on delete) | None, a new table |
| 2026_11_01_000001_add_meta_columns_to_outbound_messages_table (new) | `provider` varchar(20) not null default `twilio` (existing rows read as twilio, which is correct); `context_type` varchar(40) null; `context_id` bigint null; `error_title` varchar(255) null; `read_at` timestamp null; `provider_sid` varchar(64) → varchar(191) with the unique index kept; index (context_type, context_id). down() reverses it, and narrowing provider_sid back fails only if a wamid longer than 64 characters was stored. | On Postgres, nullable columns, a constant default and a longer varchar are catalog-only changes with no table rewrite. Laravel 12 does `->change()` without doctrine/dbal. |

Not brought: 2026_10_31_000001_create_whatsapp_messages_table and every booking migration.

## 6. Env keys

Added to `.env.example` and `env/.env.example` (and the staging and production examples where they list the Twilio block):

```
# twilio (default, rollback) or meta
WHATSAPP_PROVIDER=twilio
META_WA_ACCESS_TOKEN=
META_WA_PHONE_NUMBER_ID=1448175831706017
META_WA_WABA_ID=1847330349596877
META_WA_API_VERSION=v26.0
META_WA_VERIFY_TOKEN=
META_APP_SECRET=
```

Optional, with defaults in config only: META_WA_BASE_URL (https://graph.facebook.com) and META_WA_TIMEOUT (15). Not added: MESSAGE_CHANNEL, booking SIDs, BOOKING_*.

Switching on later: set WHATSAPP_PROVIDER=meta with the token, phone number id and app secret. In production, boot refuses meta without those three. Boot also refuses any value other than twilio or meta, so a typo stops the whole app. That is play's fail-fast behaviour, kept on purpose. Set the webhook URL `https://<host>/webhooks/meta/whatsapp` and META_WA_VERIFY_TOKEN in the Meta app. Rollback is WHATSAPP_PROVIDER=twilio.

## 7. Tests

Brought (adapted where noted):

| Test | Notes |
|---|---|
| tests/Feature/Domains/Automation/MetaWhatsAppChannelTest.php | Drop the log channel assertion from the binding test. Assertions on WhatsAppMessage become OutboundMessage, with template_key, provider, context and sent_at. Add: a Graph failure writes a failed row. |
| tests/Feature/Domains/Automation/MetaWhatsAppWebhookTest.php | Same model switch. The `webhookMessageRow` helper writes through IOutboundMessageRepository. The auto reply assertion checks template_key `auto_reply`. |
| tests/Feature/Domains/Automation/WhatsAppParameterRedactionTest.php | Without the booking OTP case (section 3) |
| tests/Feature/Auth/WhatsAppMetaTemplatesTest.php | copy |
| tests/Feature/Domains/Appointments/AppointmentLinkRoutesTest.php | copy; `withoutVite()` can stay |
| tests/Feature/Domains/Appointments/AppointmentWhatsAppMessageTest.php | "Dr. " removed from expectations |
| tests/Feature/Domains/Appointments/WhatsAppVariableSanitizerTest.php | copy |
| tests/Feature/Console/SendSubscriptionExpiryWhatsAppCommandTest.php | port the provider dataset test |
| tests/Feature/Security/ApplySecurityHeadersTest.php | new dev-only case: /map keeps `no-referrer`, other routes keep `strict-origin-when-cross-origin`. Play's booking cases stay out. |
| tests/Feature/Domains/Automation/OutboundMessageLoggingTest.php (dev) | Rename to TwilioWhatsAppChannel. Add: the migration defaults old rows to twilio, and applyStatus moves forward only. |
| tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php (dev) | Rename to TwilioWhatsAppChannel, as play did |
| tests/Feature/Console/WhatsAppTestTemplateCommandTest.php | new |
| Reminder settings preview | new case in an existing Physio settings test: the Twilio preview under twilio, the bilingual Meta preview with buttons under meta |

Kept unchanged on purpose, as the "nothing changed under Twilio" check: dev's AppointmentReminderTest, WhatsAppKillSwitchGatedPathsTest, WhatsAppKillSwitchUnaffectedPathsTest, TherapistDetailsWhatsAppUsageTest and the admin analytics tests.

Excluded: LogMessageChannelTest, everything under tests/Feature/Domains/Booking, MetaWhatsAppBookingTest, BookingOtpDeliveryTest, play's "Dr." tests in AppointmentReminderTest, play's queue-move changes to WhatsAppKillSwitchGatedPathsTest, the booking cases in ApplySecurityHeadersTest, and the Pest.php and TestCase.php booking hunks.

## 8. Deliberately left out of mixed files

These hunks sit in files the WhatsApp work touches on play but are other features:
- CreateTherapistWithSubscriptionAction, AdminCreatePatientAction, ResendTherapistActivationAction: the moves onto queues (D8) and the AdminDashboardService cache call.
- SubscriptionExpiryService: the 7-day window filter.
- AppointmentReminderService: invalidateKeepingClaim. AppointmentReminderRepository: findUnsentScheduledBetweenDatesForTherapists. QueueFixedTimeAppointmentRemindersAction: batching.
- LoginResponse and FilamentRedirectToLogin: the intended-URL redirect.
- bootstrap/app.php: trustProxies, rum/web-vitals, BookingPublicPage.
- config/services.php: theralink social links, booking SIDs, message_channel.
- ApplyContentSecurityPolicy and config/csp.php: the strict policy (D5).

## 9. Expected conflicts

**Building whatsapp-meta from dev:** none from git, since nothing is merged. Every **copy** file is new on dev or identical in base. The work is in the **port** and **adapt** files, where play's hunks sit next to the excluded ones above: AppointmentReminderService, SubscriptionExpiryService, AppServiceProvider, routes/web.php, bootstrap/app.php, config/services.php, routes/console.php, and the reminder preview trio.

**Later sync (decided):** play is never merged into dev. After whatsapp-meta is merged into dev, the same whatsapp-meta branch is merged into booking-appointment. There, booking moves onto `outbound_messages` and the `whatsapp_messages` migration is removed. If staging already ran that migration, booking-appointment needs a migration that drops the table, not just a deleted file.

Merging whatsapp-meta into booking-appointment will conflict in these files, or merge cleanly with the wrong result. Resolve each on booking-appointment:
1. AutomationServiceProvider: booking keeps its log channel branch; the IWhatsAppMessageRepository binding goes.
2. MetaWhatsAppChannel, ProcessWhatsAppStatusAction, HandleInboundWhatsAppMessageAction, IOutboundMessageRepository, OutboundMessageRepository, WhatsAppTemplateKey: take whatsapp-meta's (the unified log).
3. Booking's own users of `whatsapp_messages`: RecordFailedBookingConfirmationListener (it reads the Meta name from WhatsAppMessageFailed, which whatsapp-meta keeps), SendBookingConfirmedWhatsAppJob and SendBookingOtpJob (their template keys, `booking_confirmed` and an OTP key), MetaWhatsAppBookingTest. Then delete the WhatsAppMessage model, repository, interface, policy and migration.
4. appointment-links/show.blade.php: keep booking's version (booking-public.css) on booking-appointment.
5. appointment-reminder-preview.blade.php and ManagesPhysioSettingsReminders: keep the provider gate until the cutover.
6. ApplyContentSecurityPolicy, config/csp.php, bootstrap/app.php, config/services.php, routes/web.php, AppServiceProvider: both sides add lines in the same places. Keep both.
7. tests/Pest.php: whatsapp-meta forces WHATSAPP_PROVIDER and empty META_* secrets; keep them next to booking's lines.

## 10. Found along the way

- On booking-appointment (66aab1b0), tests/Feature/Domains/Automation/OutboundMessageLoggingTest.php still used `WhatsAppChannel`, which play renamed to TwilioWhatsAppChannel. Verified by running it: 4 failed, 2 passed. Fixed in a separate small change on booking-appointment (the class name only, 5 lines); after the fix, 6 passed. Dev gets the same rename in this branch.
- Trusted proxies, **out of this branch:** the new per-IP throttles (`appointment-links` at 30 a minute, `meta-webhook` at 600) use `$request->ip()`. Dev still trusts every proxy (`trustProxies(at: '*')`), so a client can rotate X-Forwarded-For and get past them. Play fixed this with config/trustedproxy.php. It goes to dev as a separate change after the server check confirms which proxies sit in front of the app.

## 11. Phase 2, after approval

1. `git switch -c whatsapp-meta origin/dev` in a separate worktree, so the uncommitted booking-appointment changes in the main tree are not touched.
2. Bring the files in section 2: `git show play:<path> > <path>` for copies, hand ports for the rest, and the new files.
3. Migrations on the test database only, through `php artisan test` (which uses PEST_DB_DATABASE). No `--env=testing migrate`, because in the container that writes to the dev `therapist` database.
4. The scoped WhatsApp tests first, then the full suite twice with `php artisan test --exclude-testsuite=Browser`, recording both counts. They must match.
5. Pint on the changed PHP files only.
6. Boot checks: `php artisan about` and a route list with WHATSAPP_PROVIDER=twilio and with meta (the meta run with dummy META_* values, outside production).
7. Report the file list, test counts and anything that differed from this plan. No commit, push or merge.

## 12. Phase 2 build notes (where the build differs from this plan)

Built in `.worktrees/whatsapp-meta` (branch whatsapp-meta, from origin/dev 7493ae97, no upstream). Nothing committed.

- `TherapistLocationFactory` and the `HasFactory` hunk on TherapistLocation came over from play, unchanged. Two of the WhatsApp tests build locations with it, and dev had no factory. It is test support with no runtime effect. Its docblock mentions booking and was left as is so the later merge is clean. The AppointmentScheduleFactory change on play (`source`, `onlineBooking()`) is booking and stayed out.
- `tests/Pest.php` forces `WHATSAPP_PROVIDER=twilio` and empty `META_WA_ACCESS_TOKEN`, `META_WA_VERIFY_TOKEN` and `META_APP_SECRET` for tests. A developer `.env` with a real token can never reach a test.
- `recordAccepted` is idempotent on the provider id (firstOrCreate), as play's `whatsapp_messages` log was. Recording the same message id twice is a no-op. Rows without an id are still plain inserts.
- The Meta channel logs a failed Graph send with `recordFailedSend` (provider meta, Graph code in error_code). A logging error is reported as `whatsapp.outbound_log_failed`, the same key the Twilio channel uses.
- D2: `OutboundMessage::TEMPLATE_AUTO_REPLY` is excluded in AdminMessagingAnalyticsRepository (series, totals, per-therapist counts, delivery tracking start, legacy cut-over) and in AdminAnalyticsSnapshotRepository. TherapistWhatsAppUsageService reads only `patient.portal_activation_sent` and `reminder.sent` audit rows, so auto replies cannot reach it. Tests cover all three.
- The reminder settings preview: the component takes a `meta` prop, and the settings concern passes `WhatsAppProvider::isMeta()`. settings.css keeps dev's rules and adds Meta-only rules scoped to `.appt-phone__bubble--meta`, so the Twilio preview is unchanged.
- The `/map` and `/contact` page has an inline `<style>` (dev's style-src allows inline styles) and no `@vite`.
- LogRedactor and SystemErrorReporter: not needed. The redaction tests pass without them, so they stayed out.
- `OutboundMessageLoggingTest` (dev) got the class rename, the new interface signatures in its broken-repository stub, and three tests: provider defaults to twilio, Meta statuses move forward only, and a message id longer than 64 characters is stored.
