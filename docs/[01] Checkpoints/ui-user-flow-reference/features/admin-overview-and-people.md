# Admin overview and people

Admin panel `/admin-dashboard`. Auth: `EnsureUserIsAdmin` (+ Filament session middleware). People nav group for directories; Dashboard has no group. EncryptedId is used for admin patient detail (`?patient=`); therapist details use Laravel `encrypt()` on `therapist_id`.

### Feature: Admin dashboard

#### Purpose

Control-center KPIs: therapists, patients, presence, subscriptions, revenue, storage, WhatsApp 24h, attention cards, recent activity, and quick links.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard` (slug empty → panel root) |
| Nav | **Dashboard**, sort 1, no group, icon `heroicon-o-squares-2x2` |
| Gate | `mount()` / `resolveOnlineAccounts()` → `abort_unless(…->isAdmin(), 403)` |

#### UI structure

Header **Admin Dashboard**. Eight key-metric cards; **Needs attention**; **Recent activity**; **Quick actions** (Review therapists · View billing · System errors · System activity · Open settings). **Online accounts** side sheet via Alpine `x-teleport` (not Pattern A).

#### User operations

##### View users online

- **Entry:** **View** on Users online card.
- **Steps:** Opens sheet → `$wire.resolveOnlineAccounts(ids)`.
- **Processing:** `AdminUserRepository::listOnlineAccountsByIds`.
- **Results:** Name/role table; empty “No admins or therapists connected”; loading “Loading…”.
- **Restrictions:** Admin only.

No create/edit/delete. No `*Rules`. No EncryptedId.

#### States

Empty compact states when zero therapists/patients/online/activity. Presence “Connecting…” vs “Live”.

#### Related features

Therapists, Billing, System errors, System activity, Settings.

#### Code references

- `app/Filament/Admin/Pages/Dashboard.php`
- `resources/views/filament/admin/pages/dashboard.blade.php`
- Services: `AdminDashboardService`, `TherapistService`, `AdminPatientService`, `StorageService`, `AdminBillingService`

---

### Feature: Therapists

#### Purpose

List/filter therapist accounts; activate/deactivate; create; delete; open detail.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/therapists` |
| Nav | People · **Therapists** · sort 10 · `heroicon-o-user-group` |
| Authz | Per-op `TherapistProfilePolicy` |

#### UI structure

Stats: Total / Active / Expiring Soon. Deferred filters (**Apply** / **Clear**): Search; Status (All / Active / Suspended); Subscription; Ending (Any / today / week / month). Table: Name, Phone, Email, Subscription, Active, Actions. Pattern A create + delete confirm. Create modal always mounted (`AdminTherapistCreateModal`).

#### User operations

##### Add therapist

- **Entry:** **Add therapist** → modal **Add new therapist**.
- **Steps:** Fill form → **Create therapist** / busy **Creating…**.
- **Inputs / validation:** `TherapistValidationRules::createRules()` — `first_name|last_name`: `required|string|min:1|max:100|regex:PersonNameRules::PATTERN`; middle nullable+regex; email `nullable|email:rfc|unique`; phone `required` + `PhoneNumberRules` + unique; DOB `nullable|date|before:today|after:1900-01-01`; type `nullable|in:TherapistType`; license `nullable|max:50|regex:/^[A-Za-z0-9\-]+$/`; clinic `nullable|max:255`; password `nullable|min:8|confirmed`; **plan_id** `required|integer|exists:subscription_plans,id`; duration custom (`1`/`12`/`d:N`/`c:N`); discount fields. Domain also rejects inactive plan / bad duration / custom terms / discount rules (messages such as `Selected plan is invalid.`, `Custom duration must be between 1 and 12 months.`).
- **Processing:** `CreateTherapistAction` (`authorize('create', TherapistProfile::class)`).
- **Results:** **Therapist created successfully** (+ WhatsApp body if password blank); fail **Could not create therapist**.
- **Restrictions:** Admin create policy; patient/plan limits as domain throws.

##### Toggle Active

