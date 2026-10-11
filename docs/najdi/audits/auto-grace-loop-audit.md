# Auto grace loop — Phase 1 recon (read-only)

Date: 2026-10-11 · Branch: exercise-edit-bugs · No code, config, migration or data was changed.

## TL;DR

The daily 06:00 job grants +3 days to any therapist whose `subscription_ends_at` is today or tomorrow. Its only
"already granted" guard keys on `(therapist, note text, from_date == current end date)`. Because the grant itself moves
the end date, the guard's key changes after every grant, so the guard never matches the previous grant. 3 days later the
new end date is "tomorrow" again, the guard misses, and another +3 is granted. This repeats indefinitely until the
therapist renews. This matches production (Oct 1, 4, 7, 10 at 06:00).

## 1. Scheduler entry

`routes/console.php:65`

```php
Schedule::command('theralink:grant-subscription-expiry-grace')->dailyAt('06:00');
```

- Time: 06:00, timezone = app timezone `Asia/Beirut` (`config/app.php:94`; no `->timezone()` override on the entry).
- **No `withoutOverlapping()`, no `onOneServer()`** on this entry (other jobs such as the WhatsApp one have them).
  Two scheduler hosts would run it twice per day; the same-day guards below only partially cover that (see §5).
- The 08:00 job is `theralink:check-subscription-expiry` (`routes/console.php:68`), also without overlap/one-server.

## 2. Chain

| Layer | File | Method |
|---|---|---|
| Command | `app/Console/Commands/GrantSubscriptionExpiryGraceCommand.php` | `handle()` — picks first admin user, calls service |
| Service | `app/Domains/Subscriptions/Services/SubscriptionExpiryService.php` | `processGrace(int $adminUserId)` |
| Guard | same file | `graceAlreadyGranted()`, `graceNotificationAlreadySentToday()`, `adminGraceNotificationAlreadySentToday()` |
| Grant | `.../TherapistSubscriptionAssignmentService.php` | `assignManualDays(AssignManualDaysSubscriptionData)` |
| Repos | `AddValidityDayRepository::create`, `SubscriptionRepository::create`, `TherapistRepository::update` | |
| Notify | `NotificationService::create` (`SUB_RENEWAL_GRACE`) | therapist + admin |

There is no Action or dedicated repository for grace; the service queries Eloquent models directly.
The grace reuses the generic manual-days path with fixed constants `GRACE_DAYS = 3` and
`GRACE_NOTES = 'Auto grace: subscription expiry approaching (scheduled job)'` (`SubscriptionExpiryService.php:44-46`).

## 3. Selection query (`processGrace`, ~line 125)

```php
TherapistProfile::query()
    ->whereNotNull('subscription_ends_at')
    ->where(function ($query): void {
        $query->whereDate('subscription_ends_at', today())
              ->orWhereDate('subscription_ends_at', today()->addDay());
    })
    ->whereHas('user', fn ($q) => $q->whereNull('blocked_at'))
    ->with('user')->get();
```

- Window: end date is **today or tomorrow** (calendar days), not 48h. Already-past end dates are not selected.
- Filters: not blocked. **No** filter on plan type, free trial vs paid, `subscriptions.status`, cancelled state, role or
  `is_active`. A therapist with a cancelled plan, a trial, a manual-days-only subscription or a referral gift is selected
  the same way as a paid one.
- It reads the profile's single `subscription_ends_at`, not any `subscriptions` row.

## 4. The grant

`assignManualDays` (`TherapistSubscriptionAssignmentService.php:191`):

- `$fromDate = SubscriptionDurationCalculator::extensionBase($profile->subscription_ends_at)` (current end date, or `now()` if past).
- `$newEndsAt = $fromDate + 3 days`.
- In one transaction it writes:
  1. `subscriptions` row: `plan_id = null`, `plan_json = {type: manual_extension, days_added: 3}`, `total_price = 0`,
     `notes = GRACE_NOTES`, `status = active`.
  2. `add_validity_days` row: `therapist_id`, `therapist_profile_id`, `days = 3`, `from_date`, `to_date`, `notes = GRACE_NOTES`.
  3. `therapist_profiles.subscription_ends_at = $newEndsAt`.
