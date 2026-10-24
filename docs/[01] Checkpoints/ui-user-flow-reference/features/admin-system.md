# Admin system

System nav group: Errors, Storage, Contact Submissions, System Activity, Notifications, Settings, Seeds. Sort collision Errors/Storage both 31 (**Unverified** Filament tie-break).

### Feature: System errors

#### Purpose

Browse/delete persisted operational exceptions (`system_errors`).

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/system-errors` (Filament default) |
| Nav | System · **Errors** · sort 31 |
| Authz | `viewAny`/`delete`/`deleteAny` SystemError → admin |

#### UI structure

Table When/User/URL/Preview/Actions. Alpine detail modal. Pattern A delete + clear-all confirms. Overlay on search/delete/clear.

#### User operations

##### Search / View

- Placeholder **Search message or URL…** live debounce → `SystemErrorRepository::paginate` (20/page).
- **View** → modal **Error details** (Date/time, URL, User, Message & stack) · **Close**.

##### Delete one / Clear all

- **Delete** confirm **Delete this error?** body *Remove this system error record? This cannot be undone.* → `DeleteSystemErrorAction` → **Error deleted.**
- **Clear all** (disabled if empty) confirm **Clear all errors?** → `ClearSystemErrorsAction` → **No errors to clear.** / **Cleared {n} error(s).**

#### States

Empty filtered *No matching system errors* vs *No system errors recorded yet*. User display name/email or **System**.

#### Related features

`RecordSystemErrorAction` / prune command retention default 30 days.

#### Code references

- `app/Filament/Admin/Pages/SystemErrors.php`
- `DeleteSystemErrorAction`, `ClearSystemErrorsAction`, `SystemErrorPolicy`

---

### Feature: Contact submissions

#### Purpose

Review public contact + waiting-list enquiries.

#### Access and navigation

| Item | Value |
|---|---|
| Nav | System · **Contact Submissions** · sort 32 |
| Authz | Per-op `view`/`delete` ContactSubmission; **no** `viewAny` on policy (**Unverified** list gate beyond panel) |

#### UI structure

Filters: search, enquiry type, date presets/custom. Table + **View Details**. Header **Export CSV**. Pattern A details modal. Delete uses browser `confirm`. 10/page.

#### User operations

##### Filter / View / Delete / Export

- Search **Name or email...**; enquiry types match `ContactEnquiryType` labels; dates Apply/Clear (`Incomplete date range` / `Invalid date range`).
- **View Details** → mark viewed → modal sections Contact / Enquiry / Technical.
- **Delete submission** / **Deleting…** → `ContactSubmissionAdminService::delete` → **Contact submission deleted** (`confirm('Delete this contact submission permanently?')`).
- **Export CSV** → `filament.admin.exports.contact-submissions` (**Unverified** Action class beyond route).

#### States

Empty filtered vs *No contact submissions yet*.

#### Related features

Public contact + waiting list.

#### Code references

- `app/Filament/Admin/Pages/ContactSubmissions.php`
- `ContactSubmissionAdminService`, `ContactSubmissionPolicy`

---

### Feature: System activity

#### Purpose

Readable audit feed from `audit_logs` (read/filter only on this page).

#### Access and navigation

| Item | Value |
|---|---|
| Nav | System · **System Activity** · sort 33 |
| Authz | Page does **not** call `AuditLogPolicy` (**Unverified** intentional vs gap); panel admin middleware only |

#### UI structure

Filters: search, panel pills, actor, action type, entity, dates. Table No./Time/Who/What/About/**View details**. Per page 100/200/500. Alpine details modal.

#### User operations

##### Filter / view details

- Live search; panel **All panels** / Admin / Physio / Patient / Auth-shared; actor/action/entity comboboxes; date presets + custom Apply.
- No delete on page. Loading *Updating activity…*.

#### States

Empty *No activity matches your filters* (Clear filters CTA) vs *No activity recorded yet*.

#### Related features

`SystemActivityAdminService`, Activity presenter registries.

#### Code references

- `app/Filament/Admin/Pages/SystemActivity.php`
- `app/Core/Audit/Services/SystemActivityAdminService.php`

---

### Feature: Admin notifications

#### Purpose

Admin inbox (shared BaseNotificationsPage) + broadcast to audiences.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/notifications` |
| Nav | System · sort 34 |
| Broadcast authz | `authorize('broadcast', Notification::class)` → admin |

#### UI structure

Shared notifications Blade. Header **Broadcast**. Tabs All/Unread/System/Activity. Date chips. Search ≥2 chars. Pattern A broadcast + confirms. 50/page.

#### User operations

##### Inbox

- Open detail (marks read); **Mark read**; **Mark all as read?** / **Marking…**; **Delete** selection confirm **Delete notifications?**.

##### Broadcast

