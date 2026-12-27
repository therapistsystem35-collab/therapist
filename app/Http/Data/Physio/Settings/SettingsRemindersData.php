<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The reminders tab. */
#[MapOutputName(SnakeCaseMapper::class)]
final class SettingsRemindersData extends Data
{
    public function __construct(
        /** A ReminderMode value. */
        public string $mode,
        /** H:i, or '' */
        public string $time,
        public string $displayName,
        public string $timezoneLabel,
        public ReminderPreviewData $preview,
    ) {}
}
