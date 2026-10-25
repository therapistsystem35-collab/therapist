# React transfer — parent plan (preparation index)

**Date:** 2026-10-25  
**Type:** Parent / program plan (not an implementation plan)  
**Status:** Planning only — no code migration authorized by this document  
**Authority stack:**  
- Product architecture: `docs/[01] Checkpoints/tech-stack-consistency-audit.md`  
- Current UI truth: `docs/[01] Checkpoints/ui-user-flow-reference/`  
- Domain rules: `.cursor/rules/theralink.mdc`

---

## 0. What this document is

This is the **parent plan** for a hypothetical full frontend transfer:

> React owns the entire signed-in (and optionally public) UI.  
> Laravel domain (`app/Domains`, `app/Core`) stays.  
> Filament + Livewire + Blade panel UI is retired over time.

It does **not** tell you how to rewrite page X in React yet.  
It tells you **which child plans and prep docs you must create first**, so a later migration is not guesswork.

### Explicit non-goals of this parent plan

- Choosing React framework details (Vite SPA vs Next, router, state library) beyond a decision checklist
- Writing API payloads or OpenAPI yet (those are child docs)
- Starting Filament deletion
- Redesigning UX “while we are at it”
- Rewriting domain Actions / business rules

### One-line success condition for “ready to migrate”

You can hand any vertical slice (e.g. Physio Patients → Case → Session) to an implementer with:

1. frozen business flow,  
2. frozen API contract,  
3. authz matrix,  
4. UI parity checklist,  
5. test plan,  

…and they do not need to reverse-engineer Blade/Livewire to know what “done” means.

---

## 1. Big picture: what must exist before moving code

Think in five layers. Each layer has its own child plan(s).

```text
L0  Program decisions          → go / no-go, scope, hosting, cutover strategy
L1  Product truth              → business flows, screen inventory, parity rules
L2  Backend API surface        → auth, endpoints, DTOs, errors, IDs, events
L3  Frontend architecture      → app shell, design system, data layer, realtime
L4  Delivery & risk            → phases, tests, dual-run, rollback, ops
```

Do not start React page coding until **L0–L2 for that slice** are written and reviewed.  
L3 can be drafted in parallel after L0. L4 must exist before the first production cutover.

---

## 2. Child plans you need (master checklist)

Create these as separate docs under `docs/[01] Checkpoints/react-transfer/`.  
Suggested filenames are fixed so this parent can link them.

| ID | Doc | Purpose | Depends on | Owner lens |
|----|-----|---------|------------|------------|
| **P00** | `[00] parent-plan.md` (this file) | Index + readiness gates | — | Program |
| **P01** | `[01] go-no-go-and-scope.md` | Why React, what is in/out, panels order, what stays Blade | P00 | Product + Tech lead |
| **P02** | `[02] target-architecture.md` | Monorepo layout, SPA vs SSR, how Laravel serves API, deploy topology | P01 | Tech lead |
| **P03** | `[03] cutover-strategy.md` | Big-bang vs panel-by-panel vs route dual-run; feature flags; rollback | P01, P02 | Tech lead |
| **P04** | `[04] auth-session-plan.md` | Fortify → SPA auth (Sanctum cookie / token), 2FA, activation, logout, device cap | P02 | Backend + Security |
| **P05** | `[05] api-platform-plan.md` | Versioning, errors, pagination, filtering, uploads, EncryptedId, rate limits | P02, P04 | Backend |
| **P06** | `[06] screen-inventory.md` | Every route/page/modal/tab mapped to a future React route | UI flow ref | Product + FE |
| **P07** | `[07] business-flow-catalog.md` | Cross-page workflows frozen (see §4) | P06 + UI workflows | Product + Domain |
| **P08** | `[08] authorization-matrix.md` | Role × panel × action × Policy × tenant guard | P07 | Backend + Security |
| **P09** | `[09] api-endpoint-catalog.md` | Endpoint list grouped by domain/vertical (see §5) | P05–P08 | Backend |
| **P10** | `[10] contract-spec-template.md` | One template for OpenAPI / request-response / error cases | P05 | Backend |
| **P11** | `[11] design-system-parity.md` | Tokens, shells, Pattern A → React modal/loading equivalents | P01 | FE / Design |
| **P12** | `[12] realtime-and-side-effects.md` | Echo/Reverb, badges, exports/PDF, mail links, webhooks callbacks | P05 | Backend + FE |
| **P13** | `[13] data-and-cache-contracts.md` | Cache keys to preserve/bust, eager-load expectations, dashboard series | Domain audits | Backend |
| **P14** | `[14] test-strategy.md` | API Pest + React unit/e2e; what replaces Livewire feature tests | P03, P09 | QA + Eng |
| **P15** | `[15] migration-phases.md` | Ordered vertical slices with entry/exit criteria | All above | Program |
| **P16** | `[16] risk-register.md` | What breaks, dual-run hazards, clinical/tenant risks | P03, P08 | Tech lead |
| **P17** | `[17] ops-and-release.md` | CI, env vars, CORS, CSP, asset hosting, monitoring | P02, P03 | Ops |
| **P18** | `[18] documentation-debt-map.md` | Map existing QA / flow / domain docs → which child plan consumes them | P00 | Program |

