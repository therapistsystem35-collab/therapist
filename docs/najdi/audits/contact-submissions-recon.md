# Contact Submissions Persistence and Admin Page — Phase 1 Recon

Date: 2026-07-22  
Scope: read-only application recon; this report is the only file added in Phase 1.

## Executive summary

The public contact form currently validates and normalizes the request, passes it through honeypot/session-token/rate-limit protection, builds a `ContactSubmissionData` DTO, and synchronously sends `ContactFormReceived` through Laravel Mail. Nothing calls the existing repository, so no database record is created.

Persistence is not yet a safe one-line service change. `ContactSubmissionRepository::create()` is implemented, but:

- `IContactSubmissionRepository` is not bound to the concrete repository in `ContactServiceProvider`.
- The repository reads `$data->ipAddress` and `$data->userAgent`, but those properties do not exist on `ContactSubmissionData`; calling the repository as written would fail.
- The DTO contains `enquiryType` and `submittedAt`, but the table has no `enquiry_type` or `submitted_at` columns and the repository does not persist either value.

The contact form does **not** currently use Cloudflare Turnstile. This is intentional in the checked-in behavior: the contact feature test explicitly asserts that the page contains no Turnstile widget, response field, or script. Authentication flows retain Turnstile. The contact POST is nevertheless protected before controller/service execution by CSRF, `ProtectContactForm`, and the named contact rate limiter.

For the admin UI, the closest convention is a discovered Filament `Page` backed by Livewire state plus repository/service-side filtering and pagination, rendered as a custom Blade table. The project does not generally use Filament's `Tables\Table` builder for these examples. A new page placed under `app/Filament/Admin/Pages` will be auto-discovered; its static navigation metadata controls placement in the custom sidebar.

## 1. Current contact form flow

### Located components

| Layer | Current class/file | State |
| --- | --- | --- |
| Controller | `app/Http/Controllers/PublicSite/ContactController.php` | Builds the DTO, calls the action, owns success/failure redirects and contact-specific failure logging. |
| Request | `app/Http/Requests/PublicSite/ContactSubmissionRequest.php` | Authorizes, normalizes, and validates all user-visible fields. |
| DTO | `app/Domains/Contact/DTOs/ContactSubmissionData.php` | Carries name, email, phone, enquiry type, subject, message, and `submittedAt`; carries no IP/user agent. |
| Action | `app/Domains/Contact/Actions/SubmitContactFormAction.php` | Thin pass-through to `IContactSubmissionService::submit()`. |
| Service contract | `app/Domains/Contact/Services/Contracts/IContactSubmissionService.php` | Declares `submit(ContactSubmissionData): void`. |
| Service | `app/Domains/Contact/Services/ContactSubmissionService.php` | Mail-only implementation. |
| Mailable | `app/Domains/Contact/Mail/ContactFormReceived.php` | Builds sender/reply-to/subject and HTML/text content from the DTO. |
| Repository contract | `app/Domains/Contact/Repositories/Contracts/IContactSubmissionRepository.php` | Declares `create(ContactSubmissionData): ContactSubmission`. |
| Repository | `app/Domains/Contact/Repositories/ContactSubmissionRepository.php` | Has a concrete `create()` implementation, but is currently unusable with the current DTO (details below). |
| Model | `app/Domains/Contact/Models/ContactSubmission.php` | Fillable fields match the existing table fields except timestamps, which Eloquent manages. No custom casts. |
| Provider | `app/Providers/ContactServiceProvider.php` | Binds only the service contract; registers the named rate limiter. |
| Migration | `database/migrations/2026_07_19_000001_create_contact_submissions_table.php` | Creates the current table and `created_at` index. |
| Protection | `app/Http/Middleware/ProtectContactForm.php` and `app/Domains/Contact/Support/ContactFormProtection.php` | Honeypot plus signed, session-bound, age-checked, one-use token. |

### Exact successful request sequence