- **Entry:** Row Active switch.
- **Processing:** `setTherapistActive` → `TherapistService::toggleTherapistStatus`; `authorize('update')`.
- **Results:** **Therapist activated** / **Therapist deactivated**.

##### Delete therapist

- **Entry:** Delete → confirm **Delete therapist** / **Deleting…**.
- **Processing:** `TherapistService::deleteTherapist`; may DomainException if linked patients.
- **Results:** **Therapist deleted** / **Cannot delete therapist**.

##### Open details

- **Entry:** **View** → `therapist-details?therapist_id=` Laravel `encrypt(profileId)` (not EncryptedId).

#### States

Empty **No therapists found** / filter hint. `table-overlay` on filter/paginate/toggle.

#### Related features

Therapist details; Subscription plans; activation WhatsApp.

#### Code references

- `app/Filament/Admin/Pages/Therapist/Therapists.php`
- `resources/views/filament/admin/TherapistPage/therapists.blade.php`, `AddTherapist.blade.php`, `DeleteTherapistConfirm.blade.php`
- `app/Filament/Admin/Livewire/AdminTherapistCreateModal.php`, `ManagesAdminTherapistCreate`
- `app/Domains/Therapists/Support/TherapistValidationRules.php`
- `app/Domains/Therapists/Actions/CreateTherapistAction.php`

---

### Feature: Therapist details

#### Purpose