**Rule:** Do not invent more parent docs. If something is missing, add a section inside the nearest child plan or a vertical slice pack (see §6).

---

## 3. Existing docs to reuse (do not rewrite from zero)

These already exist and should be **inputs**, not replaced blindly.

| Existing asset | Use it for |
|----------------|------------|
| `ui-user-flow-reference/application-overview.md` | Panels, roles, nav, lockout, login routing → P01, P06 |
| `ui-user-flow-reference/workflows.md` | Seed for P07 business-flow catalog |
| `ui-user-flow-reference/features/*.md` | Per-area screen/action truth → P06, vertical packs |
| `ui-user-flow-reference/shared-ui-patterns.md` | Modals, filters, loading → P11 |
| `ui-user-flow-reference/coverage-report.md` | Gaps / Unverified items that must be resolved before freezing a flow |
| `docs/[05] TheraLink-QA-docs/**` | Acceptance criteria language for P14 and parity checklists |
| `docs/[10] Business Logic/**` | Deployment / business constraints → P17, P01 |
| `tech-stack-consistency-audit.md` | Layering: UI thin, domain fat — React must not eat domain rules |
| Domain code: `app/Domains/*` Actions/Services/Policies | Source of truth for API behavior once UI is stripped |

**Preparation task for P18:** for each Unverified item in the coverage report, either verify in code or mark as a product decision ticket before that flow is frozen.

---

## 4. Business flows you must prepare (P07)

Every multi-page journey needs a frozen flow doc (or a section in P07) with:

- Actors / roles  
- Entry page → exit page  
- Steps (user + system)  
- Branching (errors, locks, empty states)  
- Side effects (mail, WhatsApp, jobs, events, PDFs, payments)  
- Tenant / Policy checks  
- Current Actions/Services involved  
- Target API calls (filled after P09)  
- Parity notes (must-match vs allowed UX change)

### 4.1 Must-have flows (minimum catalog)

Copy/adapt from `ui-user-flow-reference/workflows.md`, then expand until each is API-ready.

