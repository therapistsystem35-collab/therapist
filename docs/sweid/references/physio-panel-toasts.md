# Physio panel toasts (reference)

**Source pages:** patient medical history, admin plan details, patient cases  
**API:** Filament `Notification::make()` — no custom Blade partial or page CSS required

---

## Filament notifications — `Notification::make()`

Filament renders these automatically in the panel layout (top-right stack, icon + title, optional body, auto-dismiss). Same toast design as admin subscription plan details.

| Variant | PHP chain | Use |
|---------|-----------|-----|
| Success | `->title('…')->success()->send()` | Create / update / delete succeeded |
| Error | `->title('…')->danger()->send()` | Domain failure, record not found, caught exceptions |
| Validation | `->title('Please fix the highlighted fields')->body($messages)->danger()->send()` | Form validation failed (keep inline `@error` too) |

**Import:**
```php
use Filament\Notifications\Notification;
```

**Success:**
```php
Notification::make()
    ->title('Chronic condition added.')
    ->success()
    ->send();
```

**Error:**
```php
Notification::make()
    ->title('Record not found.')
    ->danger()
    ->send();
```

**Validation failure** (rethrow `ValidationException` after sending so field errors still show):
```php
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

Wrap `$this->validate()` in try/catch, call `notifyValidationFailure()`, then `throw $exception`.

---

## Page helpers (Livewire)

Thin private methods on the page class — delegate from actions only; no business logic in Blade.

| Method | Dispatches |
|--------|------------|
| `notifySuccess(string $message)` | Green success toast |
| `notifyError(string $message)` | Red danger toast |
| `notifyValidationFailure(ValidationException $e)` | Red toast + body (up to 3 messages) |
| `validateMedicalHistory(array $rules, array $messages)` | Validates + validation toast on failure |

**Reference implementation:** `app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php`

---

## Blade

**Do not** add `@include('filament.shared.notify-toast')` or inline Alpine toast markup when using this pattern. The Filament panel handles rendering.

Legacy custom toasts (`notify-toast` partial, `pcd-toast`, `patientInfoToast` Alpine) are deprecated for new physio patient folder pages — use `Notification::make()` instead.

---

## When to toast

| Action outcome | Toast | Inline `@error` |
|----------------|-------|-----------------|
| Save / update / delete OK | Success | — |
| Validation failed | Danger (title + body) | Yes — keep both |
| Record not found | Danger | — |
| Known domain exception (e.g. `ClinicalHistoryRequiredFieldException`) | Danger (`$e->getMessage()`) | — |
| Uncaught unexpected exception | — (global handler / `system_errors`) | — |

Use table-specific copy where it helps (e.g. “Chronic condition deleted.” vs “Allergy deleted.”).

---

## Quick pick

- CRUD succeeded → `notifySuccess('…')`
- Single clear failure → `notifyError('…')`
- Form invalid → `validateMedicalHistory()` or `notifyValidationFailure()` + rethrow
- Admin / physio Filament pages → `Notification::make()` (not `dispatch('notify')`)
- Do not add toast markup in Blade for this pattern
