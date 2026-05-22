# Overview: different form approaches and how to choose

This doc complements **[01] overview_of_current_forms_types.md**, which lists what exists today. Here the focus is **why** patterns differ, **when** to pick each one, and **what must stay the same** regardless of UI (DDD + Livewire Page).

---

## One rule that never changes (backend)

Every form path in Admin/Physio should end the same way:

```
User input → Filament Page (thin) → validate → DTO → Action → Service/Repository → DB
```

- Business logic lives in **Actions**, not in Blade, JS, or Filament form callbacks beyond mapping/validation.
- The Page may show notifications and close modals; it must not run queries or domain rules inline.

UI pattern only changes **how** data is collected and **how** the modal opens; persistence stays identical.

---

## The seven UI patterns (quick map)

| ID | Name | Modal open | Field binding | Submit | Best for |
|----|------|------------|---------------|--------|----------|
| **A** | TheraLink standard | Alpine `x-show` | `wire:model.blur` on Page array | JS gate + `$wire.method()` or `wire:submit` | **Default for new Admin/Physio modals** (workspace rule) |
| **B** | Livewire-owned modal | `$showModal` + `@if` | `wire:model` | `wire:submit` | Legacy — migrate away |
| **C** | Plan-modal + vanilla JS | `openX()` / `data-*-open` | `wire:model.defer` + `wire:ignore` on shell | JS validate + `component.call('method')` | Subscription plans, **Templates create** |
| **D** | Alpine form state | Alpine `x-show` | `x-model` (little Livewire on fields) | JS → `$wire` | Heavy client UX (e.g. exercises builder) |
| **E** | Inline / embedded | N/A (same page) | mixed | `wire:click` / `wire:submit` | Simple toggles, medical history snippets |
| **F** | Full-page Livewire | N/A | `wire:model` on page | `wire:submit` | Settings, profile, long forms |
| **G** | Filament Action + Schema | `mountAction()` → Filament modal | `mountedActions[n].data` | Action `->action()` after schema validation | **Edit-one-record** modals, optional hybrid |

See [01] for file examples per row.

---

## Pattern A — TheraLink standard (target)

**Reference:** `Therapists` + `AddTherapist.blade.php` + `form-modal.css` + `theralink-form-modal-pattern.mdc`.

| Layer | Role |
|-------|------|
| Alpine | Open/close only (`createModalOpen` / `editModalOpen`) |
| Livewire | `$formData` / `$createData`, `rules()`, `updated()` + `validateOnly`, submit method |
| Blade | `<x-form-modal>` + `tm-*` classes |
| JS (optional) | `TheraLinkFormValidator` + entity-specific rules before `$wire.save` |
| Domain | DTO → Action |

**Choose when:**

- New create/edit modal in Admin or Physio.
- You want one visual system (`tm-*`) and fast open (no server round-trip to show modal).
- Fields are mostly standard inputs (text, select, date, phone, etc.).

**Avoid:**

- `wire:click` to open modal.
- Vanilla `openModal()` / `display:none` toggles.
- `novalidate` on new modals (disables HTML5 blocking).

---

## Pattern C — Plan-modal + defer + JS submit

**Reference:** `SubscriptionPlans`, **Admin Templates create** (`create-template-modal.blade.php`, `AddTemplateJS.js`, `TemplateValidationJS.js`).

| Piece | Behavior |
|-------|----------|
| Shell | `plan-modal__*` + `plan-modal.css`, often `wire:ignore` on overlay |
| Open/close | Vanilla JS (`data-at-open`, `closeAddTemplate()`) — **not** Alpine |
| State | `$createData` on Page with `wire:model.defer` |
| Submit | `onsubmit` → JS validates → `Livewire.find(...).call('createTemplate')` |
| Busy lock | JS disables close/submit while request runs |

**Choose when:**

- You already have plan-modal on the page and want consistency with subscription plans.
- You hit Livewire re-render/flicker issues with `wire:model.live` or entangle on a complex modal.
- Create flow needs a stable DOM (`wire:ignore`) during typing.

**Trade-offs:**