| Flow ID | Name | Spans | Why critical |
|---------|------|-------|--------------|
| F01 | Admin provisions therapist → activate → subscribe / Whish | Admin ↔ Auth ↔ Physio ↔ Whish | Money + access |
| F02 | Therapist add/link patient → profile → new case → session | Physio clinical core | Primary product loop |
| F03 | Portal access request → patient approve/decline → reports/PDF | Physio ↔ Patient ↔ Auth | Cross-panel trust |
| F04 | Close / reopen case + write guards | Physio (+ Patient visibility) | Clinical safety |
| F05 | Unlink / hard-delete patient | Physio + Admin | Irreversible ops |
| F06 | Exercise library → session dose → program PDF → public `/e/{token}` | Physio ↔ Public | Content + sharing |
| F07 | Appointment book / edit / reminders / calendar | Physio appointments | Complex UI + timezones |
| F08 | Template create/edit (SurveyJS) → assign → fill on session | Physio templates | Hardest interactive UI |
| F09 | Pain map save/view | Physio case | Specialized canvas UI |
| F10 | Session payment → income statement | Physio finance | Money consistency |
| F11 | Subscription lockout → settings still reachable → renew | Physio account | Access control |
| F12 | Auth: login, 2FA challenge, forgot/reset, activation, suspend/inactive | Auth all panels | Gate for everything |
| F13 | Admin analytics / AI usage / brief limits | Admin business | Read models + quotas |
| F14 | Notifications list / read / realtime badge | All panels | Echo + polling |
| F15 | Exports / PDF / auto-download | Physio + Patient + Admin | Jobs + binary responses |
| F16 | Contact / waiting list / blog (if public moves to React) | Public | SEO decision affects this |

### 4.2 Per-flow freeze checklist (paste into each flow)

- [ ] Happy path steps numbered and role-tagged  
- [ ] Every modal / confirm / busy state listed (even if React restyles them)  
- [ ] Validation rules source named (`*Rules` class or page today)  
- [ ] Policy + tenant guard named  
- [ ] Events/listeners / jobs listed  
- [ ] Unverified items from coverage report resolved or ticketed  
- [ ] Explicit “parity required” vs “UX may change”  
- [ ] Linked target endpoints (P09 IDs)  

**Do not start React for a flow until that flow’s freeze checklist is complete.**

---

## 5. APIs you must prepare (P05 + P09 + per-domain packs)

There is **no** full JSON API today. Preparation means designing and then implementing thin controllers that call existing Actions — not moving rules into React.

### 5.1 Platform API work (before feature endpoints)

Document and decide in P04/P05:

| Platform concern | Prepare |
|------------------|---------|
| Auth session | SPA login/logout, CSRF, cookie domain, Sanctum (or chosen scheme) |
| 2FA | Challenge continuation API equivalent of Fortify views |
| Activation | Token consume endpoints + error pages strategy |
| Identity | Current user + role + panel entitlements bootstrap payload |
| EncryptedId | Public ID format in JSON; never treat as authz |
| Errors | Stable error envelope (validation, 403, 404, 409 domain conflicts, 429) |
| Pagination | Cursor vs page; table overlay parity |
| Filtering | Pattern A/B/C/D/E filter → query params contract |
| Uploads | Multipart, 20 MB cap, progress UX contract |
| Downloads | PDF/export: sync vs job + poll/download URL |
| Realtime | Which channels move to Echo client; auth for private channels |
| Idempotency | Payments / Whish return / subscribe confirms |
| Versioning | `/api/v1/...` policy |

### 5.2 Feature API groups to catalog (P09)

Create endpoint groups. Each group later gets OpenAPI (or equivalent) via P10 template.

#### Auth & account

- Login, logout, session bootstrap  
- Password forgot/reset  
- Activation  
- 2FA challenge  
- Theme / locale preferences (if API-driven)  
- Device / maintenance / suspend messaging parity  

#### Admin — People

- Therapists CRUD-ish + details tabs (profile, quota, subscription, activity, storage)  
- Patients list/detail, unlink, hard delete, portal activation  
- Leads  
- Admins  

#### Admin — Library & content

- Exercises + details + library import  
- Templates admin  
- Blog posts/categories (today Filament Resources)  

#### Admin — Business

- Analytics series  
- AI usage + case brief limits  
- Subscription plans / addons / discounts / view modes  
- Billing, Whish Pay admin, company expenses  

