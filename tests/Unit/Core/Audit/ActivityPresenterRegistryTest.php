<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Core\Audit\Presentation\ActivityPresenterRegistry;
use App\Core\Audit\Presentation\ActivityResolutionContext;
use App\Core\Audit\Support\AuditActionCatalog;

it('registers exactly the canonical action catalog', function (): void {
    $registered = app(ActivityPresenterRegistry::class)->registeredActions();
    $catalog = AuditActionCatalog::all();
    sort($registered);
    sort($catalog);

    expect($registered)->toBe($catalog)
        ->and($registered)->toHaveCount(count(array_unique($registered)));
});

it('presents every canonical action without technical identifiers', function (string $action): void {
    $log = new AuditLog([
        'action' => $action,
        'entity_type' => 'App\\Domains\\Example\\Models\\TechnicalRecord',
        'entity_id' => 472,
        'new_values' => [],
    ]);
    $presented = app(ActivityPresenterRegistry::class)->present(
        $log,
        ActivityResolutionContext::forPage(collect([$log]), app(ActivityEntityResolverRegistry::class)),
    );

    foreach (['headline', 'about'] as $field) {
        expect($presented[$field])
            ->not->toMatch('/#\d+/')
            ->not->toContain('App\\')
            ->not->toMatch('/\b[a-z]+_[a-z_]+\b/');
    }
})->with(AuditActionCatalog::all());

it('never uses generic fallback wording for a canonical action', function (string $action): void {
    $log = new AuditLog(['action' => $action, 'entity_type' => 'unknown_record', 'entity_id' => 472]);
    $presented = app(ActivityPresenterRegistry::class)->present(
        $log,
        ActivityResolutionContext::forPage(collect([$log]), app(ActivityEntityResolverRegistry::class)),
    );

    expect($presented['headline'])->not->toContain('recorded an update for');
})->with(AuditActionCatalog::all());

it('uses a safe generic sentence for an unknown action', function (): void {
    $log = new AuditLog(['action' => 'custom.deep_audit_event', 'entity_type' => 'App\\Domains\\Example\\Models\\TechnicalRecord', 'entity_id' => 84]);
    $presented = app(ActivityPresenterRegistry::class)->present($log, ActivityResolutionContext::forPage(collect([$log]), app(ActivityEntityResolverRegistry::class)));

    expect($presented['headline'])->not->toContain('custom.deep_audit_event')
        ->and($presented['headline'])->not->toContain('App\\')
        ->and($presented['headline'])->not->toContain('#84');
});

it('allows only approved detail fields and always hides sensitive metadata', function (): void {
    $log = new AuditLog([
        'action' => 'reminder.sent',
        'entity_type' => 'appointment_schedule',
        'entity_id' => 9999,
        'new_values' => [
            'channel' => 'whatsapp', 'recipient_kind' => 'patient', 'appointment_start' => '2026-10-04 15:00:00',
            'body' => 'private notification body', 'job_id' => 'job-secret', 'claim_token' => 'claim-secret',
            'content_sid' => 'template-secret', 'exception_class' => 'RuntimeException', 'error' => 'provider-secret',
            'ip_address' => '203.0.113.10', 'clinical_note' => 'clinical-secret',
        ],
    ]);
    $presented = app(ActivityPresenterRegistry::class)->present($log, ActivityResolutionContext::forPage(collect([$log]), app(ActivityEntityResolverRegistry::class)));
    $rendered = json_encode($presented['details']);

    expect($rendered)->toContain('WhatsApp')
        ->not->toContain('private notification body')->not->toContain('job-secret')->not->toContain('claim-secret')
        ->not->toContain('template-secret')->not->toContain('RuntimeException')->not->toContain('provider-secret')
        ->not->toContain('203.0.113.10')->not->toContain('clinical-secret');
});