1. `GET /contact` calls `ContactController::show()`.
2. `ContactPageData::make()` issues a signed `_contact_token`, stores the nonce hash and issuance time in the session, and supplies the hidden token and honeypot field to `resources/views/public/contact.blade.php`.
3. `POST /contact` enters the `web` middleware group (including session and CSRF handling).
4. Route middleware runs `ProtectContactForm`, then `throttle:contact` as declared in `routes/web.php`.
5. `ProtectContactForm` rejects a non-empty/non-string `website` honeypot or a failed `_contact_token` check with a neutral 303 redirect. It does not call the controller.
6. The `contact` rate limiter permits at most 5 submissions per normalized-email hash per hour and 20 per IP hash per day. A limited request receives a 429 response and does not call the controller.
7. Laravel resolves `ContactSubmissionRequest`; its `prepareForValidation()` normalizes the fields and its rules validate them before `ContactController::store()` executes.
8. The controller creates `ContactSubmissionData`. It currently passes no IP address or user agent.
9. `SubmitContactFormAction::execute()` delegates directly to `IContactSubmissionService::submit()`.
10. `ContactSubmissionService::submit()` calls `Mail::to(config('contact.to_email'))->send(new ContactFormReceived($data))`. This is the class that initiates the synchronous configured-mailer/Mailtrap delivery; `ContactFormReceived` is the mailable that defines the message.
11. On success, the controller redirects with `contact_success`. Any `Throwable` escaping the action is currently treated as a mail-delivery failure, logged as `contact.mail_delivery_failed` with only `exception_type` and `mailer`, and shown to the user as a send failure.

The persistence insertion point is `ContactSubmissionService::submit()`, before the existing `Mail::to(...)->send(...)` call. The action and controller do not need business-logic restructuring merely to perform both effects. They **will** need failure semantics adjusted so that a mail exception after a successful save is handled inside the service and does not reach the controller's generic failure branch.

### Database schema: migration and live PostgreSQL table

The migration is applied, and `php artisan db:table contact_submissions` reports the following live schema:

| Column | PostgreSQL type | Null/default/index |
| --- | --- | --- |
| `id` | `bigint` (`int8`) | Primary key, auto-increment sequence, non-null |
| `name` | `character varying(255)` | Non-null |
| `email` | `character varying(255)` | Non-null |
| `phone` | `character varying(255)` | Nullable |
| `subject` | `character varying(255)` | Non-null |
| `message` | `text` | Non-null |
| `ip_address` | `character varying(255)` | Nullable |
| `user_agent` | `character varying(255)` | Nullable |
| `created_at` | `timestamp(0) without time zone` | Nullable, indexed with a btree |
| `updated_at` | `timestamp(0) without time zone` | Nullable |

There is no `enquiry_type` column and no `submitted_at` column. If Phase 2 does not add those columns, the admin's “submitted at” value must mean `created_at`; the DTO's explicit `submittedAt` and enquiry type would remain unpersisted. That would make the saved record incomplete relative to the emailed submission, so schema alignment should be decided as part of Phase 2 rather than silently discarding those values.

### Spam controls and ordering before persistence

`ProtectContactForm` has all three requested controls:

- Honeypot: `website` must be an empty string (or null-equivalent accepted by the check); any non-empty or non-string value is neutrally discarded.
- Minimum/maximum age: the token must be at least 2 seconds and no more than 7,200 seconds old.
- Session binding and replay protection: a random 48-character nonce is HMAC-signed with the application key, only its SHA-256 hash and issuance time are held in the issuing session, tokens are consumed before the age result is returned, and at most six active tokens are retained.

These checks, the contact throttle, and request validation all execute before the action/service, so persistence added in the service would not save requests rejected by those layers. The existing honeypot test already proves a blocked submission sends no mail and stores no row under the present mail-only flow.

Cloudflare Turnstile is **not in this contact flow**:

- `resources/views/public/contact.blade.php` has no Turnstile widget or scripts.
- `ContactSubmissionRequest`, `ProtectContactForm`, and `ContactController` do not invoke `VerifyTurnstileTokenAction`.
- `tests/Feature/Contact/ContactFormTest.php` explicitly asserts “contains no Turnstile widget, field, or script on the contact page” and separately verifies that auth pages retain it.

Therefore it is not accurate to say Turnstile currently runs before contact persistence. Adding Turnstile to Contact would be a separate behavior/security change beyond simply wiring the existing flow and would require explicit approval.

### Logging and `LogRedactor`

There is no contact-specific call to `LogRedactor` around form fields. Instead, the current caught mail-failure log deliberately omits all submitted fields and the exception message, recording only exception class and mailer. The test asserts that the email and private message do not appear in the log context. Global uncaught-exception reporting does apply `LogRedactor`, but that is not the path used by the controller's caught exception.

This is already safe for the current logging surface. In Phase 2, any new email-failure log context must continue to omit free text or pass any potentially sensitive exception/message content through `LogRedactor`. This logging concern does not imply UI redaction.

## 2. Repository/service gap

### What exists

`IContactSubmissionRepository::create()` is declared, and `ContactSubmissionRepository::create()` calls `ContactSubmission::create()` with name, email, phone, subject, message, IP address, and user agent. It is not a stub.

`ContactSubmissionService`, however, has no constructor dependencies and never calls the repository. `ContactServiceProvider` binds `IContactSubmissionService` to `ContactSubmissionService`, and the provider itself is registered in `bootstrap/providers.php`.

### What is missing or inconsistent

1. No service-to-repository call exists.
2. No `IContactSubmissionRepository` to `ContactSubmissionRepository` container binding exists.
3. The repository accesses `$data->ipAddress` and `$data->userAgent`, neither of which is declared by the readonly DTO. The repository would error when invoked as written.
4. The controller does not capture/request-map IP or user agent into the DTO.
5. The DTO's `enquiryType` and `submittedAt` are ignored by the repository, and the table has no matching columns.
6. The controller catches every service exception as `contact.mail_delivery_failed`; this cannot distinguish persistence failure (real submit failure) from email failure after a successful save (submission is on record and should still be presented as successful).

The layering itself is sound and does not need a broad redesign: controller -> action -> service -> repository/model plus mail is already the right shape. Phase 2 needs focused alignment of the DTO/schema/repository binding and failure boundary, not movement of business logic into the controller or Filament page.

Recommended Phase 2 ordering remains persistence first, then mail. The service should allow persistence exceptions to propagate, but catch/log the subsequent mail exception without rethrowing it to the controller. That preserves the row, reports success truthfully, and creates an operational signal for investigation/resend. This recommendation introduces no contact audit event; recon found no current contact-submission use of `IAuditLogService` or `AuditLog`.

## 3. Admin panel conventions

### Page/table architecture

The relevant Admin panel is configured by `app/Providers/Filament/AdminPanelProvider.php`:

- Admin pages in `app/Filament/Admin/Pages` are auto-discovered.
- The panel uses custom Blade/LaralCN shell/navigation even though Filament's stock navigation rendering is disabled with `navigation(false)`.
- Page classes still extend `Filament\Pages\Page` and declare static navigation icon/group/label/sort metadata.
- Tables in the cited examples are custom Blade tables driven by Livewire Page/components and DDD repository/service queries; they are not Filament `Tables\Table` definitions.

Specific precedents:

- Admin Billing: `Billing` is a discovered Page and embeds `AdminPaymentsTable`, a standalone Livewire component. It uses a debounced server-side search plus status/plan/order filters through `IAdminBillingService`. The currently rendered payments component calls `listAll()` and is **not paginated**, although `paginateAll()` already exists in its service/repository.
- Therapist quota limits: `TherapistQuotaLimitsTable` is a standalone Livewire component using `WithPagination`, a fixed page size of 10, and `IQuotaLimitRepository::paginateForTherapist()`. Its Blade view renders paginator links. This is a good pagination precedent but has no search.
- Therapist subscription history: combines both patterns: debounced search/filter state, resets the current page when filters change, calls a paginated repository method, recovers from an out-of-range page, formats rows outside the view, and renders Laravel paginator links.
- Admin Patients: a discovered Page uses `WithPagination`; search/filter state is applied by the Page, the service/repository performs SQL-side name/email/phone matching, the repository returns a `LengthAwarePaginator`, and the Blade view renders the project's numbered pagination component. Search is case-insensitive for email (`LOWER(...) LIKE LOWER(?)`). This is the clearest precedent for the requested server-side name/email search.

