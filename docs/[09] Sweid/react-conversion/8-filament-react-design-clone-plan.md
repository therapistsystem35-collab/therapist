# Filament → React design clone plan (full)

**Date:** 2026-11-01  
**Status:** Planning only — no implementation in this doc.  
**Authority for old UI:** Filament LaralCN at git `a23a041e` (trees removed in Phase 5 wipe `0d80a984`).  
**Authority for React theme tokens:** `resources/css/react-theme.css`, `.cursor/rules/react-theme.mdc`.  
**Related:** [3-conversion-steps-outline.md](./3-conversion-steps-outline.md), [5-phase1-frontend-inventory.md](./5-phase1-frontend-inventory.md), [7-phase4-parity-matrix.md](./7-phase4-parity-matrix.md).

---

## 0. Goal

Clone the **same application experience** users had in Filament into the React SPA under `/app`:

1. **Same visual system** — brand colors, Manrope, surfaces, frames, login gradient, loaders.  
2. **Same portal chrome** — LaralCN sidebar groups, framed inset, topbar (crumbs + center page search + avatar menu), account footer.  
3. **Same information architecture** — every Filament nav page and nested/hidden page, with the same primary actions (modals, tabs, exports).  
4. **Same interaction patterns** — Pattern A filters, FormModal, busy buttons, empty states, content-region page loader.

**Out of scope for restore:** bringing Filament/Livewire packages back. Rebuild in React + existing Domain Actions/APIs.

**URL map**

| Old Filament | React SPA |
|--------------|-----------|
| `/admin-dashboard/…` | `/app/admin/…` |
| `/physio-dashboard/…` | `/app/physio/…` |
| `/patient-dashboard/…` | `/app/patient/…` |
| Blade `/login` | Prefer visual parity on `/app/login` (JSON Fortify); Blade login may stay for non-SPA entry |

---

## 1. Design system (must match)

### 1.1 Brand & 60-30-10

| Panel | Accent | Hover | Soft |
|-------|--------|-------|------|
| Admin | `#3E6AB3` | `#345A98` | `#E8EEF7` |
| Physio / auth default | `#1A6B9E` | `#155A7F` | `#E8F2F8` |
| Patient | `#0EA5E9` | `#0284C7` | `#E0F2FE` |

Frame (physio/patient colored shell): blue `#2080BE` → green `#4EAE92` gradient around inset card.  
Admin shell: **light** sidebar `#F8FAFC`, no gradient frame (Filament admin LaralCN).

Surfaces: bg `#F8FAFC`, surface `#FFF`, text `#0F172A`, muted `#6B7280`, border `#E5E7EB`.  
Semantic: success `#639922`, warning `#B8791F`, error `#DC2626`, info `#0369A1`.  
Type: **Manrope** only for SPA panels. Icons: **Heroicons**. Charts: **Chart.js**. Calendar: **FullCalendar**.

React must use `tl-*` / `data-panel` — no ad-hoc `sky-*`/`zinc-*` as brand.

### 1.2 Shell geometry (Filament LaralCN)

```
┌─────────────────────────────────────────────────────────────┐
│ [gradient/light frame]                                      │
│  ┌──────────┐  ┌──────────────────────────────────────────┐ │
│  │ Brand    │  │ Topbar: trigger | crumbs | SEARCH | avatar│ │
│  │ Nav      │  │──────────────────────────────────────────│ │
│  │ groups   │  │ Body (scroll) + page loader on navigate  │ │
│  │          │  │                                          │ │
│  │ Account  │  │ Page content                             │ │
│  │ footer   │  │                                          │ │
│  └──────────┘  └──────────────────────────────────────────┘ │
└─────────────────────────────────────────────────────────────┘
```

