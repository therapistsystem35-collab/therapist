# Task: Contact Submissions admin page — UI/UX fixes (Phase 1 recon)

**Date:** 2026-07-23  
**Scope:** Read-only recon for `/admin-dashboard/contact-submissions` list page + detail modal. No application code, tests, or migrations were changed.  
**Status:** STOP GATE — awaiting approval before Phase 2 implementation.

---

## Executive summary

| Area | Current state | Phase 2 implication |
|------|---------------|---------------------|
| **Components** | Single Filament `Page` + Blade table + `<x-form-modal>` partial | All UI fixes land in Page view, modal partial, scoped CSS, and domain presenter/service |
| **Read/unread** | **Not tracked** — no model column, migration, or mark-read action | **Schema gate required** — add `viewed_at` (or similar) + mark-read on `viewDetails()` |
| **Date filters** | Preset dropdown + always-visible custom range row; logically one filter (Pattern C) but visually two controls | Hide custom range until Custom selected; add always-visible “Custom range” dropdown option |
| **Delete confirm** | **`wire:confirm` already present** on Delete button | Likely **no-op** unless confirm copy/UX needs refinement |
| **Pagination** | **Yes** — 10 rows/page via `LengthAwarePaginator` | No change needed; seeder has only 7 rows (pagination not visible without extra seed data) |
| **Enquiry badges** | Single light-blue pill for all types | Map colors in Service/Presenter layer; CSS modifier classes only in Blade |
| **Modal layout** | Enquiry Subject/Message already span full grid width; metadata section matches body field weight | Option A (stacked Enquiry column) + metadata de-emphasis still warranted |
| **Metadata block** | Same section title weight + field styling as human content | Reduce size/color; add “Technical details” sublabel |

---

## 1. Components rendering the page

### List page

| Item | Location |
|------|----------|
| **Filament Page (Livewire)** | `app/Filament/Admin/Pages/ContactSubmissions.php` |
| **Blade view** | `resources/views/filament/admin/pages/contact-submissions.blade.php` |
| **Scoped CSS** | `public/css/filament/Admin/Pages/contact-submissions.css` |
| **Route / slug** | Auto-discovered via `AdminPanelProvider::discoverPages()` → `/admin-dashboard/contact-submissions` |
| **Navigation** | System group, label “Contact Submissions”, sort 32 |

Architecture: custom Blade `<table>` — **not** Filament `Tables\Table`. Livewire owns filter state (`search`, `datePreset`, `dateFrom`/`dateTo`, `appliedDateFrom`/`appliedDateTo`, `enquiryType`) and delegates queries to the domain layer.

### Detail modal

| Item | Location |
|------|----------|
| **Partial** | `resources/views/filament/admin/pages/partials/view-contact-submission-modal.blade.php` |
| **Shell** | `<x-form-modal>` (`resources/views/components/form-modal.blade.php`) |
| **Open trigger** | Table row “View Details” → `wire:click="viewDetails({{ $id }})"` |
| **Alpine bridge** | Parent page `x-data` with `@entangle('showDetailsModal')` + `closeDetailsModal()` |
| **Livewire state** | `showDetailsModal` (bool), `viewingSubmission` (locked array) |

`viewDetails()` loads the submission via `IContactSubmissionAdminService::find()` + `findPresented()`, authorizes with `ContactSubmissionPolicy`, and sets modal state. **It does not persist any read/viewed flag.**

### Domain / data path

```
ContactSubmissions (Page)
  → ContactSubmissionAdminService::buildFilter() / paginate() / findPresented()
    → ContactSubmissionRepository::paginate() / find()
      → ContactSubmission (Model)
    → ContactSubmissionRowPresenter::present()
```

Delete path: Page → `DeleteContactSubmissionAction` → repository `delete()`.

---

## 2. Read / viewed state

### Finding: **none exists today**

| Layer | Evidence |
|-------|----------|
| **Migrations** | `2026_07_19_000001_create_contact_submissions_table.php` — no read/view column |
| | `2026_07_22_000003_add_submission_details_to_contact_submissions_table.php` — adds `enquiry_type`, `submitted_at` only |
| **Model** | `ContactSubmission::$fillable` — name, email, phone, enquiry_type, subject, message, ip_address, user_agent, submitted_at |
| **Presenter** | `ContactSubmissionRowPresenter` — no `is_read`, `viewed_at`, or row accent class |
| **Page action** | `viewDetails()` — read-only modal open; no repository update |
| **Tests** | No assertions on read state |

### Precedent elsewhere

Admin/Physio **notifications** use `read_at` (nullable timestamp) and mark read when opening the detail modal. Same pattern is the natural fit here.

### Phase 2 decision gate (schema)

**Do not fold silently into UI work.** Approve separately:

1. Add nullable `viewed_at` timestamp (recommended over boolean — matches notifications, supports “first opened at”).
2. Migration + model cast/fillable update.
3. Repository method e.g. `markViewed(int $id): void` called from a thin Page action or dedicated Action (e.g. `MarkContactSubmissionViewedAction`).
4. Presenter exposes `is_unread` (or `viewed_at === null`) for row styling.
5. Feature test: open modal → `viewed_at` set; list row loses unread indicator.

Until approved, Phase 2 can ship badge colors, filter collapse, modal layout, and metadata styling **without** read/unread.

---

## 3. “Submitted” dropdown vs “Custom range” inputs

### Finding: one logical filter, two always-visible UI controls

**Submitted dropdown** (`wire:model.live="datePreset"`):

| Option | Value | Behavior |
|--------|-------|----------|
| All time | `all` | Clears applied custom dates; no date constraint |
| Last 7 / 30 / 90 days | `last_7` / `last_30` / `last_90` | Applies immediately via `updatedDatePreset()` → `setDatePreset()` |
| Custom range | `custom` | **Only rendered when `$datePreset === 'custom'`** — not selectable upfront |

**Custom range row** (lines 64–82 in list Blade):

- **Always visible** — label “Custom range”, two `<input type="date">`, Apply, and conditional Clear.
- Bound to `dateFrom` / `dateTo` (`wire:model.live`); **does not filter until Apply**.
- Apply calls `applyFilters()` → `ValidatesCustomDateRangeApply::applyCustomDateRangeOrNotify()` → sets `datePreset = 'custom'` and copies to `appliedDateFrom` / `appliedDateTo`.

**Interaction model (Pattern C — same as Analytics):**

- Presets = immediate filter.
- Custom = both dates required + Apply; incomplete/invalid ranges show Filament danger notification and do not change results.
- When a preset is selected, `setDatePreset()` clears `dateFrom`, `dateTo`, `appliedDateFrom`, `appliedDateTo`.
- Active query uses `appliedDateFrom` / `appliedDateTo` only when `datePreset === 'custom'` (`ContactSubmissionAdminService::resolveDateRange()`).

**Ambiguity today:**

1. Custom date inputs occupy a full toolbar row even when “All time” or a rolling preset is active — looks like a second live filter.
2. There is no “Custom range” option in the dropdown until the user has already applied a custom range — discovery path is “fill dates → Apply”, not “select Custom → fill dates”.

**Phase 2 recommendation:** Collapse the custom range row behind `@if ($datePreset === 'custom')` (or Alpine equivalent), and add a permanent `<option value="custom">Custom range</option>` so users can enter custom mode explicitly. Selecting a non-custom preset should hide the row again and clear pending (unapplied) date inputs.

---

## 4. Delete submission confirmation

### Finding: **confirmation already exists**

```blade
wire:click="deleteSubmission"
wire:confirm="Delete this contact submission permanently?"
```

Location: `view-contact-submission-modal.blade.php` footer, Delete button (`tm-btn--danger`).

- Uses Livewire’s native browser confirm dialog (not modal-on-modal).
- Test `ContactSubmissionsEnhancementsTest::it('deletes a contact submission from the details modal')` calls `deleteSubmission` directly without testing confirm interception (Livewire test bypasses browser confirm).

**Phase 2:** Treat delete confirmation as **already satisfied** unless product wants inline/modal confirm instead of browser `wire:confirm`. No change required for the stated acceptance criteria.

---

## 5. Pagination

### Finding: **paginated at 10 rows**

| Item | Value |
|------|-------|
| Trait | `WithPagination` on Page |
| Page size | `private const int PER_PAGE = 10` |
| Paginator name | `contactSubmissionsPage` |
| Repository | `$query->paginate(perPage: $perPage, pageName: 'contactSubmissionsPage', page: $page)` |
| View | `@if ($submissions->hasPages()) {{ $submissions->links() }}` |
| Out-of-range recovery | Page resets to page 1 if current page empty but total > 0 |

**Visual verification:** `ContactSubmissionSeeder` inserts **7 rows** — pagination UI will **not** appear after seed alone. Need >10 rows (extend seeder or factory loop) to see page links in the browser.

**Tests:** No dedicated pagination test for this page; behavior is covered implicitly by repository + Page wiring.

---

## 6. Phase 2 scope notes (per requested fix)

### 6.1 Enquiry type badge colors

**Before:** All types use `.contact-submissions-page__badge` — `#315f9f` on `#edf4ff` (`contact-submissions.css` lines 212–222). List + modal share the same class.

**Enums (7):** `request_access`, `plans_and_pricing`, `account_help`, `product_question`, `privacy_or_security`, `feedback`, `other`.

