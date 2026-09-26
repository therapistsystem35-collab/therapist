# Physio Panel — Page 10: Settings

`/physio-dashboard/settings` — Account (profile + password), Finance preferences (currency/`lbp_rate`), storage widget. Scheduling/Notification preferences not yet built.

## 🔒 Security

- Password change — confirm current-password verification is genuinely enforced server-side (`UpdateAuthenticatedUserPasswordAction`) and rate-limited against rapid-fire guessing attempts, not just a client-side check.
- Profile field updates (name/email/phone/gender) — confirm changing email here doesn't allow claiming an email already in use by another therapist without a uniqueness check.
- Confirm `lbp_rate`/currency changes are scoped to the therapist making the change and can't be manipulated via a crafted request to affect a different therapist's displayed rate.
- Confirm the storage widget on this page reads the same properly-scoped `therapist:{id}:storage_used_bytes` value as the Storage & Documents page — no separate, differently-scoped calculation that could drift or leak another therapist's usage.

## 🎨 UI

- Password-change form — confirm clear, field-specific validation errors (wrong current password vs new-password-too-short vs confirmation-mismatch) rather than one generic failure message.
- Scheduling/Notification preference sections (PRD §4.12.4–4.12.5) — confirm these are either fully absent or clearly marked "coming soon," since a half-rendered empty section here could look like a bug rather than an intentional gap.
- Profile photo / 2FA toggle — confirm both are absent cleanly (not implemented) rather than present but silently non-functional.
- Currency/`lbp_rate` field — confirm units and expected format are unambiguous (e.g. "LBP per 1 USD") so a therapist doesn't accidentally enter the rate inverted.
- Storage widget — confirm badge coloring (warning/full) is consistent with the same thresholds used on the Storage & Documents page's equivalent widget, not a separately-styled inconsistent version.

## ⚡ Performance

- Confirm loading this page doesn't redundantly recompute the storage widget's usage figure from scratch if the same cached value is already available from a recent Dashboard/Storage page visit within the same request cycle.
- Profile update submit — confirm this doesn't trigger unrelated cache invalidations (e.g. busting appointment-related caches) that have nothing to do with a name/email change.

## 🔀 Logic Flow

- Currency/`lbp_rate` change — confirm this reflects on the Income Statement page immediately on next view (accounting for the SPA chart re-render pattern), and confirm any *already-generated* PDF exports from before the change correctly retain the rate that was in effect when they were generated (a PDF shouldn't silently "change" after the fact, but a fresh export afterward should use the new rate).
- Password change — confirm this doesn't inadvertently invalidate the therapist's *other* active sessions in an undocumented way (or, if session revocation on password change is intended behavior, confirm it actually happens, matching the same pattern documented for the patient-portal password-reset flow).
- Email edit here vs email edit rules on the Patient Management page — these are two entirely separate models (therapist's own `users` row vs a patient's), but confirm the UI/validation language doesn't confusingly reuse copy that implies the same read-only-once-set rule applies to the therapist's own email (it doesn't — a therapist can presumably always update their own email, unlike the patient-side once-set restriction).
- Confirm changing the therapist's own name/email here doesn't have any unexpected downstream effect on already-sent WhatsApp/audit-log records that reference the therapist by name at the time of a past event (historical records should retain what was true at the time, not retroactively update to the new name).
