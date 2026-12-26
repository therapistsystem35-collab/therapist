<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Users\Models\User;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
| E04 (recheck 3): the phone's own file is at its upcoming limit, a dependent behind the same phone is not.
| The public link still asks who it is for; only the file at its limit is refused.
*/

function whoLimitSetUp(): array
{
    [$therapist, [$location], $slug] = publicFlowSetUp(['max_upcoming_per_phone' => 1]);
    $parent = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    $child = createRequestDependent($therapist, $parent, 'Lina', 'Nasser');

    // The parent's own file has its one upcoming online booking, made by someone else's phone (a guardian
    // through the portal), so the phone typed below has booked nothing itself.
    $guardian = User::factory()->patient()->create(['phone' => '+96171999888']);
    GuardianPatient::factory()->create(['guardian_user_id' => $guardian->id, 'patient_id' => $parent->id, 'relationship' => 'mother']);
    test()->actingAs($guardian);
    $first = app(CreateBookingRequestAction::class)->executeForPortal(createRequestData($therapist, $location, [
        'patientType' => BookingPatientType::Returning, 'patientId' => $parent->id, 'fullName' => null, 'startTime' => '09:00', 'ip' => '127.0.0.1',
    ]), $guardian);
    expect($first->status)->toBe(R::CONFIRMED);
    auth()->logout();

    return [$therapist, $slug, $parent, $child];
}

it('E04 asks who it is for when the own file is at its limit and the dependent is not, and refuses only the own file', function (): void {
    [, $slug, $parent, $child] = whoLimitSetUp();

    publicFlowPickSlot($slug, 'returning', '2026-11-04', '12:00');
    publicFlowReturningDetails($slug, bookingCodeFor($parent))->assertRedirect(route('booking.public.patient', ['slug' => $slug]));
    $screen = bookingScreen($this->get("/book/{$slug}/patient"));

    expect(array_column($screen['props']['patients'], 'firstName'))->toBe(['Ahmad', 'Lina']);

    // The file at its limit is refused with the limit notice, before the review; nothing is booked for it.
    $own = $this->post("/book/{$slug}/patient", ['patient' => EncryptedId::encode((int) $parent->id)]);
    expect(bookingScreen($own->assertOk())['screen'])->toBe('notice');

    // The dependent can still book.
    $this->post("/book/{$slug}/patient", ['patient' => EncryptedId::encode((int) $child->id)])->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(AppointmentSchedule::query()->where('patient_id', $child->id)->count())->toBe(1)
        ->and(AppointmentSchedule::query()->where('patient_id', $parent->id)->count())->toBe(1);
});
