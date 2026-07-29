# System Activity Implementation Recon

Date: 2026-07-29

## Scope

- Phase 1 read-only recon only.
- No application behavior changed in this phase.
- Reference source read fully: `docs/najdi/audits/logbull-vs-auditlogs-coverage-recon-2026-07-29.md`.

## Worktree Notes

- Existing uncommitted file observed before starting: `docs/najdi/audits/logbull-vs-auditlogs-coverage-recon-2026-07-29.md`.
- No other tracked modifications were present in `git status --short` at recon start.

## 1. Re-verified Call Sites

The recon doc still matches current code for the four named call sites below.

### `app/Console/Commands/CheckSubscriptionExpiryCommand.php`

- Current log site: [app/Console/Commands/CheckSubscriptionExpiryCommand.php](/home/user/myproject/app/Console/Commands/CheckSubscriptionExpiryCommand.php:85)
- Current lines: `85-88`
- Behavior still matches prior recon:
  - when the resolved notification type is `TYPE_EXPIRED`
  - command may mark the latest plan subscription expired through `ISubscriptionRepository::markExpired(...)`
  - afterward it writes only a `Log::warning(...)` record
- Current logged fields:
  - `therapist_user_id`
  - `plan_id`
- Current gap remains:
  - no paired `audit_logs` write for the business state mutation

### `app/Core/Auth/Services/PasswordRecoveryService.php`

- Phone initiation log site: [app/Core/Auth/Services/PasswordRecoveryService.php](/home/user/myproject/app/Core/Auth/Services/PasswordRecoveryService.php:142)
- Current lines: `142-146`
- Behavior still matches prior recon:
  - after `assertOtpSendAllowed($user)`
  - writes `Log::debug('PasswordReset: reset requested', ...)`
  - fields are `user_id`, masked contact via `LogRedactor::maskContact(...)`, and `ip`
- Current gap remains:
  - no `audit_logs` write on the phone initiation success path

- Email initiation log site: [app/Core/Auth/Services/PasswordRecoveryService.php](/home/user/myproject/app/Core/Auth/Services/PasswordRecoveryService.php:189)
- Current lines: `189-193`
- Behavior still matches prior recon:
  - after `assertOtpSendAllowed($user)`
  - writes the same `Log::debug('PasswordReset: reset requested', ...)`
  - fields are `user_id`, masked contact via `LogRedactor::maskContact(...)`, and `ip`
- Current gap remains:
  - no `audit_logs` write on the email initiation success path

### `app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php`

- Success-path log site: [app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php](/home/user/myproject/app/Core/Auth/Jobs/DispatchPasswordResetOtpJob.php:107)
- Current lines: `107-111`
- Behavior still matches prior recon:
  - after successful WhatsApp or mail dispatch
  - writes `Log::debug('OTP: code generated and dispatched', ...)`
  - fields are `user_id`, masked contact, and `channel`
- Current surrounding context also still matches:
  - failure path at lines `79-100` logs two `error` records
  - failure path already writes `password_recovery.whatsapp_delivery_failed` to `audit_logs` at lines `92-101`
- Current gap remains:
  - no paired `audit_logs` write for the successful OTP send path

### `app/Domains/PatientPortal/Actions/SendPatientCaseReportEmailAction.php`

- Skip-path log site: [app/Domains/PatientPortal/Actions/SendPatientCaseReportEmailAction.php](/home/user/myproject/app/Domains/PatientPortal/Actions/SendPatientCaseReportEmailAction.php:121)
- Current lines: `121-124`
- Behavior still matches prior recon:
  - inside `skip(...)`
  - writes `Log::info('patient.case_report_email_skipped', ...)`
  - fields are `injury_id` and `reason`
- Current duplication remains:
  - same method already writes `audit_logs` entry `patient.case_report_email_skipped` immediately after at line `129`
- This is still the known `info`-level LogBull-reaching call that Phase 2B intends to remove.

## 2. Current `config/logging.php` Wiring For `logbull`

Source: [config/logging.php](/home/user/myproject/config/logging.php:126)

### Channel shape

- `logbull` is still configured as a Laravel `custom` channel.
- `via` class is still `\LogBull\Handlers\LaravelHandler::class`.
- Config keys present on the channel:
  - `project_id`
  - `host`
  - `ui_url`
  - `access_proxy_command`
  - `level`

### Stack/default routing

