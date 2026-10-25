<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification as InAppNotification;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\AdminTherapistCreateModal;
use Filament\Notifications\Notification;
use Livewire\Livewire;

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

    assertLogged($logs, 'exception.uncaught', 'error', static function (array $context): bool {
        return ($context['exception_class'] ?? null) === RuntimeException::class
            && str_contains((string) ($context['message'] ?? ''), 'p***@example.test')
            && ! str_contains((string) ($context['message'] ?? ''), 'patient@example.test');
    });
}

function assertPostCommitSuccessNotification($component): void
{
    // Match by title — Filament's Notification-object matcher compares id===bag key
    // and can bind the wrong toast when multiple notifications share the session.
    $component
        ->assertNotified('Therapist created successfully')
        ->assertNotNotified('Could not create therapist');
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
        $logs = listenForLogEntries();
        $auditCalls = 0;

        AuditLog::creating(static function () use (&$auditCalls): void {
            $auditCalls++;

            // First post-commit audit (`therapist.created`) must fail; the
            // failure-handler audit (`therapist.creation_post_commit_failed`) may persist.
            if ($auditCalls === 1) {
                throw new RuntimeException('audit failed for patient@example.test');
            }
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
        $logs = listenForLogEntries();
        $cacheManager = Mockery::mock(app('cache'))->makePartial();
        // Only the post-commit stats key fails. Observer busts during the create
        // transaction must still succeed or the whole create rolls back.
        $cacheManager->shouldReceive('forget')
            ->with('admin:therapists:stats')
            ->once()
            ->andThrow(new RuntimeException('cache failed for patient@example.test'));
        $cacheManager->shouldReceive('forget')->andReturnTrue();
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
        $logs = listenForLogEntries();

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
