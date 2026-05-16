<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\MedicalHistory\DeleteMedicalHistoryAction;
use App\Domains\Patients\Models\MedicalHistory;
use Illuminate\Support\Facades\DB;

it('removes the medical history record from the database', function () {
    $record = MedicalHistory::factory()->create();

    app(DeleteMedicalHistoryAction::class)->execute($record);

    expect(DB::table('medical_history')->where('id', $record->id)->exists())->toBeFalse();
});
