# Waiting List Dedup Recon - 2026-08-22

## 1. Table/model and schema

Found: waiting-list submissions are stored by `App\Domains\WaitingList\Models\WaitingListEntry` in `waiting_list_entries`.

Evidence:
- Model: `app/Domains/WaitingList/Models/WaitingListEntry.php:9`
- Fillable fields: `full_name`, `phone`, `phone_digits`, `email`, `ip_address` at `app/Domains/WaitingList/Models/WaitingListEntry.php:11-17`
- Initial migration creates `waiting_list_entries` at `database/migrations/2026_08_21_160000_create_waiting_list_entries_table.php:13`
- Later migration adds `phone_digits` at `database/migrations/2026_08_21_170000_add_waiting_list_uniqueness.php:14-16`

Schema from migrations:

| Column | Type | Nullable | Evidence |
| --- | --- | --- | --- |
| `id` | big integer auto-increment primary key | no | `database/migrations/2026_08_21_160000_create_waiting_list_entries_table.php:14` |
| `full_name` | string/varchar(120) | no | `database/migrations/2026_08_21_160000_create_waiting_list_entries_table.php:15` |
| `phone` | string/varchar(30) | no | `database/migrations/2026_08_21_160000_create_waiting_list_entries_table.php:16` |
| `email` | string/varchar(254) | yes | `database/migrations/2026_08_21_160000_create_waiting_list_entries_table.php:17` |
| `ip_address` | string/varchar(45) | yes | `database/migrations/2026_08_21_160000_create_waiting_list_entries_table.php:18` |
| `created_at` | timestamp | yes | `database/migrations/2026_08_21_160000_create_waiting_list_entries_table.php:19` |
| `updated_at` | timestamp | yes | `database/migrations/2026_08_21_160000_create_waiting_list_entries_table.php:19` |
| `phone_digits` | string/varchar(30) | yes | `database/migrations/2026_08_21_170000_add_waiting_list_uniqueness.php:14-16` |

## 2. Network duplicate message source

Found: the exact message `A waiting-list request from this network has already been submitted.` is produced in `JoinWaitingListRequest::withValidator()`.

Evidence:
- `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:92-113`
- Exact message at `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:108-111`

The check runs after normal validation has no errors:

```php
$ip = $this->ip();
if (is_string($ip) && $ip !== '' && WaitingListEntry::query()->where('ip_address', $ip)->exists()) {
    $validator->errors()->add(
        'full_name',
        'A waiting-list request from this network has already been submitted.',
    );
}
```

## 3. Duplicate check basis

Found: the blocking duplicate check is based on the exact request IP address stored in `waiting_list_entries.ip_address`.

Evidence:
- Validation comparison uses `$this->ip()` and `where('ip_address', $ip)` at `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:106-107`
- Controller passes the same request IP into the DTO at `app/Http/Controllers/PublicSite/WaitingListController.php:39-45`
- Repository stores it as `ip_address` at `app/Domains/WaitingList/Repositories/WaitingListEntryRepository.php:18-24`

Not found: no session/cookie duplicate check was found in the waiting-list chain.

Not found: no hashed subnet duplicate check was found in the waiting-list duplicate validation. A hashed IP is used only for throttling, not for persisted duplicate detection.

## 4. Separate `throttle:waiting-list` limiter

Found: yes, the route has a separate `throttle:waiting-list` middleware in addition to the persisted IP duplicate check.

Evidence:
- Route middleware: `routes/web.php:41-42`
- Rate limiter definition: `app/Providers/WaitingListServiceProvider.php:28-49`

Current limit:
- `Limit::perHour(10)` at `app/Providers/WaitingListServiceProvider.php:31`
- Keyed by `waiting-list-attempts:` plus `hash('sha256', (string) $request->ip())` at `app/Providers/WaitingListServiceProvider.php:29-32`
- 429 message comes from `WaitingListController::RATE_LIMIT_MESSAGE`, defined at `app/Http/Controllers/PublicSite/WaitingListController.php:21`

## 5. Phone normalization support

Found: the waiting-list flow currently normalizes phone by removing all non-digits.

