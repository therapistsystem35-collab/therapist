<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Models\BookingBlocklistEntry;
use App\Domains\Booking\Models\BookingStrike;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Filament\Physio\Livewire\BookingRequestsSheet;
use App\Filament\Physio\Livewire\PatientBookingStrikes;
use App\Filament\Physio\Livewire\PhysioSettingsBookingTab;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Livewire\Livewire;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

function addStrike(App\Domains\Users\Models\User $therapist, App\Domains\Therapists\Models\TherapistLocation $location, string $phone, string $date = '2026-10-01'): string
{
    $hash = app(BookingPhoneService::class)->parse($phone)->hash;
    $appointment = availabilityAppointment($therapist, $location, $date, '10:00');
    BookingStrike::query()->create(['therapist_id' => $therapist->id, 'phone_hash' => $hash, 'appointment_schedule_id' => $appointment->id, 'created_at' => now()]);

    return $hash;
}

// ─── Pending sheet ─────────────────────────────────────────────────────────

it('shows reset no-shows on a row with strikes and resets them', function (): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 3]);
    $request = acceptPending($therapist, $location);
    addStrike($therapist, $location, '71 123 456');

    $sheet = Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->assertSee('1 missed booking')->assertSee('Reset no-shows');
    $sheet->call('resetStrikes', $request->id);

    expect(BookingStrike::query()->count())->toBe(0);
    $sheet->assertDontSee('Reset no-shows');
});

it('blocks a number from a pending row with a note', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->call('startBlock', $request->id)
        ->assertSee('Block this number from online booking?')
        ->set('blockNote', 'Prank caller')
        ->call('confirmBlock')
        ->assertSet('blockId', null);

    $entry = BookingBlocklistEntry::query()->sole();
    expect($entry->phone_hash)->toBe($request->phone_hash)->and($entry->note)->toBe('Prank caller');
});

it('refuses to reset or block for another therapist request', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    [$other] = availabilityScenario();
    $this->actingAs($other);

    Livewire::test(BookingRequestsSheet::class)->call('startBlock', $request->id)->assertSet('blockId', null);

    expect(BookingBlocklistEntry::query()->count())->toBe(0);
});

// ─── Booking tab ───────────────────────────────────────────────────────────

it('adds and removes a blocked number on the Booking tab', function (): void {
    [$therapist] = acceptSetUp();

    $tab = Livewire::test(PhysioSettingsBookingTab::class)
        ->assertSee('Blocked numbers')->assertSee('No blocked numbers.')
        ->set('blockedPhone', '71 123 456')->set('blockedNote', 'Cousin')
        ->call('addBlockedNumber')
        ->assertSet('blockedPhone', '')
        ->assertSee('Cousin');

    $entry = BookingBlocklistEntry::query()->sole();
    $tab->call('removeBlockedNumber', $entry->id)->assertSee('No blocked numbers.');

    expect(BookingBlocklistEntry::query()->count())->toBe(0);
});

it('shows a validation error for a bad number on the Booking tab', function (): void {
    acceptSetUp();

    Livewire::test(PhysioSettingsBookingTab::class)->set('blockedPhone', 'abc')->call('addBlockedNumber')->assertHasErrors('phone');

    expect(BookingBlocklistEntry::query()->count())->toBe(0);
});

// ─── Patient profile ───────────────────────────────────────────────────────

it('shows the no-shows of a patient and resets them from the patient profile', function (): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 3]);
    $patient = createRequestPatient($therapist, '71 123 456');
    addStrike($therapist, $location, '71 123 456');

    $component = Livewire::test(PatientBookingStrikes::class, ['patientId' => $patient->id])
        ->assertSee('1 missed online booking')->assertSee('Reset no-shows');
    $component->call('resetStrikes')->assertSee('No missed online bookings.');

    expect(BookingStrike::query()->count())->toBe(0);
});

it('blocks and shows a blocked patient number from the profile', function (): void {
    [$therapist] = acceptSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');

    Livewire::test(PatientBookingStrikes::class, ['patientId' => $patient->id])
        ->call('startBlock')->set('blockNote', 'Too many no-shows')->call('confirmBlock')
        ->assertSee('This number is blocked from online booking.')->assertDontSee('Block from online booking');

    expect(BookingBlocklistEntry::query()->sole()->note)->toBe('Too many no-shows');
});

it('hides the patient strikes when the patient has no readable phone, is not theirs, or the flag is off', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $noPhone = App\Domains\Patients\Models\Patient::factory()->create([
        'therapist_id' => $therapist->id,
        'user_id' => App\Domains\Users\Models\User::factory()->patient()->create(['phone' => null])->id,
    ]);
    Livewire::test(PatientBookingStrikes::class, ['patientId' => $noPhone->id])->assertDontSee('Online booking')->assertDontSee('Block from online booking');

    [$other] = availabilityScenario();
    $foreign = createRequestPatient($other, '71 555 000');
    Livewire::test(PatientBookingStrikes::class, ['patientId' => $foreign->id])->assertNotFound();

    $mine = createRequestPatient($therapist, '71 555 111');
    config()->set('booking.enabled', false);
    Livewire::test(PatientBookingStrikes::class, ['patientId' => $mine->id])->assertNotFound();
});

it('renders on the patient profile page only when the flag is on', function (): void {
    [$therapist] = acceptSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');

    Livewire::withQueryParams(['patient_id' => EncryptedId::encode($patient->id)])->test(PatientProfile::class)->assertSeeLivewire(PatientBookingStrikes::class);

    config()->set('booking.enabled', false);
    Livewire::withQueryParams(['patient_id' => EncryptedId::encode($patient->id)])->test(PatientProfile::class)->assertDontSeeLivewire(PatientBookingStrikes::class);
});