- Modal **Broadcast notification**. Audiences: **All Users** · **All Therapists** · **Therapists on plan** · **All Patients** · **Specific User**.
- Plan required for therapists_by_plan (`Select a subscription plan.`). Specific users: search + chips (`Select at least one user.`). Title max 200; message max 5000 (`Enter a title.` / `Enter a message.` / `Choose an audience.`).
- Specific → **Send notification**; bulk → **Review & send** → **Send broadcast?** / **Sending…**.
- `BroadcastNotificationAction` (chunks 100, cap **5000**) → **Broadcast queued** (*Sending to {n} recipients.*) / **Broadcast not allowed** / **Broadcast failed**.

#### States

Selection gates; Mark all hidden when unread=0.

#### Related features

Physio/patient notification inboxes.

#### Code references

- `app/Filament/Admin/Pages/Notifications.php`
- `BaseNotificationsPage`, `BroadcastNotificationAction`

---

### Feature: System settings

#### Purpose

System toggles, activation limits, admin profile/password, DB backup. Notifications card is Coming soon.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/settings` |
| Nav | System · **Settings** · sort 35 |
| Authz | `update` AdminSetting; profile/password Gates; backup Gate `downloadDatabaseBackup` |

#### UI structure

Two-column cards. Saves via confirm except password/backup own confirms.

#### User operations

##### General / Profile / Password / Activation / Backup

- General toggles: **Maintenance mode**, **Plans purchasing**, **Show waiting list on homepage**, **WhatsApp Reminders & Activation Messages** → `saveGeneral` → **General settings saved successfully**.
- Profile Email*/Phone* → `UpdateAdminProfileAction` → **Profile saved successfully**.
- Password → `UserService::updatePassword` + `Password::default()` → **Password changed successfully** / **Too many password change attempts**.
- Activation limits per therapist/hour + per patient/15 min (min 1) → **Activation limits saved successfully**.
- **Download database backup** → `GenerateManualDatabaseBackupAction` → fail **Database backup failed**.

##### Notifications (disabled)

- Toggles Payment/Expiry/Verification reminders + Save all `disabled` **Coming soon**. `saveNotifications()` exists but is not wired to the form.

#### States

Confirm save hint about persisting admin settings.

#### Related features

Login maintenance; waiting list visibility; plans purchase gate.

#### Code references

- `app/Filament/Admin/Pages/SystemSettings.php`
- `AdminSettingService`, settings Blade

---

### Feature: Seeds

#### Purpose

Run whitelisted idempotent catalog seeders with confirmation.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/seeds` |
| Nav | System · sort 36 |
| Gate | `runCatalogSeeder` → admin |

#### UI structure

Card list per catalog entry + Pattern A confirm **Run catalog seeder?** · **Run seeder** / **Seeding…**.

#### User operations

##### Run catalog seeder

| key | Button | Confirm |
|---|---|---|
| `subscription_plans` | **Seed subscription plans** | Seed Free Trial, Starter, Basic (idempotent by name) |
| `physical_exam_templates` | **Seed ROM templates** | ROM & Strength, Pain Assessment, Inspection & Palpation… |
| `admin_accounts` | **Seed admin accounts** | admin@example.com (+ admin2/3); password: password |

- `RunCatalogSeederAction` → **{label} seeded successfully.** Rate 10/60s: **Too many seed runs. Please wait a minute and try again.** Fail **Could not run {label}…** Unknown key ValidationException.

#### States

Idempotent seeders; audit `system.catalog_seeder_run`.

#### Related features

Subscription plans; templates.

#### Code references

- `app/Filament/Admin/Pages/Seeds.php`
- `CatalogSeederKey`, `RunCatalogSeederAction`

---

### Feature: Storage

#### Purpose

Monitor therapist file storage usage. Adjust quota UI is disabled.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/storage` |
| Nav | System · **Storage** · sort 31 |
| List authz | Panel only (**Unverified** beyond that); `saveQuota` would authorize FileUsage + therapist update |

#### UI structure

Stats TOTAL USED / NEAR LIMIT / AT LIMIT. Search. Table Therapist/Files/Used/Quota/bar/STATUS/Actions.

#### User operations

##### Search / View

- Search by name/email/phone → `StorageService::listTherapistsWithUsage`.
- **View** → Therapist details (`encrypt` id).

##### Adjust quota (disabled)

- Button `disabled` title *Adjust quota is not available from this page yet*. `openQuotaModal`/`saveQuota` exist but UI never opens. Backend rules if used: MIN 1024 MB · MAX 102400 MB · **Storage quota updated.** Therapist Details also has `ADJUST_STORAGE_QUOTA_ENABLED = false`.

#### States

STATUS NORMAL/WARNING/FULL (≥80 / ≥95). Stats cache 60s.

#### Related features

Therapist details storage tab.

#### Code references

- `app/Filament/Admin/Pages/Storage/StoragePage.php`
- `StorageService`, `ManagesAdminTherapistQuota`
