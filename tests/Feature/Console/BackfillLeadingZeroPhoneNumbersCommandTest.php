<?php

declare(strict_types=1);

use App\Core\Logging\LogRedactor;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Users\Models\User;

it('dry-run reports clean 7-digit user phones without writing changes', function (): void {
    $eligible = User::factory()->patient()->create(['phone' => '3123456']);
    $alreadyNormalized = User::factory()->patient()->create(['phone' => '03123456']);
    $international = User::factory()->patient()->create(['phone' => '+9613123456']);

    $this->artisan('theralink:backfill-leading-zero-phone-numbers', ['--dry-run' => true])
        ->expectsOutput('Running leading-zero phone backfill in dry-run mode.')
        ->expectsOutputToContain('User '.$eligible->id.': '.LogRedactor::maskPhone('3123456').' -> '.LogRedactor::maskPhone('03123456'))
        ->expectsOutput('Backfill complete. Updated: 1 | Already normalized: 1 | Skipped: 1')
        ->assertSuccessful();

    expect($eligible->fresh()->phone)->toBe('3123456')
        ->and($alreadyNormalized->fresh()->phone)->toBe('03123456')
        ->and($international->fresh()->phone)->toBe('+9613123456')
        ->and(AuditLog::query()->where('action', 'user.phone_leading_zero_backfilled')->exists())->toBeFalse();
});

it('writes the leading zero backfill once and is a no-op on the second run', function (): void {
    $eligible = User::factory()->patient()->create(['phone' => '3123456']);

    $this->artisan('theralink:backfill-leading-zero-phone-numbers')
        ->expectsOutput('Running leading-zero phone backfill in write mode.')
        ->expectsOutput('Backfill complete. Updated: 1 | Already normalized: 0 | Skipped: 0')
        ->assertSuccessful();

    $audit = AuditLog::query()->where('action', 'user.phone_leading_zero_backfilled')->sole();

    expect($eligible->fresh()->phone)->toBe('03123456')
        ->and($audit->entity_id)->toBe((int) $eligible->id)
        ->and($audit->old_values['phone'] ?? null)->toBe(LogRedactor::maskPhone('3123456'))
        ->and($audit->new_values['phone'] ?? null)->toBe(LogRedactor::maskPhone('03123456'));

    $this->artisan('theralink:backfill-leading-zero-phone-numbers')
        ->expectsOutput('Running leading-zero phone backfill in write mode.')
        ->expectsOutput('Backfill complete. Updated: 0 | Already normalized: 1 | Skipped: 0')
        ->assertSuccessful();

    expect(AuditLog::query()->where('action', 'user.phone_leading_zero_backfilled')->count())->toBe(1);
});
