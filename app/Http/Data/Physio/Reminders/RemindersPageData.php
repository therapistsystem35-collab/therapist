<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Reminders;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/reminders: the WhatsApp reminder log (TherapistReminderPagePresenter::page). */
#[MapName(SnakeCaseMapper::class)]
final class RemindersPageData extends Data
{
    /**
     * @param  list<ReminderRowData>  $rows
     * @param  list<ReminderFilterData>  $filters
     * @param  list<ReminderRangeOptionData>  $ranges
     */
    public function __construct(
        /** @var false */
        public bool $locked,
        /** WhatsApp reminders are paused for every clinic. */
        public bool $paused,
        /** upcoming or past */
        public string $tab,
        /** '' or a TherapistReminderLabel value */
        public string $status,
        /** Past only: 7, 30 or all. */
        public ?string $range,
        #[DataCollectionOf(ReminderRowData::class)]
        public array $rows,
        public ReminderPageMetaData $meta,
        #[DataCollectionOf(ReminderFilterData::class)]
        public array $filters,
        #[DataCollectionOf(ReminderRangeOptionData::class)]
        public array $ranges,
        /** A limited range could be hiding rows, so the empty state can offer "Show all". */
        public bool $rangeLimited,
        /** search, filter, range, or the tab */
        public string $emptyState,
    ) {}
}
