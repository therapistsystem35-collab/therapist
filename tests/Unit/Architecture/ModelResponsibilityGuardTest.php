<?php

declare(strict_types=1);

use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;

/*
|--------------------------------------------------------------------------
| Model Responsibility Architecture Guard (Pragmatic Architecture — Phase 2)
|--------------------------------------------------------------------------
|
| Source: docs/[01] Checkpoints/pragmatic-architecture/[02] phased-simplification-plan.md
|
| Guard 1 — No database queries inside Eloquent accessors (get*Attribute).
| Guard 2 — Target models may (and must) expose pure in-memory accessors +
|           relations; cleaned-away mutation/query helpers must stay gone.
| Guard 3 — All domain models declare strict_types.
|
*/

/**
 * Guard 1: accessors must not execute database queries.
 */
test('no domain models define query-executing accessors', function (): void {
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
        'query' => '/->query\s*\(/',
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

        if (! preg_match_all(
            '/public\s+function\s+(get\w+Attribute)\s*\([^)]*\)\s*(?::\s*[^{]+)?\{([\s\S]*?)\n\s*\}/m',
            $content,
            $matches,
            PREG_SET_ORDER,
        )) {
            continue;
        }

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

    expect($violations)->toBeEmpty(
        "Model query-in-accessor violations found:\n".implode("\n", $violations),
    );
});

/**
 * Guard 2: pure in-memory accessors are allowed (and required) on target models;
 * relations remain first-class; cleaned mutation/query helpers must not return.
 */
test('target models expose pure in-memory accessors and relations without cleaned-away debt', function (): void {
    $requiredMethods = [
        User::class => [
            'fullName',
            'initials',
            'therapistProfile',
            'patient',
        ],
        Patient::class => [
            'fullName',
            'getAgeAttribute',
            'getPhoneAttribute',
            'user',
            'therapist',
        ],
        TherapistProfile::class => [
            'reminderDisplayName',
            'getPhoneAttribute',
            'user',
            'locations',
        ],
    ];

    $missing = [];

    foreach ($requiredMethods as $class => $methods) {
        $reflection = new ReflectionClass($class);

        foreach ($methods as $method) {
            if (! $reflection->hasMethod($method)) {
                $missing[] = "{$class}::{$method}() is required (pure accessor or relation).";

                continue;
            }

            $declaredOn = $reflection->getMethod($method)->getDeclaringClass()->getName();
            if ($declaredOn !== $class) {
                $missing[] = "{$class}::{$method}() must be declared on {$class}, found on {$declaredOn}.";
            }
        }
    }

    expect($missing)->toBeEmpty(
        "Missing required pure accessors / relations:\n".implode("\n", $missing),
    );

    // Relations on target models must type-hint Relation (or a Relation subclass).
    $relationMethods = [
        User::class => ['therapistProfile', 'patient'],
        Patient::class => ['user', 'therapist'],
        TherapistProfile::class => ['user', 'locations'],
    ];

    $relationViolations = [];

    foreach ($relationMethods as $class => $methods) {
        $reflection = new ReflectionClass($class);

        foreach ($methods as $methodName) {
            $method = $reflection->getMethod($methodName);
            $returnType = $method->getReturnType();

            if (! $returnType instanceof ReflectionNamedType) {
                $relationViolations[] = "{$class}::{$methodName}() must declare a Relation return type.";

                continue;
            }

            $typeName = $returnType->getName();
            if ($typeName !== Relation::class && ! is_subclass_of($typeName, Relation::class) && ! str_ends_with($typeName, 'Relation')) {
                $relationViolations[] = "{$class}::{$methodName}() return type {$typeName} is not a Relation.";
            }
        }
    }

    expect($relationViolations)->toBeEmpty(
        "Relation typing violations:\n".implode("\n", $relationViolations),
    );

    // Regression: do not reintroduce cleaned mutation / query / presentation debt.
    $forbiddenByModel = [
        User::class => [
            'assignRole',
            'hasKnownPassword',
            'wasProvisionedWithAdminPassword',
            'hasPendingActivationToken',
            'canReceiveActivationResend',
            'canRequestPasswordReset',
        ],
        Notification::class => [
            'displayBody',
            'displaySenderName',
            'displayTypeLabel',
            'displayCategory',
            'shouldDisplaySystemSenderName',
            'resolveNotificationType',
            'isUnread',
        ],
        Patient::class => [
            'getIsActiveAttribute', // was a query-in-accessor; stay gone
        ],
    ];

    $forbiddenViolations = [];

    foreach ($forbiddenByModel as $class => $forbiddenMethods) {
        $reflection = new ReflectionClass($class);

        foreach ($forbiddenMethods as $method) {
            if ($reflection->hasMethod($method) && $reflection->getMethod($method)->getDeclaringClass()->getName() === $class) {
                $forbiddenViolations[] = "{$class}::{$method}() must not exist (cleaned debt / query-in-accessor).";
            }
        }
    }

    expect($forbiddenViolations)->toBeEmpty(
        "Forbidden model methods reintroduced:\n".implode("\n", $forbiddenViolations),
    );
});

/**
 * Guard 3: every domain model declares strict types.
 */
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
