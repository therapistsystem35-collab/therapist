<?php

declare(strict_types=1);

require_once __DIR__.'/Support/BookingScreenTestHelpers.php';

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\Actions\MoveBookingLinkToNameFormatAction;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingSlugHistory;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Booking\Repositories\BookingSlugRepository;
use App\Domains\Booking\Services\BookingLinkStatsService;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Booking\Services\BookingSlugService;
use App\Domains\Booking\Support\BookingLinkBuilder;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/Support/BookingSetupTestHelpers.php';

/** HUS-81: the therapist's name in Latin letters, then 8 random digits. */
const BOOKING_LINK_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*-[0-9]{8}$/';

// ─── Link format (HUS-81) ──────────────────────────────────────────────────

it('gives a new therapist a link made of the name and 8 random digits', function (): void {
    [$user] = bookingSetupTherapist(1, ['first_name' => 'Rana', 'last_name' => 'Haddad']);

    $slug = app(BookingSetupService::class)->bootstrap($user)->slug;

    expect($slug)->toMatch(BOOKING_LINK_PATTERN)->toStartWith('rana-haddad-');
});

it('builds the name part safely from any name', function (array $name, string $prefix): void {
    $user = User::factory()->therapist()->make(['middle_name' => null, ...$name]);

    $slug = app(BookingSlugService::class)->generateFor($user);

    expect($slug)->toMatch(BOOKING_LINK_PATTERN)
        ->and(substr($slug, 0, -9))->toBe($prefix);
})->with([
    'plain' => [['first_name' => 'Rana', 'last_name' => 'Haddad'], 'rana-haddad'],
    'accents' => [['first_name' => 'José', 'last_name' => 'Núñez'], 'jose-nunez'],
    'apostrophe and spaces' => [['first_name' => '  Mary-Ann ', 'last_name' => "O'Neil  "], 'mary-ann-oneil'],
    'arabic' => [['first_name' => 'رنا', 'last_name' => 'حداد'], 'therapist'],
    'arabic and latin mixed' => [['first_name' => 'Rana', 'last_name' => 'حداد'], 'therapist'],
    'symbols only' => [['first_name' => '***', 'last_name' => '!!'], 'therapist'],
    'one letter' => [['first_name' => 'R', 'last_name' => ''], 'therapist'],
    'digits are dropped' => [['first_name' => 'Rana2', 'last_name' => 'Haddad 99'], 'rana-haddad'],
    'long name is cut at a word' => [['first_name' => 'Alexandrina-Konstantina', 'last_name' => 'Papadopoulou-Montgomery'], 'alexandrina-konstantina'],
]);

it('keeps the name part within the configured length and the slug column', function (): void {
    config()->set('booking.link.name_max', 10);
    $user = User::factory()->therapist()->make(['first_name' => 'Bartholomew', 'middle_name' => null, 'last_name' => 'Smith']);

    $slug = app(BookingSlugService::class)->generateFor($user);

    expect(strlen(substr($slug, 0, -9)))->toBeLessThanOrEqual(10)
        ->and($slug)->toMatch(BOOKING_LINK_PATTERN);
});

it('draws all 8 digits at random', function (): void {
    $service = app(BookingSlugService::class);
    $user = User::factory()->therapist()->make(['first_name' => 'Rana', 'middle_name' => null, 'last_name' => 'Haddad']);
    $digits = [];

    for ($i = 0; $i < 200; $i++) {
        $slug = $service->generateFor($user);
        expect($slug)->toMatch(BOOKING_LINK_PATTERN);
        $digits[] = substr($slug, -8);
    }

    expect(count(array_unique($digits)))->toBe(200)
        ->and(count_chars(implode('', $digits), 3))->toBe('0123456789');
});

it('never repeats a live or retired link', function (): void {
    BookingSettings::factory()->create(['slug' => 'rana-haddad-11111111']);
    BookingSlugHistory::factory()->create(['slug' => 'rana-haddad-22222222', 'mode' => 'dead']);
    $user = User::factory()->therapist()->make(['first_name' => 'Rana', 'middle_name' => null, 'last_name' => 'Haddad']);

    $service = new BookingSlugService(app(BookingSlugRepository::class), static function (): string {
        static $draws = ['11111111', '22222222', '33333333'];

        return array_shift($draws);
    });

    expect($service->generateFor($user))->toBe('rana-haddad-33333333');
});

