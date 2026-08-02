# Notification Sender Label Recon

Date: 2026-08-01

## Scope

Phase 1 read-only recon for replacing the notification list sender label `Admin User` with a system label for auto-generated notifications, without hiding real user attribution for admin-authored notifications.

## List Row Sender Rendering

The notification list row is rendered by:

- `resources/views/filament/shared/pages/partials/notification-item.blade.php`

Current sender label logic:

```php
$fromLabel = $notification->fromUser?->fullName()
    ?: $notification->displayTypeLabel();
```

The row then renders:

```blade
<span class="notif-item__from" title="{{ $fromLabel }}">{{ $fromLabel }}</span>
```

References:

- `resources/views/filament/shared/pages/partials/notification-item.blade.php:7`
- `resources/views/filament/shared/pages/partials/notification-item.blade.php:71`
- `app/Domains/Notifications/Models/Notification.php:54` (`fromUser()` relation)

Detail modal status:

- The current detail modal no longer shows a `From` line.
- Prior recon confirmed the removed detail-modal `From` line used the same relation: `$notification->fromUser->fullName()`.
- Do not reintroduce the modal `From` line unless Phase 2 scope is changed.

References:

- `resources/views/filament/shared/pages/partials/notification-detail-modal.blade.php`
- `docs/najdi/audits/task-notification-modal-ux-recon.md`

## Actual "System" Sender Record

There is no dedicated service-account user model or seeded `TheraLink System` row. Multiple `systemUserId()` helpers resolve the sender as the first admin user:

```php
User::query()
    ->where('role', UserRole::Admin->value)
    ->value('id');
```

Clinical Case Opened/Closed uses that helper in:

- `app/Domains/Injuries/Services/InjuryService.php:279`
- `app/Domains/Injuries/Services/InjuryService.php:301`
- `app/Domains/Injuries/Services/InjuryService.php:330`

The canonical seeded first admin is:

- `admin@example.com`
- `first_name = Admin`
- `last_name = User`
- full name renders as `Admin User`

Seeder references:

- `database/seeders/AdminAccountSeeder.php:24`
- `database/seeders/AdminAccountSeeder.php:28`
- `database/seeders/AdminAccountSeeder.php:29`
- `database/seeders/FullDemoDatasetSeeder.php:180`

Local Docker DB read-only sample on 2026-08-01:

```text
1|Admin|User|admin@example.com|admin
2|Operations|Admin|admin2@example.com|admin
3|Support|Admin|admin3@example.com|admin
```

Recent local notification rows confirm the issue:

```text
21|case_opened|New Case Opened|from=1|Admin User <admin@example.com>
18|case_closed|Case Closed|from=1|Admin User <admin@example.com>
17|case_closed|Case Closed|from=1|Admin User <admin@example.com>
16|case_closed|Case Closed|from=1|Admin User <admin@example.com>
```

## Other Helpers Using The Same First-Admin Sender Pattern

The first-admin-as-system pattern appears in these notification-producing paths:

- `app/Domains/Injuries/Services/InjuryService.php` — Case Opened / Case Closed.
- `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php` — patient-created / portal-related clinical notifications.
- `app/Domains/Patients/Actions/Patient/CreatePatientAction.php` — patient-created clinical notification.
- `app/Domains/Patients/Services/PatientService.php` — patient inactivity.
- `app/Domains/PatientPortal/Services/PatientPortalService.php` — reports access requested.
- `app/Domains/Storage/Services/StorageService.php` — storage threshold notifications.
- `app/Domains/Therapists/Listeners/SendTherapistActivationMessageListener.php` — therapist activation message failed.
- `app/Domains/Therapists/Services/TherapistService.php` — account status / post-commit notifications.
- `app/Domains/Therapists/Services/PatientLimitNotificationService.php` — patient limit reached.
- `app/Domains/Exports/Jobs/GenerateTherapistExportJob.php` — export ready/failed, with fallback to requester if no admin exists.

These paths pass a real admin id into `from_user_id`, but for auto-generated events the id is acting as a required foreign-key placeholder, not meaningful human attribution.

## Other UI Surfaces Affected If The Real Row Is Renamed

Renaming the actual `admin@example.com` row from `Admin User` to `TheraLink` or similar would affect more than notification list rows.

Confirmed UI surfaces that render user full names:

- Notification list sender column: `notification-item.blade.php` renders `fromUser?->fullName()`.
- System Activity actor filter and actor table column: `SystemActivityAdminService::formatActor()` renders `fullName()` plus role, e.g. `Admin User (Admin)`.
- System Activity descriptions: `SystemActivityAdminService::present()` passes that formatted actor into `ActivityDescriptionResolver::describe()`.
- Admin broadcast user search/select suggestions: `NotificationService::searchBroadcastUsers()` and `findBroadcastSelectableUser()` render `User::fullName()`.
- Standard authenticated user menu / Filament identity surfaces render the logged-in admin's `fullName()` through `User::getFilamentName()` and shared user menu components.