- `logging.default` remains `stack`.
- `stack.channels` remains `['single', 'logbull']`.
- That means ordinary `Log::debug(...)`, `Log::warning(...)`, `Log::error(...)`, etc. continue to reach LogBull in non-testing environments unless the stack is modified elsewhere.

### Processor / tap status

- No `tap` key is configured on `logbull`.
- No `processors` key is configured on `logbull`.
- No formatter/wrapper/Monolog customization is configured on `logbull`.
- The `logbull` channel is therefore still passed straight to `\LogBull\Handlers\LaravelHandler::class` with no centralized redaction hook.

### Related provider behavior

Source: [app/Providers/LogBullServiceProvider.php](/home/user/myproject/app/Providers/LogBullServiceProvider.php:10)

- `LogBullServiceProvider` removes `logbull` from `stack.channels` only when:
  - `config('app.env') === 'testing'`, or
  - `LOGBULL_PROJECT_ID` is empty
- It does not add any processor, tap, or redaction behavior.

## 3. `LogRedactor` Public Interface

Source: [app/Core/Logging/LogRedactor.php](/home/user/myproject/app/Core/Logging/LogRedactor.php:11)

`LogRedactor` is currently a static helper with the following public methods:

1. `exceptionContext(\Throwable $e, ?string $url, ?int $userId): array`
   - returns structured exception context
   - masks sensitive substrings in exception message and trace
   - includes:
     - `exception_class`
     - `message`
     - `file`
     - `line`
     - `trace`
     - `url`
     - `user_id`

2. `maskSensitiveSubstrings(string $value): string`
   - masks email addresses and phone-like strings inside arbitrary text

3. `slowQueryContext(string $sql, array $bindings, float|int $timeMs): array`
   - normalizes SQL debug payloads to:
     - `sql`
     - `binding_count`
     - `binding_types`
     - `time_ms`

4. `maskContact(?string $value): ?string`
   - masks a contact string based on whether it looks like email or phone
   - returns `null` for empty input and `'***'` for non-contact opaque strings

5. `maskEmail(string $email): string`

6. `maskPhone(string $phone): string`

### Recon conclusion for reuse

- There is no current generic `redactRecord(array $context, string $message)` style method.
- The centralized processor in Phase 2A will need to reuse the existing public methods rather than duplicate redaction rules.
- `maskSensitiveSubstrings(...)` is the current lowest-level reusable text scrubber for free-form strings.
- Existing call sites that already use `exceptionContext(...)` should remain compatible because that method already returns sanitized arrays.

## 4. Existing Filament Admin Page Conventions

### Current pages under `app/Filament/Admin/Pages/`

- `Analytics.php`
- `Billing.php`
- `ContactSubmissions.php`
- `Dashboard.php`
- `ExerciseDetails.php`
- `Exercises.php`
- `Notifications.php`
- `PatientDetail.php`
- `Patients.php`
- `PlanDetails.php`
- `SubscriptionPlans.php`
- `SubscriptionPlansViewMode.php`
- `SystemSettings.php`
- `Templates.php`
- `Therapist/TherapistDetails.php`
- `Therapist/Therapists.php`
- `Storage/StoragePage.php`

### Navigation patterns

Representative sources:

- [app/Filament/Admin/Pages/Billing.php](/home/user/myproject/app/Filament/Admin/Pages/Billing.php:16)
- [app/Filament/Admin/Pages/SystemSettings.php](/home/user/myproject/app/Filament/Admin/Pages/SystemSettings.php:34)
- [app/Filament/Admin/Pages/ContactSubmissions.php](/home/user/myproject/app/Filament/Admin/Pages/ContactSubmissions.php:26)
- [app/Filament/Admin/Navigation/LogsAccess.php](/home/user/myproject/app/Filament/Admin/Navigation/LogsAccess.php:31)

Observed house style:

- Pages set static navigation metadata directly on the page class:
  - `$navigationIcon`
  - `$navigationGroup`
  - `$navigationLabel` where needed
  - `$navigationSort`
  - optional `$slug`
- System-facing admin pages are grouped under navigation group `System`.
- Existing `System` sort positions currently include:
  - `Storage` at `31`
  - external LogBull nav item (`Logs`) at `32`
  - `Notifications` at `33`
  - `Settings` at `34`

### Existing LogBull admin link