| Chrome piece | Filament behavior | React target |
|--------------|-------------------|--------------|
| Sidebar brand | White logo on colored; light logo/icon on admin; collapse → icon | Same assets under `public/Images/` |
| Nav | Collapsible **groups** with localStorage | `SidebarNavGroup` + grouped `ROLE_ROUTES` |
| Account footer | Avatar + name + email → settings; icon logout | Same |
| Topbar search | Admin + Physio only; ⌘K; “Search pages…” | `PanelPageSearch` |
| Avatar menu | Admin/Physio: Sign out; Patient: Profile + Sign out | `AvatarMenu` |
| Theme | Physio header Colored/White/Dark; Patient via profile | Header control + `data-theme` |
| Login | `auth-theme-gradient` + card 440px | Port `public/css/login.css` into SPA auth |
| Loader | Brand wipe `#tl-css-gate` / content-region | `NavigationLoadingGate` + shared page-loader CSS |

Reference (git `a23a041e`):  
`resources/views/filament/{admin,physio,patient}/laralcn/shell-open.blade.php`,  
`filament/shared/panel-page-search*.blade.php`,  
`filament/shared/laralcn/sidebar-*.blade.php`,  
`public/css/filament/*/laralcn-sidebar.css`,  
`public/css/login.css`, `public/css/shared/page-loader.css`.

### 1.3 Shared UI patterns (page interiors)

| Pattern | Filament | React owner |
|---------|----------|-------------|
| Page title + actions | Blade headers | `PageHeader` |
| Stats | Cards | `StatCard` |
| Lists | Tables + Apply/Clear filters | `FilterBar` + `DataTableShell` + `ListPager` |
| Empty | Empty illustrations | `EmptyState` (true empty vs filtered) |
| Modals | Livewire/Alpine | Always-mounted `FormModal` |
| Busy | Submit loaders | `Button busy` + heartbeat where needed |
| Notifications | Inbox page + badge | Shared `NotificationsPage` + unread badge |
| Exports | Queue + auto-download | Existing export APIs + toast/download gate |
| SurveyJS / Pain map | Page islands | `SurveyFillModal`, `PainMapModal` |

---

## 2. Phased delivery

Work **chrome first**, then **close MISSING pages**, then **deepen Partial actions**. Each phase = vertical slices with Pest Spa tests where APIs change.

### Phase A — Auth visual clone

**Deliver**

- Port login gradient + SVG motif + `.login-card` rhythm into SPA (`react-auth.css` or shell auth section).  
- Rebuild `/app/login` and `/app/two-factor` to match Blade: home button, logo crop, taglines, field chrome, password toggle, turnstile slot, footer.  
- Keep Fortify JSON + local Turnstile bypass on localhost.

**Done when:** side-by-side screenshot of Blade `/login` vs `/app/login` is recognizably the same composition.

### Phase B — Portal chrome clone (all panels)

**Deliver**

1. Topbar: breadcrumbs + centered page search (Admin/Physio) + right `AvatarMenu`.  
2. Sidebar: collapsible groups; Filament-like labels; account footer (avatar, email, settings link, icon logout).  
3. Physio theme selector (Colored/White/Dark) on header; CSS vars on `.tl-shell`.  
4. Brand `NavigationLoadingGate` on route change (content region).  
5. Optional first-paint gate in `spa.blade.php`.

**Search catalog:** all nav + deep routes (patient folder, admin details) from routing map below.  
**Patient:** no center search (Filament omitted it).

**Done when:** chrome matches Filament shell screenshots for admin (light), physio (framed), patient (framed).

### Phase C — Admin IA + missing surfaces

Promote Ops-buried and **MISSING** Admin Filament pages into first-class SPA routes (or explicit Ops sections with Filament-equivalent actions). Priority order:

1. People: Admins, Leads (full CRUD, not list-only).  
2. Library: Exercises (+ detail), Templates, Library import.  
3. Business: Billing, Whish Pay, AI Brief Limits; deepen Plans/Expenses/AI Usage.  
4. Content: Blog posts CRUD + Blog categories.  
5. System: Seeds; DB backup download; deepen Contacts/Storage/Activity.  
6. Therapist detail tabs: subscription, quota, activity, export.

Nav groups must mirror Filament: **People · Library · Content · Business · System** (+ Dashboard).

### Phase D — Physio depth (nested clinical)

Close Partial/MISSING:

