<?php

declare(strict_types=1);

use App\Domains\Booking\Services\ReturningPatientMatcher;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\AccountBookingCodeService;
use App\Domains\Patients\Support\PatientBookingCode;
use App\Domains\Users\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

// One booking code per patient ACCOUNT (users row), made at activation. Stored as a keyed hash plus an encrypted copy.

function activateAccount(User $user, string $password = 'SecurePass1!'): void
{
    $token = app(AccountActivationService::class)->issueActivationLinkData($user)->token;

    app(AccountActivationService::class)->activateAccountWithPassword($token, $password);
}

it('creates exactly one code when a patient account activates', function (): void {
    $user = User::factory()->patient()->create(['phone' => '+96171123456', 'booking_code_hash' => null, 'booking_code_encrypted' => null]);

    activateAccount($user);

    $user->refresh();
    $plain = (string) $user->booking_code_encrypted;

    expect($plain)->toHaveLength(PatientBookingCode::length())
        ->and($plain)->toMatch('/^['.PatientBookingCode::ALPHABET.']+$/')
        ->and($user->booking_code_hash)->toBe(app(AccountBookingCodeService::class)->hash($plain))
        ->and(app(AccountBookingCodeService::class)->verify($user, $plain))->toBeTrue()
        ->and(app(AccountBookingCodeService::class)->verify($user, 'AAAAAAAA'))->toBeFalse();
});

it('keeps the same code when the account is activated again', function (): void {
    $user = User::factory()->patient()->create(['booking_code_hash' => null, 'booking_code_encrypted' => null]);
    activateAccount($user);
    $first = (string) $user->refresh()->booking_code_encrypted;

    activateAccount($user, 'AnotherPass2!');

    expect((string) $user->refresh()->booking_code_encrypted)->toBe($first);
});

it('gives no code to a therapist or an admin', function (): void {
    $service = app(AccountBookingCodeService::class);

    foreach ([User::factory()->therapist()->create(), User::factory()->admin()->create()] as $user) {
        expect($service->assignIfMissing($user))->toBeNull()
            ->and($user->refresh()->booking_code_hash)->toBeNull();
        expect(fn () => $service->regenerate($user))->toThrow(LogicException::class);
    }
});

it('keeps the same code when a second therapist adds a file on the same phone', function (): void {
    $user = User::factory()->patient()->create(['phone' => '+96171123456', 'booking_code_hash' => null, 'booking_code_encrypted' => null]);
    Patient::factory()->create(['user_id' => $user->id]);
    activateAccount($user);
    $code = (string) $user->refresh()->booking_code_encrypted;

    Patient::factory()->create(['user_id' => $user->id]);

    expect((string) $user->refresh()->booking_code_encrypted)->toBe($code)
        ->and(User::query()->where('booking_code_hash', $user->booking_code_hash)->count())->toBe(1);
});

it('replaces the code on regenerate and the old code stops at once', function (): void {
    $service = app(AccountBookingCodeService::class);
    $user = User::factory()->patient()->create(['booking_code_hash' => null, 'booking_code_encrypted' => null]);
    $old = (string) $service->assignIfMissing($user);

    $new = $service->regenerate($user);

    expect($new)->not->toBe($old)
        ->and($service->verify($user->refresh(), $old))->toBeFalse()
        ->and($service->verify($user, $new))->toBeTrue()
        ->and((string) $user->booking_code_encrypted)->toBe($new);
});

it('ignores spaces, dashes and case in the typed code', function (): void {
    $service = app(AccountBookingCodeService::class);
    $user = User::factory()->patient()->create(['booking_code_hash' => null, 'booking_code_encrypted' => null]);
    $plain = (string) $service->assignIfMissing($user);

    expect($service->verify($user, strtolower(substr($plain, 0, 4).' - '.substr($plain, 4))))->toBeTrue()
        ->and($service->verify($user, ''))->toBeFalse()
        ->and($service->verify(null, $plain))->toBeFalse();
});

it('draws again when a code is already taken', function (): void {
    $service = app(AccountBookingCodeService::class);
    $taken = User::factory()->patient()->create(['booking_code_hash' => null, 'booking_code_encrypted' => null]);
    $plain = (string) $service->assignIfMissing($taken);

    $other = User::factory()->patient()->create(['booking_code_hash' => null, 'booking_code_encrypted' => null]);
    $second = (string) $service->assignIfMissing($other);

    expect($second)->not->toBe($plain)
        ->and($other->refresh()->booking_code_hash)->not->toBe($taken->booking_code_hash);
});

it('fails loudly without BOOKING_CODE_HASH_KEY', function (): void {
    config()->set('booking.code_hash_key', '');

    expect(fn () => app(AccountBookingCodeService::class)->hash('ABC'))
        ->toThrow(RuntimeException::class, 'BOOKING_CODE_HASH_KEY is not set');
});

it('keeps the code out of array and JSON output', function (): void {
    $user = User::factory()->patient()->create(['booking_code_hash' => null, 'booking_code_encrypted' => null]);
    $plain = (string) app(AccountBookingCodeService::class)->assignIfMissing($user);

    $json = $user->refresh()->toJson();

    expect($json)->not->toContain($plain)
        ->and($json)->not->toContain('booking_code')
        ->and($user->toArray())->not->toHaveKeys(['booking_code_hash', 'booking_code_encrypted']);
});

