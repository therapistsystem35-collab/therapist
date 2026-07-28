# Session Payment Quick-Entry — Phase 1 Recon

Date: 2026-07-28  
Status: **STOP GATE** — read-only recon only. No app/test code changed. Awaiting approval before Phase 2.

## Scope

Map the Log Session modal, session detail page, and existing Finance create-transaction path so Phase 2 can add optional session-fee capture without a new domain, schema, or parallel DTO/Action.

Locked decisions (not revisited here):

- No `workout_session_id` FK — description-only linkage.
- No duplicate-payment guard — payment remains optional and repeatable.

---

## 1. Log Session modal (New Session)

| Piece | Path |
|---|---|
| Livewire / Filament page | `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` |
| Blade view | `resources/views/filament/physio/patients/cases/detail.blade.php` |
| Modal mount | `@if ($showSessionModal)` + `<template x-teleport="body">` (lines ~616–681) |
| Session DTO | `app/Domains/Sessions/DTO/CreateSessionData.php` |
| Session Action | `app/Domains/Sessions/Actions/CreateSessionAction.php` |
| Validation rules | `app/Domains/Sessions/Requests/SessionFormRules.php` |

### Form properties (page)

```php
public bool $showSessionModal = false;
public string $sessionForm_date = '';
public ?int $sessionForm_duration = null;
public ?int $sessionForm_pain_before = null;
public ?int $sessionForm_pain_after = null;
public ?string $sessionForm_progression = null;
public ?string $sessionForm_notes = null;
```

### Open / save flow

- `openSessionModal()` — guards closed case, sets date default `now()->format('Y-m-d')`, clears other fields, sets `$showSessionModal = true`.
- `createSession()` — validates via `SessionFormRules`, builds `CreateSessionData`, calls `CreateSessionAction::execute()`, closes modal, success toast.
- Therapist on the **session** row: `(int) auth()->id()` (users.id), same as `therapistUserId()`.

### `CreateSessionData` shape

```php
final class CreateSessionData
{
    public function __construct(
        public readonly int $injuryId,
        public readonly int $therapistId,
        public readonly string $sessionDate,
        public readonly ?int $durationMinutes,
        public readonly ?int $painLevelBefore,
        public readonly ?int $painLevelAfter,
        public readonly ?string $progressionEvaluation,
        public readonly ?string $notes,
    ) {}
}
```

### `CreateSessionAction`

```php
public function execute(CreateSessionData $data): WorkoutSession
```

Delegates to `ISessionService::createForCase($data)`. No Finance coupling today. No `AuditLogService` call on session create.

### UI note (modal shell)

Existing Log Session modal is **Pattern B** (`$showSessionModal` + `@if` mount), not Pattern A (`tm-*` / Alpine open). Phase 2 should extend this modal in place rather than migrating the whole shell unless explicitly requested. The new **Add Payment** modal on session detail is a new create modal — Pattern A is the mandatory default for new Physio modals (see `.cursor/rules/theralink-form-modal-pattern.mdc`).

---

## 2. Session detail page

| Piece | Path |
|---|---|
| Livewire / Filament page | `app/Filament/Physio/Patients/Pages/PatientSessionDetail.php` |
| Blade view | `resources/views/filament/physio/patients/sessions/detail.blade.php` |
| Scoped CSS | `public/css/filament/Physio/Patient/patientSessionDetail.css` |
| Slug | `patients/session` |

Breadcrumb label (via `getPageBreadcrumbItems()`):  
`Patients / {patient} / Cases / {case} / Session {M d, Y}` — matches the described trail.

### Header actions (placement for “+ Add Payment”)

In `detail.blade.php` header (`.pcd-header-actions`), currently only when case is open:

1. **Edit Session** → `wire:click="editSession"`
2. **Delete Session** → `wire:click="openDeleteSessionModal"`

Phase 2 should add a third button here (same open-case gate as Edit/Delete unless product says otherwise — payment on closed cases is not specified; recommend same `@unless ($isCaseClosed)` as siblings).

No payment UI or Finance imports on this page today.

---

## 3. Finance create path (reuse target)

### `CreateTransactionAction`

Path: `app/Domains/Finance/Actions/CreateTransactionAction.php`

```php
public function execute(CreateTransactionData $data, int $therapistId): Transaction
```

- `$therapistId` is documented as therapist **user** id (`users.id`).
- Delegates to `ITransactionService::createTransaction($data, $therapistId)`.

### `TransactionService::createTransaction()`

Path: `app/Domains/Finance/Services/TransactionService.php`  
(Note: method name is `createTransaction`, not `create`.)

```php
public function createTransaction(CreateTransactionData $data, int $therapistId): Transaction
```

Behavior:

1. `validateAmount($data->amount)` — rejects `<= 0` with ValidationException (`amount`).
2. `validateCategoryOwnershipAndType(...)` — category must exist; must be system (`therapist_id === null`) **or** owned by this therapist; category `type` must match transaction `type`.
3. Repository create with: `therapist_id`, `transaction_category_id`, `type`, `description`, `amount`, `transaction_date`.
4. Busts stat-card cache for that therapist.

