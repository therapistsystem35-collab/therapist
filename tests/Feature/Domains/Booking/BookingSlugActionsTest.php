<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Booking\Actions\MigrateBookingSlugToCodeAction;
use App\Domains\Booking\Actions\ResetBookingLinkAction;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingSlugHistory;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Booking\Services\BookingSlugService;
use App\Domains\Booking\Support\BookingLinkBuilder;

require_once __DIR__.'/Support/BookingSetupTestHelpers.php';

const BOOKING_CODE_PATTERN = '/^[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{4}-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{4}$/';

// ─── Code format ───────────────────────────────────────────────────────────

it('gives a new therapist a random XXXX-XXXX code, never a name', function (): void {
    [$user] = bookingSetupTherapist(1, ['first_name' => 'Rana', 'last_name' => 'Haddad']);

    $slug = app(BookingSetupService::class)->bootstrap($user)->slug;

    expect($slug)->toMatch(BOOKING_CODE_PATTERN)->and(strtolower($slug))->not->toContain('rana');
});

it('uses only uppercase letters and digits without lookalikes', function (): void {
    $service = app(BookingSlugService::class);
    $seen = '';

    for ($i = 0; $i < 300; $i++) {
        $code = $service->generateCode();
        expect($code)->toMatch(BOOKING_CODE_PATTERN);
        $seen .= str_replace('-', '', $code);
    }

    expect($seen)->not->toMatch('/[01OIL]/');
});

it('never repeats a live or retired code', function (): void {
    BookingSettings::factory()->create(['slug' => 'K7PQ-4X2M']);
    BookingSlugHistory::factory()->create(['slug' => 'ABCD-2345', 'mode' => 'dead']);

    $service = app(BookingSlugService::class);

    for ($i = 0; $i < 100; $i++) {
        expect($service->generateCode())->not->toBe('K7PQ-4X2M')->not->toBe('ABCD-2345');
    }
});

it('tells a code from an older name based link, in any letter case', function (string $slug, bool $isCode): void {
    expect(app(BookingSlugService::class)->isCode($slug))->toBe($isCode);
})->with([
    'code' => ['K7PQ-4X2M', true],
    'lower case code' => ['k7pq-4x2m', true],
    'name' => ['dr-rana-al-haddad', false],
    'old random' => ['therapist-xdxih7', false],
    'lookalike zero' => ['K7PQ-4X2O', false],
    'too short' => ['K7PQ-4X2', false],
    'no hyphen' => ['K7PQ4X2M', false],
]);

it('builds the public link from the code', function (): void {
    expect(app(BookingLinkBuilder::class)->url('K7PQ-4X2M'))->toEndWith('/book/K7PQ-4X2M');
});

it('finds a link whatever letter case the patient types', function (): void {
    $settings = BookingSettings::factory()->create(['slug' => 'K7PQ-4X2M']);
    $history = BookingSlugHistory::factory()->create(['slug' => 'OLD-CODE', 'mode' => 'redirect']);

    expect(app(App\Domains\Booking\Interface\IBookingSettingsRepository::class)->findBySlug('k7pq-4x2m')?->id)->toBe($settings->id)
        ->and(app(App\Domains\Booking\Interface\IBookingSlugRepository::class)->findHistory('old-code')?->id)->toBe($history->id)
        ->and(app(App\Domains\Booking\Interface\IBookingSlugRepository::class)->isTakenByAnother('k7pq-4x2m', null))->toBeTrue();
});

// ─── Reset link ────────────────────────────────────────────────────────────

it('reset gives a new code and kills the current link', function (): void {
    [$user] = bookingSetupTherapist();
    $first = app(BookingSetupService::class)->bootstrap($user)->slug;

    app(ResetBookingLinkAction::class)->execute();

    $live = BookingSettings::query()->where('therapist_id', $user->id)->value('slug');
    expect($live)->toMatch(BOOKING_CODE_PATTERN)->not->toBe($first)
        ->and(BookingSlugHistory::query()->where('slug', $first)->value('mode'))->toBe('dead');

    $log = AuditLog::query()->where('action', 'booking_link.reset')->firstOrFail();
    expect($log->actor_type)->toBe(AuditActorType::Therapist)
        ->and($log->old_values)->toBe(['slug' => $first])
        ->and($log->new_values)->toBe(['slug' => $live]);
});

it('reset also kills every redirect of the therapist and leaves other therapists alone', function (): void {
    [$user] = bookingSetupTherapist();
    $first = app(BookingSetupService::class)->bootstrap($user)->slug;
    BookingSlugHistory::factory()->create(['therapist_id' => $user->id, 'slug' => 'old-name', 'mode' => 'redirect']);
    $other = BookingSlugHistory::factory()->create(['mode' => 'redirect']);

    app(ResetBookingLinkAction::class)->execute();

    expect(BookingSlugHistory::query()->where('therapist_id', $user->id)->pluck('mode', 'slug')->all())->toEqualCanonicalizing([$first => 'dead', 'old-name' => 'dead'])
        ->and($other->fresh()->mode)->toBe('redirect');
});

