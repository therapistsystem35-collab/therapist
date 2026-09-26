<?php

declare(strict_types=1);

use App\Filament\Physio\Pages\Analysis;
use App\Filament\Physio\Pages\Appointments;
use App\Filament\Physio\Pages\Dashboard;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Support\PhysioStyleRegistry;

uses(Tests\TestCase::class);

it('maps physio dashboard to dashboard bundle plus global modal css', function (): void {
    expect(PhysioStyleRegistry::resolve(new Dashboard))->toBe([
        'css/filament/Physio/daily-briefing.css',
        'css/filament/Physio/Pages/dashboard.css',
        'css/filament/form-modal.css',
    ]);
});

it('maps physio analysis to pcd bundle plus global modal css', function (): void {
    expect(PhysioStyleRegistry::resolve(new Analysis))->toBe([
        'css/filament/Physio/daily-briefing.css',
        'css/filament/Physio/physio-pcd-components.css',
        'css/filament/form-modal.css',
    ]);
});

it('maps physio appointments to pcd and modals bundles', function (): void {
    expect(PhysioStyleRegistry::resolve(new Appointments))->toBe([
        'css/filament/Physio/daily-briefing.css',
        'css/filament/Physio/physio-pcd-components.css',
        'css/filament/form-modal.css',
    ]);
});

it('maps physio case detail to stable patient-flow stylesheets', function (): void {
    expect(PhysioStyleRegistry::resolve(new PatientCaseDetail))->toBe([
        'css/filament/Physio/daily-briefing.css',
        'css/filament/Physio/physio-pcd-components.css',
        'css/filament/form-modal.css',
        'css/filament/Physio/Patient/patientCaseDetail.css',
        'css/filament/Physio/Patient/case-agent-brief.css',
    ]);
});

it('falls back to pcd and modals when livewire component is unknown', function (): void {
    expect(PhysioStyleRegistry::resolve(null))->toBe([
        'css/filament/Physio/daily-briefing.css',
        'css/filament/Physio/physio-pcd-components.css',
        'css/filament/form-modal.css',
    ]);
});

it('includes pcd-btn rules in physio-pcd-components extract', function (): void {
    $css = file_get_contents(base_path('public/css/filament/Physio/physio-pcd-components.css'));

    expect($css)->toContain('.pcd-btn {')
        ->and($css)->toContain('Physio-only extract');
});