- Audit log `therapist.subscription_manual_days` (no marker that it was automatic).
- Then `SUB_RENEWAL_GRACE` notifications to therapist and admin.

Side effect worth noting: each grace also inserts an **active** `subscriptions` row with `plan_id = null`. That makes
grace look like a subscription in `subscriptions`, which matters for the "once per subscription" definition (§7).

## 5. Idempotency: every guard and why none stops a second grant

1. `graceAlreadyGranted($profile)` (the only real guard):
   ```php
   $fromDate = SubscriptionDurationCalculator::extensionBase($profile->subscription_ends_at);
   AddValidityDay::where('therapist_id', $profile->user_id)
       ->where('notes', self::GRACE_NOTES)
       ->whereDate('from_date', $fromDate)->exists();
   ```
   It asks "was grace granted starting from **today's** end date?". Walkthrough with prod dates:
   - Oct 1: ends Oct 2 → grant, row `from_date = Oct 2`, new end Oct 5.
   - Oct 4: ends Oct 5 (tomorrow, in window). Guard looks up `from_date = Oct 5`; the only row has `Oct 2` → no match → grant (`from_date = Oct 5`, end Oct 8).
   - Oct 7 and Oct 10: same pattern. It repeats forever.
   It only protects against a same-day re-run (end date unchanged since the grant), which is exactly what the existing test covers.
2. `graceNotificationAlreadySentToday` — `SUB_RENEWAL_GRACE` notification to that user with `created_at >= today()`. Same-day only; irrelevant 3 days later. It also skips the grant (not only the notification) on a same-day rerun.
3. `adminGraceNotificationAlreadySentToday` — dedupes the admin notification only.
4. Note-text matching: if an admin ever edits the note, or the constant changes, old rows stop matching.
5. No flag on `therapist_profiles` / `subscriptions`, no cache key, no unique index, no overlap lock.

Race: with no `withoutOverlapping/onOneServer` and no unique index, concurrent runs can both pass the checks (read-then-write, not atomic).

## 6. Interaction with other flows

- **08:00 `check-subscription-expiry`** (`sendNotifications`): reads the same `subscription_ends_at` and picks type via
  `SubscriptionExpiryNotificationWindow::resolveNotificationType` (expired / ≤1 day / ≤7 days). Dedupe is "same type to same
  user since `today()`". I found **no explicit same-day suppression tied to the 06:00 grace** in code; the effect is
  indirect: after a 06:00 grace the end date is +3 days, so at 08:00 the type resolves to 7d instead of 1d/expired.
  So the expiry flow never blocks or resets grace, but it does hide the "expires tomorrow" notice that day. Also: the
  7d window means a therapist in a grace loop receives a "expires in N days" notice, which is likely what makes this
  look normal to them. `markPlanExpiredIfNeeded` only runs for already-expired end dates, so looping grace also keeps
  the latest plan from being marked `expired`.
- **Manual "Add days"** (`ManagesAdminTherapistSubscription.php:194`): same `assignManualDays`, admin-typed note, writes a
  validity row. Cannot match `GRACE_NOTES` unless the admin types that exact text. Does not reset anything; it also moves the end date,
  so it shifts the window and (given the broken guard) can cause a grace to fire later.
- **Plan extra days** (`AssignPlanSubscriptionWithOptionalExtraDaysAction`): plan assign then optional `assignManualDays`.
- **Referral gift** (`GrantReferralGiftToTherapistAction`): `assignManualDays` with note prefix `Referral gift: `, plus
  `referral_gift_granted_at` on the profile.
