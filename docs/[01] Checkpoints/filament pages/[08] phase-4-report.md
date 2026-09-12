# Phase 4 report — Admin TherapistDetails read-model + plan orchestration

**Date:** 2026-09-12  
**Status:** ✅ Complete  
**Plan:** `[01] phased-fat-pages-plan.md` Phase 4

---

## What changed

### Domain (new)

| Piece | Path |
|-------|------|
| Detail Query | `app/Domains/Therapists/Queries/LoadTherapistAdminDetailQuery.php` |
| Detail DTO | `app/Domains/Therapists/DTO/TherapistAdminDetailData.php` |
| Plan chain Action | `app/Domains/Subscriptions/Actions/AssignPlanSubscriptionWithOptionalExtraDaysAction.php` |
| Plan chain Data/Result | `AssignPlanSubscriptionWithOptionalExtraDaysData` / `…Result` |
| Duration parser | `app/Domains/Subscriptions/Support/PlanDurationTokenParser.php` + `ParsedPlanDurationToken` |
| Export status Query | `app/Domains/Exports/Queries/GetTherapistExportStatusQuery.php` |
| Export status DTO | `app/Domains/Exports/DTO/TherapistExportStatusData.php` |

### Repository / helpers

- `ITherapistRepository::findByIdForAdminDetail`
- `TherapistUsageFormatter::formatPatientLimitBreakdown`

### Policy

- `TherapistProfilePolicy::assignPlan` (admin-only); `view`/`update` keep admin + owning physio
- `SubscriptionPolicy::assignForTherapist` (admin)
- Page authorizes plan / manual days / referral gift / detail view

### Page thinned

`TherapistDetails`:

- `loadTherapist` → Query + property apply; storage/export/WhatsApp remain side-effects
- `submitPlanSubscription` → Livewire validate → Action → Result notifications
- `refreshExportStatus` → Query DTO

---

## Behaviour freeze

| Concern | Freeze |
|---------|--------|
| Duration tokens | `1` / `d:N` / `c:N` |
| Partial success | Plan OK + extra days fail → warning notification |
| Alpine `plansPayload` | Untouched |
| Subscription ends-state | Same `none` / `active` / `expiring` / `expired` derivation |
| Whish / billing | Not touched |

---

## Tests

| Suite | Result |
|-------|--------|
| `PlanDurationTokenParserTest` | ✅ |
| `AssignPlanSubscriptionWithOptionalExtraDaysActionTest` | ✅ |
| `TherapistPoliciesTest` | ✅ |
| `TherapistDetailsSubscriptionAssignmentTest` | ✅ |
| `TherapistDetailsExportTest` | ✅ |
| `TherapistDetailsToggleTest` + `EditTest` | ✅ |

---

## Exit criteria

- [x] `loadTherapist` is a Query call
- [x] Plan assign multi-step outside Page
- [x] Pest green

**Next:** Phase 5 — Income statement period report
