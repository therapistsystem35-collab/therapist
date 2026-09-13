<?php

declare(strict_types=1);

use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Services\RehabilitationService;
use Illuminate\Support\Facades\DB;

it('removes the rehabilitation record from the database', function () {
    $record = PreviousRehabilation::factory()->create();

    app(RehabilitationService::class)->delete($record);

    expect(DB::table('previous_rehabilation')->where('id', $record->id)->exists())->toBeFalse();
});