1. Exercise library create/edit + **exercise details** (docs upload/delete).  
2. **SurveyJS template designer** (`templates/create`).  
3. Shell modals: daily briefing, expiry notice, referral gift (when APIs exist).  
4. Case/session parity audit: documents, payments, templates, exercises, AI brief — match Filament action set.  
5. Immersive chrome: hide topbar on appointments / template designer (sidebar stays).

### Phase E — Patient depth

1. Profile appearance / theme parity with Filament Profile.  
2. Reports-access + PDF flows audit.  
3. Nested-active nav when on case/therapist under Home.  
4. Avatar menu “Profile & appearance”.

### Phase F — Hardening

- Pest Spa for new APIs; visual smoke checklist per portal.  
- Retoken remaining `sky-*`/`zinc-*` in pages touched.  
- Update [7-phase4-parity-matrix.md](./7-phase4-parity-matrix.md) when each surface hits **React = Done**.  
- Update [3-conversion-steps-outline.md](./3-conversion-steps-outline.md) status for this design-clone track.

---

## 3. Full page inventory (Filament → React)

**Legend:** **Done** = SPA route + primary actions; **Partial** = route exists, actions thin; **MISSING** = no SPA owner.

### 3.1 Admin

#### Shell / chrome

| Item | Filament | React now | Target phase |
|------|----------|-----------|--------------|
| Light LaralCN shell | Yes | Partial (sidebar only) | B |
| Page search ⌘K | Yes | MISSING | B |
| Avatar Sign out | Yes | Sidebar button only | B |
| Grouped nav | Yes | Flat / Ops hub | B+C |

#### Root & hidden details

| Page | Old URL | SPA | Actions (Filament) | Status |
|------|---------|-----|--------------------|--------|
| Dashboard | `/admin-dashboard/` | `/app/admin` | Stats, CTAs | Done (content); chrome B |
| Therapist details | `therapist-details?therapist_id=` | `/app/admin/therapists/:id` | Tabs: profile edit, resend activation, subscription assign/gift, quota, activity, export | Partial → C |
| Patient detail | `patient-detail?patient=` | `/app/admin/patients/:id` | Edit identity, guardian modals, resend, unlink, hard-delete | Done / deepen C |
| Plan details | `plan-details?plan_id=` | — | Edit plan | MISSING → C |
| Plans view mode | `subscription-plans/view-mode` | — | Preview | MISSING → C |
| Exercise details | `exercise-details?exercise_id=` | — | Edit/delete, docs, session-usage | MISSING → C |

#### People

| Page | Old URL | SPA | Key actions | Status |
|------|---------|-----|-------------|--------|
| Therapists | `/therapists` | `/app/admin/therapists` | Filter, create modal, toggle, delete, open detail | Done |
| Patients | `/patients` | `/app/admin/patients` | Filter, create, detail; list unlink/hard-delete | Partial |
| Admins | `/admins` | `/app/admin/ops/admins` | List + create/update | Partial → C (first-class nav) |
| Leads | `/leads` | `/app/admin/ops/leads` | CRUD | Partial → C |

#### Library

| Page | Old URL | SPA | Key actions | Status |
|------|---------|-----|-------------|--------|
| Exercises | `/exercises` | — | Grid, create/edit, creater filter | MISSING → C |
| Library import | `/exercise-library-import` | — | Import / wipe / backfill | MISSING → C |
| Templates | `/templates` | — | SurveyJS designer CRUD | MISSING → C |

#### Content

| Page | Old URL | SPA | Key actions | Status |
|------|---------|-----|-------------|--------|
| Blog Posts | Resource CRUD | `/app/admin/ops/blog` | List/create/edit, publish | Partial → C |
| Blog Categories | Resource CRUD | — | CRUD | MISSING → C |

#### Business

| Page | Old URL | SPA | Key actions | Status |
|------|---------|-----|-------------|--------|
| Analytics | `/analytics` | `/app/admin/analytics` | Period filters, charts, CSV | Done |
| Subscription Plans | `/subscription-plans` | `/app/admin/ops/plans` | Plan + addon CRUD | Partial → C |
| Billing | `/billing` | — | Payments table, amount update | MISSING → C |
| Company Expenses | `/company-expenses` | `/app/admin/ops/expenses` | Expense + category CRUD | Partial → C |
| Whish Pay | `/whish-pay` | — | Config / ops | MISSING → C |
| AI Usage | `/ai-usage` | `/app/admin/ops/ai-usage` | Charts / usage | Partial → C |
| AI Brief Limits | `/ai-brief-limits` | — | Limits CRUD/toggle | MISSING → C |

