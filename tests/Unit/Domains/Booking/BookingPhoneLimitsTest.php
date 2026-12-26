<?php

declare(strict_types=1);

use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Services\BookingPhoneLimits;

/** BookingPhoneLimits with the three counts the repository would return. */
function phoneLimits(int $pending, int $phone, ?int $patient): array
{
    $repo = Mockery::mock(IBookingRequestRepository::class);
    $repo->shouldReceive('countLivePendingForPhone')->andReturn($pending)->byDefault();
    $repo->shouldReceive('countUpcomingOnlineForPhone')->andReturn($phone)->byDefault();

    if ($patient === null) {
        $repo->shouldNotReceive('countUpcomingOnlineForPatient');
    } else {
        $repo->shouldReceive('countUpcomingOnlineForPatient')->andReturn($patient)->byDefault();
    }

    return [new BookingPhoneLimits($repo, new AppointmentClock), $repo];
}

it('does not consult the patient count when there is no patient', function (): void {
    [$limits] = phoneLimits(0, 1, null);

    expect($limits->reached(1, 'hash', 2, true, null))->toBeNull();
});

it('reports the upcoming limit when the patient count reaches the max', function (): void {
    [$limits] = phoneLimits(0, 0, 2);

    expect($limits->reached(1, 'hash', 2, true, 5))->toBe(R::UPCOMING_LIMIT);
});

it('reports the upcoming limit when the phone count reaches the max, without asking for the patient', function (): void {
    $repo = Mockery::mock(IBookingRequestRepository::class);
    $repo->shouldReceive('countUpcomingOnlineForPhone')->andReturn(2);
    $repo->shouldNotReceive('countUpcomingOnlineForPatient');

    expect((new BookingPhoneLimits($repo, new AppointmentClock))->reached(1, 'hash', 2, true, 5))->toBe(R::UPCOMING_LIMIT);
});

it('lets the phone book when phone and patient are both under the max', function (): void {
    [$limits] = phoneLimits(0, 1, 1);

    expect($limits->reached(1, 'hash', 2, true, 5))->toBeNull();
});

it('returns the pending limit first when not direct', function (): void {
    $repo = Mockery::mock(IBookingRequestRepository::class);
    $repo->shouldReceive('countLivePendingForPhone')->andReturn(1);
    $repo->shouldNotReceive('countUpcomingOnlineForPhone');
    $repo->shouldNotReceive('countUpcomingOnlineForPatient');

    expect((new BookingPhoneLimits($repo, new AppointmentClock))->reached(1, 'hash', 2, false, 5))->toBe(R::PENDING_LIMIT);
});

it('skips the pending limit on a direct confirm', function (): void {
    $repo = Mockery::mock(IBookingRequestRepository::class);
    $repo->shouldNotReceive('countLivePendingForPhone');
    $repo->shouldReceive('countUpcomingOnlineForPhone')->andReturn(0);
    $repo->shouldReceive('countUpcomingOnlineForPatient')->andReturn(0);

    expect((new BookingPhoneLimits($repo, new AppointmentClock))->reached(1, 'hash', 2, true, 5))->toBeNull();
});