- The "Check logs" destination is not a Filament page class.
- It is an external `NavigationItem` produced by `App\Filament\Admin\Navigation\LogsAccess`.
- Label there is currently `Logs`, while the dashboard quick-link text is `Check logs`.
- Both are grouped under `System`, use icon `heroicon-o-document-text`, and sort at `32`.

### Page composition patterns

- Several admin pages use custom Livewire/Filament `Page` classes and Blade views rather than resource tables.
- `Billing` is a lean page class with service-backed computed view data.
- `SystemSettings` is a stateful form page with domain actions/services called from page methods.
- `ContactSubmissions` is the best current example of a read-heavy admin page with:
  - explicit page state for search/filter values
  - pagination via `WithPagination`
  - domain service/repository indirection
  - date-range helpers via a shared concern
  - page methods that reset pagination when filters change

### Existing audit-log UI seam already present

Source: [app/Domains/System_Loggings/Interface/Repositories/IAuditLogRepository.php](/home/user/myproject/app/Domains/System_Loggings/Interface/Repositories/IAuditLogRepository.php:31)

- `IAuditLogRepository` already exposes admin-UI-oriented methods:
  - `listDistinctActions(): array`
  - `paginateForAdminTable(...)`
- Current `paginateForAdminTable(...)` signature accepts:
  - `page`
  - `perPage`
  - `maxPages`
  - `search`
  - `roleFilter`
  - `actionKey`
  - `datePreset`
  - `dateFrom`
  - `dateTo`
- This suggests there may already be repository support for a partial audit-log table implementation, although no admin page currently exists for it under `app/Filament/Admin/Pages/`.

## Implementation-Shaping Findings

- The central LogBull redaction fix belongs at the channel boundary because current wiring still has no processor/tap protection.
- The known `info`-level case-report skip log still exists unchanged and remains the one confirmed Phase 2B removal.
- The four taxonomy-gap sites identified in the earlier recon are still present and still the strongest candidates for paired `audit_logs` writes.
- For the new "System Activity" page, the clearest house-style fit is:
  - `System` navigation group
  - placement adjacent to the external LogBull nav item
  - service/repository-backed read-only page pattern similar in spirit to `ContactSubmissions`
- Navigation ordering likely needs care because sort `32` is already occupied by the external LogBull link. A nearby slot such as `31` or `33` would need to be chosen without hiding either item.

## Stop Gate 1

Phase 1 recon is complete. Per task instructions, stop here and wait for explicit approval before any Phase 2 code changes.

## Phase 2 Findings

### Phase 2A processor shape

- Chosen implementation: separate Monolog-specific classes rather than expanding `LogRedactor`'s public interface.
- `App\Core\Logging\LogBullRedactionProcessor` owns Monolog `LogRecord` redaction for `message` and nested `context`.
- `App\Core\Logging\TapLogBullChannel` is wired through `config/logging.php` as the `logbull` channel tap.
- `LogRedactor` remains the pure utility boundary and is reused through:
  - `maskSensitiveSubstrings(...)`
  - `exceptionContext(...)`

### Phase 2B level scan

- After removing the known `Log::info('patient.case_report_email_skipped', ...)` call, this scan returned no matches:
  - `rg -n "Log::(info|critical|alert|emergency)|Log::channel\('logbull'\)->(info|critical|alert|emergency)|Log::channel\(\"logbull\"\)->(info|critical|alert|emergency)" app`
- No additional `info`, `critical`, `alert`, or `emergency` LogBull-reaching call sites were found in `app/` by that scan.

### Phase 2D repository reuse note

- `IAuditLogRepository::paginateForAdminTable(...)` is flat and supports one exact `actionKey`; it does not support panel/category grouping, actor-id filtering, or entity-type filtering.
- The new System Activity service keeps that existing signature unchanged.
- The service uses `listDistinctActions()` for action/category options and calls `paginateForAdminTable(...)` for the flat filter path.
- For category, actor-id, or entity-type filters that the existing repository method cannot express, the service applies those predicates in its own read-only audit-log query.

## Phase 2E: Human-Readable UI/UX Overhaul

Date: 2026-07-29

### Scope

- User-approved override for this pass: implement all requested System Activity UI/UX changes, update the report, and run targeted tests only.
- No full-suite verification was run in this pass.
- No commit or push was made.

### Data / taxonomy findings

