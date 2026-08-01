<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use Livewire\Livewire;

it('keeps newest-first display while numbering sessions oldest-to-newest per case chronology', function (): void {
    $therapistUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

    $patient = makePatient((int) $therapistUser->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'injury_date' => now()->subMonths(3)->format('Y-m-d'),
    ]);

    $oldest = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => '2026-01-05',
        'notes' => 'Oldest note',
    ]);
    $middle = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => '2026-01-05',
        'notes' => 'Middle same-day note',
    ]);
    $newest = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => '2026-02-10',
        'notes' => 'Newest note',
    ]);

    $this->actingAs($therapistUser);

    $sessions = app(ISessionService::class)->listForCase($case->id);

    expect($sessions->pluck('id')->all())->toBe([$newest->id, $middle->id, $oldest->id])
        ->and($sessions->pluck('case_ordinal', 'id')->all())->toBe([
            $newest->id => 3,
            $middle->id => 2,
            $oldest->id => 1,
        ]);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->assertSeeHtmlInOrder([
            'data-session-id="'.$newest->id.'"',
            'data-session-id="'.$middle->id.'"',
            'data-session-id="'.$oldest->id.'"',
        ])
        ->assertSeeHtmlInOrder([
            '#3',
            '#2',
            '#1',
        ]);
});