#### Admin — System

- System errors, activity, storage, contact submissions  
- Notifications, system settings, seeds  

#### Physio — Clinical (largest)

- Patients search/add/link/list/profile  
- Subjective / medical history sections  
- Cases + case fields + close/reopen  
- Sessions + treatment + exercises + template assign/fill  
- Pain map  
- Case documents + patient global documents  
- Case agent brief + usage meter  
- Appointments calendar + booking + detail + reminders  

#### Physio — Library / business / account

- Exercises + templates list/edit (SurveyJS payloads)  
- Analysis charts  
- Income statement + transactions  
- Subscription + referral gift + expiry notice  
- Settings tabs (profile, locations, categories, reminders, security, exercise library)  
- Notifications  

#### Patient portal

- Home relationships approve/decline  
- Therapist detail, case detail, reports/PDF access rules  
- Profile  
- Notifications  

#### Public (only if in scope)

- Marketing pages (or keep Blade — decide in P01)  
- Contact, waiting list  
- Blog  
- Shared exercise `/e/{token}`  

#### Cross-cutting

- Notifications badge/read  
- Export job status + download  
- File upload/delete under storage quotas  

### 5.3 Per-endpoint minimum fields (P10 template)

For every endpoint:

- Method + path + authn  
- Policy / gate  
- Request validation (`*Rules` reuse)  
- Response DTO shape  
- Error codes that UI must handle  
- Side effects (events/jobs) after commit  
- Cache bust keys  
- Linked flow IDs (Fxx) and screen IDs (from P06)  

### 5.4 “API ready” definition for a vertical

A vertical (e.g. Physio Cases) is API-ready when:

1. All endpoints for its frozen flows are listed in P09  
2. Contracts drafted with P10  
3. Actions already exist or gaps are ticketed (do not invent business rules in controllers)  
4. Authorization matrix rows exist in P08  
5. Pest API test outline exists in P14 for happy path + 403 tenant miss  

---

## 6. Vertical slice packs (implementation units)

P15 should schedule work as **vertical packs**, not “convert all Blade”.  
Each pack is a folder:

```text
docs/[01] Checkpoints/react-transfer/slices/
  physio-patients-cases/
    README.md                 # scope, entry/exit, links to Fxx + APIs
    screens.md                # from P06 subset
    flows.md                  # from P07 subset
    api.md                    # from P09 subset + contracts
    parity-checklist.md       # QA acceptance
    test-plan.md
```

### 6.1 Suggested pack order (planning default — confirm in P15)

| Phase | Pack | Rationale |
|------:|------|-----------|
| 0 | Platform: auth bootstrap + app shell + design tokens | Nothing else can mount |
| 1 | Patient portal (smaller surface) | Proves auth + EncryptedId + PDF patterns early |
| 2 | Physio account: subscription lock + settings (subset) | Access edge cases |
| 3 | Physio patients list/profile + add/link | Core navigation |
| 4 | Cases + sessions (without SurveyJS/pain map) | Main clinical loop |
| 5 | Documents + payments + income | Money + files |
| 6 | Appointments + calendar | Heavy FE widget |
| 7 | Templates SurveyJS + pain map | Highest FE risk last among clinical |
| 8 | Physio exercises/templates library + analysis | |
| 9 | Admin people | |
| 10 | Admin library/content/business/system | Can split further |
| 11 | Public site (optional) | SEO may keep Blade forever |
| 12 | Decommission Filament/Livewire panel UI | Only after parity |

Public marketing and mail/PDF Blade can remain server-rendered indefinitely if P01 says so.

---

## 7. Decisions you must freeze in P01 / P02 before prep deep-dives

Answer these in writing; ambiguity here wastes every later doc.

### Product / program

