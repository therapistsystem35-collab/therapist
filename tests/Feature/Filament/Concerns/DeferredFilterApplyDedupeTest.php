<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Patients;
use App\Filament\Admin\Pages\Therapist\Therapists;
use App\Filament\Physio\Pages\PatientsList;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

beforeEach(function (): void {
    putenv('SLOW_QUERY_MS=0');
    $_ENV['SLOW_QUERY_MS'] = '0';
    $_SERVER['SLOW_QUERY_MS'] = '0';
});

/**
 * @param  callable(): void  $callback
 */
function countFilterApplySlowLogsForScreen(callable $callback, string $screen): int
{
    $count = 0;

    Log::listen(static function ($event) use (&$count, $screen): void {
        if ($event->message !== 'Slow query detected') {
            return;
        }

        if (($event->context['source'] ?? '') !== 'filter_apply') {
            return;
        }

        if (($event->context['screen'] ?? '') !== $screen) {
            return;
        }

        $count++;
    });

    $callback();

    return $count;
}

describe('deferred filter apply dedupe — physio patients', function (): void {
    it('ignores a rapid duplicate applyFilters call with identical params', function (): void {
        $user = User::factory()->therapist()->create();
        $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
        $patientUser = User::factory()->patient()->create(['first_name' => 'DedupePhysio']);
        Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $therapistProfile->user_id]);

        $this->actingAs($user);

        $logs = countFilterApplySlowLogsForScreen(function (): void {
            Livewire::test(PatientsList::class)
                ->call('applyFilters', 'DedupePhysio')
                ->call('applyFilters', 'DedupePhysio');
        }, 'physio.patients');

        expect($logs)->toBe(1);
    });

    it('still applies distinct filter changes in sequence', function (): void {
        $user = User::factory()->therapist()->create();
        $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        $logs = countFilterApplySlowLogsForScreen(function (): void {
            Livewire::test(PatientsList::class)
                ->call('applyFilters', 'Alpha')
                ->call('applyFilters', 'Beta');
        }, 'physio.patients');

        expect($logs)->toBe(2);
    });

    it('still clears filters and ignores a rapid duplicate clearFilters call', function (): void {
        $user = User::factory()->therapist()->create();
        $therapistProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        $component = Livewire::test(PatientsList::class)
            ->call('applyFilters', 'Something')
            ->assertSet('search', 'Something');

        $logs = countFilterApplySlowLogsForScreen(function () use ($component): void {
            $component
                ->call('clearFilters')
                ->call('clearFilters');
        }, 'physio.patients');

        expect($logs)->toBe(1)
            ->and($component->get('search'))->toBe('')
            ->and($component->get('caseStatusFilter'))->toBe('all')
            ->and($component->get('accountStatusFilter'))->toBe('all');
    });
});

describe('deferred filter apply dedupe — admin patients', function (): void {
    it('ignores a rapid duplicate applyFilters call with identical params', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $logs = countFilterApplySlowLogsForScreen(function (): void {
            Livewire::test(Patients::class)
                ->set('draftSearch', 'DupAdmin')
                ->call('applyFilters')
                ->call('applyFilters');
        }, 'admin.patients');

        expect($logs)->toBe(1);
    });

    it('still applies distinct filter changes in sequence', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $logs = countFilterApplySlowLogsForScreen(function (): void {
            Livewire::test(Patients::class)
                ->call('applyFilters', 'Alpha', '')
                ->call('applyFilters', 'Beta', '');
        }, 'admin.patients');

        expect($logs)->toBe(2);
    });

    it('still clears filters and ignores a rapid duplicate clearFilters call', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $component = Livewire::test(Patients::class)
            ->call('applyFilters', 'KeepMe', '')
            ->assertSet('search', 'KeepMe');

        $logs = countFilterApplySlowLogsForScreen(function () use ($component): void {
            $component
                ->call('clearFilters')
                ->call('clearFilters');
        }, 'admin.patients');

        expect($logs)->toBe(1)
            ->and($component->get('search'))->toBe('')
            ->and($component->get('caseStatusFilter'))->toBe('all')
            ->and($component->get('accountStatusFilter'))->toBe('all');
    });
});

describe('deferred filter apply dedupe — admin therapists', function (): void {
    it('ignores a rapid duplicate applyFilters call with identical params', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $logs = countFilterApplySlowLogsForScreen(function (): void {
            Livewire::test(Therapists::class)
                ->set('draftSearch', 'DupTherapist')
                ->call('applyFilters')
                ->call('applyFilters');
        }, 'admin.therapists');

        expect($logs)->toBe(1);
    });

    it('still applies distinct filter changes in sequence', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $logs = countFilterApplySlowLogsForScreen(function (): void {
            Livewire::test(Therapists::class)
                ->call('applyFilters', 'Alpha')
                ->call('applyFilters', 'Beta');
        }, 'admin.therapists');

        expect($logs)->toBe(2);
    });

    it('still clears filters and ignores a rapid duplicate clearFilters call', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $component = Livewire::test(Therapists::class)
            ->call('applyFilters', 'KeepTherapist')
            ->assertSet('search', 'KeepTherapist');

        $logs = countFilterApplySlowLogsForScreen(function () use ($component): void {
            $component
                ->call('clearFilters')
                ->call('clearFilters');
        }, 'admin.therapists');

        expect($logs)->toBe(1)
            ->and($component->get('search'))->toBe('')
            ->and($component->get('status'))->toBe('all');
    });
});
