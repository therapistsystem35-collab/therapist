# Loading cases — what you have & what to use

**Updated:** 2026-05-31

Each row = one **user-facing situation**. “Best loader” = what TheraLink should standardize on (not always what the repo uses today).

---

## Quick map

| # | Case | Best loader | In your project today |
|---|------|-------------|------------------------|
| 1 | Button action (save / delete / create / confirm) | In-button busy state | ✅ Pattern A modals · ⚠️ Pattern B inline |
| 2 | Page / route navigation | Top progress bar or Filament default | ⚠️ Mostly none (relies on browser) |
| 3 | Table / list refresh (filter, search, pagination) | Top bar + dim on table area | ⚠️ Only Therapists page |
| 4 | Section / async data fetch (no full navigation) | Section spinner or skeleton | ⚠️ Mixed (text vs spinner) |
| 5 | File upload | Progress bar + status text | ✅ Case detail + Documents |
| 6 | Export / PDF generation | In-button “Generating…” | ✅ Export modal · ⚠️ Appointments uses `wire:loading` |
| 7 | Toggle / small inline mutation | Control-level mini loader + disable | ✅ Therapist active toggle |
| 8 | Open modal / load row data first | Trigger button “Loading…” | ✅ Admin exercises Edit row |
| 9 | Full-page form POST (non-Livewire) | Button spinner, block double submit | ✅ Login only |
| 10 | Multi-step / background setup | Overlay pulse on target area | ✅ 2FA setup |

---

## 1 — Button action (save, delete, create, confirm)

**When:** User clicks a button that mutates data. Same page stays; user waits on the action.

**Best loader:**
- Disable button + swap label (`Save` → `Saving…`, `Delete` → `Deleting…`)
- In **modals:** also lock modal (`lock-when`) + disable form `fieldset`
- Set busy flag **immediately** (Alpine), not `wire:loading`

**Why:** Instant feedback; no modal flash on Livewire morph.

**Your project:**
- **Modals / confirms:** Pattern A — `*Submitting` + `x-show` labels (~28 flows)
- **Inline pages:** Pattern B — `wire:loading` (case detail, session detail, profile, appointments)
- **Weak:** profile inline saves disable button but **don’t change label**

**Standard:** Pattern A everywhere. Reserve `wire:loading` only for non-modal buttons you haven’t migrated yet.

---

## 2 — Page / route navigation

**When:** User goes to another screen (link, `wire:navigate`, Filament sidebar).

**Best loader:**
- Thin **top progress bar** (YouTube/GitHub style), or Filament/Livewire navigate indicator
- Optional: skeleton for the **main content area** if load > ~300ms
- **Not** a button spinner — the trigger is usually a link, not a submit button

**Your project:**
- `wire:navigate` used in a few places (dashboard, plan View link)
- **No custom page-transition loader** on Filament admin/physio panels
- User sees blank/wait until Livewire finishes

**Standard:** Filament navigate bar if available; else shared top bar component on panel layout. No per-button loading for links.

---

## 3 — Table / list refresh (same page)

**When:** Filter, search, sort, pagination — table body re-renders via Livewire; user stays on the page.

**Best loader:**
- **Top animated bar** on the table/card + light **dim** over content
- Disable pagination/filter controls while loading
- Keep header/filters visible (context preserved)

**Your project:**
- **Only Admin Therapists** — `therapists-page__table-loading` + dim
- Patients, errors, logs, etc. — **no loader** (silent re-render)

**Standard:** Reuse Therapists table bar pattern on all Livewire tables.

---

## 4 — Section / async data fetch

**When:** A **part of the page** loads data via `fetch()` / API without full navigation (e.g. exercise library JSON, session-usage table).

**Best loader:**
- **Spinner overlay** on the section (tables, charts)
- Or **skeleton rows** for predictable layout
- Short text status OK for simple lists (“Loading exercises…”)
- Hide empty state until `loaded === true`

**Your project:**
- Physio exercises — text only (`loadingList`)
- Admin exercise session usage — spinner overlay (`sessionUsage.loading`)
- Analysis page — static mock, no loader yet

**Standard:** Section overlay spinner for tables; skeleton optional for cards. One shared component, two variants (spinner / skeleton).

---

## 5 — File upload

**When:** User picks a file; bytes upload over the network.