1. Full React for all panels, or keep Admin on Filament longer?  
2. Public site React or stay Blade for SEO?  
3. Big-bang cutover per panel, or dual-run URLs?  
4. Is UX redesign allowed during transfer, or pixel/behavior parity only?  
5. Mobile-native later? (affects API auth design)

### Technical

6. React location: `apps/web` monorepo vs separate repo?  
7. Vite SPA vs Next (SSR) — especially if public moves?  
8. Auth: Sanctum cookie SPA vs token? Same-site deploy assumption?  
9. Who owns validation messages / i18n — API vs FE dictionaries?  
10. EncryptedId: keep opaque IDs in all public JSON?  
11. Realtime required at parity on day one, or phased?  
12. SurveyJS / FullCalendar / Chart.js: keep same vendors in React?

### Process

13. Definition of done per slice (parity checklist sign-off)?  
14. Freeze window for domain Action signature changes during a slice?  
15. What happens to Pest browser/Livewire tests during dual-run?

---

## 8. Preparation workstreams (what to produce, in order)

Use this as the program backlog before coding React features.

### Wave A — Decide (1–2 weeks of focused decisions)

- [ ] Write **P01** go/no-go + scope  
- [ ] Write **P02** target architecture  
- [ ] Write **P03** cutover strategy  
- [ ] Write **P18** map of existing docs → child plans  
- [ ] Resolve coverage-report Unverified items that block F01–F06  

**Exit:** leadership agrees scope and cutover shape.

### Wave B — Product truth (can parallelize by panel)

- [ ] **P06** screen inventory (Admin / Physio / Patient / Public / Auth)  
- [ ] **P07** business flow catalog F01–F16 with freeze checklists  
- [ ] **P08** authorization matrix  
- [ ] **P11** design-system parity map (Pattern A → React primitives)  

**Exit:** no critical flow still marked Unverified without a ticket.

### Wave C — API platform + catalogs

- [ ] **P04** auth-session plan  
- [ ] **P05** api-platform plan  
- [ ] **P09** endpoint catalog (all groups in §5.2 at least listed)  
- [ ] **P10** contract template + first 3 example contracts (login bootstrap, patient list, create case)  
- [ ] **P12** realtime/exports  
- [ ] **P13** cache contracts for dashboards/analytics  

**Exit:** Phase 0 + Phase 1 packs have complete `api.md` drafts.

### Wave D — Delivery readiness

- [ ] **P14** test strategy  
- [ ] **P15** migration phases with dates/owners (even if rough)  
- [ ] **P16** risk register  
- [ ] **P17** ops/release  
- [ ] First vertical pack folder created (recommend Patient portal or Auth shell)

**Exit:** “Ready to implement Phase 0” gate (see §9).

---

## 9. Readiness gates

### Gate G0 — Start preparation docs

Always open. Creating P01–P18 is allowed anytime.

### Gate G1 — Start platform implementation (API auth + empty React shell)

Requires:

- P01, P02, P03, P04, P05 approved  
- P11 shell/tokens direction approved  
- P17 env/CORS sketch approved  
- P14 test approach for auth approved  

### Gate G2 — Start first product vertical in React

Requires G1 plus:

- That vertical’s slice pack complete (screens, flows, api, parity, tests)  
- P08 rows for those actions  
- Domain Action gaps closed or explicitly deferred  

### Gate G3 — Production cutover of a panel

Requires:

- Parity checklist signed for all in-scope flows of that panel  
- API tests green for those endpoints  
- FE e2e smoke for F-critical flows  
- Rollback plan rehearsed (P03/P16)  
- Dual-run or redirect plan executed  

### Gate G4 — Delete Filament/Livewire for a panel

Requires G3 stable in production + monitoring quiet period defined in P17.

---

## 10. What will break if you skip preparation

