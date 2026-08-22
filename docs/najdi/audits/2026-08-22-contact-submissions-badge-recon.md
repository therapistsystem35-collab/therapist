# Contact Submissions Unread Badge Recon - 2026-08-22

## Scope

Phase 1 recon only. No implementation changes made.

## Located Contact Submission Domain Files

| Concern | Current file | Notes |
| --- | --- | --- |
| Model | `app/Domains/Contact/Models/ContactSubmission.php` | Fillable includes `phone_digits`, `enquiry_type`, `submitted_at`; casts currently include `enquiry_type` and immutable `submitted_at`. No `viewed_at` field/cast/scope yet. |
| Create migration | `database/migrations/2026_07_19_000001_create_contact_submissions_table.php` | Creates `contact_submissions` with name/email/phone/subject/message/ip/user_agent/timestamps and `created_at` index. |
| Details migration | `database/migrations/2026_07_22_000003_add_submission_details_to_contact_submissions_table.php` | Adds nullable `enquiry_type` and nullable `submitted_at`, plus `submitted_at` index. |
| Waiting-list consolidation migration | `database/migrations/2026_08_22_190000_consolidate_waiting_list_into_contact_submissions.php` | Uncommitted/current worktree file. Adds `phone_digits`, backfills waiting-list rows, and creates partial unique index for waiting-list phone digits. |
| Repository interface | `app/Domains/Contact/Repositories/Contracts/IContactSubmissionRepository.php` | Existing naming is `IContactSubmissionRepository`, not `ContactSubmissionRepositoryInterface`. |
| Repository implementation | `app/Domains/Contact/Repositories/ContactSubmissionRepository.php` | Existing class is `ContactSubmissionRepository`, not `EloquentContactSubmissionRepository`. Uses direct Eloquent in repository only. |
| Public submit service interface | `app/Domains/Contact/Services/Contracts/IContactSubmissionService.php` | Existing naming is `IContactSubmissionService`, not `ContactSubmissionServiceInterface`. Currently only `submit()`. |
| Public submit service implementation | `app/Domains/Contact/Services/ContactSubmissionService.php` | Delegates creation to repository, then mail side effect for non-waiting-list submissions. |
| Admin service interface | `app/Domains/Contact/Services/Contracts/IContactSubmissionAdminService.php` | Admin listing/details API: `buildFilter`, `paginate`, `listAll`, `findPresented`, `find`. |
| Admin service implementation | `app/Domains/Contact/Services/ContactSubmissionAdminService.php` | Delegates to repository and maps records through `ContactSubmissionRowPresenter`. |

## Filament Surface

I did not find a `ContactSubmissionResource` or a `ViewContactSubmission` page.

The equivalent current admin UI is a custom Filament page:

- `app/Filament/Admin/Pages/ContactSubmissions.php`
- Blade view: `resources/views/filament/admin/pages/contact-submissions.blade.php`
- Details modal partial: `resources/views/filament/admin/pages/partials/view-contact-submission-modal.blade.php`

Important current flow:

- `ContactSubmissions` extends `Filament\Pages\Page`.
- Navigation settings live on the page class: icon/group/label/title/sort.
- The page injects `IContactSubmissionAdminService` and `DeleteContactSubmissionAction` in `boot()`.
- The row action button calls `wire:click="viewDetails({{ $submission['id'] }})"`.
- `viewDetails(int $submissionId)` currently:
  - fetches the model via `$this->contactSubmissionService->find($submissionId)`,
  - aborts if missing,
  - authorizes `view`,
  - loads presented modal data via `findPresented`,
  - opens the modal.

Phase 2 should therefore mark a submission viewed in `viewDetails()` after authorization and before/around `findPresented()`, not in a nonexistent `mount()` on a `ViewRecord` page.

## Naming/Binding Conventions

Current Contact domain conventions:

