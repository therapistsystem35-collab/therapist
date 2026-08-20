# WhatsApp Reminder Kill-Switch Recon

Date: 2026-08-21

Scope: Phase 1 read-only recon for a global testing-mode toggle that disables WhatsApp reminder sends only.

## 1. Existing `plans_purchase_enabled` Pattern

### Database

- Base singleton table: `database/migrations/2026_05_10_193000_create_admin_settings_table.php`
  - Creates `admin_settings` with `id`, `maintenance_mode`, `payment_reminder`, `expiry_reminders`, timestamps.
- Plans toggle migration: `database/migrations/2026_08_12_000001_add_plans_purchase_enabled_to_admin_settings_table.php`
  - Adds `plans_purchase_enabled` as `boolean`, `default(true)`, `after('maintenance_mode')`.
  - Down migration drops the column.
- Seeder/default source: `app/Domains/Settings/Support/AdminSettingDefaults.php`
  - `plans_purchase_enabled => true`.
  - Used by `database/seeders/AdminSettingSeeder.php` and by the settings service when auto-creating row `id = 1`.

### Model

- Model: `app/Domains/Settings/Models/AdminSetting.php`
  - `$table = 'admin_settings'`.
  - `$fillable` includes `plans_purchase_enabled`.
  - `casts()` casts `plans_purchase_enabled` to `boolean`.

### Service/Action/DTO

- Interface: `app/Domains/Settings/Interface/Services/IAdminSettingService.php`
  - Declares `getOrCreate()`, `isPlansPurchaseEnabled()`, `updateGeneral()`, `updateNotifications()`, `updateActivationLimits()`.
- Service: `app/Domains/Settings/Services/AdminSettingService.php`
  - `getOrCreate()` delegates to repository with `AdminSettingDefaults::defaults()`.
  - `isPlansPurchaseEnabled()` returns `(bool) $this->getOrCreate()->plans_purchase_enabled`.
  - `updateGeneral()` applies the DTO values via `applyUpdateWithAudit()`.
  - `applyUpdateWithAudit()` computes field diffs, persists through repository, and logs `settings.updated` through `IAuditLogService`.
- DTO: `app/Domains/Settings/DTO/UpdateGeneralSettingsDTO.php`
  - Constructor has `maintenanceMode` and `plansPurchaseEnabled`.
  - `fromArray()` defaults `plans_purchase_enabled` to `true`.
  - `toArray()` returns `maintenance_mode` and `plans_purchase_enabled`.
- Action: `app/Domains/Settings/Actions/UpdateGeneralSettingsAction.php`
  - Thin wrapper around `IAdminSettingService::updateGeneral()`.

### Purchase Check

- Page: `app/Filament/Physio/Pages/Subscription.php`
  - Injects `IAdminSettingService` in `boot()`.
  - Exposes `getPlansPurchaseEnabledProperty()`, returning `$this->adminSettingService->isPlansPurchaseEnabled()`.
  - This is the Livewire computed property used by the Physio subscription UI to decide whether purchase flow is available.

### Tests

- `tests/Feature/Filament/Admin/SystemSettingsPageTest.php`
  - Verifies defaults on first mount.
  - Verifies `saveGeneral` persists `plans_purchase_enabled`.
  - Verifies invalid non-boolean values are rejected.
- `tests/Unit/Domains/Settings/Actions/UpdateGeneralSettingsActionTest.php`
  - Verifies DB persistence.
  - Verifies row auto-creation.
  - Verifies `settings.updated` audit diff for `plans_purchase_enabled`.
- `tests/Feature/Filament/Physio/SubscriptionPageTest.php` and `tests/Feature/Filament/Physio/SubscriptionSubscribeFlowTest.php`
  - Cover disabled plan purchase behavior from the Physio side.

## 2. Admin Settings Page Wiring

### Livewire/Filament Component

