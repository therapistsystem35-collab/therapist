# Domain Event recipe (copy this)

**Source plan:** `[01] phased-decoupling-plan.md`  
**When to use:** A fact already happened and another domain should react (notify, email, cache bust, re-arm).  
**When NOT to use:** Yes/no gates (`IFeatureAccessService`), money multi-writes, dashboards/exports that need data *now*.

---

## Checklist

```
Event:    App\Domains\{Owner}\Events\{FactHappened}
          - final readonly class
          - scalar IDs + needed primitives only
          - NO Eloquent models on queued events (serialization / stale models)
          - Prefer new events with IDs even if TherapistAccountCreated still carries User

Listener: App\Domains\{Reactor}\Listeners\{DoTheSideEffect}Listener
          - Call existing Action/Service in the reacting domain
          - Do not reimplement idempotency (tokens, locks) in the listener

Register: Event::listen(FactHappened::class, DoTheSideEffectListener::class);
          in app/Providers/AppServiceProvider.php (next to existing listens)

Dispatch: AFTER the originating DB::transaction returns
          (or ShouldDispatchAfterCommit on the event)

Queue:    implement ShouldQueue when the listener does I/O (WhatsApp, mail, R2)
          $tries = 1 unless idempotent retry is proven
          Listener failure must NOT roll back the originating write

Test:     Feature asserts the user-visible effect (inbox row, queued job, email)
          PLUS Event::assertDispatched(FactHappened::class)
          Never replace behavior assertions with event-only assertions
```

---

## Skeleton

```php
<?php

declare(strict_types=1);

namespace App\Domains\Patients\Events;

final readonly class PatientLinkedToExistingTherapist
{
    public function __construct(
        public int $patientUserId,
        public int $therapistUserId,
    ) {}
}
```

```php
<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Listeners;

use App\Domains\PatientPortal\Actions\NotifyPatientTherapistLinkedAction;
use App\Domains\Patients\Events\PatientLinkedToExistingTherapist;

final class NotifyPatientTherapistLinkedListener
{
    public function __construct(
        private readonly NotifyPatientTherapistLinkedAction $notifyLinked,
    ) {}

    public function handle(PatientLinkedToExistingTherapist $event): void
    {
        $this->notifyLinked->execute(
            $event->patientUserId,
            $event->therapistUserId,
        );
    }
}
```

```php
// After DB::transaction(...) returns successfully:
event(new PatientLinkedToExistingTherapist(
    patientUserId: $linkNotificationContext['patient_user_id'],
    therapistUserId: $linkNotificationContext['therapist_user_id'],
));
```

---

## Existing patterns to copy (do not invent a third style)

| Pattern | Example |
|---------|---------|
| Origin event + queued same-domain listener | `TherapistAccountCreated` → `SendTherapistActivationMessageListener` |
| Origin event + listener that calls another domain | `PatientPortalAccountCreated` → `SendActivationMessageListener` → Automation |
| Origin event + infra listeners | `PaymentAmountUpdated` → audit + `BustAdminBillingCacheListener` |
| Notifications hub (NOT a Laravel Event) | `INotificationService::notify(new CaseClosed(...))` — keep for in-app inbox |

---

## Hard rules

1. **One coupling cluster per PR.**
2. Quota / entitlement checks stay **synchronous** in the command path — never move them into listeners.
3. Prefer **scalar IDs** on new queued events. Do not widen the `TherapistAccountCreated(User $user)` pattern.
4. Architecture gate: `tests/Unit/Architecture/CrossDomainImportTest.php` — new category-E imports must be on `Support/cross-domain-category-e-allowlist.php` (Phase 9 fail-on-new). Document §6 / §6.1 exceptions before adding allowlist lines.