- The page now keeps raw audit identifiers as the stored/filter keys but presents human-readable labels through `App\Domains\System_Loggings\Support\ActivityLabels`.
- Current database action sampling during recon found 22 distinct actions:
  - `admin.broadcast_notification_sent`
  - `appointment.location_type.set`
  - `auth.login.failed`
  - `device.new_login`
  - `device.session_revoked`
  - `exercise.created`
  - `exercise.document_uploaded`
  - `patient.created`
  - `patient.document_uploaded`
  - `patient.identity_field_updated`
  - `patient.portal_activation_resent`
  - `patient.portal_activation_sent`
  - `patient.reports_access_auto_approved`
  - `patient.session_report_viewed`
  - `system.backup_manual_downloaded`
  - `therapist.export_downloaded`
  - `therapist.export_failed`
  - `therapist.export_generated`
  - `therapist.export_requested`
  - `therapist.subscription_assigned`
  - `therapist.subscription_manual_days`
  - `therapist.subscription_subscribed_demo`
- `ActivityLabels` includes explicit labels for the sampled actions plus the broader existing audit taxonomy observed in the LogBull/audit_logs work. Unknown action keys still degrade to `Str::headline(...)` fallback labels instead of leaking raw dot-notation as the primary UI.
- `ActivityDescriptionResolver` adds human-readable sentence templates for known audit actions. Unknown actions use a readable fallback sentence of the form: `{actor} performed {friendly action} on {friendly entity}.`
- Entity labels are normalized for both short taxonomy values such as `injury` and model FQCN values such as `App\Domains\Patients\Models\Patient`.

### UI changes

- The raw `<select>` filter row was replaced with:
  - panel pill filters
  - actor pill filters with a visible subset and count for remaining actors
  - searchable action-type disclosure combobox
  - searchable entity disclosure combobox
  - date preset pills plus the existing custom date-range controls
- The table now uses readable columns:
  - `Time`
  - `Actor`
  - `Activity`
  - `Entity`
  - `Details`
- Primary rows show a sentence such as `Maya Admin (Admin) exported admin analytics as csv.` and a friendly badge such as `Analytics Exported`.
- Raw action keys, raw entity values, entity id, and JSON old/new values remain available in `View details` disclosures for audit/debug needs, but are no longer the main table surface.
- The page CSS remains scoped to `public/css/filament/Admin/Pages/system-activity.css` and does not alter global Filament styling.

### Test changes

- Added `tests/Unit/Domains/System_Loggings/ActivityLabelsTest.php`.
- Added `tests/Unit/Domains/System_Loggings/ActivityDescriptionResolverTest.php`.
- Updated `tests/Feature/Filament/Admin/SystemActivityPageTest.php` to assert:
  - friendly action labels render
  - human-readable descriptions render
  - raw technical details remain available behind details disclosures
  - panel/action/actor/entity filtering still works through the new page methods

### Targeted verification

- Pre-run check: `docker top myproject-app-1` showed only php-fpm processes and no concurrent `artisan` or test process.
- Syntax checks run locally:
  - `php -l app/Domains/System_Loggings/Support/ActivityLabels.php` passed
  - `php -l app/Domains/System_Loggings/Services/ActivityDescriptionResolver.php` passed
  - `php -l app/Domains/System_Loggings/Services/SystemActivityAdminService.php` passed
  - `php -l app/Filament/Admin/Pages/SystemActivity.php` passed
- First targeted Docker test run:
  - Command: `docker exec myproject-app-1 php artisan test tests/Unit/Domains/System_Loggings/ActivityLabelsTest.php tests/Unit/Domains/System_Loggings/ActivityDescriptionResolverTest.php tests/Feature/Filament/Admin/SystemActivityPageTest.php --colors=never`
  - Result: 1 failed, 4 passed
  - Cause: test expectation used `All Patients`; resolver intentionally renders the sentence naturally as `all patients`.
  - Fix: updated only the test expectation to match the human-readable sentence.
- Second targeted Docker test run:
  - Command: `docker exec myproject-app-1 php artisan test tests/Unit/Domains/System_Loggings/ActivityLabelsTest.php tests/Unit/Domains/System_Loggings/ActivityDescriptionResolverTest.php tests/Feature/Filament/Admin/SystemActivityPageTest.php --colors=never`
  - Result: 5 passed, 34 assertions

### Final status

- System Activity UI/UX overhaul is complete relative to the requested scope.
- Targeted verification for the changed code is passing.
- Full-suite verification was intentionally not run in this pass per the user's latest instruction.
