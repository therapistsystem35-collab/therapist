<?php

declare(strict_types=1);

use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Services\BookingTokenService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\BookingDemoSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config()->set('booking.phone_hash_key', 'test-booking-phone-hash-key');
});

it('creates the demo therapist, two locations, hours, a block, a returning patient and two pending requests', function (): void {
    config()->set('booking.enabled', true);

    (new BookingDemoSeeder)->run();

    $therapist = User::query()->where('email', BookingDemoSeeder::THERAPIST_EMAIL)->firstOrFail();
    $settings = BookingSettings::query()->where('therapist_id', $therapist->id)->sole();
    $capacities = BookingLocationSettings::query()->where('therapist_id', $therapist->id)->orderBy('capacity')->pluck('capacity')->all();

    expect($settings->enabled)->toBeTrue()->and($settings->slug)->toBe(BookingDemoSeeder::SLUG)
        ->and($capacities)->toBe([1, 2])
        ->and(BookingLocationSettings::query()->where('therapist_id', $therapist->id)->where('offered', true)->count())->toBe(2)
        ->and(BookingWorkingHours::query()->where('therapist_id', $therapist->id)->count())->toBe(14)
        ->and(BookingBlock::query()->where('therapist_id', $therapist->id)->count())->toBe(1)
        ->and(BookingRequest::query()->where('therapist_id', $therapist->id)->where('status', 'pending')->count())->toBe(2)
        ->and(BookingRequest::query()->where('therapist_id', $therapist->id)->where('patient_type', 'returning')->whereNotNull('patient_id')->count())->toBe(1);

    $patient = Patient::query()->where('therapist_id', $therapist->id)->sole();
    expect(trim((string) $patient->user->phone))->not->toBe('');

    // The slot engine really offers times at the demo link (booking on, working hours, notice satisfied).
    $slots = app(IAvailabilityService::class)->slotsForDate(new SlotQueryData(
        $therapist->id,
        (int) BookingLocationSettings::query()->where('therapist_id', $therapist->id)->orderBy('capacity')->value('therapist_location_id'),
        CarbonImmutable::now('Asia/Beirut')->addDays(4)->toDateString(),
        BookingPatientType::New,
    ));
    expect($slots)->not->toBeEmpty();
});

it('writes only rows it creates: no existing row changes, and a second run writes nothing', function (): void {
    $other = User::factory()->create(['email' => 'someone.else@example.test']);
    $before = fn () => collect(['users', 'booking_settings', 'booking_requests', 'therapist_profiles', 'patients', 'booking_blocks'])
        ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])->all();
    $otherRow = (array) DB::table('users')->where('id', $other->id)->first();

    (new BookingDemoSeeder)->run();
    $afterFirst = $before();

    (new BookingDemoSeeder)->run();

    expect($before())->toBe($afterFirst)
        ->and((array) DB::table('users')->where('id', $other->id)->first())->toBe($otherRow)
        ->and(User::query()->where('email', BookingDemoSeeder::THERAPIST_EMAIL)->count())->toBe(1);
});

it('refuses to run in production and without the two keys, and writes nothing', function (): void {
    $previous = app()->environment();
    app()['env'] = 'production';

    try {
        expect(fn () => (new BookingDemoSeeder)->run())->toThrow(RuntimeException::class, 'never runs in production');
    } finally {
        app()['env'] = $previous;
    }

    config()->set('booking.phone_hash_key', null);
    expect(fn () => (new BookingDemoSeeder)->run())->toThrow(RuntimeException::class, 'BOOKING_PHONE_HASH_KEY');

    config()->set('booking.phone_hash_key', 'k');
    config()->set('booking.manage_token_key', '');
    expect(fn () => (new BookingDemoSeeder)->run())->toThrow(RuntimeException::class, 'BOOKING_MANAGE_TOKEN_KEY');

    expect(User::query()->where('email', BookingDemoSeeder::THERAPIST_EMAIL)->exists())->toBeFalse();
});

it('is not registered in DatabaseSeeder', function (): void {
    expect(file_get_contents((new ReflectionClass(DatabaseSeeder::class))->getFileName()))->not->toContain('BookingDemoSeeder');
});

it('gives the pending requests working manage links', function (): void {
    config()->set('booking.enabled', true);
    (new BookingDemoSeeder)->run();

    $request = BookingRequest::query()->where('patient_type', 'new')->firstOrFail();
    $token = app(BookingTokenService::class)->forRequest($request->uuid);

    $this->withoutVite()->get('/booking/'.$token)->assertOk();
});
