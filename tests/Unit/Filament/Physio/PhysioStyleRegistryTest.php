<?php

declare(strict_types=1);

use App\Filament\Physio\Pages\Analysis;
use App\Filament\Physio\Pages\Appointments;
use App\Filament\Physio\Pages\Dashboard;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Pages\Reminders;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientCaseDocuments;
use App\Filament\Physio\Patients\Pages\PatientProfile;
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

it('maps physio appointments to pcd and modals without patient journey css', function (): void {
    expect(PhysioStyleRegistry::resolve(new Appointments))->toBe([
        'css/filament/Physio/daily-briefing.css',
        'css/filament/Physio/physio-pcd-components.css',
        'css/filament/form-modal.css',
    ]);
});

it('maps the reminders page to pcd and modals plus the shared feature lock screen', function (): void {
    expect(PhysioStyleRegistry::resolve(new Reminders))->toBe([
        'css/filament/Physio/daily-briefing.css',
        'css/filament/Physio/physio-pcd-components.css',
        'css/filament/form-modal.css',
        'css/filament/Physio/feature-lock-screen.css',
    ]);

    foreach (['css/filament/Physio/feature-lock-screen.css', 'css/filament/Physio/Pages/reminders.css'] as $path) {
        expect(is_file(public_path($path)))->toBeTrue();
    }
});

it('maps patient list and profile to thin patient chrome without case-detail', function (): void {
    $chrome = [
        'css/filament/Physio/daily-briefing.css',
        'css/filament/Physio/physio-pcd-components.css',
        'css/filament/form-modal.css',
        'css/filament/Physio/Patient/mobile-flow.css',
    ];

    expect(PhysioStyleRegistry::resolve(new PatientsList))->toBe($chrome)
        ->and(PhysioStyleRegistry::resolve(new PatientProfile))->toBe($chrome);
});

it('maps case detail and documents to case-full plus patient chrome', function (): void {
    $caseFlow = [
        'css/filament/Physio/daily-briefing.css',
        'css/filament/Physio/physio-pcd-components.css',
        'css/filament/form-modal.css',
        'css/filament/Physio/Patient/mobile-flow.css',
        'css/filament/Physio/Patient/patientCaseDetail.css',
        'css/filament/Physio/Patient/case-agent-brief.css',
    ];

    expect(PhysioStyleRegistry::resolve(new PatientCaseDetail))->toBe($caseFlow)
        ->and(PhysioStyleRegistry::resolve(new PatientCaseDocuments))->toBe($caseFlow);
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
        ->and($css)->toContain('Shared .pcd-btn');
});
