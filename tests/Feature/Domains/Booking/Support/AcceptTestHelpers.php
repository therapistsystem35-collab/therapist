<?php

declare(strict_types=1);

require_once __DIR__.'/BookingScreenTestHelpers.php';

use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;

require_once __DIR__.'/CreateRequestTestHelpers.php';

if (! function_exists('acceptSetUp')) {
    /**
     * A signed in therapist with one location, same fixed Monday 10:00 as the create tests.
     *
     * @param  array<string, mixed>  $settings
     * @param  list<int>  $capacities
     * @return array{0: User, 1: list<TherapistLocation>}
     */
    function acceptSetUp(array $settings = [], array $capacities = [1]): array
    {
        [$therapist, $locations] = createRequestSetUp($settings, $capacities);
        test()->actingAs($therapist);

        return [$therapist, $locations];
    }
}

if (! function_exists('acceptPending')) {
    /**
     * A real pending request, made through the public action so every column is as production writes it.
     *
     * @param  array<string, mixed>  $overrides  CreateBookingRequestData arguments
     */
    function acceptPending(User $therapist, TherapistLocation $location, string $phone = '71 123 456', ?string $name = 'Rami Khoury', array $overrides = []): BookingRequest
    {
        createRequestPhone($therapist, $phone);
        $result = createRequestSubmit($therapist, $location, array_merge(['fullName' => $name], $overrides));

        expect($result->status)->toBeIn(['pending']);

        return BookingRequest::query()->findOrFail($result->request->id);
    }
}
