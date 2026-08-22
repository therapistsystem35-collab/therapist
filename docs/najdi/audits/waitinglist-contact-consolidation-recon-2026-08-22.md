# Waiting List -> Contact Submissions Consolidation Recon

Date: 2026-08-22

Scope: read-only recon of the waiting-list submission flow, contact-submissions flow, and the admin settings pattern used by `whatsapp_reminders_enabled`.

## 1. `contact_submissions` phone column and current schema

Found: `contact_submissions` already has a nullable `phone` column.

Migration schema:

| Column | Type | Evidence |
| --- | --- | --- |
| `id` | big integer primary key | `database/migrations/2026_07_19_000001_create_contact_submissions_table.php:14` |
| `name` | string | `database/migrations/2026_07_19_000001_create_contact_submissions_table.php:15` |
| `email` | string | `database/migrations/2026_07_19_000001_create_contact_submissions_table.php:16` |
| `phone` | nullable string | `database/migrations/2026_07_19_000001_create_contact_submissions_table.php:17` |
| `subject` | string | `database/migrations/2026_07_19_000001_create_contact_submissions_table.php:18` |
| `message` | text | `database/migrations/2026_07_19_000001_create_contact_submissions_table.php:19` |
| `ip_address` | nullable string | `database/migrations/2026_07_19_000001_create_contact_submissions_table.php:20` |
| `user_agent` | nullable string | `database/migrations/2026_07_19_000001_create_contact_submissions_table.php:21` |
| `created_at`, `updated_at` | nullable timestamps | `database/migrations/2026_07_19_000001_create_contact_submissions_table.php:22` |
| `enquiry_type` | nullable string | `database/migrations/2026_07_22_000003_add_submission_details_to_contact_submissions_table.php:14` |
| `submitted_at` | nullable timestamp | `database/migrations/2026_07_22_000003_add_submission_details_to_contact_submissions_table.php:15` |

Live Docker schema check confirms `phone|character varying(255)|nullable=yes`, and confirms `contact_submissions` currently has no phone-normalized column. The model fillable list includes `name`, `email`, `phone`, `enquiry_type`, `subject`, `message`, `ip_address`, `user_agent`, and `submitted_at` at `app/Domains/Contact/Models/ContactSubmission.php:12-21`.

Waiting-list entries need `full_name` + `phone` + optional `email`; contact submissions can hold those as `name`, `phone`, `email`, but the current contact DTO requires `subject` and `message` too (`app/Domains/Contact/DTOs/ContactSubmissionData.php:12-21`).

## 2. Current `ContactEnquiryType` cases and storage

Found: `ContactEnquiryType` is a string-backed enum (`app/Domains/Contact/Enums/ContactEnquiryType.php:7`), stored in the nullable string column `contact_submissions.enquiry_type` (`database/migrations/2026_07_22_000003_add_submission_details_to_contact_submissions_table.php:14`) and cast by the model (`app/Domains/Contact/Models/ContactSubmission.php:24-29`).

Current cases:

| Case | Stored value | Label evidence |
| --- | --- | --- |
| `RequestAccess` | `request_access` | `app/Domains/Contact/Enums/ContactEnquiryType.php:9`, `app/Domains/Contact/Enums/ContactEnquiryType.php:20` |
| `PlansAndPricing` | `plans_and_pricing` | `app/Domains/Contact/Enums/ContactEnquiryType.php:10`, `app/Domains/Contact/Enums/ContactEnquiryType.php:21` |
| `AccountHelp` | `account_help` | `app/Domains/Contact/Enums/ContactEnquiryType.php:11`, `app/Domains/Contact/Enums/ContactEnquiryType.php:22` |
| `ProductQuestion` | `product_question` | `app/Domains/Contact/Enums/ContactEnquiryType.php:12`, `app/Domains/Contact/Enums/ContactEnquiryType.php:23` |
| `PrivacyOrSecurity` | `privacy_or_security` | `app/Domains/Contact/Enums/ContactEnquiryType.php:13`, `app/Domains/Contact/Enums/ContactEnquiryType.php:24` |
| `Feedback` | `feedback` | `app/Domains/Contact/Enums/ContactEnquiryType.php:14`, `app/Domains/Contact/Enums/ContactEnquiryType.php:25` |
| `Other` | `other` | `app/Domains/Contact/Enums/ContactEnquiryType.php:15`, `app/Domains/Contact/Enums/ContactEnquiryType.php:26` |

