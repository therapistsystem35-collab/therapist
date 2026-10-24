# Application overview

TheraLink is one Laravel 12 application. The signed-in product is four Filament v4 panels plus a locale-prefixed public site. Panels do not use Filament’s built-in sidebar (`navigation(false)`); each panel paints a LaralCN shell from `resources/views/filament/{admin,physio,patient}/laralcn/shell-open.blade.php`, and that shell reads Filament’s discovered navigation items.

Roles are `App\Domains\Users\Enums\UserRole`: `admin`, `therapist`, `patient`. There is no permission package. Access is role middleware plus Policies.

## Panels

| Panel | ID | URL prefix | Who may enter | Accent |
|---|---|---|---|---|
| Admin | `admin` | `/admin-dashboard` | `EnsureUserIsAdmin` | `#3E6AB3` |
| Physio | `physio` | `/physio-dashboard` | `EnsureUserIsPhysioTherapist` (active physical therapist) | `#1A6B9E` |
| Patient | `patient` | `/patient-dashboard` | `EnsureUserIsPatient` | `#0EA5E9` |
| Public | `public` | `/home` | No pages registered. Marketing routes live in `routes/web.php`, not this panel. | — |

Providers: `app/Providers/Filament/*PanelProvider.php`.

Login is Fortify at `/login`, not a Filament login page (`login(false)` on admin and physio; patient sets `login(null)`). After a successful login, `App\Core\Auth\Responses\LoginResponse` sends:

| Condition | Destination |
|---|---|
| Active admin | `/admin-dashboard` |
| Active therapist, subscription usable | `/physio-dashboard` |
| Active therapist, hard lockout | `/physio-dashboard/subscription` |
| Active patient | `/patient-dashboard` |
| Inactive, unknown role, or therapist who is not a physical therapist | Logged out, `/login`, “Your account does not have access to this application.” |

Inactive patients who hit the patient panel are logged out with “Your account is inactive. Please contact your therapist.” Suspended accounts at login see “Your account is suspended. Contact your administrator.” Maintenance mode and the device cap can also block login. See [authentication](features/authentication.md).

## Physio subscription lock

`TherapistSubscriptionGuard` treats a plan as hard-locked after expiry plus a 3-day grace (`POST_EXPIRY_GRACE_DAYS`). While locked, middleware redirects to `/physio-dashboard/subscription` except logout, subscription, settings, and the referral-gift and expiry-notice Livewire components. Pages using `RequiresActiveTherapistSubscription` hide their nav item and deny `canAccess()`. `Settings` overrides `accessibleWhenSubscriptionLocked()` to stay reachable. `Subscription` does not use that trait and stays reachable for any active physio.

## Navigation

Items come from each Page’s `$navigationGroup`, `$navigationLabel` / `$title`, and `$navigationSort`. Hidden routes set `shouldRegisterNavigation` false (or an equivalent method). Empty `$slug` uses Filament’s kebab-case class name. Confirmed list paths include `/admin-dashboard/therapists` and `/admin-dashboard/patients`. Detail pages usually take an encrypted query or path id.

### Admin groups (all collapsed)

| Group | Items (sort) |
|---|---|
| (none) | Dashboard (1) → `/admin-dashboard` |
| People | Admins (9), Therapists (10), Patients (11), Leads (12) |
| Library | Templates (12), Exercises (13), Library import (14) |
| Content | Blog Posts (10), Blog Categories (11) |
| Business | Analytics (5), AI Usage (6), AI Brief Limits (7), Subscription Plans (20), Billing (21), Whish Pay (22), Company Expenses (23) |
| System | Errors (31), Storage (31), Contact Submissions (32), System Activity (33), Notifications (34), Settings (35), Seeds (36) |

Hidden admin routes: therapist details, patient detail, exercise details, plan details, subscription plan view mode.

### Physio groups

| Group | Items (sort) |
|---|---|
| Clinical | Dashboard (10), Patients (15), Appointments (20), Exercises (40), Templates (50) |
| Business | Analytics (60), My Income (70), Subscription (80) |
| Account | Notifications (910), Settings (920) |

The user menu adds **Account Settings** (`Settings` with `section=account`) and **Sign out**. Patient record pages (profile, case, session, documents, history) are not in the sidebar.

### Patient nav

Home (`Reports`, path `/`), Profile (`/profile`), Notifications (`/notifications`). Case and therapist URLs are hidden from the nav but keep Home highlighted.

## Identifiers in URLs

- Physio patient, case, and session query params use `EncryptedId` (`patient_id`, `case_id`, `session_id`).
- Patient portal path params use `EncryptedId` (`/therapist/{id}`, `/case/{id}`, PDF routes).
- Admin therapist details use Laravel `encrypt()` on the therapist profile id (`therapist_id`), not `EncryptedId`.
- Admin patient detail uses `EncryptedId` on `?patient=`.
- Admin exercise details and plan details use a plain integer query (`exercise_id`, `plan_id`).
- Blog resources use the model id in the path.

An encrypted id is not authorization. Pages still call Policies and tenant guards (`patients.therapist_id`, `injuries.therapist_id`).

## Domain layout

Business rules live under `app/Domains/*` (patients, injuries, sessions, exercises, finance, subscriptions, and others) and `app/Core/*` (auth, agent briefs). Filament pages validate, authorize, build a DTO, and call an Action or Service. Cross-domain work is expected to go through events or a documented orchestrator.

## Authenticated downloads (not pages)

Registered inside each panel provider’s `authenticatedRoutes()`:

- Admin: analytics, patients, and contact-submission exports; admin and therapist export downloads.
- Physio: analytics PDF/XLSX, unbooked patients, patient record, case report, income statement, appointment day/week/month PDFs, export download.
- Patient: inline and attachment PDFs for a case or session (`throttle:pdf-exports`).

JSON islands outside the panel prefix (`routes/web.php`): `GET /physio-api/exercises` and `GET /admin-api/exercises` (and session-usage), gated by the matching role middleware.
