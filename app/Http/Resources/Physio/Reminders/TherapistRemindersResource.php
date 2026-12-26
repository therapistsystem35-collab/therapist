<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Reminders;

use App\Domains\Appointments\Presenters\TherapistReminderPagePresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The therapist WhatsApp reminders page as TherapistReminderPagePresenter builds it: either the
 * lock props (`locked: true`, `upgrade_plan`) or the tab, rows, filters, ranges and empty state.
 *
 * @see TherapistReminderPagePresenter::page()
 * @see TherapistReminderPagePresenter::locked()
 */
final class TherapistRemindersResource extends JsonResource
{
    /**
     * @param  array<string, mixed>  $page
     */
    public function __construct(array $page)
    {
        parent::__construct($page);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> */
        return $this->resource;
    }
}