- **Plan assignment / renewal** (`assignPlan`, `TherapistSelfSubscriptionService`, `WhishSubscriptionFulfillmentService`):
  end date = `now() + plan days` (reset, not extension). Old active rows are cancelled via `cancelActiveRowsForTherapist`.
  They do not touch any grace record, because no grace state exists to reset. Under the current model a renewal "allows"
  a new grace only because the end date moved, not because of an explicit rule.
- **Cancellation** (`TherapistSubscriptionCancellationService`): resets the end date, writes a 7-day validity row with note
  `Cancellation grace period — 7 days to renew or subscribe`. This is a different grace; auto grace can still fire afterwards
  because the selection ignores cancelled status.
- **Expiry/deactivation**: `TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS = 3` is a separate, read-time 3-day post-expiry
  window (no DB write). Not related to the job, but the same word "grace" and the same 3 days, which is confusing in the UI.

## 7. Admin UI and distinguishing grace rows

- "Days added" table: Livewire `app/Filament/Admin/Livewire/TherapistValidityDaysTable.php` →
  `AddValidityDayRepository::paginateForTherapist` → `ValidityDayRowFormatter::formatRow`. Reads `add_validity_days` only.
- Subscription history (`TherapistSubscriptionHistoryService`) merges `add_validity_days` rows via `formatHistoryRow` with
  label "Validity days".
- `add_validity_days` columns: `id, therapist_id, therapist_profile_id, days, from_date, to_date, notes, timestamps`
  (`2026_06_23_000003`, `2026_07_04_000002`). **There is no source/type column.** Grace, manual, gift, plan extra days and
  cancellation grace are distinguishable only by `notes` text. Not reliable.
- `subscriptions.plan_json->type = 'manual_extension'` is also shared by all manual-days sources. Not a discriminator either.

## 8. Existing tests

`tests/Feature/Console/GrantSubscriptionExpiryGraceCommandTest.php`:
1. grants on expires-tomorrow (asserts end date, validity row, notifications)
2. grants on expires-today
3. skips when expiry is 5 days out
4. **same-day second run does not grant twice** (no `setTestNow` advance, end date unchanged)

`SendSubscriptionExpiryWhatsAppCommandTest.php:280` — grace extends the end date before the WhatsApp check.

**Missing**: second run after the extension window comes back around (advance the clock 3 days after the first grant and
re-run) — the exact production scenario. Also missing: manual/gift interaction, renewal, blocked users, cancelled status.

## 9. What can "once" key on?

| Option | Data available today | Verdict |
|---|---|---|
| Per therapist lifetime | `add_validity_days.therapist_id` + a marker | Easy, but a renewed therapist could never get grace again. Conflicts with your intent. |
| Per billing period | End date / plan period | `subscription_ends_at` is mutable and extended by every manual add, so it is the very key that broke. |
| **Per subscription record** | `subscriptions.id` | Best fit, with a caveat below. |

**Recommendation: once per subscription, keyed on the subscription the grace extends.** Renewals/plan assignments create a
new `subscriptions` row (and cancel the old one), so a new plan naturally allows a new grace.

Caveat: the grace grant itself creates a `subscriptions` row (`plan_id = null`, manual_extension), and manual days / gifts do
too. So "the current subscription" must be defined as the latest **plan** subscription (`plan_id` not null) —
`SubscriptionRepository::findLatestPlanSubscriptionForTherapist` already exists and is used by `markPlanExpiredIfNeeded`.
Therapists with no plan row at all (manual days only, e.g. legacy/trial) need a fallback: treat them as a single
"no-plan" subscription scope (once until a plan is assigned). That edge needs your confirmation.

## 10. Production impact SQL (read-only; do not run against prod from here)

Grace rows matched by note text, because that is all prod has.