**Best loader:**
- **Progress bar** (0–100%) driven by Livewire upload events
- Status text: “Uploading…”
- Disable upload button during upload
- Success tick briefly, then reset

**Your project:**
- Case detail + Documents folder — `livewire-upload-start/finish/error` + progress bar ✅

**Standard:** Keep current Pattern F. Same markup/CSS on every upload surface.

---

## 6 — Export / PDF / long generation

**When:** Server builds a file (PDF, report); may take several seconds.

**Best loader:**
- Same as **case 1** on the trigger button: disabled + `Generating…` / `Exporting…`
- Lock modal if inside a modal
- Optional: toast when download starts (not a second spinner)

**Your project:**
- Export modal — Alpine `exportSubmitting` + “Generating PDF…” ✅
- Appointments — `wire:loading` + “Generating…” ⚠️

**Standard:** Pattern A button busy (case 1). No full-page overlay unless generation blocks the whole UI.

---

## 7 — Toggle / small inline mutation

**When:** Flip a switch, change status — small control, no modal, no navigation.

**Best loader:**
- Disable control + **inline mini spinner** on the control itself
- Optional label swap (“Active” → “Updating…”)
- Don’t dim the whole page

**Your project:**
- `therapist-active-toggle` — mini bar inside toggle track + disable ✅
- Other toggles — often no loader

**Standard:** Reuse toggle component pattern for all inline boolean mutations.

---

## 8 — Open modal / prefetch row data

**When:** Click “Edit” — app fetches record **then** opens modal.

**Best loader:**
- Busy state on the **clicked row/button** only (`Loading…`)
- Disable that row’s actions until open or error
- Modal opens with data ready (no spinner inside empty modal)

**Your project:**
- Admin exercises list — `editingCardId` → “Loading…” on Edit ✅
- Plan details — `wire:loading` on Edit → “Loading…” ⚠️

**Standard:** Alpine flag on trigger (instant). Same as case 1 semantics, different copy.

---

## 9 — Full-page form POST (non-Livewire)

**When:** Classic HTML form submit (login); full browser navigation.

**Best loader:**
- Submit button: hide label, show **spinner inside button**
- Block double submit (`is-loading` class)
- No Livewire / Alpine round-trip

**Your project:**
- Login — `login-button__loader` + `.is-loading` ✅

**Standard:** Keep isolated to auth/non-Livewire forms only.

---

## 10 — Multi-step / background setup

**When:** A region is temporarily unavailable while setup runs (QR code, recovery codes, wizard step).

**Best loader:**
- **Pulse overlay** or skeleton on the affected panel only
- Not a global page loader

**Your project:**
- 2FA setup — `animate-pulse` overlay ✅
- Recovery codes regenerate — `wire:loading.class="animate-pulse"` ✅

**Standard:** Panel overlay pulse; don’t reuse button-busy pattern here.

---

## Decision tree (pick a loader in 10 seconds)

```
User clicked something?
├─ Yes → Does it change data / run an action?
│   ├─ Yes → Modal? → Case 1 (Alpine button busy + lock)
│   ├─ Yes → Upload file? → Case 5 (progress bar)
│   ├─ Yes → Export/PDF? → Case 6 (button “Generating…”)
│   ├─ Yes → Small toggle? → Case 7 (inline mini loader)
│   └─ Yes → Opens modal after fetch? → Case 8 (trigger “Loading…”)
└─ No / link → Navigating away?
    ├─ Full page / route → Case 2 (top bar)
    ├─ Same page, table filters → Case 3 (table bar + dim)
    └─ Same page, fetch section → Case 4 (section spinner/skeleton)
```

---

## What NOT to mix up

| Situation | Wrong loader | Right loader |
|-----------|--------------|--------------|
| Save in modal | `wire:loading` on primary button | Alpine `*Submitting` (case 1) |
| Pagination | Button “Loading…” on page title | Table top bar (case 3) |
| Navigate to patient profile | Spinner on sidebar link | Page top bar (case 2) |
| Upload file | Button text only, no progress | Progress bar (case 5) |
| Load exercise table via API | Full-page white screen | Section spinner (case 4) |

---

## Related

- [01] overview_of_my_loading_patterns.md — implementation inventory
- `.cursor/rules/theralink-form-modal-pattern.mdc` — case 1 standard for modals
