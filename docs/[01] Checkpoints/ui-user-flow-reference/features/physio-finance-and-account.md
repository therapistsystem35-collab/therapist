# Physio finance and account

Business Analytics / My Income / Subscription; Account Notifications / Settings. Hard lockout: after expiry + 3-day grace. Allowlisted when locked: logout, subscription, settings (+ referral gift / expiry notice Livewire). Block message: `Your subscription has expired. Choose a plan to restore access.`

### Feature: Physio analytics

#### Purpose

Practice analytics: sessions, caseload, clinical widgets, charts. Nav label **Analytics**, slug `analysis`.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/physio-dashboard/analysis` |
| Nav | Business · sort 60 |
| Trait | Denied when hard-locked |
| Authz | `viewAny` Patient; per-metric `PhysioAnalyticsMetricGate` |

#### UI structure

Period Weekly/Monthly/Yearly; custom Apply/Clear (Pattern C). **Export PDF** / **Export Excel** (or locked stubs). Deferred charts.

#### User operations

##### Filter / export

- Incomplete range **Incomplete date range**; invalid **Invalid date range**.
- Metric keys include stat_cards, session_peak_hours, case_completion_rate, unbooked_patients_list, clinical_pain_change, etc. Chart appointmentsByStatus loads without metric gate.
- Exports when `analyticsExportsEnabled`. Refresh on `appointment-saved`.

#### States

`analyticsReady`, locked widgets with upgrade hints.

#### Related features

Daily briefing insight link; booking modal host.

#### Code references

- `Analysis.php`, `PhysioAnalyticsMetricGate`, export routes

---

### Feature: My Income

#### Purpose

Revenue/expense statement, categories, transactions. Page title **Income Statement**.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/physio-dashboard/income-statement` |
| Nav | Business · **My Income** · sort 70 |
| Trait | Denied when hard-locked |
| Authz | `viewStatement` Transaction |

#### UI structure

Stats Total Revenue / Expenses / Net Profit. Views Manage / Analytics / Transactions. Currency USD/LBP. **Export PDF**. Child transactions table.

#### User operations

##### Period / currency / categories / transactions

- Period + Apply/Clear; `UpdateTherapistCurrencyAction` → **Display currency updated**.
- Categories: name required max 100; type income|expense → **Category added|updated|deleted**; blocked **Cannot be deleted — this category has transactions.**
- Transactions: type income/expense; category required; amount ≥ 0.01; date required; description max 255 → **Transaction added|updated|deleted**. Fail **Please fix the invalid fields**.
- Session fees stored USD regardless of display currency.

#### States

`statementData`, display currency, deleting category Locked id.

#### Related features

Session payment; Finance domain.

#### Code references

- `IncomeStatement.php`, `IncomeStatementTransactionsTable`, `TransactionService`

---

### Feature: Subscription

#### Purpose

Plan catalogue, usage, self-subscribe (Whish), cancel. Always reachable when locked.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/physio-dashboard/subscription` |
| Nav | Business · sort 80 |
| Trait | **None** — renew surface |
| Authz | `subscribe` / `cancel` on Subscription |

#### UI structure

Overview banner; Usage; plan cards when `plansPurchaseEnabled`. Modals Confirm subscription / Thank you / Cancel.

#### User operations

##### Subscribe / cancel

- **Confirm & subscribe** → `TherapistSelfSubscriptionService::subscribe`. Validator plan exists; duration in billing months. Locked by `SubscriptionRenewalGate`: **Renewal not available yet**. Success **Subscription active**; may redirect Whish `collectUrl`.
- Cancel: **Confirm cancellation** / **Cancelling…** → **Subscription cancelled** (access until grace). Fail **Unable to cancel subscription**.
- Admin can disable purchase via settings.

#### States

`subscribeLocked`, thank-you modal; Whish flash from redirect.

#### Related features

Admin Whish Pay; therapist details assign plan; expiry notice mount.

#### Code references

- `Subscription.php`, `SubscriptionRenewalGate`, subscribe/cancel partials

---

### Feature: Physio settings

#### Purpose

Profile, practice locations, income/expense categories, reminders, exercise library mode, security. Reachable when subscription locked.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/physio-dashboard/settings` (+ `?section=`) |
| Nav | Account · sort 920 |
| Trait | `accessibleWhenSubscriptionLocked(): true` |

