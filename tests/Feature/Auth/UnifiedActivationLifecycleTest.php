<?php

declare(strict_types=1);

use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

function unifiedActivationTherapistDto(?string $password = null): CreateTherapistDTO
{
    $plan = SubscriptionPlan::factory()->create();

    return new CreateTherapistDTO(
        firstName: 'Unified',
        middleName: null,
        lastName: 'Therapist',
        email: fake()->unique()->safeEmail(),
        type: TherapistType::PhysicalTherapist,
        licenseNb: 'LIC-UAT',
        phone: fake()->unique()->e164PhoneNumber(),
        dateOfBirth: '1990-01-01',
        clinicAddress: 'Beirut',
        planId: (int) $plan->id,
        durationMonths: 1,
        password: $password,
    );
}

function unifiedActivationAdminPatientDto(int $therapistProfileId, ?string $password = null): AdminCreatePatientData
{
    return new AdminCreatePatientData(
        phone: fake()->unique()->e164PhoneNumber(),
        firstName: 'Unified',
        lastName: 'Patient',
        middleName: null,
        dateOfBirth: '1990-01-01',
        gender: 'male',
        email: null,
        therapistProfileId: $therapistProfileId,
        existingUserId: null,
        password: $password,
    );
}

beforeEach(function (): void {
    config([
        'services.twilio.whatsapp_activation_template' => 'HX_ACTIVATION_TEMPLATE',
        'services.twilio.whatsapp_login_ready_template' => 'HX_LOGIN_READY_TEMPLATE',
    ]);
});