### `CreateTransactionData` (reuse — do not invent a second DTO)

Path: `app/Domains/Finance/DTO/CreateTransactionData.php`

```php
readonly class CreateTransactionData
{
    public function __construct(
        public int $transactionCategoryId,
        public TransactionType $type,
        public ?string $description,
        public float $amount,
        public string $transactionDate,
    ) {}
}
```

Covers all fields needed for session payment (`type` / category id / description / amount / date). Therapist id is a separate Action argument, not on the DTO — same as Quick Entry.

### Quick Entry caller (reference only — do not change)

Path: `app/Filament/Physio/Pages/Finance/IncomeStatement.php` → `saveTransaction(CreateTransactionAction $action)`

```php
$action->execute(
    new CreateTransactionData(
        transactionCategoryId: (int) $this->createData['transactionCategoryId'],
        type:                 TransactionType::from($this->createData['type']),
        description:          blank($this->createData['description']) ? null : $this->createData['description'],
        amount:               $storageAmount,
        transactionDate:      $this->createData['transactionDate'],
    ),
    $this->resolveTherapistId(),
);
```

Page validation (`createRules`): amount `required|numeric|min:0.01`, category required, date required, description nullable max 255.

---

## 4. Category resolution — “Session Fees”

### Seeded system category

`app/Domains/Finance/Database/Seeders/TransactionCategorySeeder.php`:

```php
['type' => 'income', 'name' => 'Session Fees'],  // therapist_id => null via firstOrCreate
```

Confirmed: system rows use `therapist_id = null`, `type = income`.

### Surprise: no find-by-name API

`TransactionCategoryService` / `ITransactionCategoryService` expose:

- `listForTherapist(int $therapistId, TransactionType $type): Collection`
- `getCategoriesForManagement(...)`
- custom create/update/delete

`ITransactionCategoryRepository` has `listForTherapist`, `findById`, name-exists checks for **custom** categories only — **no** `findSystemByName` / `findByNameAndType`.

**Implication for Phase 2:** resolve “Session Fees” without hardcoding an ID by either:

1. **Preferred (small, explicit):** add `findSystemCategory(string $name, TransactionType $type): ?TransactionCategory` on repository + service (filters `therapist_id IS NULL`), or
2. Filter `listForTherapist($therapistId, TransactionType::Income)` for `name === 'Session Fees' && therapist_id === null` (works today; slightly less clear if a custom category shares the same name).

Do **not** hardcode category IDs. Prefer system row (`therapist_id = null`) if both system and custom “Session Fees” could appear in the list.

---

## 5. `Transaction` model — fillable / casts / validation

Path: `app/Domains/Finance/Models/Transaction.php`

**Fillable:** `therapist_id`, `transaction_category_id`, `type`, `description`, `amount`, `transaction_date`  
**Casts:** `type` → `TransactionType`, `amount` → `decimal:2`, `transaction_date` → `date`  
**No FK** to `workout_sessions` (aligned with locked decision).

**Enforced rules** (service layer, not FormRequest):

| Rule | Where |
|---|---|
| `amount > 0` | `TransactionService::validateAmount` (`<= 0` → ValidationException) |
| Category exists | `validateCategoryOwnershipAndType` |
| Category owned or system | `therapist_id === null` OR `=== $therapistId` |
| Category type matches tx type | `$category->type !== $type` → ValidationException |

Page-level Quick Entry also requires `min:0.01` before calling the Action. New entry points should mirror both page validation and rely on the service as the source of truth.

---

## 6. `therapist_id` resolution (Quick Entry)

```php
// IncomeStatement.php
private function resolveTherapistId(): int
{
    return (int) auth()->id();
}
```

Same pattern on session pages: `AuthorizesPhysioPatientAccess::therapistUserId()` → `(int) auth()->id()`.

**Critical distinction:**

| Field | Meaning |
|---|---|
| `transactions.therapist_id` | Authenticated therapist **users.id** |
| `transaction_categories.therapist_id` for Session Fees | **`null`** (system category) |

Do **not** use patient id, case id, or session’s `therapist_id` column for the transaction owner — use auth user id, same as Quick Entry. (Session create already uses `auth()->id()` for the workout session’s therapist; they should match for the logged-in therapist.)

### Currency symbol / storage amount

Quick Entry:

- Display currency from `auth()->user()?->therapistProfile?->currency ?? 'USD'`
- Symbol via `CurrencyHelper::symbol(...)` (`$` / `L.L`)
- If display currency is `LBP`, converts display amount → storage via `lbp_rate` before `CreateTransactionData.amount`

Phase 2 amount field should show the therapist profile currency symbol and apply the **same storage conversion** when currency is LBP, otherwise USD amounts entered from the session flow will not match Income Statement totals.

---

## 7. Audit logging — surprise

**Quick Entry does not call `AuditLogService` for transaction create/update/delete.**  
`CreateTransactionAction` / `TransactionService` also do not. No Finance-domain events/listeners for transactions were found.

`IAuditLogService::log` signature (used elsewhere in the app):

