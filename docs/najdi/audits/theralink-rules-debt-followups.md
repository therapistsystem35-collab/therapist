# TheraLink rules debt (Najdi commits on `work/from-play`)

**Status:** open — fix later, do not expand.  
**Audited:** 2026-11-22 against `.cursor/rules/theralink.mdc` (React-only SPA, DDD, API, tests).  
**Author under review:** Najdi (`therapistsystem35@gmail.com` / `najdihussein2025`). ~130 non-merge commits on this branch vs merge-base `e266e62`.  
**Verdict:** SPA/UI/CSS/guards = **did not follow**. Admin API + site SSR = **mostly followed**. Backend booking-era = **mixed / old-stack debt**.

This doc is the backlog. Each item: rule broken → evidence → smallest fix → done when. Prefer one vertical slice per PR (kit the page, delete its skin/hex, drop its guard exemption in the same change).

---

## How to use this list

1. Pick a **P0/P1** area below; do not open a new skin or a new `*_PARITY_EXEMPT` entry.
2. Fix the page/component to the kit + tokens.
3. Remove that path from every parity exempt list that named it (search `PARITY_EXEMPT`).
4. Run tier 2 for the change: Architecture guards + `tsc` / lint (and area Pest/Vitest if touched).
5. Mark the item done here (or delete the row) in the same PR.

**Authority:** `theralink.mdc` wins over any “match Filament pixel-for-pixel” recon doc under `docs/najdi/audits/`.

---

## P0 — Architecture guards (stop the debt from growing)

Najdi introduced the “production parity, remove later” exempt machinery in `a985dc14f` (expanded in `def848f15` and later parity commits). Guards still exist, but they skip the worst files.

### Exempt lists to empty over time

| Guard file | Constant | Introduced / expanded |
|---|---|---|
| `tests/Unit/Architecture/DesignSystemContractGuardTest.php` | `DESIGN_SYSTEM_PARITY_EXEMPT_FILES` | `a985dc14f`, site controls in `def848f15` |
| `tests/Unit/Architecture/UiDebtGuardTest.php` | `UI_DEBT_PARITY_EXEMPT_FILES` | `a985dc14f` |
| `tests/Unit/Architecture/PortalTokenGuardTest.php` | `PORTAL_TOKEN_PARITY_EXEMPT_FILES` | `a985dc14f` |
| `tests/Unit/Architecture/DesignSystemTokenGuardTest.php` | `DESIGN_SYSTEM_TOKEN_PARITY_EXEMPT_FILES` | `a985dc14f` |
| `tests/Unit/Architecture/InlineStylesGuardTest.php` | `INLINE_STYLES_PARITY_EXEMPT_FILES` | physio shell parity |
| `tests/Unit/Architecture/SpaIconImportGuardTest.php` | `SPA_ICON_PARITY_EXEMPT_FILES` | patient icons |
| `tests/Unit/Architecture/UiLayerImportGuardTest.php` | layer exempt paths | `RemindersPreview`, `BookingInfo` |
| `tests/Support/ReactOnlyDebt.php` / `scripts/ui-debt.sh` | parity skips for tm-/fi-/hardcoded strings | same era |

**Done when:** every `*_PARITY_EXEMPT*` constant is empty (or deleted) and the matching test still passes.

**Rule while fixing:** never add a new exempt path. If a guard fails, fix the page — do not widen the list.

---

## P0 — Filament-ported CSS skins (~10k lines)

Allowed CSS: portal sheets (`tokens.css`, `admin|physio|patient.css`, site pages, canvas FullCalendar/Survey/pain-map).  
**Not allowed as the long-term pattern:** page skins copied from `public/css/filament/**` with hard hex / Filament class recipes.