describe('Unified activation lifecycle', function (): void {
    it('stamps account_claimed_at on therapist first login', function (): void {
        Carbon::setTestNow('2026-06-25 10:00:00');

        $therapist = User::factory()->therapist()->create([
            'email' => 'unified.therapist@theralink.test',
            'password' => bcrypt('password'),
            'account_claimed_at' => null,
            'is_active' => true,
        ]);

        TherapistProfile::factory()->physicalTherapist()->create([
            'user_id' => $therapist->id,
            'subscription_ends_at' => now()->addDays(30),
        ]);

        $this->post('/login', withTurnstile([
            'email' => 'unified.therapist@theralink.test',
            'password' => 'password',
        ]))->assertRedirect('/physio-dashboard');

        expect($therapist->fresh()->account_claimed_at?->toDateTimeString())->toBe('2026-06-25 10:00:00');

        Carbon::setTestNow();
    });

    it('stamps account_claimed_at on patient first login', function (): void {
        Carbon::setTestNow('2026-06-25 10:00:00');

        $patient = User::factory()->patient()->create([
            'phone' => '+96171234001',
            'password' => bcrypt('password'),
            'account_claimed_at' => null,
            'is_active' => true,
        ]);

        $this->post('/login', withTurnstile([
            'email' => '+96171234001',
            'password' => 'password',
        ]))->assertRedirect('/patient-dashboard');

        expect($patient->fresh()->account_claimed_at?->toDateTimeString())->toBe('2026-06-25 10:00:00');

        Carbon::setTestNow();
    });

    it('blocks forgot-password when account_claimed_at is null', function (): void {
        $therapist = User::factory()->therapist()->create([
            'phone' => '+96170111001',
            'email' => 'blocked.reset@theralink.test',
            'account_claimed_at' => null,
        ]);

        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

        $this->mock(IMessageChannel::class)->shouldNotReceive('send');

        $this->from(route('password.request'))
            ->post(route('password.email'), withTurnstile(['input' => $therapist->phone]))
            ->assertRedirect(route('password.otp.show'))
            ->assertSessionHas('status', 'If an account exists, a code has been sent.')
            ->assertSessionMissing('password_reset_user_id');

        expect($therapist->fresh()->otp_code)->toBeNull();
    });

    it('allows forgot-password when account_claimed_at is set', function (): void {
        $therapist = User::factory()->therapist()->create([
            'phone' => '+96170111002',
            'account_claimed_at' => now(),
        ]);

        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

        $this->mock(IMessageChannel::class)->shouldReceive('send')->once();

        $this->from(route('password.request'))
            ->post(route('password.email'), withTurnstile(['input' => $therapist->phone]))
            ->assertRedirect(route('password.otp.show'));
    });

    it('creates therapist with admin password without activation token', function (): void {
        $this->mock(IMessageChannel::class)->shouldReceive('send')->once();

        $profile = app(CreateTherapistAction::class)->execute(
            unifiedActivationTherapistDto(password: 'TestPass123!'),
        );

        $user = $profile->user->fresh();

        expect(AccountActivationToken::query()->where('user_id', $user->id)->exists())->toBeFalse()
            ->and(Hash::check('TestPass123!', (string) $user->password))->toBeTrue()
            ->and($user->portal_enabled_at)->not->toBeNull();
    });

    it('sends login-ready WhatsApp when therapist is created with admin password', function (): void {
        /** @var MessageData|null $captured */
        $captured = null;

        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->once()
            ->withArgs(function (MessageData $data) use (&$captured): bool {
                $captured = $data;

                return true;
            });

        app(CreateTherapistAction::class)->execute(
            unifiedActivationTherapistDto(password: 'TestPass123!'),
        );

        expect($captured)->not->toBeNull()
            ->and($captured->contentSid)->toBe('HX_LOGIN_READY_TEMPLATE')
            ->and($captured->variables['1'] ?? null)->toBe(rtrim((string) config('app.url'), '/').'/login');
    });

    it('issues activation token when therapist is created without admin password', function (): void {
        /** @var MessageData|null $captured */
        $captured = null;

        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->once()
            ->withArgs(function (MessageData $data) use (&$captured): bool {
                $captured = $data;

                return true;
            });

        $profile = app(CreateTherapistAction::class)->execute(unifiedActivationTherapistDto());

        expect(AccountActivationToken::query()->where('user_id', $profile->user_id)->exists())->toBeTrue()
            ->and($captured)->not->toBeNull()
            ->and($captured->contentSid)->toBe('HX_ACTIVATION_TEMPLATE')
            ->and($captured->variables['1'] ?? null)->toContain('/activate/')
            ->and($captured->variables['1'] ?? null)->toContain('http');
    });

    it('creates patient with admin password without activation token', function (): void {
        ['profile' => $profile] = ['profile' => TherapistProfile::factory()->physicalTherapist()->create()];

        $this->mock(IMessageChannel::class)->shouldReceive('send')->once();

        $user = app(AdminCreatePatientAction::class)->execute(
            unifiedActivationAdminPatientDto((int) $profile->id, 'TestPass123!'),
        );

        $user = $user->fresh();

        expect(AccountActivationToken::query()->where('user_id', $user->id)->exists())->toBeFalse()
            ->and(Hash::check('TestPass123!', (string) $user->password))->toBeTrue()
            ->and($user->portal_enabled_at)->not->toBeNull();
    });

    it('sends login-ready WhatsApp when patient is created with admin password', function (): void {
        $profile = TherapistProfile::factory()->physicalTherapist()->create();

        /** @var MessageData|null $captured */
        $captured = null;

        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->once()
            ->withArgs(function (MessageData $data) use (&$captured): bool {
                $captured = $data;

                return true;
            });

        app(AdminCreatePatientAction::class)->execute(
            unifiedActivationAdminPatientDto((int) $profile->id, 'TestPass123!'),
        );

        expect($captured)->not->toBeNull()
            ->and($captured->contentSid)->toBe('HX_LOGIN_READY_TEMPLATE');
    });

    it('issues activation token when patient is created without admin password', function (): void {
        $profile = TherapistProfile::factory()->physicalTherapist()->create();

        /** @var MessageData|null $captured */
        $captured = null;

        $this->mock(IMessageChannel::class)
            ->shouldReceive('send')
            ->once()
            ->withArgs(function (MessageData $data) use (&$captured): bool {
                $captured = $data;

                return true;
            });

        $user = app(AdminCreatePatientAction::class)->execute(
            unifiedActivationAdminPatientDto((int) $profile->id),
        );

        expect(AccountActivationToken::query()->where('user_id', $user->id)->exists())->toBeTrue()
            ->and($captured)->not->toBeNull()
            ->and($captured->contentSid)->toBe('HX_ACTIVATION_TEMPLATE');
    });

    it('admin set password action updates password without WhatsApp and logs audit', function (): void {
        $admin = User::factory()->admin()->create();
        $therapist = User::factory()->therapist()->create([
            'password' => bcrypt('OldPass123!'),
        ]);
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

        $this->mock(IMessageChannel::class)->shouldNotReceive('send');

        Livewire::actingAs($admin)
            ->withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->set('editData.password', 'NewAdminPass123!')
            ->set('editData.password_confirmation', 'NewAdminPass123!')
            ->call('updateTherapistData')
            ->assertHasNoErrors();

        $therapist->refresh();

        expect(Hash::check('NewAdminPass123!', (string) $therapist->password))->toBeTrue()
            ->and(
                AuditLog::query()
                    ->where('action', 'therapist.password_reset_by_admin')
                    ->where('entity_id', $therapist->id)
                    ->exists()
            )->toBeTrue();
    });
});
