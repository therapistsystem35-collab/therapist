<?php

declare(strict_types=1);

use App\Domains\Patients\Services\SurgicalHistoryService;
use App\Domains\Patients\Models\SurgicalHistory;
use Illuminate\Support\Facades\DB;

it('removes the surgical history record from the database', function () {
    $record = SurgicalHistory::factory()->create();

    app(SurgicalHistoryService::class)->delete($record);

    expect(DB::table('surgical_history')->where('id', $record->id)->exists())->toBeFalse();
});
