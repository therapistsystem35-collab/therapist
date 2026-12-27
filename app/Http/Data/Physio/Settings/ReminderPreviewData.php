<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The WhatsApp phone preview: the sample appointment (tomorrow 2:30 PM in the practice zone, English and
 * Levantine Arabic), the therapist name the message shows, and per location the lines it prints.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class ReminderPreviewData extends Data
{
    /**
     * @param  list<ReminderPreviewLocationData>  $locations
     */
    public function __construct(
        public string $sampleDate,
        public string $sampleTime,
        public string $sampleDateAr,
        public string $sampleTimeAr,
        public string $therapistName,
        public array $locations,
    ) {}
}