Not found: no existing `waiting_list` / `waiting list` enum case.

## 3. Unique constraints in `contact_submissions`

Not found: there is no unique constraint on `contact_submissions` phone, email, enquiry type, or any other non-primary field.

Evidence: the create migration only adds `created_at` index (`database/migrations/2026_07_19_000001_create_contact_submissions_table.php:24`), and the follow-up migration only adds `submitted_at` index (`database/migrations/2026_07_22_000003_add_submission_details_to_contact_submissions_table.php:17`). A live Docker schema check showed only these indexes: `contact_submissions_pkey` unique on `id`, `contact_submissions_created_at_index`, and `contact_submissions_submitted_at_index`.

Current behavior: two general contact enquiries can submit the same phone/email at the database level.

## 4. Contact submission DTO/Action/Service/Repository signatures

Found exact chain:

| Layer | Signature / required data | Evidence |
| --- | --- | --- |
| DTO | `ContactSubmissionData::__construct(string $name, string $email, ?string $phone, ContactEnquiryType $enquiryType, string $subject, string $message, CarbonImmutable $submittedAt, ?string $ipAddress = null, ?string $userAgent = null)` | `app/Domains/Contact/DTOs/ContactSubmissionData.php:10-22` |
| Action | `SubmitContactFormAction::execute(ContactSubmissionData $data): void` | `app/Domains/Contact/Actions/SubmitContactFormAction.php:10-19` |
| Service interface | `IContactSubmissionService::submit(ContactSubmissionData $data): void` | `app/Domains/Contact/Services/Contracts/IContactSubmissionService.php:9-11` |
| Service | `ContactSubmissionService::submit(ContactSubmissionData $data): void`; creates through repository and sends `ContactFormReceived` mail | `app/Domains/Contact/Services/ContactSubmissionService.php:15-35` |
| Repository interface | `IContactSubmissionRepository::create(ContactSubmissionData $data): ContactSubmission` plus `paginate`, `listAll`, `find`, `delete` | `app/Domains/Contact/Repositories/Contracts/IContactSubmissionRepository.php:13-28` |
| Repository | `ContactSubmissionRepository::create(ContactSubmissionData $data): ContactSubmission` writes all DTO fields | `app/Domains/Contact/Repositories/ContactSubmissionRepository.php:18-30` |

A new call site would need to pass at least `name`, `email`, `phone`, `enquiryType`, `subject`, `message`, `submittedAt`, and optionally `ipAddress`/`userAgent`.

## 5. `AdminSetting` schema and `whatsapp_reminders_enabled` pattern

Found: the actual field is `whatsapp_reminders_enabled`, not `whatsapp_enabled`.

Current `admin_settings` schema:

| Column | Type/default | Evidence |
| --- | --- | --- |
| `id` | id | `database/migrations/2026_05_10_193000_create_admin_settings_table.php:14` |
| `maintenance_mode` | boolean default false | `database/migrations/2026_05_10_193000_create_admin_settings_table.php:15` |
| `payment_reminder` | boolean default true | `database/migrations/2026_05_10_193000_create_admin_settings_table.php:16` |
| `expiry_reminders` | boolean default true | `database/migrations/2026_05_10_193000_create_admin_settings_table.php:17` |
| `created_at`, `updated_at` | timestamps | `database/migrations/2026_05_10_193000_create_admin_settings_table.php:18` |
| `plans_purchase_enabled` | boolean default true | `database/migrations/2026_08_12_000001_add_plans_purchase_enabled_to_admin_settings_table.php:13-14` |
| `activation_sends_per_therapist_per_hour` | unsigned integer default 30 | `database/migrations/2026_08_15_000001_add_activation_send_limits_to_admin_settings_table.php:13-15` |
| `activation_sends_per_patient_per_15min` | unsigned integer default 3 | `database/migrations/2026_08_15_000001_add_activation_send_limits_to_admin_settings_table.php:14-15` |
| `whatsapp_reminders_enabled` | boolean default true | `database/migrations/2026_08_20_130000_add_whatsapp_reminders_enabled_to_admin_settings_table.php:13-15` |

