<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\SurgicalHistory\DeleteSurgicalHistoryAction;
use App\Domains\Patients\Models\SurgicalHistory;
use Illuminate\Support\Facades\DB;

it('removes the surgical history record from the database', function () {
    $record = SurgicalHistory::factory()->create();

    app(DeleteSurgicalHistoryAction::class)->execute($record);

    expect(DB::table('surgical_history')->where('id', $record->id)->exists())->toBeFalse();
});
