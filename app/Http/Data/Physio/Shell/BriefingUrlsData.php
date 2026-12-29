<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Shell;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Where the daily briefing's links go. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BriefingUrlsData extends Data
{
    public function __construct(
        public string $appointments = '/physio-dashboard/appointments',
        public string $patients = '/physio-dashboard/patients',
        public string $notifications = '/physio-dashboard/notifications',
        public string $analysis = '/physio-dashboard/analysis',
        public string $incomeStatement = '/physio-dashboard/income-statement',
    ) {}
}
