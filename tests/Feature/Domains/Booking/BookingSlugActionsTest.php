<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Booking\Actions\ChangeBookingSlugAction;
use App\Domains\Booking\Actions\ResetBookingLinkAction;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingSlugHistory;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Booking\Services\BookingSlugService;

require_once __DIR__.'/Support/BookingSetupTestHelpers.php';

it('generates the slug from the therapist name on first access', function (): void {
    [$user] = bookingSetupTherapist(1, ['first_name' => 'Dr. Rana', 'last_name' => 'Al Haddad']);

    expect(app(BookingSetupService::class)->bootstrap($user)->slug)->toBe('dr-rana-al-haddad');
});

it('falls back to a random therapist slug for Arabic names', function (): void {
    [$user] = bookingSetupTherapist(1, ['first_name' => 'رنا', 'last_name' => 'حداد']);

    expect(app(BookingSetupService::class)->bootstrap($user)->slug)->toMatch('/^therapist-[a-z0-9]{6}$/');
});

it('falls back to a random slug when the name slugs to fewer than 3 characters', function (): void {
    [$user] = bookingSetupTherapist(1, ['first_name' => 'Al', 'last_name' => '']);

    expect(app(BookingSetupService::class)->bootstrap($user)->slug)->toMatch('/^therapist-[a-z0-9]{6}$/');
});

it('falls back to a random slug when the name slugs to a reserved word', function (): void {
    [$user] = bookingSetupTherapist(1, ['first_name' => 'Admin', 'last_name' => '']);

    expect(app(BookingSetupService::class)->bootstrap($user)->slug)->toMatch('/^therapist-[a-z0-9]{6}$/');
});

it('numbers the slug when another therapist already has the name based one', function (): void {
    BookingSettings::factory()->create(['slug' => 'rana-haddad']);
    [$user] = bookingSetupTherapist();

    expect(app(BookingSetupService::class)->bootstrap($user)->slug)->toBe('rana-haddad-2');
});

it('validates the slug format', function (string $slug, bool $valid): void {
    expect(app(BookingSlugService::class)->isValidFormat($slug))->toBe($valid);
})->with([
    'plain' => ['dr-rana', true],
    'digits' => ['clinic24', true],
    'exactly 3' => ['abc', true],
    'exactly 50' => [str_repeat('a', 50), true],
    'too short' => ['ab', false],
    'too long' => [str_repeat('a', 51), false],
    'uppercase' => ['Dr-Rana', false],
    'underscore' => ['dr_rana', false],
    'space' => ['dr rana', false],
    'leading hyphen' => ['-drrana', false],
    'trailing hyphen' => ['drrana-', false],
    'arabic' => ['رنا-حداد', false],
]);

it('rejects reserved words', function (string $word): void {
    bookingSetupTherapist();

    $errors = bookingSetupValidationErrors(fn () => app(ChangeBookingSlugAction::class)->execute($word));

    expect($errors)->toHaveKey('slug');
})->with(['admin', 'api', 'book', 'booking', 'login', 'register', 'dashboard', 'physio', 'patient', 'home', 'about', 'contact', 'policies', 'en', 'ar']);

it('changes the slug, keeps the old one as a redirect and audits it', function (): void {
    [$user] = bookingSetupTherapist();
    $old = app(BookingSetupService::class)->bootstrap($user)->slug;

    app(ChangeBookingSlugAction::class)->execute('  Rana-Physio ');

    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('slug'))->toBe('rana-physio');
    $history = BookingSlugHistory::query()->where('slug', $old)->firstOrFail();
    expect($history->therapist_id)->toBe($user->id)->and($history->mode)->toBe('redirect');

    $log = AuditLog::query()->where('action', 'booking_link.slug_changed')->firstOrFail();
    expect($log->actor_type)->toBe(AuditActorType::Therapist)
        ->and($log->old_values)->toBe(['slug' => $old])
        ->and($log->new_values)->toBe(['slug' => 'rana-physio']);
});

