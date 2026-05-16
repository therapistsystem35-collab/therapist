<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Medication\DeleteMedicationAction;
use App\Domains\Patients\Models\MedicationHistory;
use Illuminate\Support\Facades\DB;

it('removes the medication record from the database', function () {
    $medication = MedicationHistory::factory()->create();

    app(DeleteMedicationAction::class)->execute($medication);

    expect(DB::table('medication_history')->where('id', $medication->id)->exists())->toBeFalse();
});

it('deletes only the targeted medication row', function () {
    $keep = MedicationHistory::factory()->create();
    $remove = MedicationHistory::factory()->create();

    app(DeleteMedicationAction::class)->execute($remove);

    expect(DB::table('medication_history')->where('id', $keep->id)->exists())->toBeTrue()
        ->and(DB::table('medication_history')->where('id', $remove->id)->exists())->toBeFalse();
});
