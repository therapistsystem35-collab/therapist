<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;

uses(Tests\TestCase::class);

function activityViewRow(array $overrides = []): array
{
    return array_replace([
        'action' => 'patient.document_uploaded',
        'action_label' => 'Patient Document Uploaded',
        'actor' => 'Maya Admin',
        'actor_role' => 'Admin',
        'description' => 'Maya Admin uploaded Assessment.pdf for Rana Haddad.',
        'about' => 'Rana Haddad',
        'entity_url' => null,
    ], $overrides);
}

it('renders only the supplied human About label without an id fallback', function (): void {
    $html = Blade::render('<x-ui.system-activity-event :row="$row" mode="entity" />', ['row' => activityViewRow()]);

    expect($html)->toContain('Rana Haddad')
        ->not->toMatch('/#\d+/')
        ->not->toContain('href=');
});

it('uses a supplied entity link and escapes the human label', function (): void {
    $row = activityViewRow(['about' => '<script>Rana</script>', 'entity_url' => '/existing-detail-link']);
    $html = Blade::render('<x-ui.system-activity-event :row="$row" mode="entity" />', compact('row'));

    expect($html)->toContain('&lt;script&gt;Rana&lt;/script&gt;', 'href="/existing-detail-link"')
        ->not->toContain('<script>');
});

it('escapes the registry-provided activity sentence', function (): void {
    $row = activityViewRow(['description' => 'Uploaded <script>alert(1)</script>.pdf.']);
    $html = Blade::render('<x-ui.system-activity-event :row="$row" />', compact('row'));

    expect($html)->toContain('&lt;script&gt;', 'Patient Document Uploaded')
        ->not->toContain('<script>');
});
