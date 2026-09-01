# Filters bug analysis — why each page breaks

**Updated:** 2026-07-16  
**Inventory:** [01] filters_inventory_by_pattern.md  
**Migration plan (implement from):** [03] filters_migration_plan.md  
**User symptoms:** filters not working; work 1–2 times then stop; multiple filter inputs don’t combine; inconsistent / “stuck” UI.

This report maps **evidence-based root causes** per filtered surface. Severity = user-facing impact for those symptoms.

---

## Systemic root causes (explain most pages)

| # | Root cause | What users feel | Hottest surfaces |
|---|------------|-----------------|------------------|
| **S1** | **Alpine owns filters; Livewire remorphs Alpine root** — `$wire` methods mutate public props **without** `skipRender()`; filter root lacks `wire:ignore` | Works once, then inputs clear / watches die / list desyncs | Admin Exercises, session usage (both panels) |
| **S2** | **Pattern fragmentation** — P1–P12 mixed; same UX (dates, search+status) wired differently | “Sometimes Apply, sometimes live, sometimes both dates” → looks broken | Analytics vs Income Statement vs Notifications |
| **S3** | **Incomplete date-range rules** — UI shows custom dates; server only applies when **both** set (or needs Apply) | Date filter “does nothing” until both sides filled | Income Statement, Analytics/Analysis |
| **S4** | **Chart `wire:ignore` freezes empty/canvas branch** | Charts stop updating after first empty↔data transition | Admin Analytics, Physio Analysis, Income Statement |
| **S5** | **Nested Alpine on `wire:model.live`** — remorph resets `open` / local Alpine | Dropdown works once then flaky | Appointments patient toolbar |
| **S6** | **Event / selection desync** — Livewire state changes without notifying JS consumer | Filter state and calendar disagree | Appointments |
| **S7** | **Count / label mismatch** — totals unfiltered (or filtered) while table is the opposite | Looks like filters don’t compose | Payments tables, Physio Patients stats |
| **S8** | **Unwired / decorative control** | Search never does anything | Physio Templates |

---

## Severity legend

| Level | Meaning |
|-------|---------|
| **Critical** | Primary filters broken or die after 1–2 ops; high confidence code path |
| **High** | Frequent wrong results / frozen charts / clear UX trap |
| **Medium** | Edge cases, labeling, URL quirks, storms under heavy use |
| **Low** | Mostly correct; minor UX noise |
| **Clean(ish)** | Composition OK; only cosmetic/dead API |

---

## Admin — per-surface bugs

### 1. Therapists — **Medium** (P1)

**Why it feels flaky**

- Four live controls (`search`, `status`, `planId`, `endingWithin`) each fire a full Livewire round-trip. Rapid multi-filter changes queue overlapping requests with **no request sequencing/cancel** → last response wins but UI can lag or briefly show wrong combo.
- Logic itself composes correctly (`updated*` + `resetPage()` + cache clear).

**Not the Alpine remorph class** — pure Livewire; more “storm / lag” than “stops forever”.

---

### 2. Patients — **Low–Medium** (P1)

**Solid**

- `resetPage()` on every filter; empty-page clamp after clearing a tight filter (avoids blank table).

**Why users still complain**

- Therapist field is free-text search, not a selected therapist ID — typing a partial name filters; “picking” a suggestion is not a required step → confusion that “selection doesn’t apply”.
- Concurrent live updates same as Therapists (storm under fast typing + status toggle).

---

### 3. Exercises (library) — **Critical** (P3)

**Evidence**

- Alpine root on `.exercises-page` is **not** `wire:ignore`; only card grid + edit modal are.
- `fetchLibraryPage()` updates `$this->exerciseCardRows`, `$this->adminExerciseStats`, `$this->libraryMeta` and **does not** call `skipRender()`.
- Create/update paths **do** call `skipRender()` with comments that Alpine owns the grid — library fetch was left inconsistent.
- `$watch` on every filter → remorph re-inits Alpine with empty local filters while server payload may still be filtered.
- `libraryFetchSeq` stale-response guard lives on the Alpine instance → remorph resets it.
- Rate limit: `ExerciseRateLimiter::attemptLivewire('fetchLibraryPage', 60, 60)` — multi-filter typing can exhaust → subsequent filters throw → feels “stuck”.

**Symptom map**

| Symptom | Cause |
|---------|--------|
| Works 1–2 times then stops | Remorph kills Alpine filter state / watches |
| Filters don’t stick together | Inputs reset while list still reflects old server filter |
| Suddenly dead | Rate limit ValidationException |

**Fix direction:** `skipRender()` on `fetchLibraryPage`; put Alpine filter root inside `wire:ignore` (or island pattern like Physio JSON fetch).

---

### 4. Exercise details — session usage — **Critical** (P3)

**Same failure class as Admin Exercises**

