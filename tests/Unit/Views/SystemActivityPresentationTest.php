<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;

uses(Tests\TestCase::class);

function activityViewRow(array $overrides = []): array
{
    return array_replace([
        'action' => 'patient.document_uploaded',
        'action_label' => 'Patient Document Uploaded',
        'actor' => 'Maya Admin (Admin)',
        'description' => 'Maya Admin (Admin) uploaded a patient document to Patient Document #7.',
        'entity_type_label' => 'Patient Document',
        'entity_label' => 'Patient Document #7',
        'entity_id' => '7',
        'entity_url' => null,
        'new_values' => json_encode(['file_name' => 'Assessment.pdf']),
    ], $overrides);
}

it('shows the supplied filename first and retains the labeled audit reference without inventing a link', function (): void {
    $html = Blade::render('<x-ui.system-activity-event :row="$row" mode="entity" />', ['row' => activityViewRow()]);

    expect($html)->toContain('Assessment.pdf', 'Patient Document #7')
        ->not->toContain('href=');
    expect(strpos($html, 'Assessment.pdf'))->toBeLessThan(strpos($html, 'Patient Document #7'));
});

it('keeps the type and id fallback and uses only a supplied entity link', function (): void {
    $row = activityViewRow(['new_values' => '-', 'entity_url' => '/existing-detail-link']);
    $html = Blade::render('<x-ui.system-activity-event :row="$row" mode="entity" />', compact('row'));

    expect($html)->toContain('Patient Document', 'Patient Document #7', 'href="/existing-detail-link"')
        ->not->toContain('Deleted Patient');
});

it('escapes document names in activity sentences', function (): void {
    $row = activityViewRow(['new_values' => json_encode(['file_name' => '<script>alert(1)</script>.pdf'])]);
    $html = Blade::render('<x-ui.system-activity-event :row="$row" />', compact('row'));

    expect($html)->toContain('&lt;script&gt;', 'Patient Document Uploaded')
        ->not->toContain('<script>');
});

it('labels audit fields without changing payload keys and distinguishes missing values from null false and zero', function (): void {
    $previous = json_encode(['medicationm_name' => null, 'enabled' => false, 'count' => 0, 'removed' => 'before']);
    $current = json_encode(['medicationm_name' => 'Example', 'enabled' => true, 'count' => 0, 'added' => ['note' => '<img src=x onerror=alert(1)>']]);
    $html = Blade::render('<x-ui.system-activity-diff :previous="$previous" :current="$current" />', compact('previous', 'current'));

    expect($html)->toContain('Medication Name', 'Not set (null)', '>No</pre>', '>Yes</pre>', '>0</pre>', 'Not recorded', 'Unchanged', '&lt;img')
        ->not->toContain('<img src=x');
    expect(json_decode($previous, true))->toHaveKey('medicationm_name');
});

it('shows an explicit empty state when neither audit snapshot contains fields', function (): void {
    $html = Blade::render('<x-ui.system-activity-diff previous="-" current="-" />');

    expect($html)->toContain('This event has no previous or new values recorded.')
        ->not->toContain('<table');
});