Evidence:
- Request validation duplicate check: `$digits = preg_replace('/\D+/', '', $phone) ?? '';` at `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:99-102`
- Controller storage path: `$phoneDigits = preg_replace('/\D+/', '', $validated['phone']) ?? '';` at `app/Http/Controllers/PublicSite/WaitingListController.php:35-36`
- DTO carries `phoneDigits` at `app/Domains/WaitingList/DTOs/JoinWaitingListData.php:9-14`
- Repository persists it as `phone_digits` at `app/Domains/WaitingList/Repositories/WaitingListEntryRepository.php:18-24`

Found: there is an existing patient phone normalization helper with similar digit-only behavior.

Evidence:
- `PatientSearchService::userByNormalizedPhone()` normalizes input at `app/Domains/Patients/Services/PatientSearchService.php:199-201`
- It compares normalized stored phone values at `app/Domains/Patients/Services/PatientSearchService.php:216-220`
- `PatientSearchService::normalizePhone()` returns `preg_replace('/\D+/', '', $phone)` at `app/Domains/Patients/Services/PatientSearchService.php:334-342`
- `PhoneE164Normalizer` reuses `IPatientSearchService::normalizePhone()` and then applies `PhoneNumberRules::stripLebanonTrunkZero('+'.$digits)` at `app/Domains/Patients/Support/PhoneE164Normalizer.php:23-30` and `app/Domains/Patients/Support/PhoneE164Normalizer.php:44-50`

## 6. Unique constraints/indexes on phone or email

Found:
- Raw `phone` has a non-unique index only: `$table->index('phone')` at `database/migrations/2026_08_21_160000_create_waiting_list_entries_table.php:21-22`
- `phone_digits` has a unique constraint: `$table->unique('phone_digits')` at `database/migrations/2026_08_21_170000_add_waiting_list_uniqueness.php:40-42`
- `email` has a partial unique index for non-null values: `CREATE UNIQUE INDEX waiting_list_entries_email_unique ON waiting_list_entries (email) WHERE email IS NOT NULL` at `database/migrations/2026_08_21_170000_add_waiting_list_uniqueness.php:44`
- `ip_address` also has a partial unique index for non-null values: `CREATE UNIQUE INDEX waiting_list_entries_ip_address_unique ON waiting_list_entries (ip_address) WHERE ip_address IS NOT NULL` at `database/migrations/2026_08_21_170000_add_waiting_list_uniqueness.php:45`

Not found: no unique constraint on raw `phone`; uniqueness is on `phone_digits`.

## 7. Country code consistency

Found: backend dedup does not consistently canonicalize country code + local number. It strips non-digits only.

Evidence:
- Validation computes digit-only phone at `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:99-102`
- Controller computes digit-only phone for storage at `app/Http/Controllers/PublicSite/WaitingListController.php:35-36`
- Migration backfill uses the same digit-only logic at `database/migrations/2026_08_21_170000_add_waiting_list_uniqueness.php:18-23`

Result today:
- `+961 45645756` becomes `96145645756`
- `45645756` becomes `45645756`

Those are different `phone_digits` values, so the backend duplicate check can treat them as different phone numbers today.

## Chain Summary

Found:
- Route: `routes/web.php:41-43`
- Controller: `app/Http/Controllers/PublicSite/WaitingListController.php:27-75`
- Request validation and duplicate checks: `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:23-55` and `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:92-113`
- Action: `app/Domains/WaitingList/Actions/JoinWaitingListAction.php:11-20`
- Service: `app/Domains/WaitingList/Services/WaitingListService.php:14-23`
- Repository: `app/Domains/WaitingList/Repositories/WaitingListEntryRepository.php:14-24`
- Model: `app/Domains/WaitingList/Models/WaitingListEntry.php:9-17`
- Migrations: `database/migrations/2026_08_21_160000_create_waiting_list_entries_table.php:13-23` and `database/migrations/2026_08_21_170000_add_waiting_list_uniqueness.php:14-45`
- Rate limiter: `app/Providers/WaitingListServiceProvider.php:28-49`