#### UI structure

Tabs: Profile / Practice / Categories / Reminders (if automation) / Exercises / Security. Query aliases: `account|profile` → profile; `appointment|practice|locations` → practice; `categories` → categories; `reminders` → reminders when automation is on else practice; `exercises` → exercises; `security` → security.

#### User operations

##### Profile / Practice / Reminders / Exercises / Security

- Profile: **Profile saved successfully**; currency **LBP rate saved successfully**; timezone **Practice time zone saved**; device **Device logged out**. Names max 100; email unique; phone E164+unique; gender male/female.
- Practice: `TherapistLocationRules` → **Location added|updated|deleted**; **Default location updated**. Blocks include last location, default location, and locations with future appointments.
- Reminders: `TherapistReminderSettingsRules` → **Reminder name/timing/settings saved**; **Preview location saved**.
- Exercises: `SetDefaultLibraryModeAction` → **Default exercise library turned on|off**.
- Security: password `Password::default()` + current → **Password changed successfully**.

##### Categories

- Livewire `PhysioSettingsCategoriesTab` + `ManagesPhysioSettingsCategories`. Filter income / expense via `setCategoryFilterType`.
- Add / edit: `saveCategoryForm` — name required max 100; type `in:income,expense` on create. System (locked) rows are not editable; preview shows 4 locked rows before “Show all”.
- Delete: `deleteCustomCategory` → `TransactionCategoryService::deleteCustomCategory`. `CategoryHasTransactionsException` → cannot delete while transactions exist.
- Same category management also appears on My Income; Settings is the dedicated account tab (`?section=categories`).

#### States

Section from query; automation gate for reminders tab.

#### Related features

Appointments clinic booking; exercise library; My Income categories/transactions.

#### Code references

- `Settings.php`, `PhysioSettings*Tab` Livewire (including `PhysioSettingsCategoriesTab`), `ManagesPhysioSettings*`, `ManagesPhysioSettingsCategories`

---

### Feature: Physio notifications

#### Purpose

Physio inbox (shared BaseNotificationsPage). Denied when hard-locked.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/physio-dashboard/notifications` |
| Nav | Account · sort 910 |
| Trait | Denied when hard-locked |

#### UI structure

Pattern E: tabs All/Unread/System/Activity; date chips; search ≥2 chars; 50/page; Security alerts pinned.

#### User operations

##### Inbox ops

- Mark read / mark all / bulk delete / open detail (export-ready may download). Same confirms as admin inbox without Broadcast.

#### States

Selection gates; empty filtered vs true-empty.

#### Related features

Admin broadcast; NotificationBadge.

#### Code references

- `Pages/Notifications.php`, `BaseNotificationsPage`

---

### Feature: Physio panel mounts

#### Purpose

Every physio page body-end: referral gift → expiry notice → daily briefing (order verified).

#### Access and navigation

Registered in `PhysioPanelProvider` BODY_END. Gift/expiry Livewire allowlisted when locked.

#### UI structure

Three mounts: `PhysioReferralGiftModal`, `PhysioExpiryNoticeModal`, `PhysioDailyBriefing`.

#### User operations

##### Referral gift

- Title **You got a free month!**; body **1 month extended — free, from the TheraLink team!**; **Awesome, thanks!** → acknowledge.

##### Expiry notice

- Grace window only (**Plan expired**); **Dismiss** / **Go to Subscription**. Deferred if gift pending.

##### Daily briefing

- Once per calendar day; **Got it**. Sections Today / Needs attention / Snapshot / Insight / This month. Defers behind gift/expiry. Manual header **Daily briefing**.

#### States

Popup order: gift → expiry → briefing.

#### Related features

Admin send gift; Subscription page.

#### Code references

- `PhysioReferralGiftModal`, `PhysioExpiryNoticeModal`, `PhysioDailyBriefing`, `GetDailyBriefingAction`
