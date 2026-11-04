<?php

declare(strict_types=1);

use App\Filament\Admin\Pages\Analytics;
use App\Filament\Admin\Pages\Dashboard;
use App\Filament\Admin\Pages\Patients;
use App\Filament\Admin\Pages\Therapist\Therapists;
use App\Filament\Admin\Pages\WhatsAppReminders;
use App\Filament\Admin\Support\AdminStyleRegistry;

uses(Tests\TestCase::class);

it('maps admin dashboard to dashboard chrome plus pcd and modals', function (): void {
    expect(AdminStyleRegistry::resolve(new Dashboard))->toBe([
        'css/filament/Admin/Pages/admin-dashboard.css',
        'css/filament/Physio/physio-pcd-components.css',
        'css/filament/form-modal.css',
    ]);
});

it('keeps dashboard chrome stable on therapists and patients list hops', function (): void {
    expect(AdminStyleRegistry::resolve(new Therapists))->toBe([
        'css/filament/Admin/Pages/admin-dashboard.css',
        'css/filament/Physio/physio-pcd-components.css',
        'css/filament/form-modal.css',
    ])->and(AdminStyleRegistry::resolve(new Patients))->toBe([
        'css/filament/Admin/Pages/admin-dashboard.css',
        'css/filament/Physio/physio-pcd-components.css',
        'css/filament/form-modal.css',
    ]);
});

it('omits admin-dashboard and patientCaseDetail on analytics', function (): void {
    expect(AdminStyleRegistry::resolve(new Analytics))->toBe([
        'css/filament/Physio/physio-pcd-components.css',
        'css/filament/form-modal.css',
    ]);
});

it('never resolves physio patientCaseDetail.css for admin pages', function (): void {
    foreach ([new Dashboard, new Therapists, new Analytics, null] as $livewire) {
        expect(AdminStyleRegistry::resolve($livewire))
            ->not->toContain('css/filament/Physio/Patient/patientCaseDetail.css');
    }
});

it('falls back to pcd and modals when livewire component is unknown', function (): void {
    expect(AdminStyleRegistry::resolve(null))->toBe([
        'css/filament/Physio/physio-pcd-components.css',
        'css/filament/form-modal.css',
    ]);
});

it('gives the WhatsApp Reminders page pcd and modals, without dashboard chrome', function (): void {
    expect(AdminStyleRegistry::resolve(new WhatsAppReminders))->toBe([
        'css/filament/Physio/physio-pcd-components.css',
        'css/filament/form-modal.css',
    ]);
});