Model/settings definition:

- Fillable: `maintenance_mode`, `plans_purchase_enabled`, `whatsapp_reminders_enabled`, `payment_reminder`, `expiry_reminders`, activation limits at `app/Domains/Settings/Models/AdminSetting.php:16-24`.
- Casts: booleans for `maintenance_mode`, `plans_purchase_enabled`, `whatsapp_reminders_enabled`, `payment_reminder`, `expiry_reminders`; integers for activation limits at `app/Domains/Settings/Models/AdminSetting.php:26-36`.
- Defaults include `whatsapp_reminders_enabled => true` at `app/Domains/Settings/Support/AdminSettingDefaults.php:18-25`.
- General settings DTO carries `whatsappRemindersEnabled`, reads `whatsapp_reminders_enabled`, and writes it back at `app/Domains/Settings/DTO/UpdateGeneralSettingsDTO.php:9-36`.
- Service read accessor is `areWhatsAppRemindersEnabled(): bool` at `app/Domains/Settings/Services/AdminSettingService.php:33-36`; interface exposes it at `app/Domains/Settings/Interface/Services/IAdminSettingService.php:16-19`.
- General Settings Livewire state includes `whatsapp_reminders_enabled` default true at `app/Filament/Admin/Pages/SystemSettings.php:63-68`, loads it from the row at `app/Filament/Admin/Pages/SystemSettings.php:100-104`, validates it as boolean at `app/Filament/Admin/Pages/SystemSettings.php:332-338`, and saves it through `UpdateGeneralSettingsDTO::fromArray($this->formGeneral)` at `app/Filament/Admin/Pages/SystemSettings.php:170-183`.
- General Settings Blade checkbox is at `resources/views/filament/admin/pages/settings.blade.php:130-137`.

Runtime read sites of the setting accessor:

- `app/Core/Auth/Actions/SendLoginReadyMessageAction.php:32`
- `app/Domains/PatientPortal/Actions/SendPatientActivationAction.php:45`
- `app/Domains/Automation/Actions/SendPatientActivationMessageAction.php:23`
- `app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php:36`
- `app/Domains/Automation/Services/NotificationDispatcher.php:42`
- `app/Domains/Appointments/Services/AppointmentReminderService.php:200`
- `app/Domains/Subscriptions/Services/SubscriptionExpiryWhatsAppSenderService.php:72`

Not found: no direct runtime reads of a field named `whatsapp_enabled`.

## 6. Waiting-list trigger/modal location in home

Found: `resources/views/public/home.blade.php` contains a single waiting-list include guarded by `@if ($showWaitingList ?? false)` at `resources/views/public/home.blade.php:394-396`.

The card and Alpine/JS modal markup are self-contained in `resources/views/public/partials/waiting-list-section.blade.php`:

- Section root and modal state data attributes: `resources/views/public/partials/waiting-list-section.blade.php:11-18`.
- Public trigger/card heading "Physiotherapist? Join the TheraLink waiting list": `resources/views/public/partials/waiting-list-section.blade.php:20-48`.
- Modal shell/dialog: `resources/views/public/partials/waiting-list-section.blade.php:50-90`.
- Feedback area: `resources/views/public/partials/waiting-list-section.blade.php:91-104`.
- POST form to `route('waiting-list.store')`: `resources/views/public/partials/waiting-list-section.blade.php:106-118`.
- Form fields full name, phone, email: `resources/views/public/partials/waiting-list-section.blade.php:120-180`.

