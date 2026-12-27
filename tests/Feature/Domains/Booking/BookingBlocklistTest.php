<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\BlockBookingPhoneAction;
use App\Domains\Booking\Actions\RejectBookingRequestAction;
use App\Domains\Booking\Actions\UnblockBookingPhoneAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingBlockedPhone;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingStrike;
use App\Domains\Booking\Presentation\AppointmentCalendarFeed;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/*
|--------------------------------------------------------------------------
| The blocklist: only the platform admin blocks and unblocks
|--------------------------------------------------------------------------
|
| One row per phone and therapist, or one with no therapist for all of them. Therapists only read it.
| Missed appointments never block.
|
*/

function blockAdmin(): User
{
    return User::factory()->create(['role' => UserRole::Admin]);
}

function adminBlock(string $phone, ?int $therapistId, ?User $admin = null): array
{
    return app(BlockBookingPhoneAction::class)->execute($admin ?? blockAdmin(), $phone, $therapistId, 'Repeated prank bookings');
}

function submitAs(User $therapist, $location, string $phone, string $date = '2026-11-05'): string
{
    createRequestPhone($therapist, $phone);

    return createRequestSubmit($therapist, $location, ['date' => $date])->status;
}

it('L01 blocks one therapist only: the same phone books freely with another therapist', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    [$other, [$otherLocation]] = acceptSetUp(capacities: [3]);
    adminBlock('71 123 456', $therapist->id);

    expect(submitAs($therapist, $location, '71 123 456'))->toBe(R::BLOCKED)
        ->and(submitAs($other, $otherLocation, '71 123 456'))->toBe(R::PENDING);
});

it('L02 blocks a number for every therapist', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    [$other, [$otherLocation]] = acceptSetUp(capacities: [3]);
    adminBlock('71 123 456', null);

    expect(submitAs($therapist, $location, '71 123 456'))->toBe(R::BLOCKED)
        ->and(submitAs($other, $otherLocation, '71 123 456'))->toBe(R::BLOCKED)
        ->and(BookingRequest::query()->count())->toBe(0);
});

it('L03 blocks the same number however it is written', function (string $written): void {
    [$therapist] = acceptSetUp();
    adminBlock($written, $therapist->id);

    $hash = app(BookingPhoneService::class)->parse('03 123 456')->hash;

    expect(BookingBlockedPhone::query()->sole()->phone_hash)->toBe($hash);
})->with(['03123456', '03 123 456', '+961 3 123 456', '009613123456', '(03) 123-456', '٠٣١٢٣٤٥٦']);

it('L04 lets the number book again after an unblock, and audits the unblock', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $admin = blockAdmin();
    [$row] = adminBlock('71 123 456', $therapist->id, $admin);

    expect(app(UnblockBookingPhoneAction::class)->execute($admin, (int) $row->id))->toBeTrue()
        ->and(app(UnblockBookingPhoneAction::class)->execute($admin, (int) $row->id))->toBeFalse()
        ->and(submitAs($therapist, $location, '71 123 456'))->toBe(R::PENDING)
        ->and(AuditLog::query()->where('action', 'booking_blocklist.removed')->count())->toBe(1);
});

it('L05 keeps one row and one audit line when the same number is blocked twice', function (): void {
    [$therapist] = acceptSetUp();

    [, $first] = adminBlock('71 123 456', $therapist->id);
    [, $second] = adminBlock('+961 71 123 456', $therapist->id);
    [, $global] = adminBlock('71 123 456', null);
    [, $globalAgain] = adminBlock('71 123 456', null);

    expect([$first, $second, $global, $globalAgain])->toBe([true, false, true, false])
        ->and(BookingBlockedPhone::query()->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'booking_blocklist.added')->count())->toBe(2);
});

it('L06 G13 lets a waiting request of a blocked number only be rejected', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $request = acceptPending($therapist, $location, '71 123 456');
    adminBlock('71 123 456', $therapist->id);

    $this->actingAs($therapist);
    $row = $this->getJson('/api/physio/booking-requests')->assertOk()->json('data.rows.0');

    expect($row['blocked'])->toBeTrue()->and($row['canAccept'])->toBeFalse()->and($row['blockedText'])->not->toBeNull()
        ->and(app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData((int) $request->id))->status)->toBe(AcceptBookingRequestResult::BLOCKED)
        ->and(AppointmentSchedule::query()->count())->toBe(0)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending);

    app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([(int) $request->id], 'contact_clinic', null));

    expect($request->refresh()->status)->toBe(BookingRequestStatus::Rejected);
});

it('L07 leaves a confirmed appointment in place and flags it on the calendar', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $request = acceptPending($therapist, $location, '71 123 456');
    app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData((int) $request->id));

    adminBlock('71 123 456', $therapist->id);

    expect(AppointmentSchedule::query()->sole()->status->value)->toBe('scheduled');

    $event = app(AppointmentCalendarFeed::class)->events($therapist->id, '2026-11-04', '2026-11-05')[0];
    expect($event['extendedProps']['blocked_number'])->toBeTrue()
        ->and($event['title'])->toContain('blocked number');
});

it('L08 stops a returning patient too, after the file matched, and creates no appointment', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $patient = createRequestPatient($therapist, '71 123 456');
    adminBlock('71 123 456', $therapist->id);
    createRequestPhone($therapist, '71 123 456');

    $result = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null]);

    expect($result->status)->toBe(R::BLOCKED)->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('L13 logs each action with the admin and the time, and never the number', function (): void {
    [$therapist] = acceptSetUp();
    $admin = blockAdmin();
    [$row] = adminBlock('71 123 456', $therapist->id, $admin);
    app(UnblockBookingPhoneAction::class)->execute($admin, (int) $row->id);

    $logs = AuditLog::query()->where('action', 'like', 'booking_blocklist.%')->orderBy('id')->get();

    expect($logs->pluck('action')->all())->toBe(['booking_blocklist.added', 'booking_blocklist.removed'])
        ->and($logs->pluck('user_id')->map(fn ($id) => (int) $id)->unique()->all())->toBe([(int) $admin->id])
        ->and($logs->first()->created_at)->not->toBeNull()
        ->and(json_encode($logs->toArray()))->not->toContain('71123456')->not->toContain($row->phone_hash)
        ->and($row->blocked_by)->toBe($admin->id);
});

