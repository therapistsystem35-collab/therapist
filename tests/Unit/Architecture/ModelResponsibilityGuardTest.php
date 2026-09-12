<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/*
|--------------------------------------------------------------------------
| Model Responsibility Architecture Guard (Phase 6)
|--------------------------------------------------------------------------
|
| TheraLink DDD Rule:
| "Models may contain ONLY: fillable, casts, relationships, scopes.
|  Never place business logic in Models."
|
| Source: docs/[01] Checkpoints/model-helpers/[01] phased-model-helpers-cleanup-plan.md
|
| Enforces:
| 1. Target models from model-helpers cleanup (User, Patient, Notification,
|    TherapistProfile) have 0 presentation, 0 mutation, and 0 cross-table query methods.
| 2. No model contains accessors that execute database queries (get*Attribute).
| 3. All domain models only declare Relations, Scopes, framework interface methods,
|    or methods recorded on the frozen legacy allowlist. No new non-standard methods allowed.
|
*/

test('cleaned target models do not contain forbidden business, presentation, or query methods', function (): void {
    $forbiddenByModel = [
        \App\Domains\Users\Models\User::class => [
            'assignRole',
            'fullName',
            'initials',
            'hasKnownPassword',
            'wasProvisionedWithAdminPassword',
            'hasPendingActivationToken',
            'canReceiveActivationResend',
            'canRequestPasswordReset',
        ],
        \App\Domains\Notifications\Models\Notification::class => [
            'displayBody',
            'displaySenderName',
            'displayTypeLabel',
            'displayCategory',
            'shouldDisplaySystemSenderName',
            'resolveNotificationType',
            'isUnread',
        ],
        \App\Domains\Patients\Models\Patient::class => [
            'fullName',
            'initials',
            'getAgeAttribute',
            'getPhoneAttribute',
            'getIsActiveAttribute',
        ],
        \App\Domains\Therapists\Models\TherapistProfile::class => [
            'reminderDisplayName',
            'getPhoneAttribute',
        ],
    ];

    $violations = [];

    foreach ($forbiddenByModel as $class => $forbiddenMethods) {
        $reflection = new ReflectionClass($class);

        foreach ($forbiddenMethods as $method) {
            if ($reflection->hasMethod($method) && $reflection->getMethod($method)->getDeclaringClass()->getName() === $class) {
                $violations[] = "{$class}::{$method}() must not exist (violates strict model responsibility).";
            }
        }
    }

    expect($violations)->toBeEmpty(
        "Target model violations found:\n".implode("\n", $violations),
    );
});

test('no domain models define query-executing accessors or hidden queries in getAttribute methods', function (): void {
    $domainsDir = dirname(__DIR__, 3).'/app/Domains';
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($domainsDir, FilesystemIterator::SKIP_DOTS),
    );

    $queryPatterns = [
        'where' => '/->where\s*\(/',
        'exists' => '/->exists\s*\(/',
        'count' => '/->count\s*\(/',
        'first' => '/->first\s*\(/',
        'get' => '/->get\s*\(/',
        'find' => '/->find\s*\(/',
        'raw_db' => '/\bDB::/',
    ];

    $violations = [];

    foreach ($iterator as $fileInfo) {
        if (! $fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
            continue;
        }

        if (! str_contains($fileInfo->getPath(), DIRECTORY_SEPARATOR.'Models')) {
            continue;
        }

        $content = file_get_contents($fileInfo->getPathname());
        $shortPath = str_replace(dirname(__DIR__, 3).'/', '', $fileInfo->getPathname());

        // Find all get*Attribute accessor methods
        if (preg_match_all('/public\s+function\s+(get\w+Attribute)\s*\([^)]*\)\s*(?::\s*[^{]+)?\{([^}]+)\}/m', $content, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $methodName = $match[1];
                $methodBody = $match[2];

                foreach ($queryPatterns as $type => $pattern) {
                    if (preg_match($pattern, $methodBody)) {
                        $violations[] = "{$shortPath}::{$methodName}() executes a database query ('{$type}') in an accessor.";
                    }
                }
            }
        }
    }

    expect($violations)->toBeEmpty(
        "Model query-in-accessor violations found:\n".implode("\n", $violations),
    );
});