References:

- `app/Domains/System_Loggings/Services/SystemActivityAdminService.php:291`
- `app/Domains/System_Loggings/Services/SystemActivityAdminService.php:335`
- `resources/views/filament/admin/pages/system-activity.blade.php:224`
- `app/Domains/Notifications/Services/NotificationService.php:130`
- `app/Domains/Notifications/Services/NotificationService.php:166`
- `app/Domains/Users/Models/User.php:262`
- `app/Domains/Users/Models/User.php:265`
- `resources/views/components/desktop-user-menu.blade.php`

Conclusion: Option A is not safe as a narrow UX fix. It mutates a real login/admin account and would alter unrelated actor/user identity displays.

## Existing Type Signals

`Notification::displayCategory()` treats these as System:

- literal `security`
- anything in `SystemNotificationType`

Clinical notifications are resolved by `ClinicalNotificationType`, but `displayCategory()` returns `Activity` for them today.

References:

- `app/Domains/Notifications/Models/Notification.php:108`
- `app/Domains/Notifications/Models/Notification.php:115`
- `app/Domains/Notifications/Models/Notification.php:129`
- `app/Domains/Notifications/Enums/Clinical/ClinicalNotificationType.php`
- `app/Domains/Notifications/Enums/System/SystemNotificationType.php`

Important nuance:

- `SystemNotificationType` alone is not enough to decide "show TheraLink".
- `SystemNotificationType::AdminBroadcast` is admin-authored and must keep showing the real admin sender.
- `SystemNotificationType::REFERRAL_GIFT_GRANTED` is also created with the real admin id (`GrantReferralGiftToTherapistAction`) and may reasonably keep real admin attribution.
- Manual/grace/add-on subscription notifications may also carry a real admin id from the command/action path.
- Clinical types such as `case_opened`, `case_closed`, `patient_created`, `patient_inactivity`, and `reports_access_requested` generally use first-admin-as-system helpers in current service code.

Admin broadcast references:

- `app/Domains/Notifications/Jobs/BroadcastNotificationsJob.php:49`
- `app/Domains/Notifications/Jobs/BroadcastNotificationsJob.php:52`
- `tests/Unit/Domains/Notifications/BroadcastNotificationTest.php:183`

Referral gift reference:

- `app/Domains/Subscriptions/Actions/GrantReferralGiftToTherapistAction.php:41`
- `app/Domains/Subscriptions/Actions/GrantReferralGiftToTherapistAction.php:43`
- `tests/Feature/Subscriptions/ReferralGiftFlowTest.php:108`

## Recommendation

Choose Option B.

Add a display-time helper on `Notification`, e.g. `displaySenderName()`, and use it in the list row only. Recommended label: `TheraLink` unless product wording prefers `TheraLink System`.

Recommended behavior:

- Return `TheraLink` for clinical/system-generated notification types where `from_user_id` is a first-admin placeholder.
- Return the real `fromUser->fullName()` for human-attributed notifications.
- Explicitly preserve real sender for `SystemNotificationType::AdminBroadcast`.
- Consider preserving real sender for `SystemNotificationType::REFERRAL_GIFT_GRANTED` and other manual admin-grant/billing notifications if product wants human attribution there.
- Keep fallback to `displayTypeLabel()` if there is no `fromUser`.

Suggested helper shape:

```php
public function displaySenderName(): string
{
    if ($this->shouldDisplaySystemSender()) {
        return 'TheraLink';
    }

    return $this->fromUser?->fullName() ?: $this->displayTypeLabel();
}
```

Avoid Option A because it would rename a real seeded/login admin account and affect System Activity actors, user menus, admin broadcast recipient search, and any other surface rendering that user's real name.

## Phase 3 Test Targets

Focused tests likely to touch this surface:

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app php artisan test tests/Feature/Notifications/NotificationsPageTest.php --colors=never
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app php artisan test tests/Feature/Filament/Admin/NotificationDetailModalTest.php tests/Feature/Filament/Physio/NotificationDetailModalTest.php --colors=never
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app php artisan test tests/Unit/Domains/Notifications/BroadcastNotificationTest.php tests/Feature/Subscriptions/ReferralGiftFlowTest.php --colors=never
```

Suggested new/updated assertions:

- Case Opened/Closed row with `from_user_id` set to first admin displays `TheraLink`, not `Admin User`.
- Admin broadcast row displays the real admin's name.
- If preserving referral gift human attribution, referral gift row displays the real admin's name.
- Detail modal remains unchanged and does not reintroduce a `From` line.

## Stop Gate

Phase 1 recon is complete. Stop here and wait for approval before Phase 2 implementation.