```sql
SELECT
    avd.therapist_id,
    u.email,
    COUNT(*)            AS grace_grants,
    SUM(avd.days)       AS total_days_added,
    MIN(avd.created_at) AS first_grant_at,
    MAX(avd.created_at) AS last_grant_at,
    tp.subscription_ends_at AS current_ends_at
FROM add_validity_days avd
JOIN users u               ON u.id = avd.therapist_id
LEFT JOIN therapist_profiles tp ON tp.user_id = avd.therapist_id
WHERE avd.notes = 'Auto grace: subscription expiry approaching (scheduled job)'
GROUP BY avd.therapist_id, u.email, tp.subscription_ends_at
HAVING COUNT(*) > 1
ORDER BY grace_grants DESC, total_days_added DESC;
```

To check whether grants spanned a renewal (legit second grace under the "per subscription" rule), list each therapist's
grants together with the plan `subscriptions` rows created between them:

```sql
SELECT avd.therapist_id, avd.id AS validity_id, avd.created_at, avd.from_date, avd.to_date,
       (SELECT MAX(s.id) FROM subscriptions s
         WHERE s.therapist_id = avd.therapist_id AND s.plan_id IS NOT NULL
           AND s.created_at <= avd.created_at) AS plan_subscription_id_at_grant
FROM add_validity_days avd
WHERE avd.notes = 'Auto grace: subscription expiry approaching (scheduled job)'
ORDER BY avd.therapist_id, avd.id;
```

## 11. Phase 2 proposal (not implemented)

1. **Guard**: add a `source` column to `add_validity_days` (string or enum: `manual`, `auto_grace`, `referral_gift`,
   `cancellation_grace`, `plan_extra_days`), default `manual`, plus nullable `subscription_id` (the plan subscription the
   row belongs to). `assignManualDays` gets an optional `source` + `subscriptionId` on `AssignManualDaysSubscriptionData`; the
   grace job passes `auto_grace`. `graceAlreadyGranted` becomes
   `exists(therapist_id, source = 'auto_grace', subscription_id = <current plan sub id>)`. No note matching. Resolve the
   "current plan subscription" via `findLatestPlanSubscriptionForTherapist`, with the no-plan fallback decided above.
   Also consider restricting selection to non-cancelled plans, and adding `withoutOverlapping()->onOneServer()` to the schedule entry.
2. **DB unique constraint**: yes, as a second layer. A partial/composite unique on `(therapist_id, subscription_id, source)`
   only applies to `auto_grace`. MySQL has no partial indexes, so use a nullable generated column
   (e.g. `auto_grace_key = IF(source='auto_grace', subscription_id, NULL)` with a unique on `(therapist_id, auto_grace_key)`)
   or a small dedicated table. The service catches the duplicate-key exception and counts it as skipped. This also closes the multi-host race.
3. **Pest tests** (extend `GrantSubscriptionExpiryGraceCommandTest.php`):
   - grace fires once (row has `source = auto_grace`);
   - advance time 3 days after the first grant, run again → no second grant, end date unchanged, no new notification (the missing prod case);
   - manual add days before/after does not block grace and does not itself count as grace;
   - referral gift row does not block grace;
   - plan renewal (new plan subscription) allows one new grace, then blocks again;
   - blocked and cancelled therapists; two sequential concurrent-style runs hit the unique index and skip cleanly.
4. **Existing data**: the fix must be additive. The migration adds nullable/default columns only; I would not rewrite or
   delete any existing row, end date or notification. Backfilling `source` on old rows (note-text match to `auto_grace`) is
   optional and only affects the new columns, but it is needed so already-granted therapists are not granted a *second*
   time once the guard starts reading `source`. Over-granted days already in prod stay as they are unless you decide on
   a separate manual correction after reviewing the SQL in §10.

## Open questions for you

1. Therapists with no plan subscription row (manual days only): one grace until a plan is assigned, or no grace at all?
2. Should cancelled-plan therapists be excluded from auto grace (they already get the 7-day cancellation grace)?
3. Do you want to correct end dates already over-extended in prod, or leave them?
