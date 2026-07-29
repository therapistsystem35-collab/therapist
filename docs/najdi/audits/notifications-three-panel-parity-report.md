# Notifications — Three-Panel Design & Flow Parity Report

**Date:** 2026-07-29  
**Scope:** Admin, Physio, and Patient notification inbox — design consistency and functional flow  
**Status:** Verified — cosmetic parity aligned (2026-07-29); re-run tests after changes

---

## Executive Summary

All three panels share **one inbox implementation** (`BaseNotificationsPage` + `filament.shared.pages.notifications`). Core flow — list, filter, read, bulk actions, detail modal, sidebar badge refresh — is **identical**. Unread attention styling is **unified in red (`#dc2626`)** across stat cards, filter pills, inbox rows, and sidebar badges.

Remaining differences are **intentional only** (admin broadcast, patient guardian scope, panel brand colors, sidebar shell, admin header component). Patient cosmetic chrome (PCD buttons, page inset, activity copy) was aligned with Admin/Physio on 2026-07-29.

---

## Architecture Overview

```
BaseNotificationsPage (shared Livewire)
├── Admin/Pages/Notifications.php     (+ broadcast)
├── Physio/Pages/Notifications.php    (+ subscription gate)
└── Patient/Pages/Notifications.php   (+ patient role gate)

View: resources/views/filament/shared/pages/notifications.blade.php
CSS:  public/css/filament/shared/notifications.css (+ panel token overrides)

Badge: App\Livewire\NotificationBadge
├── variant=laralcn  → Admin, Physio (LaralCN sidebar)
└── variant=filament → Patient (stock Filament sidebar)
```

---

## Shared Flow (All Panels)

| Capability | Implementation | Parity |
|------------|----------------|--------|
| Tabs | All, Unread, System, Activity | ✅ Same |
| Date filters | Today, This Week, This Month, All Time, Custom | ✅ Same |
| Pagination | 50/page via `INotificationService` | ✅ Same |
| Stat cards | Clickable tab shortcuts with counts | ✅ Same |
| Unread styling | Red badges, red dot marker, tinted row bg | ✅ Same (`#dc2626`) |
| Mark as read | Row click → detail modal auto-marks unread | ✅ Same |
| Mark all as read | Confirm modal; uses global unread count | ✅ Same |
| Bulk select | Checkbox + select-all + bulk mark read / delete | ✅ Same |
| Security alerts | Pinned unread security section | ✅ Same |
| Detail modal | Pattern A `x-form-modal`; optional Download | ✅ Same |
| Modal state | Alpine `notifModals` store (Pattern E) | ✅ Same |
| Sidebar badge | Livewire `NotificationBadge`; 15s poll + `refresh-sidebar` | ✅ Same mechanism |
| Static nav badge | Disabled (`getNavigationBadge()` → `null`) | ✅ Same |

---

## Unread Attention Design (Unified)

All panels use the same red attention signal regardless of panel primary color:

| Surface | CSS / component | Color |
|---------|-----------------|-------|
| Unread stat card icon | `.notif-stat__icon--unread` | Red bg + icon |
| Unread filter pill badge | `.notif-pill-badge--unread` | `#dc2626` |
| Unread tab badge | `.notif-filter-tab__badge--unread` | `#dc2626` |
| Inbox row dot | `.notif-item__unread-marker` | `#dc2626` |
| Inbox row background | `.notif-item.unread` | Light red tint |
| Sidebar badge | `color="danger"` / LaralCN danger | `#dc2626` |

Panel primary colors affect **actions and accents only**, not unread attention:

| Panel | Primary | CSS scope |
|-------|---------|-----------|
| Admin | `#3E6AB3` | `.fi-panel-admin .notif-page` |
| Physio | `#207FBF` | `.fi-panel-physio .notif-page` |
| Patient | `#0EA5E9` | `.fi-panel-patient .notif-page` |

---

## Panel Comparison Matrix

### Access & routing

| | Admin | Physio | Patient |
|---|-------|--------|---------|
| URL | `/admin-dashboard/notifications` | `/physio-dashboard/notifications` | `/patient-dashboard/notifications` |
| Role gate | Admin | Therapist + active subscription | Patient only |
| Nav group | System (sort 33) | System (sort 90) | Ungrouped (sort 5) |

### Sidebar & badge

| | Admin | Physio | Patient |
|---|-------|--------|---------|
| Sidebar shell | LaralCN custom | LaralCN custom | Stock Filament |
| Badge variant | `laralcn` | `laralcn` | `filament` |
| Badge placement | Beside Notifications nav item (URL match) | Same | Same (vendor sidebar item override) |
| Badge refresh | `refresh-sidebar` event + 15s poll | Same | Same |
| Collapse gating | LaralCN icon mode hides badge | Same | **No** — sidebar not collapsible; badge always visible |

### Header & actions

| | Admin | Physio | Patient |
|---|-------|--------|---------|
| Header component | `<x-ui.admin-page-header>` | `notif-page__header` | `notif-page__header` |
| Broadcast | ✅ Yes | ❌ No | ❌ No |
| Mark all as read | PCD button | PCD button | PCD button |
| Subtitle | Platform alerts… | Practice alerts… | Your notifications… |

### Bulk bar styling

| | Admin | Physio | Patient |
|---|-------|--------|---------|
| Button classes | `pcd-btn` variants | `pcd-btn` variants | `pcd-btn` variants |

### Page layout

| | Admin | Physio | Patient |
|---|-------|--------|---------|
| `.notif-page` padding | `0` (shell owns inset) | `0` | `0` (Filament `fi-page-content` owns inset) |
| Panel CSS bundle | `admin-panel.css` + LaralCN | `physio-panel.css` + LaralCN | `patient-panel.css` + `patientCaseDetail.css` (PCD buttons) |