| File | ~LOC | Commit | Source / note |
|---|---:|---|---|
| `resources/js/spa/styles/reminders-skin.css` | 1242 | `be0549c9a` | Ported from Filament `reminders.css` + `feature-lock-screen.css`; defines `--physio-*` hex; imported from `physio.css` |
| `resources/js/spa/styles/templates-skin.css` | 537 | `c6f88b4fb` | Filament templates list skin; scoped `[data-templates-skin]` |
| `resources/js/spa/styles/settings-skin.css` | 216 | `a985dc14f` | Settings parity skin |
| `resources/js/spa/pages/auth/login.css` | 971 | `a93e2fa32` | Login/password recovery production port |
| `resources/js/spa/styles/patient-shell.css` | 1144 | `a985dc14f` | Patient shell / laralcn-era port |
| `resources/js/spa/styles/patient-tokens.css` | 360 | `a985dc14f` | Patient Filament tokens; hex; on portal-token exempt list |
| `resources/js/spa/styles/patient/home.css` | 806 | `a985dc14f` | Patient home |
| `resources/js/spa/styles/patient/profile.css` | 1578 | `a985dc14f` | Patient profile |
| `resources/js/spa/styles/patient/case-detail.css` | 1056 | `a985dc14f` | Patient case |
| `resources/js/spa/styles/patient/therapist-detail.css` | 510 | `a985dc14f` | Therapist detail |
| `resources/js/spa/styles/patient/book-appointment.css` | 202 | `a985dc14f` | Book appointment |
| `resources/js/spa/styles/patient/notifications.css` | 276 | `a985dc14f` | Notifications |
| `resources/js/spa/styles/booking-public.css` | 1306 | `a985dc14f` / `bd55a20e6` | Public booking palette/`tlb-*` |

**Smallest fix per skin:** rebuild the page with kit components + token classes → delete the skin file and its `@import` → drop related exempt paths.

**Done when:** those skin files are gone; pages use kit only; `PortalTokenGuard` / `UiDebtGuard` pass without exemptions for them.

---

## P1 — SPA UI rule breaks (pages / shells)

Rules: pages import only `@/components/common/**`; layout-only `className` allowlist; colors from shadcn tokens; no `className` on kit components; icons only via `@/components/common/icons`; dialogs = `FormModal`/`ConfirmModal` + `useFormModal` for forms; menus = `DropdownMenu`; status = soft `Badge` tones.

### Direct layer violations

| Path | Evidence | Commit | Fix |
|---|---|---|---|
| `resources/js/spa/pages/physio/settings/RemindersPreview.tsx` | `import … from 'lucide-react'`; `import … from '@/components/ui/radio-pill-group'`; hex utilities; hardcoded EN/AR WhatsApp body | `44efd506b` | Use kit `Icon` + common radio/pill; move copy to `lang/{en,ar}`; remove UiLayer + PortalToken + UiDebt exemptions |
| `resources/js/spa/components/common/booking-settings/BookingInfo.tsx` | `import { Tooltip as Tip } from 'radix-ui'` | `44efd506b` | Use kit `Tooltip` / common wrapper; remove UiLayer exemption |
| `resources/js/spa/components/common/booking-settings/classes.ts` | Filament `.tm-input` / `.tm-btn` class recipes as strings | `44efd506b` | Delete; fold into kit variants |
| `resources/js/spa/shells/patient/PatientAccountMenu.tsx` | Hand-rolled `role="menu"` instead of `DropdownMenu` | `a985dc14f` | Rebuild on kit `DropdownMenu` |
| `resources/js/spa/pages/patient/components/CaseIcons.tsx` | Inline Heroicon SVGs | `a985dc14f` | Named exports from `@/components/common/icons`; drop SpaIcon exemption |
| `resources/js/spa/pages/patient/components/HomeIcons.tsx` | same | `a985dc14f` | same |
| `resources/js/spa/shells/patient/icons.tsx` | same | `a985dc14f` | same |
| `resources/js/spa/shells/physio/GlobalPopups.tsx` | `Button className=…`; `style={{…}}`; solid-ish status fills | `44efd506b` | Kit props/variants; remove InlineStyles + DesignSystemToken exemptions |
| `resources/js/spa/pages/physio/patients/case/session/EditSessionModal.tsx` | `FormModal` + hand-wired 422/`useOpenFields`, not `useFormModal` | `946d5343e` | `useFormModal(mutation)` + `{...form.modal}` (ref: `pages/admin/Admins.tsx`) |

### Page styling / hex (exempted instead of kit’d)

These pass only because they sit on parity exempt lists. Replace styling with kit + tokens, then remove exemptions.