it('tells the current link format from an older one, in any letter case', function (string $slug, bool $current): void {
    expect(app(BookingSlugService::class)->isCurrentFormat($slug))->toBe($current);
})->with([
    'name and digits' => ['rana-haddad-48213907', true],
    'upper case' => ['RANA-HADDAD-48213907', true],
    'fallback' => ['therapist-48213907', true],
    'old code' => ['K7PQ-4X2M', false],
    'old name' => ['dr-rana-al-haddad', false],
    'old random' => ['therapist-xdxih7', false],
    '7 digits' => ['rana-4821390', false],
    'digits only' => ['48213907', false],
]);

it('builds the public link from the slug', function (): void {
    expect(app(BookingLinkBuilder::class)->url('rana-haddad-48213907'))->toEndWith('/book/rana-haddad-48213907');
});

it('finds a link whatever letter case the patient types', function (): void {
    $settings = BookingSettings::factory()->create(['slug' => 'rana-haddad-48213907']);
    $history = BookingSlugHistory::factory()->create(['slug' => 'K7PQ-4X2M', 'mode' => 'redirect']);

    expect(app(BookingSettingsRepository::class)->findBySlug('RANA-Haddad-48213907')?->id)->toBe($settings->id)
        ->and(app(BookingSlugRepository::class)->findHistory('k7pq-4x2m')?->id)->toBe($history->id)
        ->and(app(BookingSlugRepository::class)->isTakenByAnother('Rana-Haddad-48213907', null))->toBeTrue();
});

// ─── One link per therapist, no reset by the therapist ────────────────────

it('keeps one link per therapist: setup twice and a name change keep the same link', function (): void {
    [$user] = bookingSetupTherapist();
    $first = app(BookingSetupService::class)->bootstrap($user)->slug;

    $user->forceFill(['first_name' => 'Maya'])->save();

    expect(app(BookingSetupService::class)->bootstrap($user->fresh())->slug)->toBe($first)
        ->and(BookingSettings::query()->where('therapist_id', $user->id)->count())->toBe(1);
});

it('offers the therapist no way to reset or change the link', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();
    $first = app(BookingSetupService::class)->bootstrap($user)->slug;

    $this->actingAs($user)->postJson('/api/physio/settings/booking/link/reset')->assertNotFound();

    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('slug'))->toBe($first)
        ->and(Route::has('physio.settings.booking.link.reset'))->toBeFalse();
});

it('still shows the inactive page for a link that was reset before', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();
    app(BookingSetupService::class)->bootstrap($user);
    BookingSlugHistory::factory()->create(['therapist_id' => $user->id, 'slug' => 'ABCD-2345', 'mode' => 'dead']);

    $dead = test()->get('/book/ABCD-2345');
    $unknown = test()->get('/book/ZZZZ-9999');

    expect(bookingScreen($dead->assertNotFound())['screen'])->toBe('inactive');
    $unknown->assertNotFound();
    expect(bookingScreen($dead))->toBe(bookingScreen($unknown));
});

// ─── Older links move to the name format and keep working ──────────────────

it('moves an old XXXX-XXXX link to the name format, keeps the old one as a redirect and audits it', function (): void {
    [$user] = bookingSetupTherapist();
    $settings = BookingSettings::factory()->create(['therapist_id' => $user->id, 'slug' => 'K7PQ-4X2M']);

    $moved = app(MoveBookingLinkToNameFormatAction::class)->execute($settings, $user->id);

    expect($moved->slug)->toMatch(BOOKING_LINK_PATTERN)->toStartWith('rana-haddad-');

    $history = BookingSlugHistory::query()->where('slug', 'K7PQ-4X2M')->firstOrFail();
    expect($history->therapist_id)->toBe($user->id)->and($history->mode)->toBe('redirect');

    $log = AuditLog::query()->where('action', 'booking_link.slug_changed')->firstOrFail();
    expect($log->actor_type)->toBe(AuditActorType::Therapist)
        ->and($log->old_values)->toBe(['slug' => 'K7PQ-4X2M'])
        ->and($log->new_values)->toBe(['slug' => $moved->slug]);
});

it('leaves a link that is already in the name format alone', function (): void {
    $settings = BookingSettings::factory()->create(['slug' => 'rana-haddad-48213907']);

    $same = app(MoveBookingLinkToNameFormatAction::class)->execute($settings);

    expect($same->slug)->toBe('rana-haddad-48213907')
        ->and(BookingSlugHistory::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'booking_link.slug_changed')->exists())->toBeFalse();
});

