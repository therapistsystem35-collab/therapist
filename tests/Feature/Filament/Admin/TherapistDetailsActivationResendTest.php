<?php

declare(strict_types=1);

use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Livewire\Livewire;

describe('Therapist details — resend activation link', function (): void {
    it('shows the resend button when the therapist has a pending activation token', function (): void {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->therapist()->create([
            'phone' => '+9613000001',
            'account_claimed_at' => null,
        ]);
        $profile = TherapistProfile::factory()->physicalTherapist()->create([
            'user_id' => $user->id,
        ]);

        AccountActivationToken::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', 'pending-token'),
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($admin);

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->assertSet('canResendActivationLink', true)
            ->assertSee('Resend activation link');
    });

    it('hides the resend button when the therapist was created with an admin-set password', function (): void {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->therapist()->create([
            'phone' => '+9613000001',
            'account_claimed_at' => null,
            'portal_enabled_at' => now(),
        ]);
        $profile = TherapistProfile::factory()->physicalTherapist()->create([
            'user_id' => $user->id,
        ]);

        $this->actingAs($admin);

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->assertSet('canResendActivationLink', false)
            ->assertDontSee('Resend activation link');
    });

    it('hides the resend button when the therapist has already activated', function (): void {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->therapist()->create([
            'phone' => '+9613000001',
            'account_claimed_at' => now(),
        ]);
        $profile = TherapistProfile::factory()->physicalTherapist()->create([
            'user_id' => $user->id,
        ]);

        $this->actingAs($admin);

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->assertSet('canResendActivationLink', false)
            ->assertDontSee('Resend activation link');
    });

    it('sends a new activation link when resend is clicked', function (): void {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->therapist()->create([
            'phone' => '+9613000001',
            'account_claimed_at' => null,
        ]);
        $profile = TherapistProfile::factory()->physicalTherapist()->create([
            'user_id' => $user->id,
        ]);

        AccountActivationToken::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', 'existing-token'),
            'expires_at' => now()->addDay(),
        ]);

        $this->mock(IMessageChannel::class)->shouldReceive('send')->once();
        $this->actingAs($admin);

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->call('resendActivationLink')
            ->assertHasNoErrors();

        expect(AccountActivationToken::query()->where('user_id', $user->id)->count())->toBe(2)
            ->and(\App\Domains\System_Loggings\Models\AuditLog::query()
                ->where('action', 'therapist.activation_message_resent')
                ->exists())->toBeTrue();
    });

    it('blocks a second resend within the rate limit window', function (): void {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->therapist()->create([
            'phone' => '+9613000001',
            'account_claimed_at' => null,
        ]);
        $profile = TherapistProfile::factory()->physicalTherapist()->create([
            'user_id' => $user->id,
        ]);

        AccountActivationToken::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', 'existing-token'),
            'expires_at' => now()->addDay(),
        ]);

        $this->mock(IMessageChannel::class)->shouldReceive('send')->once();
        $this->actingAs($admin);

        $component = Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class);

        $component->call('resendActivationLink');
        $component->call('resendActivationLink');

        expect(AccountActivationToken::query()->where('user_id', $user->id)->count())->toBe(2);
    });

    it('shows a warning toast when the therapist has already activated', function (): void {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->therapist()->create([
            'phone' => '+9613000001',
            'account_claimed_at' => now(),
        ]);
        $profile = TherapistProfile::factory()->physicalTherapist()->create([
            'user_id' => $user->id,
        ]);

        $this->mock(IMessageChannel::class)->shouldNotReceive('send');
        $this->actingAs($admin);

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->call('resendActivationLink');
    });

    it('does not audit when WhatsApp delivery fails on resend', function (): void {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->therapist()->create([
            'phone' => '+9613000001',
            'account_claimed_at' => null,
        ]);
        $profile = TherapistProfile::factory()->physicalTherapist()->create([
            'user_id' => $user->id,
        ]);

        AccountActivationToken::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', 'existing-token'),
            'expires_at' => now()->addDay(),
        ]);

        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->once()
            ->andThrow(new MessageDeliveryException('WhatsApp delivery failed: test'));

        $this->actingAs($admin);

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->call('resendActivationLink');

        expect(\App\Domains\System_Loggings\Models\AuditLog::query()
            ->whereIn('action', ['therapist.activation_message_sent', 'therapist.activation_message_resent'])
            ->exists())->toBeFalse();
    });
});
