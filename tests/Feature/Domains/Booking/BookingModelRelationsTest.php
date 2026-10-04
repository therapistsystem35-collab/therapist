<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingBlocklistEntry;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingOtp;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingSlugHistory;
use App\Domains\Booking\Models\BookingStrike;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Facades\DB;

/*
|--------------------------------------------------------------------------
| Booking models, factories and FK behaviour (T1 scope 6.8, 6.10)
|--------------------------------------------------------------------------
*/

it('creates a valid row from every booking factory', function (string $modelClass): void {
    $row = $modelClass::factory()->create();

    expect($row->exists)->toBeTrue()
        ->and($row->fresh())->not->toBeNull();
})->with([
    BookingSettings::class,
    BookingSlugHistory::class,
    BookingLocationSettings::class,
    BookingWorkingHours::class,
    BookingBlock::class,
    BookingRequest::class,
    BookingStrike::class,
    BookingBlocklistEntry::class,
    BookingOtp::class,
]);

it('creates a valid therapist location from the new factory', function (): void {
    $location = TherapistLocation::factory()->create();

    expect($location->exists)->toBeTrue()
        ->and($location->therapistProfile)->not->toBeNull()
        ->and($location->deleted_at)->toBeNull();
});

it('creates a soft deleted location, which is what inactive means here', function (): void {
    $location = TherapistLocation::factory()->softDeleted()->create();

    expect($location->deleted_at)->not->toBeNull()
        // Excluded from default queries, still findable withTrashed.
        ->and(TherapistLocation::query()->whereKey($location->id)->exists())->toBeFalse()
        ->and(TherapistLocation::withTrashed()->whereKey($location->id)->exists())->toBeTrue();
});

it('attaches a location to a given therapist user through the profile hop', function (): void {
    $profile = TherapistProfile::factory()->create();
    $therapistUserId = (int) $profile->user_id;

    $location = TherapistLocation::factory()->forTherapistUser($therapistUserId)->create();

    expect((int) $location->therapist_profile_id)->toBe((int) $profile->id)
        ->and((int) $location->therapistProfile->user_id)->toBe($therapistUserId);
});

it('nulls appointment_schedule_id when the appointment is hard deleted', function (): void {
    // appointment_schedules has no soft delete, so a delete is permanent. The FK
    // must release the request rather than cascade it away or block the delete.
    $appointment = AppointmentSchedule::factory()->onlineBooking()->create();
    $request = BookingRequest::factory()->accepted((int) $appointment->id)->create();

    expect($request->fresh()->appointment_schedule_id)->toBe((int) $appointment->id);

    app(AppointmentRepository::class)->delete(
        (int) $appointment->id,
        AppointmentStatusSource::Therapist,
    );

    $fresh = $request->fresh();

    expect($fresh)->not->toBeNull('the request itself must survive')
        ->and($fresh->appointment_schedule_id)->toBeNull()
        // Status is untouched: releasing the link is not a transition.
        ->and($fresh->status->value)->toBe('accepted');
});

it('cascades strikes away when their appointment is hard deleted', function (): void {
    $appointment = AppointmentSchedule::factory()->onlineBooking()->create();
    $strike = BookingStrike::factory()->create(['appointment_schedule_id' => $appointment->id]);

    app(AppointmentRepository::class)->delete(
        (int) $appointment->id,
        AppointmentStatusSource::Therapist,
    );

    expect(BookingStrike::query()->whereKey($strike->id)->exists())->toBeFalse();
});

it('nulls patient_id when the patient is hard deleted but keeps the request', function (): void {
    $patient = Patient::factory()->create();
    $request = BookingRequest::factory()->returning((int) $patient->id)->create();

    DB::table('patients')->where('id', $patient->id)->delete();

    $fresh = $request->fresh();

    expect($fresh)->not->toBeNull()
        ->and($fresh->patient_id)->toBeNull();
});

it('still exposes a soft deleted patient on the request, so accept can be blocked', function (): void {
    // Edge case 35: the therapist must see why accept is unavailable.
    $patient = Patient::factory()->create();
    $request = BookingRequest::factory()->returning((int) $patient->id)->create();

    $patient->delete();

    expect($request->fresh()->patient)->not->toBeNull()
        ->and((int) $request->fresh()->patient->id)->toBe((int) $patient->id);
});

it('still exposes a soft deleted location on the request', function (): void {
    $location = TherapistLocation::factory()->create();
    $request = BookingRequest::factory()->create(['therapist_location_id' => $location->id]);

    $location->delete();

    expect($request->fresh()->therapistLocation)->not->toBeNull();
});

it('nulls therapist_location_id when the location is hard deleted, keeping the request', function (): void {
    // Spec 16.5: SET NULL, not CASCADE. A hard location delete must never erase
    // request history — strikes, stats and the audit trail all read these rows.
    $location = TherapistLocation::factory()->create();
    $request = BookingRequest::factory()->create([
        'therapist_location_id' => $location->id,
        'status' => 'accepted',
    ]);

    DB::table('therapist_locations')->where('id', $location->id)->delete();

    $fresh = $request->fresh();

    expect($fresh)->not->toBeNull('the request row must survive the location delete')
        ->and($fresh->therapist_location_id)->toBeNull()
        // Releasing the link is not a status transition.
        ->and($fresh->status->value)->toBe('accepted')
        // Identity and audit columns are untouched.
        ->and($fresh->phone_hash)->toBe($request->phone_hash)
        ->and($fresh->uuid)->toBe($request->uuid);
});