| Path | Typical debt | Also listed in |
|---|---|---|
| `pages/shared/NotificationsPage.tsx` | `border-[#e5e7eb]`, `bg-[#f9fafb]`, `className` on `Button`, Filament comment sizing | DesignSystemContract, UiDebt, PortalToken |
| `pages/physio/settings/CategoriesTab.tsx` | hex borders/text; solid status pills | DesignSystemContract, UiDebt, PortalToken |
| `pages/physio/settings/PracticeTab.tsx` | hex storage pills | DesignSystemContract, UiDebt, PortalToken |
| `pages/physio/settings/RemindersPreview.tsx` | hex phone mock UI | DesignSystemContract, UiDebt, PortalToken, UiLayer |
| `pages/physio/DashboardPage.tsx` | non-layout page classes / chips | DesignSystemContract, UiDebt |
| `pages/physio/Settings.tsx` + `settings/BookingTab.tsx` + `settings/booking/*Card.tsx` | booking quiet-button class stacks, raw anchors | DesignSystemContract (and related) |
| `pages/physio/settings/SecurityTab.tsx` | hex / non-token styling | PortalToken |
| `pages/booking/screens/*.tsx` (`LandingScreen`, `DetailsScreen`, `ReviewScreen`, `parts.tsx`) | `tlb-*` / `text-tl-*` page classes | booking-public.css era (`bd55a20e6`) |
| Patient pages: `BookAppointmentPage`, `CaseDetailPage`, `HomePage`, `CaseExercisesModal` | parity markup + CSS skins | DesignSystemContract, UiDebt |

**Full DesignSystemContract exempt snapshot** (empty this list over time):

```
pages/patient/BookAppointmentPage.tsx
pages/patient/CaseDetailPage.tsx
pages/patient/HomePage.tsx
pages/patient/PatientTrail.test.tsx
pages/patient/components/CaseExercisesModal.tsx
pages/shared/NotificationsPage.tsx
shells/patient/PatientAccountMenu.tsx
shells/patient/PatientLayout.tsx
shells/patient/PatientLocaleToggle.tsx
shells/patient/PatientSidebarBody.tsx
components/common/SettingsCard.tsx
components/common/booking-settings/classes.ts
pages/physio/DashboardPage.tsx
pages/physio/Settings.tsx
pages/physio/patients/case/session/ExerciseDetailsModal.tsx
pages/physio/settings/BookingTab.tsx
pages/physio/settings/CategoriesTab.tsx
pages/physio/settings/LocationFormModal.tsx
pages/physio/settings/PracticeTab.tsx
pages/physio/settings/RemindersPreview.tsx
pages/physio/settings/RemindersTab.tsx
pages/physio/settings/SecurityTab.tsx
pages/physio/settings/booking/StatusCard.tsx
pages/physio/settings/booking/TimeOffCard.tsx
pages/physio/settings/booking/WhereWhenCard.tsx
shells/physio/GlobalPopups.tsx
shells/physio/LocaleToggle.tsx
site/ui/controls.tsx   # site-only raw controls are OK; keep only if still needed for SiteNoClientKit
```

---

## P1 — Backend / DDD / API

### React-era Admin (mostly good; fix these)

| Path | Evidence | Commit | Fix |
|---|---|---|---|
| `app/Http/Controllers/Api/Admin/AdminPatientController.php` | `saveGuardianPhone()` + `store`/`activation` branch: finds guardian, builds DTO, maps `RuntimeException` → 422 inside controller | `224c905cd` | Move orchestration into an Action (or extend existing guardian/patient Actions). Controller: authorize → Rules → DTO → Action → Resource only |
| Same controller | Blog/exercise helpers wiring EncryptedId option matching / label maps in controller | `224c905cd` | Push into Resource/Presenter/Service |

Admin API parity otherwise followed: `*Rules`, JsonResources, Gate, EncryptedId, Pest auth/403/validation/shape.

### Booking DTOs (methods + Eloquent on result types)

Rules: DTOs = readonly promotion only, **no methods**; queued/result payloads should not carry Eloquent as a habit.

| Path | Evidence | Commit era | Fix |
|---|---|---|---|
| `app/Domains/Booking/DTO/UpdateBookingSettingsData.php` | `toAttributes(): array` | `d4376042d` | Move mapping into Action/Service; DTO stays data-only |
| `app/Domains/Booking/DTO/AcceptBookingRequestResult.php` | `accepted()`; holds Eloquent models | booking T-series | Split status flag + scalar IDs (or a Presenter); drop methods |
| `app/Domains/Booking/DTO/CreateBookingRequestResult.php` | `created()` method | booking T-series | same |

### Other backend smells (lower priority / era debt)

| Path | Evidence | Note |
|---|---|---|
| Meta WhatsApp channel (Automation) | empty / soft `catch (\Throwable)` around logging / post-send record | Do not swallow; report + rethrow or handle curated cases only |
| `IBookingRequestRepository`, `IExerciseShareRepository`, … | `I*` used for non-polymorphic repos | Rename to concrete when touched; `I*` only for drivers |
| Events like `WhatsAppMessageFailed` | `final class` + readonly props, not `final readonly class` | Cosmetic when touched |
| `AppointmentDeleting` | intentionally in-transaction (documented) | Keep documented exception; do not copy the pattern |