- Interfaces are prefixed with `I`: `IContactSubmissionRepository`, `IContactSubmissionService`, `IContactSubmissionAdminService`.
- Implementations are concrete domain names: `ContactSubmissionRepository`, `ContactSubmissionService`, `ContactSubmissionAdminService`.
- `ContactServiceProvider` already binds all three:
  - `IContactSubmissionRepository::class => ContactSubmissionRepository::class`
  - `IContactSubmissionAdminService::class => ContactSubmissionAdminService::class`
  - `IContactSubmissionService::class => ContactSubmissionService::class`

Phase 2 should use these existing names unless Najdi wants a broader naming refactor. No new provider binding should be needed if methods are added to the existing interfaces/implementations.

## Notifications Badge Pattern

There are two relevant badge mechanisms.

1. Filament navigation badge API:
   - `BaseNotificationsPage::getNavigationBadge()` currently returns `null`.
   - `BaseNotificationsPage::getNavigationBadgeColor()` returns `'danger'`.
   - Existing tests assert `Notifications::getNavigationBadge()` is `null` in some flows.

2. Custom sidebar Livewire badge:
   - `resources/views/filament/shared/laralcn/sidebar-nav-groups.blade.php` detects notification nav items by URL path.
   - For notification items only, it renders `App\Livewire\NotificationBadge`.
   - `NotificationBadge` injects `INotificationService` in `mount()` / `refresh()`.
   - It sets `$count = $notificationService->unreadCount((int) $user->id)`.
   - Notification detail/read actions dispatch `refresh-sidebar` from `BaseNotificationsPage`, and `NotificationBadge` listens via `#[On('refresh-sidebar')]`.

Domain count pattern:

- `INotificationService::unreadCount(int $userId): int`
- `NotificationService::unreadCount()` delegates to `INotificationRepository::unreadCountForUsers(...)`.
- `NotificationRepository::unreadCountForUsers()` uses `Notification::query()->...->unread()->count()`.
- `NotificationRepository::markAsReadForUsers()` updates `read_at = now()` and `status = read`.

Implication for Contact Submissions:

- Adding `ContactSubmissions::getNavigationBadge(): ?string` with `app(IContactSubmissionService::class)->getUnviewedCount() ?: null` matches the requested Filament API pattern and the existing service-resolution style used on notification pages.
- Because this app's current custom LaralCN sidebar only special-cases notification URLs with a Livewire badge, confirm visually/test-wise in Phase 2 whether Filament's static navigation badge is rendered on the active admin sidebar for `ContactSubmissions`. If not, a sidebar partial update or reusable badge component may be required, but that would be outside the files currently listed in scope.

## Phase 2 Fit/Adjustment Notes

- The requested "No new Action" direction is consistent with the current threshold: notification read/view state is handled as repository/service pass-through, not an Action.
- The requested DDD rule is compatible with the current Contact page: `viewDetails()` already calls the service rather than querying inline.
- Since there is no `ContactSubmissionResource`, Phase 2 should add static badge methods to `app/Filament/Admin/Pages/ContactSubmissions.php`.
- Since there is no `ViewContactSubmission` page, Phase 2 should call mark-as-viewed from `ContactSubmissions::viewDetails()` after `$this->authorize('view', $submission)`.
- Prefer adding count/view methods to the admin service (`IContactSubmissionAdminService`) rather than the public contact submission service, because the badge and modal view are admin UI concerns and the page already depends on the admin service. If Najdi wants to follow the task text literally, adding them to `IContactSubmissionService` will require importing/resolving the public service in the admin page solely for viewed-state operations.

## Worktree Note

The worktree already has uncommitted changes in in-scope files before this recon:

- `app/Domains/Contact/Models/ContactSubmission.php`
- `app/Domains/Contact/Repositories/ContactSubmissionRepository.php`
- `app/Domains/Contact/Services/ContactSubmissionService.php`
- `database/migrations/2026_08_22_190000_consolidate_waiting_list_into_contact_submissions.php` is untracked

Treat these as existing user/Najdi work in Phase 2; do not revert.

## Stop Gate

Stop here for Najdi review before Phase 2 implementation.