Current visibility source: `HomeController` passes `showWaitingList => WaitingListVisibility::isOpen()` at `app/Http/Controllers/PublicSite/HomeController.php:16-19`. `WaitingListVisibility::isOpen()` currently uses `config('waiting_list.hide_from', '2026-09-01')` and compares the current app-timezone date to that hide-from date at `app/Domains/WaitingList/Support/WaitingListVisibility.php:11-20`.

## 7. Current `waiting_list_entries` row count

Found via read-only Docker query inside the app container:

`docker exec myproject-app-1 php artisan tinker --execute='echo "waiting_list_entries=".DB::table("waiting_list_entries")->count().PHP_EOL; echo "contact_submissions=".DB::table("contact_submissions")->count().PHP_EOL;'`

Result:

- `waiting_list_entries=4`
- `contact_submissions=0`

This does not confirm the 3 visible in the admin screenshot as the full set for the currently connected database/container; the read-only count found 4 rows.

Current waiting-list table schema from migrations:

| Column | Type | Evidence |
| --- | --- | --- |
| `id` | id | `database/migrations/2026_08_21_160000_create_waiting_list_entries_table.php:14` |
| `full_name` | string(120) | `database/migrations/2026_08_21_160000_create_waiting_list_entries_table.php:15` |
| `phone` | string(30) | `database/migrations/2026_08_21_160000_create_waiting_list_entries_table.php:16` |
| `email` | nullable string(254) | `database/migrations/2026_08_21_160000_create_waiting_list_entries_table.php:17` |
| `ip_address` | nullable string(45) | `database/migrations/2026_08_21_160000_create_waiting_list_entries_table.php:18` |
| `created_at`, `updated_at` | nullable timestamps | `database/migrations/2026_08_21_160000_create_waiting_list_entries_table.php:19` |
| `phone_digits` | nullable string(30) | `database/migrations/2026_08_21_170000_add_waiting_list_uniqueness.php:14-16` |

Current live indexes include unique `phone_digits`, unique `email`, non-unique `ip_address`, index `phone`, index `created_at`, and primary key. The original IP unique index was created at `database/migrations/2026_08_21_170000_add_waiting_list_uniqueness.php:44-45` and later replaced with a non-unique IP index at `database/migrations/2026_08_22_180000_remove_waiting_list_ip_uniqueness.php:33-34`.

## 8. Contact Submissions admin enquiry-type filter/display support

Found: the admin page already supports filtering by enquiry type.

Evidence:

- `ContactSubmissions::$enquiryType = 'all'` at `app/Filament/Admin/Pages/ContactSubmissions.php:52`.
- Updates accept any valid `ContactEnquiryType` enum value or reset to `all` at `app/Filament/Admin/Pages/ContactSubmissions.php:85-88`.
- Options come from `ContactEnquiryType::options()` at `app/Filament/Admin/Pages/ContactSubmissions.php:201-205`; enum options are built from all enum cases at `app/Domains/Contact/Enums/ContactEnquiryType.php:33-42`.
- Export URL includes `enquiry_type` when it is a valid enum at `app/Filament/Admin/Pages/ContactSubmissions.php:207-215`.
- Current filter passes `enquiryType` into `buildFilter()` at `app/Filament/Admin/Pages/ContactSubmissions.php:254-262`.
- Admin service turns the string into `ContactEnquiryType::tryFrom($enquiryType)` at `app/Domains/Contact/Services/ContactSubmissionAdminService.php:24-39`.
- Repository applies `where('enquiry_type', $filters->enquiryType->value)` at `app/Domains/Contact/Repositories/ContactSubmissionRepository.php:89-91`.
- Blade renders a select using `$this->enquiryTypeOptions` at `resources/views/filament/admin/pages/contact-submissions.blade.php:41-48`.
- Rows display enquiry labels/badges at `resources/views/filament/admin/pages/contact-submissions.blade.php:132-136`; detail modal also shows enquiry type at `resources/views/filament/admin/pages/partials/view-contact-submission-modal.blade.php:15-19`.

Not found: an existing waiting-list filter option, because it would need a `ContactEnquiryType` enum case first.