- Component: `app/Filament/Admin/Pages/SystemSettings.php`
- Route/slug: admin panel page slug is `settings`; backing URL is `admin-dashboard/settings`.
- View: `resources/views/filament/admin/pages/settings.blade.php`.

### General Settings State

- Public property:
  - `public array $formGeneral = ['maintenance_mode' => false, 'plans_purchase_enabled' => true];`
- `mount(IAdminSettingService $service)`:
  - Calls `$service->getOrCreate()`.
  - Authorizes `update`.
  - Populates `formGeneral.maintenance_mode` and `formGeneral.plans_purchase_enabled` from the singleton row.
- Validation attributes:
  - `formGeneral.plans_purchase_enabled => plans purchasing`.
- Save method:
  - `saveGeneral(UpdateGeneralSettingsAction $action, IAdminSettingService $service)`.
  - Authorizes against the singleton row.
  - Validates only `generalValidationRules()`.
  - Executes `UpdateGeneralSettingsDTO::fromArray($this->formGeneral)`.
  - Shows `General settings` success notification.
- Validation:
  - `generalValidationRules()` contains:
    - `formGeneral.maintenance_mode => ['boolean']`
    - `formGeneral.plans_purchase_enabled => ['boolean']`

### Blade Toggle

- File: `resources/views/filament/admin/pages/settings.blade.php`
- General Settings form:
  - `x-on:submit.prevent="requestSettingsSave('saveGeneral', 'General Settings', $el)"`
  - One shared General Settings `Save` button for the card.
- Plans toggle:
  - Label text: `Plans purchasing`.
  - Input id: `plans-purchase-enabled`.
  - Binding: `wire:model.live="formGeneral.plans_purchase_enabled"`.
  - Toggle text: `Enable`.

Conclusion for Phase 2 UI: the new toggle should be added to `formGeneral`, `mount()`, validation attributes, `generalValidationRules()`, `UpdateGeneralSettingsDTO`, and the same General Settings form/view. It should share the existing General Settings Save button unless Najdi decides otherwise.

## 3. Reminder Template Dispatch Call Sites

### A. `theralink_appointment_reminder`

- Template SID source:
  - Config key: `services.twilio.whatsapp_appointment_reminder_template`.
  - Env key: `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID`.
  - Expected SID: `HXfea8bae2f376b88e6c789c5d7b207e7a`.
- Template resolver:
  - `app/Domains/Appointments/Services/AppointmentReminderTemplateResolver.php`.
  - Clinic location maps to template name `theralink_appointment_reminder`.
- Send implementation:
  - Service: `app/Domains/Appointments/Services/AppointmentReminderService.php`.
  - Method: `send(int $appointmentId, string $jobId, int $attempt)`.
  - Sends through injected `IMessageChannel` using `MessageData(contentSid: $template->contentSid)`.
  - Logs `reminder.sent` through `IAuditLogService` after successful `markSentIfCurrent()`.
- Job/action wrapper:
  - Job: `app/Domains/Appointments/Jobs/SendAppointmentReminderJob.php`.
  - Action: `app/Domains/Appointments/Actions/SendAppointmentReminderAction.php`.
  - Job calls action; action calls `IAppointmentReminderService::send()`.
- Trigger:
  - `AppointmentReminderService::arm()` dispatches `SendAppointmentReminderJob` delayed to 24 hours before appointment start.
  - `AppointmentService` arms/re-arms reminders on appointment create, start-time change, confirm, restore, and revert-to-scheduled.
- Business logic location:
  - Existing business logic is in service layer (`AppointmentReminderService`), not inline in the job.
  - This is a clean Phase 2 insertion point for appointment reminder sends.

### B. `theralink_appointment_reminder_private`

- Template SID source:
  - Config key: `services.twilio.whatsapp_appointment_reminder_private_template`.
  - Env key: `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID`.
  - Expected SID: `HX9d4f143b8247ede750a24492396b45ab`.