For Contact Submissions, the closest consistent implementation is therefore a discovered, read-only Admin Page with Livewire search/pagination state, backed by new repository/service listing methods. A small dedicated table Livewire component embedded in that page would also match Billing/subscription-history conventions. Either way, queries and search predicates belong in the Contact repository/service, not the Page or Blade template. A bounded page size (10 or 20, matching nearby conventions), reset-on-search, newest-first ordering, and server-side case-insensitive name/email matching are consistent with the existing UI.

### Read-only and delete behavior

There is no general rule that every Admin table offers deletion. Billing and history/quota tables are read-oriented and do not expose row deletion. Contact Submissions should therefore be list/search/view-only for this task. Adding delete would introduce retention and audit-policy decisions and is not “trivially expected” from the nearest conventions.

### Free-text display precedent

No Admin Filament view calls `LogRedactor`; its use is confined to logging/audit payload protection. Existing Admin subscription/validity history presents notes as escaped Blade text, truncates them in a row formatter, and exposes the full value in a `title` attribute when truncated. Other Admin detail/modal views also show stored notes directly.

Thus, the contact message should remain fully available to an authorized Admin UI. It may be truncated in the table for layout, with an explicit expandable/view affordance for the full escaped text. It should **not** be passed through `LogRedactor`. Blade escaped output (`{{ ... }}`) must be retained. For a potentially 5,000-character message, an explicit expansion/detail affordance is preferable to putting the entire message in a `title` attribute, even though the latter is the precedent for much shorter notes.

### Navigation registration

The Admin provider declares four navigation groups: `People`, `Library`, `Business`, and `System`. Auto-discovered Page metadata creates the Filament navigation item; `resources/views/filament/admin/laralcn/shell-open.blade.php` reads `Filament::getNavigation()`, and `resources/views/filament/shared/laralcn/sidebar-nav-groups.blade.php` renders those items in the custom sidebar. The same navigation collection feeds the panel page-search index.

No manual provider registration is needed for an ordinary internal Page. The new Page should declare its icon, label, group, and sort value. `System` is the best fit among the current groups for an operational inbox unless product direction prefers a new Support/Communication group; adding a new group would require updating `AdminPanelProvider`. Recon recommends `System` to avoid unnecessary navigation restructuring.

## Phase 2 implications / approval boundary

If approved, Phase 2 should remain focused but must do more than add one service call:

1. Align the DTO, schema, and repository for metadata and the explicit submission timestamp. At minimum, capture IP/user agent correctly; decide whether to add `enquiry_type` and `submitted_at` columns or explicitly use `created_at` as submitted time. Preserving `enquiry_type` is recommended because it is part of the same submitted/email payload.
2. Bind `IContactSubmissionRepository` in `ContactServiceProvider`.
3. Inject the repository into `ContactSubmissionService`; persist first.
4. Catch only the post-persistence mail failure at the service boundary, log it without PHI/free text, and return normally so the controller shows success.
5. Let persistence failures propagate to the existing controller failure path, while renaming/generalizing its log key/message semantics if needed so it no longer falsely labels all failures as mail delivery failures.
6. Add repository/service methods for newest-first, case-insensitive name/email search and bounded pagination.
7. Add the discovered read-only Admin Page/table and navigation metadata.
8. Add only the five scoped behaviors requested and run only the scoped Contact tests in Docker.

No application code or tests were changed or run during Phase 1. No audit logging exists for contact submissions today, so none should be introduced without a separate decision.
