<?php

declare(strict_types=1);

use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Patients\Services\AccountBookingCodeService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

// The backfill gives a code to activated patient accounts only: claimed, or an activation link was used.

function codeless(array $attributes = []): User
{
    return User::factory()->patient()->create(array_merge([
        'account_claimed_at' => null,
        'portal_enabled_at' => null,
        'booking_code_hash' => null,
        'booking_code_encrypted' => null,
    ], $attributes));
}

it('backfills claimed and consumed-token patients only and leaves existing codes alone', function (): void {
    $claimed = codeless(['account_claimed_at' => now()]);
    $consumed = codeless();
    AccountActivationToken::query()->forceCreate([
        'user_id' => $consumed->id,
        'token_hash' => hash('sha256', 'consumed'),
        'expires_at' => now()->addDay(),
        'consumed_at' => now(),
    ]);
    $randomPasswordOnly = codeless();
    $linkSentOnly = codeless(['portal_enabled_at' => now()]);
    $unusedToken = codeless();
    AccountActivationToken::query()->forceCreate([
        'user_id' => $unusedToken->id,
        'token_hash' => hash('sha256', 'unused'),
        'expires_at' => now()->addDay(),
    ]);
    $therapist = User::factory()->therapist()->create(['account_claimed_at' => now(), 'booking_code_hash' => null, 'booking_code_encrypted' => null]);
    $coded = codeless(['account_claimed_at' => now()]);
    $existing = (string) app(AccountBookingCodeService::class)->assignIfMissing($coded);
    $existingHash = (string) $coded->refresh()->booking_code_hash;

    (require database_path('migrations/2026_12_18_000001_add_booking_code_to_users.php'))->up();

    $service = app(AccountBookingCodeService::class);

    foreach ([$claimed, $consumed] as $user) {
        $user->refresh();
        expect($user->booking_code_hash)->not->toBeNull()
            ->and($user->booking_code_hash)->toBe($service->hash((string) $user->booking_code_encrypted))
            ->and(Crypt::decryptString((string) DB::table('users')->where('id', $user->id)->value('booking_code_encrypted')))
            ->toBe((string) $user->booking_code_encrypted);
    }

    foreach ([$randomPasswordOnly, $linkSentOnly, $unusedToken, $therapist] as $user) {
        expect($user->refresh()->booking_code_hash)->toBeNull();
    }

    expect($coded->refresh()->booking_code_hash)->toBe($existingHash)
        ->and((string) $coded->booking_code_encrypted)->toBe($existing);
});

it('no longer has the per file booking code column', function (): void {
    expect(Schema::hasColumn('patients', 'booking_code'))->toBeFalse();

    (require database_path('migrations/2026_12_18_000002_drop_booking_code_from_patients.php'))->up();

    expect(Schema::hasColumn('patients', 'booking_code'))->toBeFalse();
});