it('stores the code encrypted, not as plain text', function (): void {
    $user = User::factory()->patient()->create(['booking_code_hash' => null, 'booking_code_encrypted' => null]);
    $plain = (string) app(AccountBookingCodeService::class)->assignIfMissing($user);

    $raw = (string) DB::table('users')->where('id', $user->id)->value('booking_code_encrypted');

    expect($raw)->not->toContain($plain)->and(Crypt::decryptString($raw))->toBe($plain);
});

it('matches by phone first, then checks the code of that account only', function (): void {
    $therapist = User::factory()->therapist()->create();
    $user = User::factory()->patient()->create(['phone' => '+96171123456', 'phone_normalized' => '71123456', 'booking_code_hash' => null, 'booking_code_encrypted' => null]);
    $file = Patient::factory()->create(['user_id' => $user->id, 'therapist_id' => $therapist->id]);
    $plain = (string) app(AccountBookingCodeService::class)->assignIfMissing($user);
    $matcher = app(ReturningPatientMatcher::class);

    $match = $matcher->matchAccount((int) $therapist->id, (string) $user->phone_normalized, $plain);

    expect($match['accountId'] ?? null)->toBe((int) $user->id)
        ->and(array_column($match['files'] ?? [], 'id'))->toBe([(int) $file->id])
        ->and($matcher->matchAccount((int) $therapist->id, (string) $user->phone_normalized, 'WRONG123'))->toBeNull()
        ->and($matcher->matchAccount((int) $therapist->id, '70000000', $plain))->toBeNull()
        ->and($matcher->verifyAtSubmit((int) $therapist->id, (string) $user->phone_normalized, (string) $match['fingerprint'], null))->toBe((int) $file->id);

    app(AccountBookingCodeService::class)->regenerate($user);

    expect($matcher->verifyAtSubmit((int) $therapist->id, (string) $user->phone_normalized, (string) $match['fingerprint'], (int) $file->id))->toBeNull();
});

it('has one definition of activated: a used link or a claimed account, never a password or a sent link', function (): void {
    $service = app(AccountBookingCodeService::class);
    $make = fn (array $a = []) => User::factory()->patient()->create(array_merge(['account_claimed_at' => null, 'portal_enabled_at' => null], $a));

    $consumed = $make();
    AccountActivationToken::query()->forceCreate([
        'user_id' => $consumed->id, 'token_hash' => hash('sha256', 'a'), 'expires_at' => now()->addDay(), 'consumed_at' => now(),
    ]);
    $unused = $make();
    AccountActivationToken::query()->forceCreate([
        'user_id' => $unused->id, 'token_hash' => hash('sha256', 'b'), 'expires_at' => now()->addDay(),
    ]);

    expect($service->isActivated($make(['account_claimed_at' => now()])))->toBeTrue()
        ->and($service->isActivated($consumed))->toBeTrue()
        ->and($service->isActivated($make()))->toBeFalse()
        ->and($service->isActivated($make(['portal_enabled_at' => now()])))->toBeFalse()
        ->and($service->isActivated($unused))->toBeFalse()
        ->and($service->isActivated(User::factory()->therapist()->create(['account_claimed_at' => now()])))->toBeFalse();
});

it('never overwrites an existing code when assignIfMissing runs twice', function (): void {
    $service = app(AccountBookingCodeService::class);
    $user = User::factory()->patient()->create(['booking_code_hash' => null, 'booking_code_encrypted' => null]);

    $first = $service->assignIfMissing($user);
    $hash = (string) $user->refresh()->booking_code_hash;

    expect($first)->not->toBeNull()
        ->and($service->assignIfMissing($user))->toBeNull()
        ->and($service->assignIfMissing(User::query()->findOrFail($user->id)))->toBeNull()
        ->and((string) $user->refresh()->booking_code_hash)->toBe($hash)
        ->and((string) $user->booking_code_encrypted)->toBe($first);
});

it('draws again when the unique index rejects a clash at write time', function (): void {
    $user = User::factory()->patient()->create(['booking_code_hash' => null, 'booking_code_encrypted' => null]);
    $refusals = 1;

    // The first write hits the unique index (another account drew the same code a moment earlier).
    // The service is final, so the clash is forced at the Eloquent save instead of mocking draw().
    User::saving(function (User $saving) use (&$refusals, $user): void {
        if ($refusals > 0 && $saving->is($user) && $saving->isDirty('booking_code_hash')) {
            $refusals--;

            throw new UniqueConstraintViolationException('pgsql', 'insert', [], new Exception('duplicate key'));
        }
    });

    $plain = app(AccountBookingCodeService::class)->assignIfMissing($user);

    expect($refusals)->toBe(0)
        ->and($plain)->not->toBeNull()
        ->and((string) $user->refresh()->booking_code_encrypted)->toBe($plain)
        ->and(User::query()->whereNotNull('booking_code_hash')->count())->toBe(1);
});