it('keeps the request when a soft deleted location is later hard deleted', function (): void {
    // Deactivation is a soft delete; a hard delete may still follow.
    $location = TherapistLocation::factory()->create();
    $request = BookingRequest::factory()->create(['therapist_location_id' => $location->id]);

    $location->delete();
    expect($request->fresh()->therapist_location_id)->toBe((int) $location->id);

    DB::table('therapist_locations')->where('id', $location->id)->delete();

    expect($request->fresh())->not->toBeNull()
        ->and($request->fresh()->therapist_location_id)->toBeNull();
});

it('still cascades the settings children when a location is hard deleted', function (): void {
    // Only booking_requests is SET NULL. The configuration children carry no
    // history worth keeping once their location is gone.
    $location = TherapistLocation::factory()->create();

    $locationSettings = BookingLocationSettings::factory()
        ->forPair((int) \App\Domains\Users\Models\User::factory()->therapist()->create()->id, (int) $location->id)
        ->create();
    $workingHours = BookingWorkingHours::factory()
        ->forPair((int) \App\Domains\Users\Models\User::factory()->therapist()->create()->id, (int) $location->id)
        ->create();
    $block = BookingBlock::factory()->forLocation((int) $location->id)->create();

    DB::table('therapist_locations')->where('id', $location->id)->delete();

    expect(BookingLocationSettings::query()->whereKey($locationSettings->id)->exists())->toBeFalse()
        ->and(BookingWorkingHours::query()->whereKey($workingHours->id)->exists())->toBeFalse()
        ->and(BookingBlock::query()->whereKey($block->id)->exists())->toBeFalse();
});

it('builds a request with no location through the factory state', function (): void {
    expect(BookingRequest::factory()->withoutLocation()->create()->therapist_location_id)->toBeNull();
});

it('scopes requests that hold a slot to pending only', function (): void {
    BookingRequest::factory()->pending()->create();
    BookingRequest::factory()->rejected()->create();
    BookingRequest::factory()->expired()->create();
    BookingRequest::factory()->cancelledByPatient()->create();
    BookingRequest::factory()->void()->create();

    expect(BookingRequest::query()->holdingSlot()->count())->toBe(1)
        ->and(BookingRequest::query()->pending()->count())->toBe(1);
});

it('steps every 30 minutes when unset, every 15 for sessions under 30, and keeps a chosen step', function (): void {
    $settings = BookingSettings::factory()->create(['slot_step_min' => null]);

    expect($settings->effectiveSlotStepMin(45))->toBe(30)
        ->and($settings->effectiveSlotStepMin(60))->toBe(30)
        ->and($settings->effectiveSlotStepMin(30))->toBe(30)
        ->and($settings->effectiveSlotStepMin(25))->toBe(15)
        ->and($settings->effectiveSlotStepMin(15))->toBe(15);

    $explicit = BookingSettings::factory()->create(['slot_step_min' => 15]);

    expect($explicit->effectiveSlotStepMin(45))->toBe(15);
});

it('reports a location as bookable only when offered and not soft deleted', function (): void {
    $location = TherapistLocation::factory()->create();
    $offered = BookingLocationSettings::factory()
        ->forPair((int) \App\Domains\Users\Models\User::factory()->therapist()->create()->id, (int) $location->id)
        ->create();

    expect($offered->fresh()->isBookable())->toBeTrue();

    $location->delete();

    expect($offered->fresh()->isBookable())->toBeFalse();

    $notOffered = BookingLocationSettings::factory()->notOffered()->create();

    expect($notOffered->fresh()->isBookable())->toBeFalse();
});

it('treats a redeemable otp as unusable once expired, verified, invalidated or exhausted', function (): void {
    expect(BookingOtp::factory()->create()->isRedeemable())->toBeTrue()
        ->and(BookingOtp::factory()->expired()->create()->isRedeemable())->toBeFalse()
        ->and(BookingOtp::factory()->verified()->create()->isRedeemable())->toBeFalse()
        ->and(BookingOtp::factory()->invalidated()->create()->isRedeemable())->toBeFalse()
        ->and(BookingOtp::factory()->attemptsExhausted()->create()->isRedeemable())->toBeFalse();
});

it('hides the otp code hash from array output', function (): void {
    expect(BookingOtp::factory()->create()->toArray())->not->toHaveKey('code_hash');
});

it('marks a slug history row as redirecting only in redirect mode', function (): void {
    expect(BookingSlugHistory::factory()->create()->redirects())->toBeTrue()
        ->and(BookingSlugHistory::factory()->dead()->create()->redirects())->toBeFalse();
});

it('treats a block with no location as covering all locations', function (): void {
    expect(BookingBlock::factory()->create()->appliesToAllLocations())->toBeTrue();

    $scoped = BookingBlock::factory()
        ->forLocation((int) TherapistLocation::factory()->create()->id)
        ->create();

    expect($scoped->appliesToAllLocations())->toBeFalse();
});
