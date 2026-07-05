# Physio panel toasts (reference)

**Source pages:** patient medical history, admin plan details, patient cases  
**Standard:** Page helpers (`notifySuccess`, `notifyError`, `notifyValidationFailure`) on Filament Livewire pages — no custom Blade partial or page CSS required

**Reference implementation:** `app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php`

---

## Page helpers (default — use this)

Thin private methods on the page class. Call from actions only; no business logic in Blade.

| Method | Use |
|--------|-----|
| `notifySuccess(string $message)` | Create / update / delete succeeded |
| `notifyError(string $message)` | Domain failure, record not found, caught exceptions |
| `notifyValidationFailure(ValidationException $e)` | Form validation failed (keep inline `@error` too) |

**In actions:**
```php
$this->notifySuccess('Chronic condition added.');
$this->notifyError('Record not found.');
$this->notifyError($exception->getMessage());
```

**Validation** — wrap `$this->validate()` in try/catch, call `notifyValidationFailure()`, then rethrow:
```php
try {
    $this->validate($rules, $messages);
} catch (ValidationException $exception) {
    $this->notifyValidationFailure($exception);

    throw $exception;
}
```

**Helper implementations** (copy onto each page that needs toasts):
```php
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

private function notifySuccess(string $message): void
{
    Notification::make()
        ->title($message)
        ->success()
        ->send();
}

private function notifyError(string $message): void
{
    Notification::make()
        ->title($message)
        ->danger()
        ->send();
}

private function notifyValidationFailure(ValidationException $exception): void
{
    $messages = collect($exception->errors())
        ->flatten()
        ->take(3)
        ->implode("\n");

    Notification::make()
        ->title('Please fix the highlighted fields')
        ->body($messages !== '' ? $messages : null)
        ->danger()
        ->send();
}
```

Filament renders these automatically in the panel layout (top-right stack, icon + title, optional body, auto-dismiss).

---

## Direct `Notification::make()` (when helpers don't fit)

Use **`Notification::make()` directly** only when page helpers are not appropriate:

- **Traits / concerns** (e.g. shared activation logic) — no `$this` page context for private helpers
- **One-off toast** on a page that otherwise has no toasts and won't gain more

```php
use Filament\Notifications\Notification;

Notification::make()
    ->title('Chronic condition added.')
    ->success()
    ->send();

Notification::make()
    ->title('Record not found.')
    ->danger()
    ->send();
```

Do **not** use `$this->dispatch('notify')` on Filament pages.

---

## Blade

**Do not** add `@include('filament.shared.notify-toast')` or inline Alpine toast markup. The Filament panel handles rendering.

Legacy custom toasts (`notify-toast` partial, `pcd-toast`, `patientInfoToast` Alpine) are deprecated — migrate to page helpers above.

---

## When to toast

| Action outcome | Toast | Inline `@error` |
|----------------|-------|-----------------|
| Save / update / delete OK | `notifySuccess('…')` | — |
| Validation failed | `notifyValidationFailure()` | Yes — keep both |
| Record not found | `notifyError('…')` | — |
| Known domain exception (e.g. `ClinicalHistoryRequiredFieldException`) | `notifyError($e->getMessage())` | — |
| Uncaught unexpected exception | — (global handler / `system_errors`) | — |

Use table-specific copy where it helps (e.g. “Chronic condition deleted.” vs “Allergy deleted.”).

---

## Quick pick

- **Filament page with toasts** → add helpers, call `notifySuccess` / `notifyError` / `notifyValidationFailure`
- CRUD succeeded → `notifySuccess('…')`
- Single clear failure → `notifyError('…')`
- Form invalid → `notifyValidationFailure()` + rethrow `ValidationException`
- Trait or single one-off → `Notification::make()` directly
- Never → `dispatch('notify')`, custom Blade/Alpine toast markup