#### System

| Page | Old URL | SPA | Key actions | Status |
|------|---------|-----|-------------|--------|
| Settings | `/settings` | `/app/admin/settings` + `/ops/settings` | Profile, password, platform flags, **DB backup** | Partial (backup MISSING) → C |
| Notifications | `/notifications` | `/app/admin/notifications` + ops broadcast | Inbox; broadcast | Done / Partial |
| Contact Submissions | `/contact-submissions` | `/ops/contacts` | Detail, mark viewed, export | Partial → C |
| Storage | `/storage` | `/ops/storage` | Metrics, quota modal | Partial → C |
| System Activity | `/system-activity` | `/ops/activity` | Audit list | Partial → C |
| Errors | `/system-errors` | `/ops/errors` | List, clear | Done |
| Seeds | `/seeds` | — | Run seeders | MISSING → C |

---

### 3.2 Physio

#### Shell / chrome

| Item | Filament | React | Phase |
|------|----------|-------|-------|
| Framed gradient shell | Yes | Partial | B |
| Page search | Yes | MISSING | B |
| Theme Colored/White/Dark | Header selector | MISSING | B |
| Daily briefing / expiry / referral modals | Shell mounts | MISSING / Partial | D |
| Brief usage meter | Sidebar slot | MISSING | D |
| Immersive appointments/designer | Hide header | MISSING | D |

#### Clinical (nav)

| Page | Old URL | SPA | Key actions | Status |
|------|---------|-----|-------------|--------|
| Dashboard | `/` | `/app/physio` | Stats, CTAs, briefing entry | Partial → D |
| Patients | `/patients` | `/app/physio/patients` | Filter, create, pin/reorder, link-existing | Done / deepen D |
| Appointments | `/appointments` | `/app/physio/appointments` | Calendar, book, detail, PDF exports | Done |
| Exercises | `/exercises` | `/app/physio/exercises` | Grid; Filament create/edit/docs; React pin-heavy | Partial → D |
| Exercise details | `exercises/details?exercise=` | — | Update/delete, docs | MISSING → D |
| Templates | `/templates` | `/app/physio/templates` | List; designer on create route | Partial → D |
| Edit/create template | `templates/create?template_id=` | — | SurveyJS designer save | MISSING → D |

#### Business (nav)

| Page | Old URL | SPA | Key actions | Status |
|------|---------|-----|-------------|--------|
| Analytics | `/analysis` | `/app/physio/analytics` | Charts, export, book from chart | Done |
| My Income | `/income-statement` | `/app/physio/income` | Statement, export, category CRUD | Done |
| Subscription | `/subscription` | `/app/physio/subscription` | Status, history, locked state | Done |

#### Account (nav)

| Page | Old URL | SPA | Key actions | Status |
|------|---------|-----|-------------|--------|
| Settings | `/settings?section=` | `/app/physio/settings` | Profile, locations, reminders, security; Filament exercise defaults | Partial → D |
| Notifications | `/notifications` | `/app/physio/notifications` | Inbox | Done |

#### Nested patient folder (no Filament nav)

| Page | Old URL | SPA | Key actions | Status |
|------|---------|-----|-------------|--------|
| Patient profile | `patients/profile?patient_id=` | `/app/physio/patients/:patientId` | Save fields, reminders, unlink; global docs (Filament) | Partial → D |
| Cases list | `patients/cases?…` | `…/cases` | List, create case | Done |
| Case detail | `patients/case?…` | `…/cases/:caseId` | Edit/reopen/delete case; sessions; templates; docs; pain map; AI brief | Partial → D |
| Session | `patients/session?…` | `…/sessions/:sessionId` | Notes, payment, templates, Survey fill, exercises, delete | Partial → D |
| Case documents | `patients/case-documents?…` | Folded into case | Upload/delete | Partial → D |
| Medical history | `patients/medical-history?…` | `…/medical-history` | Tabbed CRUD sections | Done |
| Subjective info | `patients/subjective-info?…` | Folded into profile | Intake / booking | Partial → D |
| Patient appointments | `patients/appointments?…` | `…/appointments` | List, book/edit | Done |