- Template resolver:
  - `app/Domains/Appointments/Services/AppointmentReminderTemplateResolver.php`.
  - Private location maps to template name `theralink_appointment_reminder_private`.
- Send implementation:
  - Same service/action/job path as clinic appointment reminders:
    - `AppointmentReminderService::send()`
    - `SendAppointmentReminderAction`
    - `SendAppointmentReminderJob`
- Trigger:
  - Same delayed job arming path as clinic appointment reminders.
- Business logic location:
  - Existing business logic is in `AppointmentReminderService`.
  - Same single appointment reminder insertion point covers both clinic and private templates.

### C. `theralink_subscription_expiry`

- Template SID source:
  - Config key: `services.twilio.whatsapp_subscription_expiry_template`.
  - Env key: `TWILIO_WHATSAPP_SUBSCRIPTION_EXPIRY_TEMPLATE_SID`.
  - Expected SID: `HX3714384b3731ffa26888e4694293d62a`.
- Scheduler:
  - `routes/console.php`
  - `Schedule::command('theralink:send-subscription-expiry-whatsapp')->hourly()->name('send-subscription-expiry-whatsapp')->withoutOverlapping()->onOneServer();`
- Command:
  - `app/Console/Commands/SendSubscriptionExpiryWhatsAppCommand.php`.
  - Creates `subscription_expiry_whatsapp_deliveries` records for therapist profiles expiring in less than 24 hours and tomorrow.
  - Checks existing `AdminSetting::query()->find(1)` and skips if `expiry_reminders` is disabled.
  - Checks blocked therapists, subscription lockout, and automation feature access.
  - Dispatches `SendSubscriptionExpiryWhatsAppJob`.
- Job:
  - `app/Domains/Subscriptions/Jobs/SendSubscriptionExpiryWhatsAppJob.php`.
  - Claims queued delivery, validates it is still due, resolves phone/name, then sends through injected `IMessageChannel`.
  - Uses `MessageData(contentSid: trim((string) config('services.twilio.whatsapp_subscription_expiry_template')))`.
  - Marks status sent/skipped/failed in `subscription_expiry_whatsapp_deliveries`.
  - Logs `therapist.subscription_expiry_whatsapp_sent` through `IAuditLogService`.
- Business logic location:
  - This flow currently has business logic inline in the console command and queued job.
  - There is no dedicated subscription expiry WhatsApp service/action equivalent to `AppointmentReminderService`.
  - Phase 2 should add or use a service/action-layer choke point before the actual send, per project rule. The command/job should remain orchestration only if refactored.

## 4. Shared Choke Point Check

There is no existing shared reminder-only dispatch choke point for all three templates.

What exists:

- Low-level shared channel:
  - `app/Domains/Automation/Channels/WhatsAppChannel.php` implements `IMessageChannel`.
  - It sends any WhatsApp `MessageData` with a `contentSid`.
  - This channel is shared by reminder sends and auth/activation/login sends.
- Appointment reminder choke point:
  - `AppointmentReminderService::send()` covers both appointment reminder templates.
- Subscription expiry WhatsApp path:
  - `SendSubscriptionExpiryWhatsAppJob::sendIfStillDue()` sends directly via `IMessageChannel`.

Important conclusion: do not put the kill-switch in `WhatsAppChannel`. That would place reminder policy in a generic transport layer shared by OTP/auth/login-ready/activation flows. The safer Phase 2 shape is:

- Add the settings flag using the same settings pattern as `plans_purchase_enabled`.
- Add a service-level method such as `IAdminSettingService::areWhatsAppRemindersEnabled()` or a dedicated reminder policy service.
- Check appointment reminders inside `AppointmentReminderService::send()`.
- Check subscription expiry WhatsApp in a new/extracted service/action used by `SendSubscriptionExpiryWhatsAppJob`, or otherwise move that send decision into a service/action before calling `IMessageChannel`.