Single-therapist workspace: Profile / Subscription / Quota / Activity tabs; assign plan, days, gift, quota, export, resend activation.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/therapist-details?therapist_id=` (encrypted) |
| Nav | Hidden (`shouldRegisterNavigation = false`) |
| Authz | `authorize('view', profile)` after decrypt |

#### UI structure

Header badges + actions. Tabs: **Profile** · **Subscription** · **Quota** · **Activity** (lazy). Livewire islands for each tab. Pattern A modals for edit/assign/days/gift/quota/export.

#### User operations

##### Edit therapist

- **Entry:** **Edit therapist** → **Save changes**.
- **Validation:** `TherapistValidationRules::editRules($userId)` (type required; no plan fields).
- **Processing:** `UpdateTherapistAction`; optional `AdminResetUserPasswordAction`.
- **Results:** **Therapist updated successfully**.

##### Resend activation link

- **Entry:** **Resend activation link** / **Sending…**.
- **Processing:** `ResendTherapistActivationAction`; `authorize('create', AccountActivationToken::class)`.
- **Results:** Success / rate-limit / WhatsApp failure toasts (`ManagesAdminTherapistProfile`).

##### Export data

- **Entry:** **Export data** → confirm **Export therapist data** / **Start export**.
- **Processing:** `RequestTherapistExportAction`; `authorize('create', TherapistExportRequest::class)`.
- **Results:** “Export started — you'll be notified when it's ready.” / in-progress warning.

##### Assign subscription plan

- **Entry:** **Assign subscription plan** / **Assign subscription**.
- **Validation:** `plan_id` required exists; duration/discount; `extra_days` `nullable|integer|min:1|max:1000`; notes `max:500`.
- **Processing:** `AssignPlanSubscriptionWithOptionalExtraDaysAction`; `assignPlan` / `assignForTherapist`.
- **Results:** **Subscription assigned successfully**.

##### Add days

- **Entry:** **Add subscription days** / **Add days**.
- **Validation:** `days` `required|integer|min:1|max:1000`; notes `max:500`.
- **Results:** **Subscription days added successfully**.

##### Send gift

- **Entry:** **Send gift**; notes `nullable|max:500`.
- **Processing:** `GrantReferralGiftToTherapistAction` → **Referral gift sent successfully**.

##### Quota increase / remove

- **Entry:** **Add quota increase** / **Add quota**; remove confirm **Remove quota increase**.
- **Validation:** `type` in `QuotaLimitType`; `nb` `required|integer|min:1|max:1000` (storage max 102400); note `max:500`.
- **Results:** **Quota increase recorded** / **Quota increase removed**.

##### Adjust storage quota

- Backend rules exist (`adjustQuotaInput` min/max MB) but `ADJUST_STORAGE_QUOTA_ENABLED = false` — UI **Adjust quota** disabled (“Available in a later phase”).

#### States

Export progress + poll. Empty tables: “No quota increases yet”, “No day extensions yet”, “No subscriptions yet”.

#### Related features

Therapists list; Billing; Patients; physio referral-gift mount.

#### Code references

- `app/Filament/Admin/Pages/Therapist/TherapistDetails.php`
- `resources/views/filament/admin/TherapistPage/therapist-details.blade.php` + `partials/*`
- Concerns `ManagesAdminTherapistProfile|Subscription|Quota|WhatsAppUsage`
- Actions listed above

---

### Feature: Admin patients

#### Purpose

Platform patient directory: filter, Excel export, add/link, unlink, hard-delete, open detail.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/patients` |
| Nav | People · sort 11 · `heroicon-o-heart` |

#### UI structure

Header **Export Excel** · **Add patient**. Stats: Total / Active accounts / Open / Closed cases. Deferred filters: Search; Therapist; Case status; Account status. Table + mobile cards. Pattern A add + unlink/hard-delete (typed `DELETE`). Modal island `AdminPatientModal` B1-mounted after first open.

#### User operations

##### Add patient

- **Entry:** **Add patient** — search then **Create patient** / **None of these — create new patient** / **← Search again**.
- **Validation:** `StorePhysioPatientRules::rules(phoneRequired:false, withGuardian, withPassword:true, withPracticeFlags:true, requirePracticeSelection:true)` + `addTherapistProfileId` required when contact present. DOB `required|date|before:today|after:1900-01-01`; gender `required|in:male,female`; password `nullable|min:8|confirmed`.
- **Processing:** `AdminCreatePatientAction`; `authorize('create'|'link')`.
- **Results:** **Patient created**; **Contact details required**; **Patient limit reached**; **Too many searches**.

##### Export Excel

- POST `filament.admin.exports.patients` with applied filters (“Exporting filtered results” when filtered).

##### Unlink

- **Entry:** **Unlink** → type `DELETE` → **Unlink from therapist**.
- **Processing:** unlink service; `authorize('unlink')`.
- **Results:** **Patient unlinked** / blocked **Cannot unlink patient**.

##### Delete permanently

- **Entry:** **Permanently delete patient account** / **Permanently delete** (typed DELETE + guardian ack when required).
- **Authz:** `forceDelete` (admin).
- **Results:** **Patient permanently deleted** / **Cannot delete patient**.

##### Open detail

- **View** / **Edit** → `patient-detail?patient=` EncryptedId; optional `edit=identity`.

Account enable/disable methods `disableAccountComingSoon` / `enableAccountComingSoon` — **Unverified** whether wired in current Blade.

#### States

Empty **No patients found.** `table-overlay` on filter/paginate.

#### Related features

Admin patient detail; Therapist details.

#### Code references

- `app/Filament/Admin/Pages/Patients.php`
- `app/Filament/Admin/Livewire/AdminPatientModal.php`
- `app/Domains/Patients/Requests/StorePhysioPatientRules.php`
- `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php`

---

### Feature: Admin patient detail

#### Purpose

Identity, guardian, assigned therapists, account toggle, portal activation.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/patient-detail?patient=` EncryptedId |
| Nav | Hidden |
| Authz | `authorize('view', $patient)` |

#### UI structure

Header: name, status, **Account active**, **View in therapist panel**. Identity & contact (inline edit — not Pattern A modal). Guardian section. Assigned therapists. Account + portal activation. Pattern A **Remove guardian?**; guardian edit uses `<x-confirm-modal>` as form shell (departure).

#### User operations

##### Toggle account active

- `togglePatientActive` → `AdminPatientService::setActiveStatus` → **Patient account enabled/disabled**.

##### Edit identity

- **Edit** → inline **Save** / **Cancel**.
- **Validation (page `validate()`):** PersonNameRules; DOB `nullable|date|before:today|after:1900-01-01`; gender `nullable|in:male,female`; email `nullable|email|max:255`; phone optional PhoneNumberRules; nationality helper; blood `Rule::in(BloodType::values())`; address `max:500`; password `nullable|min:8` + `same:editPassword|required_with:editPassword`.
- **Processing:** `AdminPatientService::updateIdentity` (page notes tracked debt — not an Action); optional password reset Action.
- **Results:** **Patient identity updated**.

##### Guardian edit / remove

- Edit: PersonName ×2; phone required; relationship `required|string|max:100` → `UpdateGuardianContactAction` → **Guardian contact updated**.
- Remove: `RemoveGuardianRelationshipAction` → **Guardian relationship removed**.

##### Send activation

- **Send activation link** / **Sending…** (`ManagesPatientPortalActivation`) → **Activation link sent** (or already logged in / rate limit / invalid phone).

#### States

Empty therapists: **No therapist assigned yet.** Portal badges: Active / Awaiting first login / Activation pending / Not activated.

#### Related features

Admin patients; authentication activation.

#### Code references

- `app/Filament/Admin/Pages/PatientDetail.php`
- `resources/views/filament/admin/pages/patient-detail.blade.php`
- Shared portal/guardian Blade sections
- `UpdateGuardianContactAction`, `RemoveGuardianRelationshipAction`

---

### Feature: Leads

#### Purpose

CRM for therapist outreach leads (pre-subscribe).

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/leads` |
| Nav | People · **Leads** · sort 12 |
| Authz | `viewAny` `TherapistLead` |

#### UI structure

Header **Add lead**. Filters: Search; Status; Source; Overdue only; **Apply** / **Clear**. Table: Name, Phone, Status, Follow-up, Notes, Actions. Pattern A create/edit/delete.

#### User operations

##### Add lead

- **Validation:** `name` `required|string|min:1|max:255`; phone `required|regex:AdminUserFieldGuard::E164_PATTERN` (`/^\+[1-9]\d{6,14}$/`); status `required|in:TherapistLeadStatus`; source `nullable|in:TherapistLeadSource`; follow_up `nullable|date`; notes `nullable|max:5000`.
- Status labels: Not contacted, Contacted, Interested, Follow up later, Not interested, Subscribed. Sources: Referral, Cold outreach, Event, Inbound.
- **Processing:** `CreateTherapistLeadAction` → **Lead created**.
- **Busy:** **Add lead** / **Adding…**.

##### Edit / Delete

- Edit Alpine draft → `UpdateTherapistLeadAction` → **Lead updated** (**Save changes**).
- Delete confirm **Delete lead?** → repository delete → **Lead deleted** (no Delete Action class).

#### States

Empty **Nothing here yet** (+ **Add your first lead**) vs filtered **No leads match your filters.**

#### Related features

People nav near Therapists. Integer lead ids (no EncryptedId).

#### Code references

- `app/Filament/Admin/Pages/Leads.php`
- `CreateTherapistLeadAction`, `UpdateTherapistLeadAction`
- `TherapistLeadPolicy`

---

### Feature: Admins

#### Purpose

Create/list/edit administrator users. Delete UI is disabled.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/admins` |
| Nav | People · **Admins** · sort 9 |
| Authz | `viewAny` `User` |

#### UI structure

Header **Create admin**. Table + pagination; row Edit; Delete button disabled (“Delete is not available yet”). Pattern A create/edit.

#### User operations

##### Create admin

- **Validation:** PersonNameRules; email `required|email:rfc|max:255|unique`; phone `required|regex:E164|unique`; password `required|min:8|max:255|confirmed`.
- **Processing:** `CreateAdminUserAction` → **Admin created** / **Could not create admin**.
- **Busy:** **Create admin** / Creating….

##### Edit admin

- Password nullable + `required_with` confirmation; unique ignore current.
- **Processing:** `UpdateAdminUserAction` → **Admin updated**.
- **Authz:** `UserPolicy::update` — admin actor; self or target admin.

##### Delete

- UI disabled. `UserPolicy::delete` always false.

#### States

Empty table state. `table-overlay` on create/edit/paginate. No filters.

#### Related features

Dashboard online admins.

#### Code references

- `app/Filament/Admin/Pages/Admins.php`
- `CreateAdminUserAction`, `UpdateAdminUserAction`
- `AdminUserFieldGuard`, `PersonNameRules`
