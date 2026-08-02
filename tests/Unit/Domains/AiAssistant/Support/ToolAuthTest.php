<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('allows an active physio matching the therapist id', function (): void {
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);
    $user->refresh();
    $this->actingAs($user);

    ToolAuth::assertActivePhysio((int) $user->id);

    expect(true)->toBeTrue();
});

it('rejects when the caller therapist id does not match auth', function (): void {
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);
    $user->refresh();
    $this->actingAs($user);

    expect(fn () => ToolAuth::assertActivePhysio((int) $user->id + 99))
        ->toThrow(ToolAuthorizationException::class);
});

it('rejects inactive therapist accounts', function (): void {
    $user = User::factory()->therapist()->create(['is_active' => false]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);
    $user->refresh();
    $this->actingAs($user);

    expect(fn () => ToolAuth::assertActivePhysio((int) $user->id))
        ->toThrow(ToolAuthorizationException::class);
});

it('rejects non-physio users', function (): void {
    $user = User::factory()->patient()->create(['is_active' => true]);
    $this->actingAs($user);

    expect(fn () => ToolAuth::assertActivePhysio((int) $user->id))
        ->toThrow(ToolAuthorizationException::class);
});
