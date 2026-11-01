# Page specs — how to inspect a page (Phase 0.2)

This folder holds the code-inspection documentation for the React migration (`../3-migration-plan-a-to-z.md`, Phase 0).

```
pages/
  README.md          ← this file: how to inspect one page
  inspect-page.sh    ← read-only helper that prints everything step 0.2 needs
  _shared/           ← Phase 0.1 (done): shells, CSS order, components, scripts
  _TEMPLATE.md       ← Phase 0.3 (next): the spec template
  patient/ physio/ admin/ outside/   ← one spec per page
```

Read `_shared/*` first. A page spec only documents what is **specific to that page**; the shell, global modals, shared components and global scripts are already covered there.

---

## The helper

```bash
# from the repo root
source "docs/[09] Sweid/react-conversion/pages/inspect-page.sh"
inspect_page app/Filament/Physio/Pages/Subscription.php
```

It prints, for the page class and its whole `@include` tree:

| Section | What you get | Used for spec section |
|---|---|---|
| 1 | slug, title, nav meta, `mount` / `canAccess` / `getBreadcrumbs` / `getHeading`, `authorize()` / `can()` calls | Route and access |
| 2 | view tree (every `@include`, recursively) | Source files, Layout structure |
| 3 | Livewire children (`@livewire`, `<livewire:…>`) | Source files — run `inspect_page` on each child too |
| 4 | Blade components used, with counts | Layout structure, React mapping |
| 5 | every interaction with `file:line` (`wire:*`, `x-on:`, `@click`, `x-show`, `x-if`, `x-data`, `$dispatch`, `$wire.*`, `x-trap`) + counts | Interactive elements, Actions |
| 6 | CSS / JS files loaded by the views | Source files (CSS) |
| 7 | public methods of the class (actions, computed `get…Property`, resets) | Actions, Data loaded |
| 8 | `App\Domains` / `App\Core` / `App\Http` classes imported | Actions and backend functions |

It only reads files.

---

## Step by step for one page

1. **Run the helper** on the page class. Then run it on every Livewire child from section 3 (their view is read from `render()` automatically).
2. **Route and access** — from section 1 plus the panel provider:
   - URL = panel prefix + `$slug` (default: kebab-case class name; Dashboard = panel root).
   - Access: `canAccess()`, traits like `RequiresActiveTherapistSubscription` (see `_shared/shells.md` §3), policies (`authorize`, `can`), query params read in `mount()` (`?section=`, encrypted IDs via `EncryptedId::decode`).
3. **Layout structure** — open the files from section 2 top to bottom and write the region tree (header, toolbar, filters, tabs, cards, tables, side panels) with root class names. Expand every `<x-…>` from section 4 using `_shared/components.md`. Note what changes on mobile (`md:` / `lg:` classes, `*-mobile` partials).
4. **Interactive elements** — go through **every line** of section 5 and give each a row: trigger → type (dropdown, form modal, confirm modal, sheet, tab, dynamic section, accordion, filter, pagination, inline edit, toggle, upload, export, tooltip) → what opens or changes → file → Alpine-only or Livewire.
   Patterns to recognise:
   - `x-data="{ open: false }"` + `x-on:click.outside` → dropdown / popover
   - `<x-form-modal :alpine-show="…">` / `<x-confirm-modal>` → modal; its open flag is set by a `x-on:click` elsewhere
   - `x-show="tab === '…'"` / `subscriptionTab = '…'` → tabs
   - `x-show` / `x-if` on a section + `$wire.load…()` → dynamic (lazy) section
   - `x-on:{event}.window` / `$dispatch('…')` → cross-component events (list them)
   - `$wire.method(...)` / `wire:click="method"` → server action → step 5
5. **Actions and backend functions** — for each public method that is called from the view (section 5) or by events (`#[On('…')]`):
   - validation (`*Rules` class or `validate([...])`), DTO built, Action / Service / Repository called, Policy check,
   - events dispatched and their listeners (`app/Domains/*/Listeners`), jobs, mail, notifications,
   - what the UI does after (toast text from `Notification::make()`, `$this->dispatch('close-…')`, redirect, refresh).
   Follow each call into `app/Domains/**` until you reach the DB write or external call.
6. **Data loaded** — `mount()` and every `get…Property()` / `#[Computed]` method: which Service or Repository method, which cache key, which eager loads, when it loads (mount, lazy section, tab open, filter change, pagination).
7. **States** — find the `<x-ui.empty-state>` blocks (true-empty vs filtered-empty copy), `x-loading.*` usage, `@error` fields, locked / no-permission branches (`@if` on subscription or role), draft-restored notes.
8. **Realtime** — `#[On(...)]` listeners fed by Echo (`notification-inbox-updated`, `refresh-sidebar`, …) and any `wire:poll`.
9. **CSS** — section 6 plus the panel registry bundle for this page (`_shared/css-load-order.md` §2.1 / §3.1).
10. **Completeness check** — the number of rows in your interactions + actions tables must cover every line of section 5 (and of each child's section 5). Nothing left unlisted → spec can be marked ✅ in the plan tracker.

### Tips
- Methods ending in `FromClient` receive Alpine drafts (Pattern A card/list edit); the payload shape is in the calling `$wire.…FromClient({...})`.
- `reset…` / `close…` methods are modal housekeeping; list them, but they don't become API endpoints.
- Search a dispatched event across the codebase to find who listens: `grep -rn "event-name" app resources/views resources/js public/js`.
- Shared partials (used by several pages) are documented once in the first page that uses them; later specs link to it.
