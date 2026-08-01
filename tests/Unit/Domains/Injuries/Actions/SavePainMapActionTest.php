<?php

declare(strict_types=1);

use App\Domains\Injuries\Actions\SavePainMapAction;
use App\Domains\Injuries\DTO\SavePainMapData;
use App\Domains\Injuries\Models\Injury;
use App\Domains\System_Loggings\Models\AuditLog;

it('saves the pain map and writes an audit log entry through AuditLogService', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();

    $this->actingAs($therapist->user);

    $injury = app(SavePainMapAction::class)->execute(new SavePainMapData(
        injuryId: (int) $case->id,
        therapistUserId: (int) $therapist->user_id,
        patientUserId: (int) $patient->user_id,
        points: [
            ['x' => 0.5, 'y' => 0.5, 'severity' => 'moderate'],
        ],
    ));

    expect($injury)->toBeInstanceOf(Injury::class)
        ->and($injury->painPoints)->toHaveCount(1)
        ->and(
            AuditLog::query()
                ->where('action', 'injury.pain_map_saved')
                ->where('entity_id', $case->id)
                ->exists()
        )->toBeTrue();
});