---

## Intentional Differences (Not Parity Gaps)

### 1. Admin broadcast (admin-only)

- Audience targeting: all users, therapists, patients, specific users
- `BroadcastNotificationAction` + queued job + audit log
- Broadcast modal included only when `$this instanceof Admin\Pages\Notifications`
- Tests: `AdminBroadcastNotificationTest.php` confirms broadcast absent on Physio/Patient

### 2. Patient guardian/ward visibility

- `NotificationVisibleUserResolver` expands visible user IDs for guardians
- Inbox, counts, badge, mark-read, and delete all scope to own + ward notifications
- Admin/Physio unaffected (resolver returns single user ID)
- Tests: `SidebarUnreadNotificationBadgeTest.php` guardian cases

### 3. Physio subscription gate

- `RequiresActiveTherapistSubscription` hides nav and blocks access when hard-locked
- Notifications page included in locked-out page set
- Tests: `RequiresActiveTherapistSubscriptionTest.php`

---

## Cosmetic Parity Gaps (Historical — Resolved 2026-07-29)

These items previously created visual inconsistency on Patient. All four were fixed in the same pass; record kept for audit trail.

| Gap | Was (Patient) | Fixed to match Admin/Physio |
|-----|---------------|----------------------------|
| Mark-all button | Text link (`notif-page__mark-all`) | PCD secondary button (`pcd-btn--secondary-blue`) |
| Bulk action buttons | Legacy `notif-bulk-bar__btn` | Shared `pcd-btn` variants |
| Page outer padding | Default `24px 32px` on `.notif-page` | `padding: 0` — stock Filament `fi-page-content` provides inset |
| Activity stat meta | "Practice updates" (physio copy) | "Account updates" via `getActivityStatMetaProperty()` |

**Still intentionally different (not gaps):** Admin uses `<x-ui.admin-page-header>`; Patient/Physio share `notif-page__header`. Sidebar badge chrome differs (LaralCN vs Filament) but both use danger red.

---

## Recent Fixes (2026-07-29)

### Unread attention + sidebar (earlier same day)

| Fix | Issue | Panels affected |
|-----|-------|-----------------|
| Unread marker color | Blue primary dot on Patient unread rows | All (CSS shared) |
| Unread row tint | Blue tint instead of red attention bg | All (CSS shared) |
| Sidebar badge visibility | `x-show="$store.sidebar.isOpen"` hid badge on non-collapsible Patient sidebar | Patient |
| Broadcast modal guard | Admin broadcast partial rendered on Patient page (undefined `$broadcastRecipientPreviewCount`) | Patient (crash fix) |
| Patient panel tokens | Missing `.fi-panel-patient .notif-page` CSS variables | Patient |

### Patient cosmetic parity (later same day)

| Fix | Change |
|-----|--------|
| Mark-all + bulk bar | Patient uses shared PCD button markup; loads `patientCaseDetail.css` on notifications page |
| Page padding | `.fi-panel-patient .notif-page { padding: 0 }`; duplicate Filament header hidden when `.notif-page` present |
| Activity stat copy | `BaseNotificationsPage::getActivityStatMetaProperty()` — Patient: "Account updates"; Admin/Physio: "Practice updates" |

---

## Test Verification

**Command run:**

```bash
docker compose exec -T app php artisan test \
  tests/Feature/Notifications/ \
  tests/Feature/Filament/Admin/AdminBroadcastNotificationTest.php \
  tests/Feature/Filament/Admin/NotificationDetailModalTest.php \
  tests/Feature/Filament/Physio/NotificationDetailModalTest.php \
  tests/Feature/Filament/Patient/NotificationsPageTest.php
```

**Result:** 62 passed, 194 assertions, 0 failed, 0 skipped

### Coverage by panel

| Panel | Test files | Key assertions |
|-------|------------|----------------|
| All | `NotificationsPageTest.php` | Route access, scoping, bulk delete, pagination |
| All | `SidebarUnreadNotificationBadgeTest.php` | Badge placement, polling, refresh, red marker |
| Admin | `AdminBroadcastNotificationTest.php` | Broadcast flow, recipient preview, confirm |
| Admin | `NotificationDetailModalTest.php` | Detail, auto-read, sidebar refresh, export |
| Physio | `NotificationDetailModalTest.php` | Detail, auto-read, auth isolation |
| Patient | `NotificationsPageTest.php` | Access, tabs, actions, empty states, badge null |

---

## Manual QA Checklist

Use this for eyeball verification after changes:

- [ ] **Admin** — Sidebar shows red badge count on Notifications; unread row has red dot; Unread stat/filter badges red; Broadcast button visible; mark-all works
- [ ] **Physio** — Same unread red styling; no Broadcast; PCD mark-all; badge beside Notifications (not Settings)
- [ ] **Patient** — Sidebar red badge visible (non-collapsible); unread row red dot; mark-all works; guardian sees ward notifications in inbox + badge count
- [ ] **All** — Opening unread detail marks read and decrements badge without full reload; filter tabs update counts; bulk select + delete works

---

## Conclusion

**Flow parity: ✅ Complete.** All three panels use the same inbox engine, service layer, modal pattern, and sidebar badge refresh mechanism.

**Design parity: ✅ Complete for inbox chrome.** Unread attention (red) is unified. PCD buttons, page inset, and activity copy aligned on Patient. Panel brand colors and sidebar shell remain intentionally different.

**Test status:** Re-run after cosmetic parity pass (see below).