---

## P2 — i18n

| Path | Evidence | Fix |
|---|---|---|
| `pages/physio/settings/RemindersPreview.tsx` | Hardcoded WhatsApp EN/AR strings in JSX | `lang/{en,ar}` + `t()`; remove ReactOnlyDebt skip if any |
| Reminder list server labels | English appointment/day/`sends_at` from `TherapistReminderLogService` (see `physio-reminders-main-parity.md`) | Localize in PHP; client stops wrapping English in `Ltr` |

Recent Najdi lang work (`b93941a9d` and similar) generally paired `en` + `ar` — keep that; do not add one-locale keys.

---

## P2 — Tests / process debt (historical)

| Item | Evidence | Status |
|---|---|---|
| Browser e2e | `tests/Browser/Physio/AppointmentsCalendarSmokeTest.php` in `5d72b87e8` | Already removed from tree — do not bring back |
| Livewire UI Pest | Heavy `Livewire::test(...)` in old booking Feature tests | Prefer domain/API contract tests; delete Livewire tests when the Filament surface is gone |
| Reflection / structure tests | e.g. booking review tests inspecting method params | Do not add; delete when touched |
| Markup ceilings | `page-markup-ceilings.php` | May only fall; Najdi lowered some — keep lowering when counts drop |

---

## What Najdi *did* follow (do not “fix”)

Keep these patterns; they match the rules:

- Admin API shape (`224c905cd`): authorize → `*Rules` → DTO/Action → JsonResource / `MutationResultResource`; Feature tests for auth, 403, 422 field names, JSON shape.
- Site SSR (`a1fa6eae9`, marketing ports): no client kit in `resources/js/site`; `SiteNoClientKitGuardTest`; enhance scripts stay vanilla.
- Bilingual string batches for physio/admin on several parity commits.
- Deleting old `public/css/filament/**` from the tree (skins moved into SPA — still debt, but Filament runtime CSS is gone).
- Booking domain Actions/events with scalar IDs and many tenant isolation tests (domain side), even where UI was Filament-era.

---

## Suggested fix order (later)

1. **Stop the bleed:** refuse new `*_PARITY_EXEMPT` entries and new `*-skin.css` files (team agreement / review checklist).
2. **Quick kit wins:** `RemindersPreview` + `BookingInfo` (layer imports) → drop UiLayer exemptions.
3. **NotificationsPage** → kit + tokens → drop three exempt lists.
4. **Physio settings tabs** (Categories / Practice / Security / booking cards) → kit → delete `settings-skin.css`.
5. **Reminders page** → kit list patterns → delete `reminders-skin.css`.
6. **Templates list** → kit → delete `templates-skin.css`.
7. **Patient panel skins** (largest LOC) → one page at a time → delete `patient/*.css` + shell/tokens ports.
8. **Auth login.css** → kit auth layout.
9. **Public booking `tlb-*`** → booking kit / tokens → shrink `booking-public.css`.
10. **AdminPatientController** guardian orchestration → Action.
11. **Booking DTOs** with methods → data-only when next touched.
12. **Empty all parity exempt constants** and confirm `$PEST tests/Unit/Architecture`.

---

## Related recon docs (context only — not authority)

These explain *why* the skins exist (Filament visual match). They do not authorize keeping the debt:

- `docs/najdi/audits/physio-reminders-main-parity.md`
- `docs/najdi/audits/physio-shell-parity-recon.md` / `physio-shell-parity-status.md`
- `docs/najdi/audits/patient-panel-react-recon.md` / `patient-flow-parity-status.md`
- `docs/najdi/audits/react-login-page-recon.md`
- `docs/najdi/audits/templates-react-recon.md`
- `docs/najdi/audits/settings-notifications-react-recon.md`
- `docs/najdi/audits/admin-ui-ux-phase2/*`

---

## Uncommitted WIP note (not Najdi-attributed yet)

As of the audit, the working tree also had local calendar CSS WIP (`appointments-calendar.css`, `fullcalendar.classic.css`, `fullcalendar.shadcn.css`) with hard hex and purple status (`#6750a4`), plus guard widenings in `InlineStylesGuardTest` / `PortalTokenGuardTest`. Treat the same way: canvas may keep library CSS, but status colors must follow the shared palette tokens — do not add purple outside the design system.
