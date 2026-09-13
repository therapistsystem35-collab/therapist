<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification as InAppNotification;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\AdminTherapistCreateModal;
use Filament\Notifications\Notification;
use Livewire\Livewire;
use Mockery\MockInterface;

/**
 * @return array<string, mixed>
 */
function postCommitFailureCreatePayload(int $planId, string $email, string $phone): array
{
    return [
        'email' => $email,
        'first_name' => 'Postcommit',
        'middle_name' => '',
        'last_name' => 'Therapist',
        'phone' => $phone,
        'date_of_birth' => '1990-01-01',
        'type' => TherapistType::PhysicalTherapist->value,
        'license_nb' => 'POST-COMMIT-1',
        'clinic_address' => 'Beirut clinic',
        'plan_id' => $planId,
        'duration_months' => 1,
        'include_discount' => '0',
        'discount_id' => '',
        'password' => 'SecurePass123!',
        'password_confirmation' => 'SecurePass123!',
    ];
}

function assertPostCommitCreateSucceededWithFailureReported(
    string $email,
    int $adminId,
    string $failedStep,
    object $logs,
): void {
    $user = User::query()->where('email', $email)->first();

    expect($user)->not->toBeNull()
        ->and(TherapistProfile::query()->where('user_id', $user->id)->exists())->toBeTrue();

    expect(InAppNotification::query()
        ->where('to_user_id', $adminId)
        ->where('type', SystemNotificationType::THERAPIST_CREATION_POST_COMMIT_FAILED->value)
        ->where('message', 'like', "%{$failedStep}%")
        ->exists())->toBeTrue();

    assertLogBullLogged($logs, 'exception.uncaught', 'error', static function (array $context): bool {
        return ($context['exception_class'] ?? null) === RuntimeException::class
            && str_contains((string) ($context['message'] ?? ''), 'p***@example.test')
            && ! str_contains((string) ($context['message'] ?? ''), 'patient@example.test');
    });
}

function assertPostCommitSuccessNotification($component): void
{
    $component
        ->assertNotified(
            Notification::make()
                ->title('Therapist created successfully')
                ->success(),
        )
        ->assertNotNotified(
            Notification::make()
                ->title('Could not create therapist')
                ->body('An unexpected error occurred while creating the therapist. Please try again.')
                ->danger(),
        );
}

describe('Therapist create post-commit failure handling', function (): void {
    beforeEach(function (): void {
        $this->admin = User::factory()->admin()->create();
        $this->plan = SubscriptionPlan::factory()->create([
            'is_active' => true,
            'has_1_month' => true,
        ]);
        $this->actingAs($this->admin);
    });

    it('keeps creation successful when the creation audit throws', function (): void {
        $logs = listenForLogBullEntries();
        $auditCalls = 0;

        $this->mock(AuditLogService::class, function (MockInterface $mock) use (&$auditCalls): void {
            $mock->shouldReceive('log')
                ->twice()
                ->andReturnUsing(function () use (&$auditCalls): AuditLog {
                    $auditCalls++;

                    if ($auditCalls === 1) {
                        throw new RuntimeException('audit failed for patient@example.test');
                    }

                    return new AuditLog;
                });
        });

        $email = 'postcommit-audit@example.test';
        $component = Livewire::test(AdminTherapistCreateModal::class)
            ->call('submitNewTherapist', postCommitFailureCreatePayload(
                (int) $this->plan->id,
                $email,
                '+96170002001',
            ));

        assertPostCommitSuccessNotification($component);
        assertPostCommitCreateSucceededWithFailureReported($email, (int) $this->admin->id, 'creation audit', $logs);
    });

    it('keeps creation successful when cache invalidation throws', function (): void {
        $logs = listenForLogBullEntries();
        $cacheManager = Mockery::mock(app('cache'))->makePartial();
        $cacheManager->shouldReceive('forget')
            ->once()
            ->andThrow(new RuntimeException('cache failed for patient@example.test'));
        app()->instance('cache', $cacheManager);

        $email = 'postcommit-cache@example.test';
        $component = Livewire::test(AdminTherapistCreateModal::class)
            ->call('submitNewTherapist', postCommitFailureCreatePayload(
                (int) $this->plan->id,
                $email,
                '+96170002002',
            ));

        assertPostCommitSuccessNotification($component);
        assertPostCommitCreateSucceededWithFailureReported($email, (int) $this->admin->id, 'statistics cache invalidation', $logs);
    });

    it('keeps creation successful when the supplied-password update throws', function (): void {
        $logs = listenForLogBullEntries();

        User::updating(static function (User $user): void {
            if ($user->email === 'postcommit-password@example.test' && $user->isDirty('portal_enabled_at')) {
                throw new RuntimeException('password failed for patient@example.test');
            }
        });

        $email = 'postcommit-password@example.test';
        $component = Livewire::test(AdminTherapistCreateModal::class)
            ->call('submitNewTherapist', postCommitFailureCreatePayload(
                (int) $this->plan->id,
                $email,
                '+96170002003',
            ));

        assertPostCommitSuccessNotification($component);
        assertPostCommitCreateSucceededWithFailureReported($email, (int) $this->admin->id, 'admin password setup', $logs);
    });
});
