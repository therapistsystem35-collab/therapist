# LogBull Tap Signature Fix Recon

Date: 2026-07-29

## Phase 1: Root Cause Confirmation

Pinned Laravel version: `laravel/framework` `v12.63.0` from `composer.lock`.

Current application wiring:

- `config/logging.php` configures the `logbull` channel with `driver => custom`, `via => LogBull\Handlers\LaravelHandler::class`, and `tap => [App\Core\Logging\TapLogBullChannel::class]`.
- `app/Core/Logging/TapLogBullChannel.php` currently imports `Monolog\Logger` and declares `public function __invoke(Logger $logger): void`.
- Inside that method, the intended logic is already present: push `LogBullRedactionProcessor`, then replace each handler with a `Monolog\Handler\FilterHandler` allowing only `Monolog\Level::Debug`, `Warning`, and `Error`.

Vendor confirmation:

- `vendor/laravel/framework/src/Illuminate/Log/LogManager.php` wraps the resolved logger with `new Illuminate\Log\Logger($logger, ...)` before applying taps.
- `LogManager::tap(string $name, Logger $logger)` receives `Illuminate\Log\Logger`, not `Monolog\Logger`.
- Tap classes are invoked as `$this->app->make($class)->__invoke($logger, ...)`, so the app tap receives the `Illuminate\Log\Logger` wrapper.
- `vendor/laravel/framework/src/Illuminate/Log/Logger.php` exposes `getLogger()`, returning the underlying PSR logger implementation. For the LogBull custom channel, runtime inspection from the closure verification showed that expected underlying object is the real Monolog logger when tap creation succeeds.

Conclusion:

- The redaction processor and level-filtering code are dormant because `TapLogBullChannel::__invoke()` accepts `Monolog\Logger`, while Laravel passes `Illuminate\Log\Logger`.
- This is the same root cause as the closure verification blocker, not a separate processor or filter implementation bug.

## Phase 1: Proposed Fix Approach

Change `TapLogBullChannel::__invoke()` to accept `Illuminate\Log\Logger`, retrieve the underlying logger with `$logger->getLogger()`, confirm it is a `Monolog\Logger`, then apply the existing `LogBullRedactionProcessor` and `FilterHandler` wrapping logic to that Monolog instance.

No redaction-rule changes are needed.

## Phase 2A: Fix Applied

`TapLogBullChannel` now accepts Laravel's wrapper logger, unwraps the underlying logger, and fails loudly if the underlying logger is not Monolog.

Before:

```php
use Monolog\Logger;

public function __invoke(Logger $logger): void
{
    $logger->pushProcessor(new LogBullRedactionProcessor());
}
```

After:

```php
use Illuminate\Log\Logger as IlluminateLogger;
use Monolog\Logger as MonologLogger;
use UnexpectedValueException;

public function __invoke(IlluminateLogger $logger): void
{
    $monolog = $logger->getLogger();

    if (! $monolog instanceof MonologLogger) {
        throw new UnexpectedValueException(sprintf(
            'LogBull tap expected an underlying %s instance, got %s.',
            MonologLogger::class,
            is_object($monolog) ? $monolog::class : get_debug_type($monolog),
        ));
    }

    $monolog->pushProcessor(new LogBullRedactionProcessor());
}
```

The existing `FilterHandler` wrapping logic was left unchanged except that it now operates on `$monolog`.

Runtime inspection after the fix:

- Underlying logger: `Monolog\Logger`
- Processors: `Illuminate\Log\Context\ContextLogProcessor`, `App\Core\Logging\LogBullRedactionProcessor`
- Handlers: `Monolog\Handler\FilterHandler`

## Phase 2B: Runtime Verification Test

Added test:

- `Tests\Unit\Core\Logging\LogBullRedactionProcessorTest::it applies redaction and level filtering to the runtime LogBull channel`

Before fix result:

- Command: `docker exec myproject-app-1 php artisan test tests/Unit/Core/Logging/LogBullRedactionProcessorTest.php --colors=never`
- Result: **failed**, `1 failed, 1 passed`, `7 assertions`
- Failure confirmed the runtime logger had no `LogBullRedactionProcessor` in its processor stack.

After fix result:

- Command: `docker exec myproject-app-1 php artisan test tests/Unit/Core/Logging/LogBullRedactionProcessorTest.php tests/Unit/Domains/Storage/Support/UploadGuardTest.php --colors=never`
- Result: **passed**, `9 passed`, `34 assertions`
- The runtime LogBull channel test passed and confirmed the redaction processor plus `FilterHandler` level wrapper are applied.

## Phase 2C: Borderline Decisions

`app/Domains/Automation/Services/NotificationDispatcher.php` / `notification.skipped_no_phone`:

- Decision: leave LogBull-only and document as technical-only.
- Reasoning: this path does not mutate durable business state and does not create a durable user-facing outcome distinct from the existing activation sent/resent audit trail. It is delivery-precondition telemetry for missing contact data. Keeping it LogBull-only avoids adding noisy audit rows for an absence-of-channel condition.
- Implementation: no code change.

`app/Domains/Storage/Support/UploadGuard.php` / upload blocked by quota:

- Decision: add paired audit write.
- Reasoning: quota denial is a policy enforcement event with admin-facing operational value. It answers "why did this upload not happen?" in a durable way, beyond technical warning telemetry.
- Implementation: added `IAuditLogService` write with action `storage.upload_blocked_quota`, entity type `therapist_profile`, entity id equal to the therapist profile id, and `new_values` containing `quota_mb` and `file_size`.
- Safety: the audit write is best-effort. If it fails, LogBull receives `storage.upload_blocked_quota_audit_failed`, and the original `StorageQuotaExceededException` remains the user-facing outcome.

Targeted storage test coverage:

- `Tests\Unit\Domains\Storage\Support\UploadGuardTest::it rejects upload when atomic reserve would exceed quota` now asserts the `storage.upload_blocked_quota` audit row.

## Phase 3: Full-Suite Verification

Pre-run checks:

- `docker top myproject-app-1` showed only php-fpm processes; no concurrent `artisan` or test process was running before the first full-suite run.
- Re-read `docs/najdi/audits/known-issue-pre-existing-full-suite-failures-2026-07-22.md`. Note: the file itself records `27` current-tree failures and `30` clean-baseline failures from 2026-07-22, not the `36` failures mentioned in the Phase 3 prompt.

Two consecutive current-tree full-suite runs, Docker PHP 8.4, no `--parallel`:

| Run | Command | Passed | Skipped | Failed | Assertions | Result |
| --- | --- | ---: | ---: | ---: | ---: | --- |
| Current tree run 1 | `docker exec myproject-app-1 php artisan test --colors=never` | 2581 | 3 | 0 | 14439 | Pass |
| Current tree run 2 | `docker exec myproject-app-1 php artisan test --colors=never` | 2581 | 3 | 0 | 14439 | Pass |

Because both current-tree runs differed from the dated July 22 known-failure baseline by having zero failures, the required stash-and-compare proof was performed.

Stash-and-compare proof:

| Tree | Command | Passed | Skipped | Failed | Assertions | Result |
| --- | --- | ---: | ---: | ---: | ---: | --- |
| Pre-change tree after `git stash push -u -m logbull-tap-phase3-compare` | `docker exec myproject-app-1 php artisan test --colors=never` | 2578 | 3 | 0 | 14390 | Pass |

After the comparison run, `git stash pop` restored the Phase 2 work cleanly and dropped the temporary stash.

Conclusion:

- The old July 22 known-failure baseline is stale for the current repository state.
- The pre-change tree passed with zero failures, and both post-change current-tree runs passed with zero failures.
- No failure is attributable to the LogBull tap fix, redaction runtime test, or borderline audit decision.
- Baseline confirmed updated by evidence: current full-suite baseline is `0` failed, `3` skipped.
- Phase 3 is complete and ready for commit review. No commit or push was performed.