---

### 3.3 Patient

| Page | Old URL | SPA | Key actions | Status |
|------|---------|-----|-------------|--------|
| Home (Reports) | `/` | `/app/patient` | Cases/therapist cards; access approve/decline; PDF | Done |
| Profile | `/profile` | `/app/patient/settings` | Identity, guardian transfer, reminders, 2FA/devices, **theme** | Partial → E |
| Case detail | `/case/{id}` | `/app/patient/cases/:caseId` | Read case; exercises modal; PDF | Done |
| Therapist detail | `/therapist/{id}` | `/app/patient/therapists/:patientId` | Read | Done |
| Notifications | `/notifications` | `/app/patient/notifications` | Inbox | Done |

Chrome: framed shell, avatar Profile+logout, no page search — Phase B+E.

---

## 4. Nested page & action matrix (clinical spine)

Physio patient folder is the highest-risk nested tree. Target structure:

```
/app/physio/patients
  └─ :patientId                          Profile (tabs/sections)
       ├─ appointments
       ├─ cases
       │    └─ :caseId                   Case overview
       │         └─ sessions/:sessionId  Session workspace
       └─ medical-history
```

**Case overview actions to keep parity with Filament**

- Edit case fields / referral  
- Reopen / delete case  
- Create session  
- Pain map open/save  
- AI brief generate/view  
- Assign/remove case templates + Survey fill  
- Document upload/delete  
- Navigate sessions  

**Session workspace actions**

- Save notes / treatment  
- Quick payment  
- Assign/remove session templates + Survey fill  
- Add/remove exercises (picker + filters)  
- Delete session  

**Admin therapist detail nested tabs**

- Profile | Subscription | Quota | Activity | Export  

---

## 5. Implementation notes (when executing later)

1. **Do not** reinstall Filament/Livewire. Port CSS/behavior from git + live `public/css/login.css` / `page-loader.css`.  
2. Prefer extract-to-Action + Spa API + `tests/Feature/Spa` for every new write.  
3. EncryptedId on all public patient/case/session/exercise params; authorize in controllers.  
4. One React owner per mutation (FormModal pattern).  
5. Update parity matrix row-by-row as Phase C–E lands.  
6. Visual QA: screenshot Filament (from staging backup / docs / memory of `a23a041e` UI) vs `/app` per portal chrome before claiming Phase B done.

---

## 6. Acceptance checklist (program level)

- [ ] `/app/login` matches Blade login composition (gradient, card, logo, CTAs).  
- [ ] Admin/Physio/Patient shells match LaralCN (frame vs light, groups, search rules, avatar).  
- [ ] Every Filament **nav** item has a React destination (first-class or documented Ops equivalent with same actions).  
- [ ] Every **MISSING** row in §3 has an owner issue/batch or is explicitly deferred with reason.  
- [ ] Nested physio clinical spine actions in §4 work without Filament.  
- [ ] Brand page loader on SPA navigations.  
- [ ] Theme tokens only via `tl-*` / `data-panel` / `data-theme`.  
- [ ] Outline + parity matrix updated.

---

## 7. Suggested batch tags (execution later)

| Tag | Scope |
|-----|--------|
| `design-A-auth` | Phase A |
| `design-B-chrome` | Phase B |
| `design-C-admin-*` | Per Admin group (people, library, content, business, system) |
| `design-D-physio-*` | Library depth, designer, shell modals, case/session audit |
| `design-E-patient` | Theme/profile chrome |
| `design-F-docs-qa` | Matrix + outline + smoke |

This document is the **design-clone backlog**. Do not treat Phase 5 wipe as “UI finished” — production SPA chrome and many Admin/Physio surfaces still need this plan executed.
