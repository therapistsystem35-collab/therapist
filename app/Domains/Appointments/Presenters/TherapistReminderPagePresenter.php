<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Presenters;

use App\Domains\Appointments\DTO\TherapistReminderRowData;
use App\Domains\Appointments\DTO\TherapistReminderStepData;
use App\Domains\Appointments\Enums\TherapistReminderLabel;
use App\Domains\Appointments\Enums\TherapistReminderRange;
use App\Domains\Appointments\Requests\TherapistReminderListRules;
use App\Domains\Appointments\Services\TherapistReminderLogService;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Subscriptions\Support\FeatureUpgradeHints;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The therapist WhatsApp reminders page (/physio-dashboard/reminders) as plain props: the tab, its
 * rows, the status filter buttons with counts, the Past range buttons and which empty state applies.
 * A therapist whose plan has no reminders gets only the lock props (the cheapest plan that grants
 * them), never a reminder or an appointment. Authorization is the caller's (viewOwnLog).
 */
final class TherapistReminderPagePresenter
{
    private const array PAST_FILTERS = [
        TherapistReminderLabel::NotDelivered,
        TherapistReminderLabel::NoConfirmation,
        TherapistReminderLabel::Sent,
        TherapistReminderLabel::Delivered,
        TherapistReminderLabel::Read,
    ];

    private const array UPCOMING_FILTERS = [
        TherapistReminderLabel::NotDelivered,
        TherapistReminderLabel::NoConfirmation,
    ];

    public function __construct(
        private readonly TherapistReminderLogService $reminderLog,
        private readonly AdminSettingService $adminSettings,
        private readonly FeatureUpgradeHints $upgradeHints,
    ) {}

    /**
     * @return array{locked: true, upgrade_plan: string|null}
     */
    public function locked(): array
    {
        return ['locked' => true, 'upgrade_plan' => $this->upgradeHints->planGrantingReminders()];
    }

    /**
     * @return array<string, mixed>
     */
    public function page(int $therapistId, string $tab, string $search, string $status, string $range, int $page): array
    {
        $tab = $tab === TherapistReminderListRules::TAB_UPCOMING ? TherapistReminderListRules::TAB_UPCOMING : TherapistReminderListRules::TAB_PAST;
        $search = trim(mb_substr($search, 0, 100));
        $label = $this->allowedStatus($tab, $status);
        $pastRange = $tab === TherapistReminderListRules::TAB_PAST ? TherapistReminderRange::fromInput($range) : null;

        $rows = $this->rows($therapistId, $tab, $search, $label, $pastRange, max(1, $page));

        // A page past the last one (fewer rows since the link was made): back to the first.
        if ($rows->isEmpty() && $rows->total() > 0 && $page > 1) {
            $rows = $this->rows($therapistId, $tab, $search, $label, $pastRange, 1);
        }

        $limited = $pastRange !== null && $pastRange !== TherapistReminderRange::All;

        return [
            'locked' => false,
            'paused' => ! $this->adminSettings->areWhatsAppRemindersEnabled(),
            'tab' => $tab,
            'status' => $label?->value ?? '',
            'range' => $pastRange?->value,
            'rows' => array_map($this->row(...), $rows->items()),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
                'from' => $rows->firstItem(),
                'to' => $rows->lastItem(),
            ],
            'filters' => $this->filters($therapistId, $tab, $search, $label, $pastRange),
            'ranges' => $pastRange === null ? [] : array_map(static fn (TherapistReminderRange $option): array => [
                'value' => $option->value,
                'active' => $option === $pastRange,
            ], TherapistReminderRange::cases()),
            // Set while a limited range could be hiding rows, so the empty state can offer "Show all".
            'range_limited' => $limited,
            'empty_state' => match (true) {
                $search !== '' => 'search',
                $label !== null => 'filter',
                // Only when older reminders exist; a therapist with no history gets the plain Past copy.
                $limited && $rows->isEmpty() && $this->reminderLog->pastCounts($therapistId, '', TherapistReminderRange::All)->all > 0 => 'range',
                default => $tab,
            },
        ];
    }

    /**
     * @return LengthAwarePaginator<int, TherapistReminderRowData>
     */
    private function rows(int $therapistId, string $tab, string $search, ?TherapistReminderLabel $label, ?TherapistReminderRange $range, int $page): LengthAwarePaginator
    {
        return $tab === TherapistReminderListRules::TAB_PAST
            ? $this->reminderLog->past($therapistId, $search, $page, $label, $range)
            : $this->reminderLog->upcoming($therapistId, $search, $page, $label);
    }

    private function allowedStatus(string $tab, string $status): ?TherapistReminderLabel
    {
        $label = TherapistReminderLabel::tryFrom($status);
        $allowed = $tab === TherapistReminderListRules::TAB_PAST ? self::PAST_FILTERS : self::UPCOMING_FILTERS;

        return in_array($label, $allowed, true) ? $label : null;
    }

    /**
     * The status filter buttons with their counts (search applied, status not). Past: All, Not
     * delivered, No confirmation, Delivered, Read always, Sent only while it has rows or is chosen.
     * Upcoming: All, Not delivered and No confirmation, only while either has rows or one is chosen;
     * else none. Upcoming's All has no count (null): the "Showing … of …" line already gives it.
     *
     * @return list<array{value: string, count: int|null, active: bool, tone: string|null}>
     */
    private function filters(int $therapistId, string $tab, string $search, ?TherapistReminderLabel $active, ?TherapistReminderRange $range): array
    {
        if ($tab === TherapistReminderListRules::TAB_PAST) {
            $counts = $this->reminderLog->pastCounts($therapistId, $search, $range);
            $options = [['', $counts->all]];
            $labels = self::PAST_FILTERS;
        } else {
            $counts = $this->reminderLog->upcomingCounts($therapistId, $search);

            if ($counts->notDelivered === 0 && $counts->noConfirmation === 0 && $active === null) {
                return [];
            }

            $options = [['', null]];
            $labels = self::UPCOMING_FILTERS;
        }

        foreach ($labels as $label) {
            $count = $counts->count($label);

            if ($label === TherapistReminderLabel::Sent && $count === 0 && $active !== $label) {
                continue;
            }

            $options[] = [$label->value, $count];
        }

        return array_map(static fn (array $option): array => [
            'value' => $option[0],
            'count' => $option[1],
            'active' => ($active?->value ?? '') === $option[0],
            'tone' => match (true) {
                $option[0] === TherapistReminderLabel::NotDelivered->value && $option[1] > 0 => 'danger',
                $option[0] === TherapistReminderLabel::NoConfirmation->value && $option[1] > 0 => 'warning',
                default => null,
            },
        ], $options);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(TherapistReminderRowData $row): array
    {
        return [
            'key' => $row->rowKey,
            'patient_name' => $row->patientName,
            'patient_id' => $row->patientId,
            'appointment' => $row->appointmentLabel,
            'appointment_time' => $row->appointmentTimeLabel,
            'location' => $row->locationLabel,
            'label' => $row->label->value,
            'hint' => $row->hint,
            'steps' => array_map(static fn (TherapistReminderStepData $step): array => [
                'key' => $step->key,
                'label' => $step->label,
                'reached' => $step->reached,
                'time' => $step->time,
                'problem' => $step->problem,
                'waiting' => $step->waiting,
            ], $row->steps),
            'progress' => $row->progress,
            'latest_event' => $row->latestEventLabel,
            'day_key' => $row->dayKey,
            'day_label' => $row->dayLabel,
            'sends_at' => $row->sendsAtLabel,
        ];
    }
}