it('rejects the current slug as unchanged', function (): void {
    [$user] = bookingSetupTherapist();
    $current = app(BookingSetupService::class)->bootstrap($user)->slug;

    expect(bookingSetupValidationErrors(fn () => app(ChangeBookingSlugAction::class)->execute($current)))->toHaveKey('slug');
});

it('rejects a slug that is live for another therapist', function (): void {
    BookingSettings::factory()->create(['slug' => 'taken-live']);
    bookingSetupTherapist();

    expect(bookingSetupValidationErrors(fn () => app(ChangeBookingSlugAction::class)->execute('taken-live')))->toHaveKey('slug');
});

it('rejects a slug that is in another therapist\'s history, redirect or dead', function (string $mode): void {
    BookingSlugHistory::factory()->create(['slug' => 'taken-old', 'mode' => $mode]);
    bookingSetupTherapist();

    expect(bookingSetupValidationErrors(fn () => app(ChangeBookingSlugAction::class)->execute('taken-old')))->toHaveKey('slug');
    expect(BookingSettings::query()->where('slug', 'taken-old')->exists())->toBeFalse();
})->with(['redirect', 'dead']);

it('lets a therapist reclaim their own old redirect slug and removes it from history', function (): void {
    [$user] = bookingSetupTherapist();
    $original = app(BookingSetupService::class)->bootstrap($user)->slug;
    app(ChangeBookingSlugAction::class)->execute('second-link');

    app(ChangeBookingSlugAction::class)->execute($original);

    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('slug'))->toBe($original);
    expect(BookingSlugHistory::query()->where('slug', $original)->exists())->toBeFalse();
    $second = BookingSlugHistory::query()->where('slug', 'second-link')->firstOrFail();
    expect($second->mode)->toBe('redirect');
});

it('does not let a therapist reclaim an old slug that a reset killed', function (): void {
    [$user] = bookingSetupTherapist();
    $original = app(BookingSetupService::class)->bootstrap($user)->slug;
    app(ResetBookingLinkAction::class)->execute();

    expect(bookingSetupValidationErrors(fn () => app(ChangeBookingSlugAction::class)->execute($original)))->toHaveKey('slug');
    expect(BookingSlugHistory::query()->where('slug', $original)->value('mode'))->toBe('dead');
});

it('reset gives a new random slug and kills the current and every redirect slug', function (): void {
    [$user] = bookingSetupTherapist();
    $first = app(BookingSetupService::class)->bootstrap($user)->slug;
    app(ChangeBookingSlugAction::class)->execute('second-link');

    app(ResetBookingLinkAction::class)->execute();

    $live = BookingSettings::query()->where('therapist_id', $user->id)->value('slug');
    expect($live)->toMatch('/^therapist-[a-z0-9]{6}$/')->not->toBe('second-link')->not->toBe($first);

    $modes = BookingSlugHistory::query()->where('therapist_id', $user->id)->pluck('mode', 'slug')->all();
    expect($modes)->toBe([$first => 'dead', 'second-link' => 'dead']);

    $log = AuditLog::query()->where('action', 'booking_link.reset')->firstOrFail();
    expect($log->actor_type)->toBe(AuditActorType::Therapist)
        ->and($log->old_values)->toBe(['slug' => 'second-link'])
        ->and($log->new_values)->toBe(['slug' => $live]);
});

it('reset does not touch another therapist\'s redirect slugs', function (): void {
    $other = BookingSlugHistory::factory()->create(['mode' => 'redirect']);
    bookingSetupTherapist();

    app(ResetBookingLinkAction::class)->execute();

    expect($other->fresh()->mode)->toBe('redirect');
});

it('rolls the slug change back when it fails inside the transaction', function (): void {
    [$user] = bookingSetupTherapist();
    $original = app(BookingSetupService::class)->bootstrap($user)->slug;
    BookingSettings::factory()->create(['slug' => 'racing-slug']);

    try {
        app(ChangeBookingSlugAction::class)->execute('racing-slug');
    } catch (Illuminate\Validation\ValidationException) {
    }

    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('slug'))->toBe($original)
        ->and(BookingSlugHistory::query()->where('therapist_id', $user->id)->count())->toBe(0);
});