- Faster perceived typing (defer + ignore), but **two** validation layers (JS + PHP) to maintain.
- Open/close is **forbidden** for brand-new features per workspace rule — prefer migrating to Pattern A when you touch the screen.
- Different look from `tm-*` modals.

---

## Pattern G — Filament Action + Form Schema (hybrid)

**Reference:** **Admin Templates edit** — `Templates::editTemplateAction()` + card button `mountAction('editTemplate', { templateId })` + `<x-filament-actions::modals />`.

This is the first custom Page in the project that uses Filament’s form builder (`TextInput`, `Select`, `ToggleButtons`, `Section`, etc.) inside a **mounted action modal**, not a Resource CRUD form.

### Flow

```mermaid
sequenceDiagram
    participant User
    participant Card
    participant Page as Templates Page
    participant Action as Filament Action
    participant Domain as UpdateAdminTemplateAction

    User->>Card: Edit template
    Card->>Page: mountAction('editTemplate', { templateId })
    Page->>Action: Resolve editTemplateAction()
    Action->>Action: record() + fillForm() from DB
    Action-->>User: Filament modal with schema
    User->>Action: Save
    Action->>Action: Schema validation (required, minLength, …)
    Action->>Domain: UpdateAdminTemplateData → execute()
    Action-->>User: Notification, modal closes
```

### What Filament owns vs what you own

| Filament | Your code |
|----------|-----------|
| Modal chrome, focus trap, submit loading state | `editTemplateAction()` definition on Page |
| Field components + inline validation messages | `fillForm()` mapping from `Template` model |
| `mountedActions[n].data` state path | `->action()` maps to DTO → `UpdateAdminTemplateAction` |
| Built-in enum/select UX | Ownership rules (admin → `is_default`, therapist id, etc.) |

### Code shape (mental model)

```php
public function editTemplateAction(): Action
{
    return Action::make('editTemplate')
        ->record(fn (array $arguments) => Template::findOrFail($arguments['templateId']))
        ->fillForm(fn (Template $record) => [ /* map model → form */ ])
        ->schema([ /* Forms\Components + Schemas\Section */ ])
        ->action(function (array $data, Template $record) {
            $this->updateAction->execute(UpdateAdminTemplateData::from(...));
            Notification::make()->success()->send();
        });
}
```

Blade trigger (per row/card):

```blade
wire:click="mountAction('editTemplate', { templateId: {{ $template->id }} })"
```

Page footer (once):

```blade
<x-filament-actions::modals />
```

`Filament\Pages\BasePage` already uses `InteractsWithActions` + `InteractsWithSchemas`; custom views must include the modals component.

**Choose when:**

- **Edit existing row** from a custom grid/cards page (not a Filament Table).
- Form fields are standard and you want Filament’s modal UX without hand-building `tm-*` markup.
- Prefill from Eloquent is enough (`fillForm`); no heavy client-side builder.

**Avoid when:**

- Entire screen is custom Blade with strict `tm-*` requirement for **both** create and edit (then use Pattern A for both).
- Form is mostly client-driven (drag-drop fields, wizards in JS) — Pattern D fits better.
- You need instant Alpine open on create — Filament `mountAction` always round-trips to mount (acceptable for edit, less ideal for “+ Add” if speed is critical).

**Important:** Filament validation on the action is **UI-layer** validation. Ownership rules and medical constraints must still be enforced in the Action/service if they are security-critical.

---

## Case study: Admin Templates (create vs edit split)

The Templates page intentionally uses **two** patterns:

| Operation | Pattern | Why |
|-----------|---------|-----|
| **Create** | C (plan-modal + JS) | Already aligned with subscription plans; `wire:ignore` + defer fixed flicker/slow submit on create |
| **Edit** | G (Filament Action) | Experiment: professional modal, prefill via `fillForm`, less custom Blade for edit-only fields |

Same business rules on both:

- Owner **admin** → `user_id` = logged-in admin, `is_default = true`
- Owner **therapist** → selected active therapist `user_id`, `is_default = false`

Files:

