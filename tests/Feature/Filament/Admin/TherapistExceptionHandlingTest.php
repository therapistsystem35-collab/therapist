<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Exceptions\InvalidTherapistDataException;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use App\Filament\Admin\Pages\Therapist\Therapists;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;
use Mockery\MockInterface;

/**
 * @return array<string, mixed>
 */
function therapistExceptionHandlingCreatePayload(int $planId, array $overrides = []): array
{
    return array_merge([
        'email' => 'exception-handling@example.test',
        'first_name' => 'Sam',
        'middle_name' => '',
        'last_name' => 'Therapist',
        'phone' => '+96170001111',
        'date_of_birth' => '1990-01-01',
        'type' => TherapistType::PhysicalTherapist->value,
        'license_nb' => 'LIC-100',
        'clinic_address' => 'Beirut clinic',
        'plan_id' => $planId,
        'duration_months' => 1,
        'include_discount' => '0',
        'discount_id' => '',
        'password' => '',
        'password_confirmation' => '',
    ], $overrides);
}

/**
 * @return array<string, mixed>
 */
function therapistExceptionHandlingEditPayload(TherapistProfile $profile, array $overrides = []): array
{
    return array_merge([
        'first_name' => 'Edit',
        'middle_name' => '',
        'last_name' => 'Target',
        'email' => 'edit-target@example.test',
        'phone' => '+96171110002',
        'date_of_birth' => '1990-01-01',
        'type' => TherapistType::PhysicalTherapist->value,
        'license_nb' => 'LIC-EDIT',
        'clinic_address' => 'Edit clinic',
        'password' => '',
        'password_confirmation' => '',
    ], $overrides);
}

function makeTherapistExceptionHandlingProfile(): TherapistProfile
{
    $user = User::factory()->therapist()->create([
        'first_name' => 'Edit',
        'last_name' => 'Target',
        'email' => 'edit-target@example.test',
        'phone' => '+96171110002',
        'date_of_birth' => '1990-01-01',
    ]);

    return TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'license_nb' => 'LIC-EDIT',
    ]);
}

describe('Therapist create exception handling', function (): void {
    it('surfaces InvalidTherapistDataException messages instead of the generic create failure', function (): void {
        $admin = User::factory()->admin()->create();
        $plan = SubscriptionPlan::factory()->create([
            'is_active' => true,
            'has_1_month' => true,
        ]);

        $this->actingAs($admin);
        Exceptions::fake();

        $this->mock(CreateTherapistAction::class, function (MockInterface $mock): void {
            $mock->shouldReceive('execute')
                ->once()
                ->andThrow(new InvalidTherapistDataException('This email is already registered.'));
        });

        Livewire::test(Therapists::class)
            ->call('submitNewTherapist', therapistExceptionHandlingCreatePayload((int) $plan->id))
            ->assertNotified(
                Notification::make()
                    ->title('Could not create therapist')
                    ->body('This email is already registered.')
                    ->danger(),
            );

        Exceptions::assertNothingReported();
    });

    it('reports unexpected throwables and shows the generic create failure message', function (): void {
        $admin = User::factory()->admin()->create();
        $plan = SubscriptionPlan::factory()->create([
            'is_active' => true,
            'has_1_month' => true,
        ]);

        $this->actingAs($admin);
        Exceptions::fake();

        $this->mock(CreateTherapistAction::class, function (MockInterface $mock): void {
            $mock->shouldReceive('execute')
                ->once()
                ->andThrow(new \RuntimeException('database exploded'));
        });

        Livewire::test(Therapists::class)
            ->call('submitNewTherapist', therapistExceptionHandlingCreatePayload((int) $plan->id))
            ->assertNotified(
                Notification::make()
                    ->title('Could not create therapist')
                    ->body('An unexpected error occurred while creating the therapist. Please try again.')
                    ->danger(),
            );

        Exceptions::assertReported(\RuntimeException::class);
    });
});

describe('Therapists list update exception handling', function (): void {
    it('surfaces InvalidTherapistDataException messages instead of crashing', function (): void {
        $admin = User::factory()->admin()->create();
        $profile = makeTherapistExceptionHandlingProfile();

        $this->actingAs($admin);
        Exceptions::fake();

        $this->mock(UpdateTherapistAction::class, function (MockInterface $mock): void {
            $mock->shouldReceive('execute')
                ->once()
                ->andThrow(new InvalidTherapistDataException('Please enter a valid date of birth.'));
        });

        Livewire::test(Therapists::class)
            ->call('updateTherapist', (int) $profile->id, therapistExceptionHandlingEditPayload($profile))
            ->assertNotified(
                Notification::make()
                    ->title('Could not update therapist')
                    ->body('Please enter a valid date of birth.')
                    ->danger(),
            );

        Exceptions::assertNothingReported();
    });

    it('reports unexpected throwables and shows the generic update failure message', function (): void {
        $admin = User::factory()->admin()->create();
        $profile = makeTherapistExceptionHandlingProfile();

        $this->actingAs($admin);
        Exceptions::fake();

        $this->mock(UpdateTherapistAction::class, function (MockInterface $mock): void {
            $mock->shouldReceive('execute')
                ->once()
                ->andThrow(new \RuntimeException('update failed unexpectedly'));
        });

        Livewire::test(Therapists::class)
            ->call('updateTherapist', (int) $profile->id, therapistExceptionHandlingEditPayload($profile))
            ->assertNotified(
                Notification::make()
                    ->title('Could not update therapist')
                    ->body('An unexpected error occurred while updating the therapist. Please try again.')
                    ->danger(),
            );

        Exceptions::assertReported(\RuntimeException::class);
    });
});

describe('Therapist details update exception handling', function (): void {
    it('surfaces InvalidTherapistDataException messages instead of crashing', function (): void {
        $admin = User::factory()->admin()->create();
        $profile = makeTherapistExceptionHandlingProfile();

        $this->actingAs($admin);
        Exceptions::fake();

        $this->mock(UpdateTherapistAction::class, function (MockInterface $mock): void {
            $mock->shouldReceive('execute')
                ->once()
                ->andThrow(new InvalidTherapistDataException('This phone number is already registered.'));
        });

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->call('updateTherapistData')
            ->assertNotified(
                Notification::make()
                    ->title('Could not update therapist')
                    ->body('This phone number is already registered.')
                    ->danger(),
            )
            ->assertNoRedirect();

        Exceptions::assertNothingReported();
    });

    it('reports unexpected throwables and shows the generic update failure message', function (): void {
        $admin = User::factory()->admin()->create();
        $profile = makeTherapistExceptionHandlingProfile();

        $this->actingAs($admin);
        Exceptions::fake();

        $this->mock(UpdateTherapistAction::class, function (MockInterface $mock): void {
            $mock->shouldReceive('execute')
                ->once()
                ->andThrow(new \RuntimeException('details update failed unexpectedly'));
        });

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->call('updateTherapistData')
            ->assertNotified(
                Notification::make()
                    ->title('Could not update therapist')
                    ->body('An unexpected error occurred while updating the therapist. Please try again.')
                    ->danger(),
            )
            ->assertNoRedirect();

        Exceptions::assertReported(\RuntimeException::class);
    });
});