test('domain models only define relations, scopes, framework contract methods, or frozen allowlisted helpers', function (): void {
    $domainsDir = dirname(__DIR__, 3).'/app/Domains';
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($domainsDir, FilesystemIterator::SKIP_DOTS),
    );

    // Frozen baseline of legacy helpers on models (no new entries may be added)
    $frozenAllowlist = [
        'App\Domains\Appointments\Models\AppointmentSchedule' => ['endTime', 'isPast', 'isTerminal'],
        'App\Domains\Exercises\Models\ExerciseDocument' => ['resolvedCategory', 'isImage', 'isPdf'],
        'App\Domains\Exports\Models\PhysioExportRequest' => ['isReadyAndNotExpired'],
        'App\Domains\Exports\Models\TherapistExportRequest' => ['isReadyAndNotExpired'],
        'App\Domains\Injuries\Models\Injury' => ['hasReport'],
        'App\Domains\Injuries\Models\InjuryDocument' => ['displayFileSize'],
        'App\Domains\PatientPortal\Models\AccountActivationToken' => ['isExpired', 'isConsumed'],
        'App\Domains\Patients\Models\GuardianPatient' => ['isRevoked', 'markRevoked'],
        'App\Domains\Patients\Models\PatientDocument' => ['displayFileSize'],
        'App\Domains\Subscriptions\Models\SubscriptionPlan' => ['hasAutomation', 'analyticsExportsEnabled', 'hasAnalyticsMetric'],
        'App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent' => ['appendEvent'],
        'App\Domains\Templates\Models\FormEntry' => ['isActive'],
        'App\Domains\Templates\Models\Template' => ['isActive'],
        'App\Domains\Templates\Models\TemplateField' => ['isArchived'],
        'App\Domains\Therapists\Models\TherapistLocation' => ['formattedReminderLocationLine', 'reminderContactPhoneLine'],
        'App\Domains\Users\Models\User' => [
            'allowedRoles',
            'isAdmin',
            'isTherapist',
            'isBlocked',
            'isLocked',
            'isPatient',
            'hasClaimedAccount',
            'isPhysioTherapist',
            'isTherapistType',
        ],
    ];

    $frameworkAllowedMethods = [
        'casts',
        'booted',
        'prunable',
        'canAccessPanel',
        'getFilamentName',
    ];

    $violations = [];

    foreach ($iterator as $fileInfo) {
        if (! $fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
            continue;
        }

        if (! str_contains($fileInfo->getPath(), DIRECTORY_SEPARATOR.'Models')) {
            continue;
        }

        $content = file_get_contents($fileInfo->getPathname());

        if (! preg_match('/namespace\s+([^;]+);/', $content, $nsMatch) ||
            ! preg_match('/class\s+(\w+)/', $content, $classMatch)) {
            continue;
        }

        $className = $nsMatch[1].'\\'.$classMatch[1];

        if (! class_exists($className) || ! is_subclass_of($className, Model::class)) {
            continue;
        }

        $reflection = new ReflectionClass($className);

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            // Only inspect methods declared directly in this class file (ignore base Model and traits)
            if ($method->getDeclaringClass()->getName() !== $className ||
                $method->getFileName() !== $reflection->getFileName()) {
                continue;
            }

            $methodName = $method->getName();

            // 1. Eloquent relations
            $returnType = $method->getReturnType();
            if ($returnType instanceof ReflectionNamedType) {
                $typeName = $returnType->getName();
                if (is_subclass_of($typeName, Relation::class) ||
                    $typeName === Relation::class ||
                    str_ends_with($typeName, 'Relation')) {
                    continue;
                }
            }

            // 2. Query scopes
            if (str_starts_with($methodName, 'scope')) {
                continue;
            }

            // 3. Framework contract methods
            if (in_array($methodName, $frameworkAllowedMethods, true)) {
                continue;
            }

            // 4. Frozen allowlist check
            $allowedForClass = $frozenAllowlist[$className] ?? [];
            if (in_array($methodName, $allowedForClass, true)) {
                continue;
            }

            $violations[] = "{$className}::{$methodName}() is not a relation, scope, or framework method. Add to a dedicated Action, Service, or Presenter instead.";
        }
    }

    expect($violations)->toBeEmpty(
        "Non-standard model methods found (new methods must not be added to models):\n".implode("\n", $violations),
    );
});

test('all domain model classes declare strict types', function (): void {
    $domainsDir = dirname(__DIR__, 3).'/app/Domains';
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($domainsDir, FilesystemIterator::SKIP_DOTS),
    );

    $missingStrictTypes = [];

    foreach ($iterator as $fileInfo) {
        if (! $fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
            continue;
        }

        if (! str_contains($fileInfo->getPath(), DIRECTORY_SEPARATOR.'Models')) {
            continue;
        }

        $content = file_get_contents($fileInfo->getPathname());
        $shortPath = str_replace(dirname(__DIR__, 3).'/', '', $fileInfo->getPathname());

        if (! str_contains($content, 'declare(strict_types=1);')) {
            $missingStrictTypes[] = $shortPath;
        }
    }

    expect($missingStrictTypes)->toBeEmpty(
        "Model classes missing declare(strict_types=1):\n".implode("\n", $missingStrictTypes),
    );
});