it('L14 keeps an old manual block working and never blocks for strikes', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    // A row a therapist made before the admin took over: no stored number, no admin.
    BookingBlockedPhone::query()->create([
        'therapist_id' => $therapist->id, 'phone_hash' => app(BookingPhoneService::class)->parse('71 111 111')->hash,
        'phone_hint' => '111', 'created_at' => now(),
    ]);
    $struck = app(BookingPhoneService::class)->parse('71 222 222');
    foreach (range(1, 5) as $i) {
        $appointment = AppointmentSchedule::factory()->create(['therapist_id' => $therapist->id, 'guest_patient_name' => 'Walk In', 'patient_id' => null, 'injury_id' => null]);
        BookingStrike::query()->create(['therapist_id' => $therapist->id, 'phone_hash' => $struck->hash, 'appointment_schedule_id' => $appointment->id, 'created_at' => now()]);
    }

    expect(submitAs($therapist, $location, '71 111 111'))->toBe(R::BLOCKED)
        ->and(submitAs($therapist, $location, '71 222 222'))->toBe(R::PENDING);
});

it('L09 L11 refuses block and unblock from anyone but the admin', function (): void {
    [$therapist] = acceptSetUp();
    $patient = createRequestPatient($therapist, '71 999 888');
    $patientUser = User::query()->findOrFail($patient->user_id);
    [$row] = adminBlock('71 123 456', $therapist->id);

    foreach ([$therapist, $patientUser] as $user) {
        $this->actingAs($user)->getJson('/api/admin/blocked-numbers')->assertForbidden();
        $this->actingAs($user)->postJson('/api/admin/blocked-numbers', ['phone' => '71 000 000', 'reason' => 'x'])->assertForbidden();
        $this->actingAs($user)->deleteJson('/api/admin/blocked-numbers/'.rawurlencode(EncryptedId::encode((int) $row->id)))->assertForbidden();
        expect(fn () => app(BlockBookingPhoneAction::class)->execute($user, '71 000 000', null, 'x'))->toThrow(HttpException::class)
            ->and(fn () => app(UnblockBookingPhoneAction::class)->execute($user, (int) $row->id))->toThrow(HttpException::class);
    }

    expect(BookingBlockedPhone::query()->count())->toBe(1);
});

it('L12 refuses a guest on the admin routes', function (): void {
    $this->getJson('/api/admin/blocked-numbers')->assertUnauthorized();
    $this->postJson('/api/admin/blocked-numbers', ['phone' => '71 000 000', 'reason' => 'x'])->assertUnauthorized();
});

it('L10 shows the therapist a read only list and gives no route to change it', function (): void {
    [$therapist] = acceptSetUp();
    adminBlock('71 123 456', $therapist->id);
    adminBlock('71 123 457', null);
    [$other] = acceptSetUp();
    adminBlock('71 123 458', $other->id);

    $this->actingAs($therapist);
    $list = $this->getJson('/api/physio/settings/booking')->assertOk()->json('data.blocked_numbers');

    expect($list)->toHaveCount(2)->and(json_encode($list))->not->toContain('71123456');
    $this->deleteJson('/api/physio/settings/booking/blocked-numbers/'.rawurlencode($list[0]['id']))->assertNotFound();
    $this->postJson('/api/physio/booking-requests/abc/block-number')->assertNotFound();
});

it('serves list, block and unblock to the admin, with number, reason, who and when', function (): void {
    [$therapist] = acceptSetUp();
    $admin = blockAdmin();
    $this->actingAs($admin);

    $this->postJson('/api/admin/blocked-numbers', ['phone' => '', 'reason' => ''])->assertStatus(422)->assertJsonValidationErrors(['phone', 'reason']);
    $this->postJson('/api/admin/blocked-numbers', ['phone' => '12', 'reason' => 'x'])->assertStatus(422)->assertJsonValidationErrors(['phone']);
    $this->postJson('/api/admin/blocked-numbers', ['phone' => '71 123 456', 'reason' => 'Prank', 'therapist_id' => EncryptedId::encode((int) $therapist->id)])->assertSuccessful();

    $list = $this->getJson('/api/admin/blocked-numbers')->assertOk()->json('data');
    $first = $list['numbers'][0];

    expect($list['numbers'])->toHaveCount(1)
        ->and(json_encode($first))->toContain('71', 'Prank')
        ->and($first['id'])->not->toBeNumeric();

    $this->deleteJson('/api/admin/blocked-numbers/'.rawurlencode($first['id']))->assertSuccessful();
    expect(BookingBlockedPhone::query()->count())->toBe(0);
});

it('never reaches a manual booking: the appointment code does not read the blocklist', function (): void {
    foreach (['app/Domains/Appointments', 'app/Http/Controllers/Api/Physio/PhysioCalendarController.php'] as $path) {
        $files = is_dir(base_path($path)) ? array_map(fn ($f) => $f->getPathname(), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($path))))) : [base_path($path)];

        foreach ($files as $file) {
            if (is_file($file) && str_ends_with($file, '.php')) {
                expect((string) file_get_contents($file))->not->toContain('BlockedPhone')->not->toContain('BookingPhoneStanding');
            }
        }
    }
});
