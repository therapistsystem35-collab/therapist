# Coverage report

Documentation-only pass on branch `play` (2026-10-24). Application code was not modified for this reference. Source: Filament pages, Livewire concerns, `*Rules`, Actions, policies, Blade, and `routes/web.php`. Note: `play` may already contain unrelated WIP (for example Settings Categories); the Categories tab is documented from that branch’s files.

## Documented inventory vs routes/nav

| Area | Documented | Nav / routes checked |
|---|---|---|
| Auth | Login, 2FA challenge, password recovery, activation | Fortify + `/activate`, `/forgot-password`, OTP, reset |
| Public | Home/static, contact, waiting list, blog, exercise share `/e/{token}` | Locale public routes + waiting-list POST |
| Admin People | Dashboard, Therapists, Therapist details, Patients, Patient detail, Leads, Admins | People group + hidden details |
| Admin Library/Content | Exercises, details, Library import, Templates, Blog posts/categories | Library + Content (+ Resources) |
| Admin Business | Analytics, AI Usage, AI Brief Limits, Plans (+ details/view mode/addons/discounts), Billing, Whish Pay, Company Expenses | Business group |
| Admin System | Errors, Contact submissions, Activity, Notifications, Settings, Seeds, Storage | System group |
| Physio Clinical | Dashboard, Patients, Profile, Subjective, Cases, Sessions, Payment, Pain map, Templates assign, Case brief, Documents, Medical history, Appointments, Exercises, Templates | Clinical + nested patient URLs |
| Physio Business/Account | Analytics, Income, Subscription, Settings, Notifications, mounts | Business + Account + BODY_END |
| Patient | Home, Therapist, Case, Profile, Notifications, PDF routes | Patient nav + hidden + exports |

## Completed areas

All twelve feature files under `features/` plus overview/shared/workflows/README were written or already present. Feature headings use `### Feature:` so README anchors resolve.

## Gaps / Unverified items

- **2FA enrollment UI:** Fortify challenge exists; no Filament enable/disable/recovery-codes UI found — enrollment path **Unverified**.
- **Confirm-password / verify-email product screens:** views exist; which flows require them **Unverified**.
- **Admin patient list** `disableAccountComingSoon` / `enableAccountComingSoon` wiring in Blade **Unverified**.
- **Contact submissions / Storage / System activity** list authorize beyond panel middleware **Unverified** (policies exist but not always called on mount).
- **Billing “Outstanding”** aggregation meaning **Unverified**.
- **Admin analytics** exact KPI labels from service payloads **Unverified**.
- **Physio nested pages** reachability under hard subscription lockout **Unverified** (trait only on some top-level pages).
- **Physio exercise details** without subscription trait — locked deep link **Unverified**.
- **Settings Categories vs My Income categories** — both call the same service; exact UI parity of every toast string **Unverified** beyond the shared concern.
- **Appointment** `AppointmentNotEditableException` throw site **Unverified** (UI catch prepared).
- **Template fill** exact `*Rules` class names **Unverified**.
- **Guardian handoff** exact idle button label on subjective **Unverified**.
- **Patient PDF** thin wrapper classes beyond panel route closures **Unverified**.
- **Whish flash writer** for physio subscription return (workflows already flagged).
- **Blog preview** exact auth gate **Unverified**.
- **Nav sort tie** Errors vs Storage both sort 31 **Unverified** Filament order.

## Inconsistencies (Pattern A departures, disabled UI, unused partials)

| Finding | Notes |
|---|---|
| Blog Resources | Remaining Filament Resource forms (not Pattern A) |
| Public contact / waiting list | `novalidate`; custom chrome |
| Patient profile | Full-page forms + `wire:loading` on primary |
| Patient home Approve/Decline | No confirm modal |
| Admin patient identity | Inline edit; guardian form inside `x-confirm-modal` |
| Admin settings Notifications | Disabled **Coming soon**; `saveNotifications()` unwired |
| Storage / therapist Adjust quota | UI disabled; flag `ADJUST_STORAGE_QUOTA_ENABLED = false` |
| Admins Delete | Button disabled; policy always false |
| Physio deactivate/reactivate patient partials | Exist but not included by patient views (shared-ui-patterns) |
| Appointment form partial | `appointment-form-modal.blade.php` present; live form is booking Livewire modal |
| Patient case PDF view route | Exists; not linked from Blade |
| Admin Templates | Service writes without Template *Action* classes |
| EncryptedId vs encrypt vs plain int | Documented per surface; inconsistent by design |
| Lead phone vs PhoneNumberRules | Leads use E164 `AdminUserFieldGuard` pattern |

## Documentation-only statement

This reference set does not change application behavior. Where a handler could not be traced, the text says **Unverified**. Prefer the PHP/Blade sources cited in each feature’s Code references over this report if they diverge after later commits.