it('shows the same inactive page for a reset code and a code that never existed', function (): void {
    [$user] = bookingSetupTherapist();
    $first = app(BookingSetupService::class)->bootstrap($user)->slug;
    config()->set('booking.enabled', true);
    app(ResetBookingLinkAction::class)->execute();

    $reset = test()->get("/book/{$first}");
    $unknown = test()->get('/book/ZZZZ-9999');

    $reset->assertNotFound()->assertSee('This link is no longer active');
    $normalise = fn (string $html, string $slug): string => (string) preg_replace('/nonce="[^"]*"/', 'nonce=""', str_replace($slug, 'X', $html));
    expect($normalise($reset->getContent(), $first))->toBe($normalise($unknown->getContent(), 'ZZZZ-9999'));
});

// ─── Older name based links ────────────────────────────────────────────────

it('moves a name based link to a code, keeps the old one as a redirect and audits it', function (): void {
    [$user] = bookingSetupTherapist();
    $settings = BookingSettings::factory()->create(['therapist_id' => $user->id, 'slug' => 'rana-haddad']);

    $moved = app(MigrateBookingSlugToCodeAction::class)->execute($settings, $user->id);

    expect($moved->slug)->toMatch(BOOKING_CODE_PATTERN);

    $history = BookingSlugHistory::query()->where('slug', 'rana-haddad')->firstOrFail();
    expect($history->therapist_id)->toBe($user->id)->and($history->mode)->toBe('redirect');

    $log = AuditLog::query()->where('action', 'booking_link.slug_changed')->firstOrFail();
    expect($log->actor_type)->toBe(AuditActorType::Therapist)
        ->and($log->old_values)->toBe(['slug' => 'rana-haddad'])
        ->and($log->new_values)->toBe(['slug' => $moved->slug]);
});

it('leaves a link that is already a code alone', function (): void {
    $settings = BookingSettings::factory()->create(['slug' => 'K7PQ-4X2M']);

    $same = app(MigrateBookingSlugToCodeAction::class)->execute($settings);

    expect($same->slug)->toBe('K7PQ-4X2M')
        ->and(BookingSlugHistory::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'booking_link.slug_changed')->exists())->toBeFalse();
});

it('301 redirects an old name link to the code and keeps the path and query', function (): void {
    config()->set('booking.enabled', true);
    $settings = BookingSettings::factory()->create(['slug' => 'rana-haddad']);
    app(MigrateBookingSlugToCodeAction::class)->execute($settings);
    $code = $settings->fresh()->slug;

    test()->get('/book/rana-haddad')->assertStatus(301)->assertRedirect("/book/{$code}");
    test()->get('/book/rana-haddad/time?date=2026-11-04')->assertStatus(301)->assertRedirect("/book/{$code}/time?date=2026-11-04");
    test()->get('/book/RANA-HADDAD')->assertStatus(301)->assertRedirect("/book/{$code}");
});

it('moves the link to a code on the next save of the Booking tab', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();
    BookingSettings::factory()->create(['therapist_id' => $user->id, 'slug' => 'rana-haddad']);

    Livewire\Livewire::test(App\Filament\Physio\Livewire\PhysioSettingsBookingTab::class)
        ->set('form.buffer_min', 15)
        ->call('saveChanges')
        ->assertSet('currentSlug', BookingSettings::query()->where('therapist_id', $user->id)->value('slug'));

    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('slug'))->toMatch(BOOKING_CODE_PATTERN)
        ->and(BookingSlugHistory::query()->where('slug', 'rana-haddad')->value('mode'))->toBe('redirect');
});

// ─── booking:regenerate-codes ──────────────────────────────────────────────

it('regenerates codes only for links that are not a code yet and writes redirects', function (): void {
    $old = BookingSettings::factory()->create(['slug' => 'dr-rana']);
    $legacy = BookingSettings::factory()->create(['slug' => 'therapist-xdxih7']);
    $already = BookingSettings::factory()->create(['slug' => 'K7PQ-4X2M']);

    $this->artisan('booking:regenerate-codes')->assertSuccessful();

    expect($old->fresh()->slug)->toMatch(BOOKING_CODE_PATTERN)
        ->and($legacy->fresh()->slug)->toMatch(BOOKING_CODE_PATTERN)
        ->and($already->fresh()->slug)->toBe('K7PQ-4X2M')
        ->and(BookingSlugHistory::query()->pluck('mode', 'slug')->all())->toBe(['dr-rana' => 'redirect', 'therapist-xdxih7' => 'redirect']);

    // A second run has nothing left to do.
    $this->artisan('booking:regenerate-codes')->expectsOutput('Every link is already a code.')->assertSuccessful();
    expect(BookingSlugHistory::query()->count())->toBe(2);
});

it('refuses to run in production without --force and runs with it', function (): void {
    $legacy = BookingSettings::factory()->create(['slug' => 'dr-rana']);
    $env = app()['env'];
    app()['env'] = 'production';

    try {
        $this->artisan('booking:regenerate-codes')->assertFailed();
        expect($legacy->fresh()->slug)->toBe('dr-rana');

        $this->artisan('booking:regenerate-codes', ['--force' => true])->assertSuccessful();
        expect($legacy->fresh()->slug)->toMatch(BOOKING_CODE_PATTERN);
    } finally {
        app()['env'] = $env;
    }
});