it('301 redirects an old XXXX-XXXX link to the new one and keeps the path and query, in any case', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();
    $settings = BookingSettings::factory()->create(['therapist_id' => $user->id, 'slug' => 'K7PQ-4X2M']);
    app(MoveBookingLinkToNameFormatAction::class)->execute($settings);
    $new = $settings->fresh()->slug;

    test()->get('/book/K7PQ-4X2M')->assertStatus(301)->assertRedirect("/book/{$new}");
    test()->get('/book/K7PQ-4X2M/time?date=2026-11-04')->assertStatus(301)->assertRedirect("/book/{$new}/time?date=2026-11-04");
    test()->get('/book/k7pq-4x2m')->assertStatus(301)->assertRedirect("/book/{$new}");
});

it('keeps an even older name link working after the move, straight to the newest link', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();
    $settings = BookingSettings::factory()->create(['therapist_id' => $user->id, 'slug' => 'K7PQ-4X2M']);
    BookingSlugHistory::factory()->create(['therapist_id' => $user->id, 'slug' => 'rana-haddad', 'mode' => 'redirect']);

    app(MoveBookingLinkToNameFormatAction::class)->execute($settings);
    $new = $settings->fresh()->slug;

    test()->get('/book/rana-haddad')->assertStatus(301)->assertRedirect("/book/{$new}");
});

it('carries the visit counts over to the new link', function (): void {
    [$user] = bookingSetupTherapist();
    $settings = BookingSettings::factory()->create(['therapist_id' => $user->id, 'slug' => 'K7PQ-4X2M']);
    $month = app(AppointmentClock::class)->nowFor($user->id)->startOfMonth()->toDateString();

    foreach (['a', 'b', 'c'] as $visitor) {
        DB::table('booking_link_visitors')->insert([
            'therapist_id' => $user->id, 'month' => $month, 'visitor_hash' => str_repeat($visitor, 64), 'src' => 'direct', 'views' => 2,
        ]);
    }

    $before = app(BookingLinkStatsService::class)->thisMonth($user->id);
    app(MoveBookingLinkToNameFormatAction::class)->execute($settings);

    expect($before['visits'])->toBe(3)
        ->and(app(BookingLinkStatsService::class)->thisMonth($user->id))->toBe($before);
});

it('moves the link to the name format on the next save of the Booking settings API', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();
    BookingSettings::factory()->create(['therapist_id' => $user->id, 'slug' => 'K7PQ-4X2M', 'enabled' => false]);

    $page = $this->actingAs($user)->getJson('/api/physio/settings/booking')->assertOk()->json('data');

    $this->putJson('/api/physio/settings/booking', [
        'form' => [...$page['form'], 'buffer_min' => (int) $page['form']['buffer_min'] === 0 ? 5 : 0],
        'locations' => $page['locations'],
        'hours' => $page['hours'],
    ])->assertOk();

    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('slug'))->toMatch(BOOKING_LINK_PATTERN)
        ->and(BookingSlugHistory::query()->where('slug', 'K7PQ-4X2M')->value('mode'))->toBe('redirect');
});

it('moves every older link with the command, only once, and writes redirects', function (): void {
    $code = BookingSettings::factory()->create(['slug' => 'K7PQ-4X2M']);
    $name = BookingSettings::factory()->create(['slug' => 'dr-rana']);
    $already = BookingSettings::factory()->create(['slug' => 'rana-haddad-48213907']);

    $this->artisan('booking:regenerate-links')->assertSuccessful();

    $afterFirst = BookingSettings::query()->orderBy('id')->pluck('slug', 'id')->all();

    expect($code->fresh()->slug)->toMatch(BOOKING_LINK_PATTERN)
        ->and($name->fresh()->slug)->toMatch(BOOKING_LINK_PATTERN)
        ->and($already->fresh()->slug)->toBe('rana-haddad-48213907')
        ->and(BookingSlugHistory::query()->where('slug', 'K7PQ-4X2M')->value('mode'))->toBe('redirect')
        ->and(BookingSlugHistory::query()->where('slug', 'dr-rana')->value('mode'))->toBe('redirect');

    $this->artisan('booking:regenerate-links')->expectsOutputToContain('already')->assertSuccessful();

    expect(BookingSettings::query()->orderBy('id')->pluck('slug', 'id')->all())->toBe($afterFirst)
        ->and(BookingSlugHistory::query()->count())->toBe(2);
});