**After (planned):** Presenter (or enum helper invoked by presenter/service) returns a **badge variant key** per type; Blade applies e.g. `contact-submissions-page__badge--plans-pricing`. Colors from existing tokens only:

- Medical Blue `#3E6AB3` / soft `#edf4ff` (already in page CSS)
- Healing Green `#4CAF93` (+ soft tint — e.g. admin panel `--admin-success`)
- 2–3 muted variants (gray/slate/amber families already used in admin CSS — no new hex)

**Screenshot diff (expected):** Enquiry column and modal header badge show distinct hues per type; scannable at a glance instead of uniform blue pills.

### 6.2 Read / unread indicator

**Before:** All rows identical — contact name always `font-weight: 650`; no dot or border.

**After (requires schema gate):** Unread rows — bold name + primary dot and/or `border-left` accent on `<tr>`; opening “View Details” sets `viewed_at` and row re-renders muted on next load/live refresh.

**Screenshot diff:** Fresh submissions visually pop; opened submissions align with read notification list patterns.

### 6.3 Filter redundancy

**Before:** Toolbar shows search, enquiry type, Submitted dropdown, **and** Custom range date row on every state; on lg+ viewports the range row spans dedicated grid space (768px+ full width, 1024px+ fourth column).

**After:** Custom range row hidden unless `datePreset === 'custom'`; dropdown includes selectable Custom option; toolbar one row shorter in default “All time” state.

**Screenshot diff:** Default filter bar ~one row shorter; no orphan date inputs when using Last 30 days.

### 6.4 Modal Enquiry layout

**Current markup:** Enquiry section uses `.contact-submissions-page__details-grid` (1 col mobile, 2 col ≥560px). Subject and Message both have `--full` (`grid-column: 1 / -1`) — **already stacked**, not side-by-side.

**Likely pain point:** Summary header is a flex row (name + badge left, “Submitted” timestamp right). Below it, bordered field boxes for Subject (short) and Message (tall, scrollable max-height 14rem) create vertical asymmetry; user may perceive dead space adjacent to the summary’s right-aligned timestamp.

**Phase 2 plan (Option A — recommended):** Remove 2-col grid from Enquiry `<dl>` entirely — single column stack for Subject then Message. Simpler and avoids any future regression to side-by-side placement.

**Option B:** Keep 2-col grid for Contact (Email | Phone) only; Enquiry section uses `align-items: start` without shared row heights — only if Contact/Enquiry were combined in one grid (they are not today).

**Screenshot diff:** Subject and Message read as one vertical story; no awkward horizontal gap under the summary timestamp.

### 6.5 Request metadata de-emphasis

**Before:** Section title “Request metadata” uses same `.contact-submissions-page__details-section-title` as Contact/Enquiry; fields use standard `dd` at `0.875rem`, `#1f2937`; mono block at `0.8125rem`.

**After:** Smaller secondary text (`#6B7280` — already `--cs-text-muted`); label “Technical details”; IP/user agent visually subordinate to message block.

**Screenshot diff:** Metadata block reads as footnote, not peer content.

### 6.6 Delete confirmation

**Before/after:** No change expected — confirm string already shown on Delete click.

---

## 7. Files expected to change in Phase 2

| File | Change |
|------|--------|
| `app/Domains/Contact/Support/ContactSubmissionRowPresenter.php` | Badge variant + (if approved) unread flag |
| `app/Domains/Contact/Enums/ContactEnquiryType.php` or new Support class | Type → badge variant mapping (preferred over logic in Page) |
| `app/Filament/Admin/Pages/ContactSubmissions.php` | Filter UX only; mark-viewed hook if schema approved |
| `resources/views/filament/admin/pages/contact-submissions.blade.php` | Conditional custom range; unread row classes; badge modifiers |
| `resources/views/filament/admin/pages/partials/view-contact-submission-modal.blade.php` | Enquiry layout; metadata block; badge modifier |
| `public/css/filament/Admin/Pages/contact-submissions.css` | Badge variants, unread row, metadata de-emphasis, Enquiry single column |
| **Gate only:** migration + model + repository + action + tests | `viewed_at` read tracking |

**Constraints confirmed:**

- Responsive rules stay in scoped `@media` blocks — no Tailwind `sm:`/`md:`/`lg:` in Filament panel views.
- No business logic in Livewire beyond orchestration; badge mapping and read state belong in domain layer.

---

## 8. Approval checklist

Before Phase 2:

- [ ] Recon accepted
- [ ] **Separate approval** for `viewed_at` migration + mark-read behavior (or explicit deferral of read/unread to a follow-up task)
- [ ] Confirm delete UX is sufficient as-is (`wire:confirm`)
- [ ] Confirm Option A for Enquiry modal layout

**No code changes made in Phase 1.**