```php
public function log(
    string $action,
    ?Model $target = null,
    ?int $actorId = null,
    array $oldValues = [],
    array $newValues = [],
    ?string $entityType = null,
    ?int $entityId = null,
): AuditLog;
```

**Implication:** “Log consistently with Quick Entry” currently means **no audit write** on create. Introducing audit only on the session-payment path would diverge from Quick Entry. Recommend for Phase 2 approval:

- **Option A (parity):** skip audit on session payment create (match Quick Entry).
- **Option B (improve both):** add audit inside `CreateTransactionAction` so Quick Entry and session payment share one write — larger than this task’s “don’t change IncomeStatement” spirit unless approved.

Session create itself also has no audit call today.

If audit is added later, PHI in `description` (patient name) must go through `LogRedactor` before any log context.

---

## 8. Description auto-generation inputs

Suggested format: `"Session fee — {patient name} — {session date}"`

| Input | Source |
|---|---|
| Patient name | `Patient::fullName()` → `user.first_name` / `middle_name` / `last_name` |
| Session date | Log Session: `$sessionForm_date` (or returned `WorkoutSession::session_date` after persist); Detail: `$session->session_date` |
| Category label in UI | Locked badge text `"Session Fees"` (not user-editable) |

Description is set server-side only — not exposed as an editable form field on either entry point.

---

## 9. Date input convention

Task wording: “Livewire, not a raw HTML date input.”

**Current codebase reality:** Physio forms (including Log Session and Income Statement Quick Entry) use:

```html
<input type="date" wire:model="..." >
```

Pattern A docs also specify `type="date"` with Livewire binding. There is no separate Filament DatePicker / Alpine-only date widget in these flows.

**Recommendation:** use the same `type="date"` + `wire:model` (or Pattern A `wire:model.blur`) as Quick Entry / Log Session — not an unbound raw input and not a new widget.

Default payment date = session date (editable).

---

## 10. Recommended Phase 2 shape (for approval)

### Domain (Finance) — thin reuse

1. Optionally add `findSystemCategory(string $name, TransactionType $type)` on category repo/service (no hardcoded IDs).
2. Call existing `CreateTransactionAction` + `CreateTransactionData` from both UI entry points.
3. No new transaction DTO. No changes to `IncomeStatement.php` / Quick Entry form.
4. No schema / FK changes.

### Orchestration (Pages stay thin)

**2a — Log Session (`PatientCaseDetail::createSession`):**

1. Persist session via `CreateSessionAction` (unchanged DTO).
2. If payment toggle off → done (today’s behavior).
3. If toggle on → resolve Session Fees category → build `CreateTransactionData` → `CreateTransactionAction::execute(..., auth()->id())`.
4. On transaction ValidationException / failure → notify therapist (do **not** silently drop); session already saved stays saved.

Payment field validation only when toggle on (amount required, `> 0` / `min:0.01`).

**2b — Session detail (`PatientSessionDetail`):**

- New “+ Add Payment” header action + small modal (prefer Pattern A for the **new** modal).
- Same Action/DTO/category/therapist resolution; date default = session date.
- Always available when case open (no “already paid” state).

### What not to do

- Do not put category lookup / amount conversion / description building as business rules scattered only in Blade.
- Do not add a second create-transaction Livewire component or parallel service method.
- Do not add dedup / “already paid” guards.

---

## 11. Existing tests to keep green (Phase 3 preview)

| Suite | Path |
|---|---|
| Quick Entry / page | `tests/Feature/Filament/Physio/IncomeStatementPageTest.php` |
| Service | `tests/Unit/Domains/Finance/TransactionServiceTest.php` |
| Categories | `tests/Unit/Domains/Finance/TransactionCategoryServiceTest.php` (asserts Session Fees present after seeder) |
| Session create unit | `tests/Unit/Domains/Sessions/Actions/CreateSessionActionTest.php` |

No existing Feature tests found targeting `PatientCaseDetail::createSession` or session-detail payment (new coverage required in Phase 3).

---

## Surprises summary

1. **No `findSystemCategory` / find-by-name** on `TransactionCategoryService` — only list + custom CRUD. Phase 2 needs an explicit resolution path.
2. **Method name is `createTransaction`**, not `create`.
3. **Quick Entry does not audit** transaction creates — parity vs new audit is an open product/tech choice.
4. **LBP storage conversion** on Quick Entry is easy to miss; session payment must reuse the same currency → storage amount logic.
5. Log Session modal is **Pattern B**; new Add Payment modal should follow **Pattern A** unless instructed otherwise.
6. Date fields already use Livewire-bound `<input type="date">` project-wide — that *is* the convention.

---

## Stop gate

Phase 1 complete. **No implementation until Najdi approves Phase 2**, including:

- Whether to add `findSystemCategory` vs filter `listForTherapist`.
- Audit Option A (skip) vs B (add in Action for both paths).
- Pattern A for the new Add Payment modal vs matching Pattern B of the existing Log Session modal.
- Whether “+ Add Payment” is hidden on closed cases (recommended: yes, match Edit/Delete).