- Alpine page root outside `wire:ignore`.
- Every keystroke / select → `$wire.loadSessionUsage(...)` **without** `skipRender()`.
- Remorph re-runs `init()` → reload page 1; typed filters wiped.
- Combines badly with edit-modal Livewire round-trips on the same page.

**Symptom map:** session table filters work briefly, then reset / loop / stop responding.

---

### 5. Subscription Plans — **Low** (P1)

- Two live selects, full collection, no pagination — composition OK.
- No clear button (minor).
- Unlikely source of “works then stops” unless confused with Alpine edit modal remorph on the same page (edit is separate concern).

---

### 6. Plan details — discounts — **Clean(ish)** (P1)

- Type + status compose in `listForPlan`.
- `WithPagination` + `resetPage()` on filter change but discounts are **not** paginated in UI — dead API, not a filter bug.

---

### 7. Analytics — **High** (P5)

| Bug | Evidence / effect |
|-----|-------------------|
| Incomplete custom range silently uses period | Resolver requires **both** dates; one side + Apply still loads period metrics while inputs show partial custom → “filter doesn’t work” |
| Subscription donut ignores period/date | `getSubscriptionBreakdown()` called with **no** filter in `loadAnalytics` → period change doesn’t move donut → “filters don’t combine” |
| Chart `wire:ignore` empty/canvas freeze | Empty state and canvas both inside `wire:ignore` wraps → morph cannot swap branch; chart JS may find no canvas after filter change |
| Cache TTL 120s | Can feel stale shortly after apply (secondary) |

---

### 8. Storage — **Low** (P1)

- Single live debounced search — straightforward.
- Failures here are usually perception (empty results) not architecture.

---

### 9. AdminPaymentsTable — **Medium** (P8)

- Filter composition in `render()` is correct.
- **`paymentsTotalCount` uses `countAll()` (unfiltered)** while rows use filtered `listAll` → header count disagrees with table → looks like filters broken.
- No pagination — fine for small data; large lists feel sluggish under live search (UX).

---

### 10. TherapistSubscriptionHistoryTable — **Low** (P8)

- Search + status + `resetPage()` + empty-page clamp — coherent.
- No dedicated clear button (minor).

---

### 11. Notifications (Admin) — **Medium** (P9)

- Tab + date compose correctly in DTO.
- Custom dates live + open-ended (OK).
- Alpine modal flags on the page remorph when filters change → detail/confirm modals can close mid-flow (feels like “page broke”).
- Shared with Physio — same bugs both panels.

---

## Physio — per-surface bugs

### 1. Patients — **Medium** (P2)

**Correct**

- Cursor reset on search/status (`resetCursor`) — avoids classic cursor-pagination trap after filter.

**Why it feels broken**

| Issue | Effect |
|-------|--------|
| 2-char search guard | 1 character → unfiltered list → “search doesn’t work” |
| “Total Patients” card uses **filtered** `totalCount` | Filtering Inactive makes Total = inactive count → looks like stats + table disagree |
| `#[Url]` `status` empty string edge | `null` = All pill; `''` from URL matches neither All nor active/inactive → no pill highlighted |
| Page Alpine wraps filters + modal | Live remorph can reset modal Alpine flags (secondary) |

---

### 2. Appointments — **Critical** (P11)

**Evidence**

```php
// updatedToolbarPatientSearch — clears selection but does NOT dispatch
$this->toolbarSelectedPatientId = 0;
// … typeahead only …
// selectToolbarPatient / clearToolbarPatient DO dispatch('appointments-updated')
```

| Bug | Effect |
|-----|--------|
| Typing after a selected patient clears `toolbarSelectedPatientId` without `appointments-updated` | Calendar still shows previous patient’s events until another refetch |
| Nested `x-data="{ open: false }"` around `wire:model.live.debounce` typeahead | Every keystroke remorphs → dropdown `open` resets → “dropdown stopped working” |
| Status alone is OK | `updatedStatusFilter` does dispatch — status works while patient filter feels broken → “filters don’t work together” |

**Symptom map:** classic “works once then stops” + status/patient disagreement.

---

### 3. Exercises — **High** (P4)

**Better than Admin** — filter refetch uses JSON `fetch()`, so primary filter changes avoid Livewire remorph.

**Remaining bugs**

| Issue | Effect |
|-------|--------|
| Alpine root + card grid **not** `wire:ignore` | Create/edit Livewire round-trips remorph filter Alpine → filters reset after modal save |
| `contentFilter` client-only; not in `buildLibraryQueryUrl` | If used: matched totals / `has_more` from server disagree with on-screen list |
| `livewire:navigated` silent refetch | Can race in-flight filter fetch |
| `applyQuickFilter` orphan path | Dead today; dangerous if re-wired |

---

### 4. Exercise details — session usage — **High** (P3)

Same Alpine → `$wire.loadSessionUsage` remorph class as Admin (Physio has slightly more filter keys: patient, injury, date preset).