| If you skip… | What happens |
|--------------|--------------|
| P07 flow freeze | React re-implements wrong branches; clinical/tenant bugs |
| P08 authz matrix | “Works in UI” but broken tenant isolation |
| P04/P05 platform | Every feature re-debates auth/errors/IDs |
| P09/P10 contracts | FE/BE thrash; duplicated validation |
| P11 design parity | Months of inconsistent modals/loading |
| P03 cutover | Partial deploy with dead Livewire islands |
| P14 tests | Regressions in payments, portal access, closed-case guards |
| P12 exports/realtime | “UI done” but PDFs/badges broken |

---

## 11. Suggested folder structure for this program

```text
docs/[01] Checkpoints/react-transfer/
  [00] parent-plan.md                 ← you are here
  [01] go-no-go-and-scope.md
  [02] target-architecture.md
  [03] cutover-strategy.md
  [04] auth-session-plan.md
  [05] api-platform-plan.md
  [06] screen-inventory.md
  [07] business-flow-catalog.md
  [08] authorization-matrix.md
  [09] api-endpoint-catalog.md
  [10] contract-spec-template.md
  [11] design-system-parity.md
  [12] realtime-and-side-effects.md
  [13] data-and-cache-contracts.md
  [14] test-strategy.md
  [15] migration-phases.md
  [16] risk-register.md
  [17] ops-and-release.md
  [18] documentation-debt-map.md
  slices/
    _template/
      README.md
      screens.md
      flows.md
      api.md
      parity-checklist.md
      test-plan.md
    auth-shell/
    patient-portal/
    physio-patients-cases/
    ...
```

Future code (not created by this plan):

```text
apps/web/                         # React app (when P02 confirms)
routes/api.php                    # Laravel JSON API
app/Http/Controllers/Api/...      # thin → Action
```

Keep mail/PDF views under `resources/views/mail/**` and `resources/views/exports/**` unless a later decision moves them.

---

## 12. Roles & review cadence (lightweight)

| Role | Reviews |
|------|---------|
| Product | P01 scope, P07 flows, parity “must match” |
| Domain/Backend | P05, P08, P09, P13 |
| Frontend | P02 shell, P11, slice `screens.md` |
| Security | P04, P08, EncryptedId + tenant rows |
| QA | P14, slice parity + test plans |
| Ops | P03, P17 |

Cadence suggestion: weekly gate review against §8 waves until G1; then per-slice reviews for G2.

---

## 13. Immediate next actions (after this parent exists)

1. Draft **P01 go-no-go-and-scope** (panels in/out, public stays Blade?, parity vs redesign).  
2. Draft **P18 documentation-debt-map** linking each `ui-user-flow-reference/features/*` file to future slice packs.  
3. Promote `workflows.md` into **P07** skeleton with F01–F16 IDs and empty freeze checklists.  
4. Draft **P06** screen inventory tables from application-overview + feature files (IDs only; no React yet).  
5. Only then draft **P02/P04/P05** technical platform docs.

Do **not** scaffold `apps/web` until G1 prerequisites in §9 are met.

---

## 14. Status legend for child docs

Use in each child plan header:

| Status | Meaning |
|--------|---------|
| `not-started` | File missing or stub |
| `outline` | Headings only |
| `draft` | Readable but undecided items remain |
| `review` | Waiting approval |
| `approved` | Frozen for implementation against this version |
| `superseded` | Replaced; leave pointer |

Parent plan status tracking (update as children appear):

| Doc | Status |
|-----|--------|
| P00 parent | approved as preparation index |
| P01–P18 | not-started |
| slices/* | not-started |

---

## 15. Reminder: architecture constraint during transfer

React is a new **presentation** layer. It must preserve:

- Thin UI → readonly DTO → Action → Service/Repo → Event  
- Policies authorized at the HTTP/API boundary (not “hope the Action notices”)  
- Tenant belonging via therapist-scoped guards  
- No domain rules living only in React components  

If a rule exists only in a Filament Concern today, preparation must **move or duplicate it into Domain/API** before FE rewrite of that slice — capture those gaps in each slice `api.md`.
