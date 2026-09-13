<?php

declare(strict_types=1);

use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Services\MedicalHistoryService;
use Illuminate\Support\Facades\DB;

it('removes the medical history record from the database', function () {
    $record = MedicalHistory::factory()->create();

    app(MedicalHistoryService::class)->delete($record);

    expect(DB::table('medical_history')->where('id', $record->id)->exists())->toBeFalse();
});
