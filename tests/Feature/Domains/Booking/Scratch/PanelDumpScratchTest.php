<?php

declare(strict_types=1);

// Throwaway: renders panel component markup on the test database for screenshots. Deleted after use.

use App\Filament\Physio\Livewire\BookingRequestsSheet;
use App\Filament\Physio\Livewire\PhysioSettingsBookingTab;
use Livewire\Livewire;

require_once __DIR__.'/../Support/AcceptTestHelpers.php';

it('dumps the block preview and the reject reason dialog', function (): void {
    $dir = (string) getenv('PANEL_DUMP_DIR');
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    acceptPending($therapist, $location, '71 100 001', 'Rami Khoury');
    acceptPending($therapist, $location, '71 100 002', 'Maya Haddad', ['startTime' => '12:00']);
    availabilityAppointment($therapist, $location, '2026-11-04', '15:00', 45);
    App\Domains\Booking\Models\BookingBlock::query()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => null, 'start_date' => '2026-11-20', 'end_date' => '2026-11-21', 'label' => 'Conference in Dubai']);

    $tab = Livewire::test(PhysioSettingsBookingTab::class)
        ->set('blockForm.kind', 'full_day')->set('blockForm.start_date', '2026-11-04')->set('blockForm.end_date', '2026-11-04')
        ->set('blockForm.location_id', 'all')->call('submitBlock');
    file_put_contents($dir.'/tab-block-preview.html', $tab->html());

    $sheet = Livewire::test(BookingRequestsSheet::class)->call('openSheet');
    $id = App\Domains\Booking\Models\BookingRequest::query()->orderBy('id')->value('id');
    $sheet->call('startReject', $id)->set('rejectReason', 'other')->set('rejectText', '')->call('confirmReject');
    file_put_contents($dir.'/sheet-reject.html', $sheet->html());

    expect(true)->toBeTrue();
})->skip(fn (): bool => ! getenv('PANEL_DUMP_DIR'));