## 5. Auth / OTP / Activation Paths To Leave Untouched

These paths share `IMessageChannel` but do not use the reminder-specific template resolver or subscription expiry job.

- OTP / secure session style password reset OTP:
  - `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php`.
  - Uses config key `services.twilio.whatsapp_otp_template`.
  - Sends `MessageData(contentSid: config('services.twilio.whatsapp_otp_template'))`.
- Login-ready:
  - `app/Core/Auth/Actions/SendLoginReadyMessageAction.php`.
  - Uses config key `services.twilio.whatsapp_login_ready_template`.
  - Sends `MessageData(contentSid: config('services.twilio.whatsapp_login_ready_template'))`.
- Therapist activation:
  - `app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php`.
  - Uses `ActivationWhatsAppVariables::activationTemplateSid()`.
  - That resolves `services.twilio.whatsapp_activation_template`.
- Patient portal activation:
  - `app/Domains/Automation/Services/NotificationDispatcher.php`.
  - `sendActivationMessage()` uses `ActivationWhatsAppVariables::activationTemplateSid()`.
  - Used by patient activation flow through `SendPatientActivationMessageAction` / patient portal listeners/actions.
- Account lockout notification:
  - `app/Core/Auth/Jobs/DispatchAccountLockoutNotificationJob.php`.
  - Uses config key `services.twilio.whatsapp_account_locked_template`.

Turnstile-protected auth flows are controller/middleware/request-layer auth flows and are separate from the reminder template dispatch paths. The new reminder flag should not be referenced there.

## 6. Phase 2 Notes / Ambiguities For Najdi Approval

- UI save behavior: the existing pattern implies the new `WhatsApp Reminders` toggle should live under `Plans purchasing` and share the General Settings card Save button.
- Logging skipped sends:
  - Appointment reminders already use `IAuditLogService` for reminder lifecycle events, so an audit action such as `reminder.skipped_whatsapp_reminders_disabled` would fit.
  - Subscription expiry WhatsApp currently logs sent via `IAuditLogService` but failures through LogBull. A skipped-by-kill-switch event could be audit logged if the target user/profile is loaded, or standard/logbull logged if the skip happens before resolving a target. This should be decided during Phase 2.
- Existing `expiry_reminders` disables in-app and WhatsApp subscription expiry flows, but the requested flag is narrower: only WhatsApp reminder sends. Phase 2 should not change `expiry_reminders` semantics.
- The subscription expiry WhatsApp implementation currently violates the desired "business logic in Service/Action layer" shape more than appointment reminders do. A small extraction will likely be needed before adding the kill-switch there.

## 7. Recommended Phase 2 Touch Points

Settings pattern:

- Migration adding `admin_settings.whatsapp_reminders_enabled` boolean default true.
- `AdminSetting` fillable/cast.
- `AdminSettingDefaults`.
- `IAdminSettingService` and `AdminSettingService`.
- `UpdateGeneralSettingsDTO`.
- `SystemSettings` component `formGeneral`, mount, validation attributes, rules.
- `resources/views/filament/admin/pages/settings.blade.php`.
- Existing settings tests.

Reminder gating:

- Appointment:
  - `AppointmentReminderService::send()` before resolving/sending template.
- Subscription:
  - Extract service/action around `SendSubscriptionExpiryWhatsAppJob::sendIfStillDue()` send decision, then check the flag in that service/action before `IMessageChannel::send()`.

Tests:

- Appointment reminder tests can extend `tests/Feature/Domains/Appointments/AppointmentReminderTest.php`.
- Subscription expiry WhatsApp tests can extend `tests/Feature/Console/SendSubscriptionExpiryWhatsAppCommandTest.php`.
- Auth unaffected tests can reuse existing fake `IMessageChannel` style from auth/activation tests and explicitly assert OTP/login-ready/activation still send when the new flag is false.

STOP: Phase 1 recon complete. No implementation has been performed.