- Watchers force page 1 correctly when they survive.
- Remorph still wipes Alpine filter state after 1–2 Livewire cycles.

---

### 5. Analytics (Analysis) — **High** (P5)

Same Apply + both-dates + chart `wire:ignore` class as Admin Analytics.

- Incomplete range → period fallback while inputs still show dates.
- Payload `wire:ignore` + canvas wraps → charts can freeze after empty↔data.

---

### 6. Income Statement — **High** (P6 + P10)

| Bug | Effect |
|-----|--------|
| `wire:model.live` dates but `applyDateRangeIfComplete()` only when **both** set | One date filled → no reload; old period data stays → “date filter broken” |
| `applyFilters()` in PHP unused by Blade | Inconsistent with Analytics (which has Apply) — S2 fragmentation |
| Chart `wire:ignore` same class | Charts don’t update until both dates suddenly apply |
| Category type pills (P10) | Generally OK; separate from date bugs |

---

### 7. Patient cases — **Low–Medium** (P7)

- In-memory title `str_contains` only — no body-area / status filter; users may expect richer filters.
- Search works while Alpine/Livewire stay healthy; not the remorph-critical class.
- Large case lists = client filter only (scale limit, not correctness for small lists).

---

### 8. TherapistPaymentsTable — **Low** (P8)

- Status + order + `resetPage()` compose correctly.
- Unfiltered total count vs filtered rows (same labeling issue as Admin payments) — Medium UX, Low logic.

---

### 9. SubscriptionHistoryTable — **Low** (P8)

- Multiple live selects each `resetPage()` — composition OK (covered by feature tests).
- Empty state messaging present when no matches.

---

### 10. Notifications (Physio) — **Medium** (P9)

Same as Admin Notifications (shared base + Blade).

---

### 11. Templates list — **Critical** (P12)

```html
<input type="search" name="templates_search" placeholder="Search templates…" autocomplete="off" />
```

No binding. Catalog is `getDummyTemplates()`.

**100% broken by design** — search never filters. Either wire it or remove the control.

---

## Failure-class matrix

| Failure class | Surfaces |
|---------------|----------|
| Alpine ↔ Livewire morph (S1) | Admin Exercises, Admin/Physio session usage, Physio Exercises (after LW mutations) |
| Race / debounce / rate limit | Admin Exercises, session usage watches, Admin Therapists multi-live |
| Pagination / cursor | PatientsList mostly fixed; Admin Patients has recovery; PlanDetails dead `resetPage` |
| Multi-filter composition | Appointments patient vs status; Analytics subscription donut; Income/Analytics dates; Patients totals |
| Chart freeze (S4) | Admin Analytics, Physio Analysis, Income Statement |
| Unwired UI (S8) | Physio Templates |
| Nested Alpine + live (S5) | Appointments toolbar |

---

## Priority fix order (engineering)

1. **Admin Exercises + both session usage tables** — `skipRender()` on fetch/load methods; Alpine filter island `wire:ignore` (or migrate Admin library to Physio-style JSON fetch).
2. **Appointments** — dispatch `appointments-updated` when typing clears patient selection; isolate typeahead Alpine from remorph (`wire:ignore` / non-remorphing dropdown).
3. **Income Statement + Analytics/Analysis** — one date UX contract (Apply with disabled until both set **or** live with clear messaging); never leave inputs implying an active custom range that server ignores.
4. **Analytics charts** — only `wire:ignore` the canvas element; keep empty-state outside ignore (or always render canvas + overlay).
5. **Admin Analytics** — pass period/date filter into subscription breakdown (or label donut as “all-time”).
6. **Templates** — wire search or remove input.
7. **Payments / Patients stats** — align count labels with filtered vs unfiltered data.
8. **Standardize** — pick one filter pattern for list pages (recommend P1/P2 for tables, P4 for card libraries) and stop adding new P3 variants without `skipRender` + ignore island.

---

## Surfaces that are mostly fine

| Surface | Verdict |
|---------|---------|
| PlanDetails discounts | Clean(ish) |
| Subscription history (both panels) | Low — coherent |
| TherapistPaymentsTable | Low — count label only |
| Storage search | Low |
| Subscription Plans selects | Low |
| Admin Patients empty-page recovery | Good defensive pattern — reuse elsewhere |

---

## Why “many patterns” is itself the bug

From the inventory: Admin and Physio together use **~12 filter mechanisms**. The product symptoms you listed are not one defect — they are the **predictable intersection** of:

1. Alpine-owned filters remorphed by Livewire (stops after 1–2 ops),
2. Date UIs that lie about when they apply (don’t combine / don’t work),
3. JS consumers not notified when Livewire state changes (Appointments),
4. Decorative controls (Templates),
5. Counts that ignore the active filter (payments / stats).

Fixing only one page without a **pattern standard** will leave the same failure class alive on the next screen.