- Create: `Templates::createTemplate()`, `partials/create-template-modal.blade.php`, `public/js/filament/Admin/Templates/*.js`
- Edit: `Templates::editTemplateAction()`, `UpdateAdminTemplateAction`, card `mountAction` in `templates.blade.php`

**If you unify later:** either move create to Pattern A (`<x-form-modal>`), or move edit to Pattern A as well and drop Pattern G on this page — avoid three modal systems on one screen long term.

---

## Decision guide (which pattern for a new feature?)

### Step 1 — What kind of UI?

```
Is it a modal on a custom Filament Page (cards/grid/toolbar)?
├─ YES → Step 2
└─ NO  → Full page? → Pattern F
         Filament Resource table row action? → Pattern G or stock EditAction on Resource
```

### Step 2 — Create, edit, or both?

```
Create (+ Add button, empty form)
├─ Need instant open, team standard → Pattern A (default)
├─ Same page as subscription plans / existing plan-modal → Pattern C (acceptable legacy)
└─ Heavy JS builder → Pattern D

Edit (row/card button, prefill)
├─ Custom cards/grid, standard fields → Pattern G (Filament Action) OR Pattern A
├─ Must match tm-* create modal exactly → Pattern A (editModalOpen + <x-form-modal>)
└─ Filament Table Resource → use Resource actions, not custom Page mountAction
```

### Step 3 — Validation strategy

| Pattern | Client | Server |
|---------|--------|--------|
| A | HTML5 + optional `TheraLinkFormValidator` + `validateOnly` | `rules()` + `$this->validate()` before Action |
| C | JS validator file + HTML5 (if not `novalidate`) | Same PHP rules in Page method |
| G | Filament field rules (`required()`, `minLength()`, live visibility) | DTO → Action; duplicate critical rules in domain if needed |

Always: **PHP is authoritative**; client/Filament only improve UX.

---

## Consistency recommendations (priority)

1. **New modals** → Pattern **A** unless you are extending an existing plan-modal page (then **C** until migrated).
2. **Edit from custom pages** → Pattern **G** is a good fit when create stays custom; otherwise use **A** for both.
3. **Do not add** new `$showModal` + `@if` (Pattern B) or new vanilla `openFoo()` modals (Pattern C) without a migration plan.
4. **Visual** → converge on `tm-*` + `form-modal.css` for modals; stop new one-off `plan-modal__` / inline styles when touching a screen.
5. **Filament Forms** → use on custom Pages only via **mounted actions** (Pattern G), not as a replacement for the whole DDD submit pipeline.

---

## Comparison table (create vs edit on same entity)

| Concern | Pattern A (tm modal) | Pattern C (plan-modal) | Pattern G (Filament Action) |
|---------|----------------------|-------------------------|-----------------------------|
| Open speed | Instant (Alpine) | Instant (JS) | Server mount (small delay) |
| Field markup | Hand Blade `tm-*` | Hand Blade `plan-modal__*` | PHP `schema([...])` |
| Prefill edit | `openEditModal($id)` + `$editData` | Separate edit modal/JS | `fillForm($record)` |
| Submit | `$wire.save()` / `wire:submit` | `component.call('method')` | Action `->action()` |
| Modal close on success | `dispatch('close-*-modal')` | JS + Livewire event | Automatic on success |
| Workspace rule | **Required default** | Legacy / plans | Allowed hybrid (edit) |
| Filament look | Custom (TheraLink) | Custom (plans) | Native Filament |

---

## Related docs and rules

- [01] overview_of_current_forms_types.md — inventory and consistency scorecard
- `.cursor/rules/theralink-form-modal-pattern.mdc` — mandatory Pattern A for new modals
- `.cursor/rules/theralink-ddd-laravel-architecture.mdc` — Actions, DTOs, no logic in Pages
- `docs/sweid/real_flow_example.md` — walkthrough of therapist create (Pattern A)

---

## One-line summary

**Backend:** always Page → validate → DTO → Action. **UI:** default to Alpine + `<x-form-modal>` (A); use plan-modal+JS (C) only where already established; use Filament `mountAction` + schema (G) for polished **edit** modals on custom pages when you do not need to hand-write Blade — Templates is the reference for G.
