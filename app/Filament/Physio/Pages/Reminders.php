<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Appointments\DTO\TherapistReminderRowData;
use App\Domains\Appointments\Enums\TherapistReminderLabel;
use App\Domains\Appointments\Enums\TherapistReminderRange;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Services\TherapistReminderLogService;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Concerns\LocksBehindPlanFeature;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use App\Filament\Physio\Support\PhysioFeatureLock;
use App\Filament\Physio\Support\PhysioPlanFeature;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * The therapist's own WhatsApp appointment reminders, and which phase each one is in: Upcoming
 * (appointments that have not started) and Past (appointments that already started), each with
 * a patient search, a status filter and database pagination. Tab, status, search and page live in
 * the URL. Past filters by every label; Upcoming only by Not delivered and No confirmation yet.
 * Past also has a date range (Last 7 days by default, Last 30 days, All), kept in the URL as
 * `range`; the list and its status counts always use the same range.
 *
 * Plan gated through AppointmentReminderEligibility::sendsReminders(), asked via
 * LocksBehindPlanFeature (PhysioFeatureLock): the same answer, and the same plan name, mark the
 * sidebar item locked. A therapist whose plan has no reminders sees only the lock screen: no
 * reminder or appointment query runs, and every Livewire round trip (any action, property update
 * or page change) is refused with 403 in hydrate(). Every data path also authorizes viewOwnLog itself. The therapist is always the
 * signed-in user; no id from the browser ever chooses whose reminders are read.
 */
final class Reminders extends Page
{
    use LocksBehindPlanFeature;
    use RequiresActiveTherapistSubscription;

    public const string TAB_UPCOMING = 'upcoming';

    public const string TAB_PAST = 'past';

    /** The tab's old name, still accepted from saved links. */
    private const string TAB_HISTORY_ALIAS = 'history';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationLabel = 'WhatsApp reminders';

    protected static ?string $title = 'WhatsApp reminders';

    // First in Account, above Notifications (910) and Settings (920).
    protected static ?int $navigationSort = 900;

    protected static string|UnitEnum|null $navigationGroup = 'Account';

    protected static ?string $slug = 'reminders';

    protected string $view = 'filament.physio.pages.reminders';

    #[Url(except: self::TAB_PAST)]
    public string $tab = self::TAB_PAST;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** '' for all, else a TherapistReminderLabel value this tab can filter by. */
    #[Url(as: 'status', except: '')]
    public string $status = '';

    /** A TherapistReminderRange value; Past only (Upcoming is already bounded by "not started yet"). */
    #[Url(as: 'range', except: TherapistReminderRange::DEFAULT->value)]
    public string $range = TherapistReminderRange::DEFAULT->value;

    #[Url(as: 'page', except: 1)]
    public int $listPage = 1;

    /** Per request only: Livewire never serialises a private property. */
    private bool $logAuthorized = false;

    private TherapistReminderLogService $reminderLog;

    public static function gatedPlanFeature(): PhysioPlanFeature
    {
        return PhysioPlanFeature::WhatsAppReminders;
    }

    public function boot(TherapistReminderLogService $reminderLog): void
    {
        $this->reminderLog = $reminderLog;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        if (! $this->isLocked()) {
            $this->authorizeLog();
        }

        $this->normalize();
    }

    /** Every request after mount: a therapist without reminders on their plan gets nothing back. */
    public function hydrate(): void
    {
        $this->authorizeLog();
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function updating(string $property): void
    {
        $this->authorizeLog();
    }

    public function updated(string $property): void
    {
        $this->authorizeLog();

        // Any value from the browser is re-checked; a new search, status or tab starts on the first page.
        $this->normalize();

        if (in_array($property, ['search', 'tab', 'status', 'range'], true)) {
            $this->listPage = 1;
        }
    }

    public function setTab(string $tab): void
    {
        $this->authorizeLog();

        $this->tab = self::normalizeTab($tab);
        $this->status = '';
        $this->listPage = 1;
    }

    public function setStatus(string $status): void
    {
        $this->authorizeLog();

        $this->status = self::normalizeStatus($this->tab, $status);
        $this->listPage = 1;
    }

    public function setRange(string $range): void
    {
        $this->authorizeLog();

        $this->range = TherapistReminderRange::fromInput($range)->value;
        $this->listPage = 1;
    }

    public function goToPage(int $page): void
    {
        $this->authorizeLog();

        $this->listPage = max(1, $page);
        $this->dispatch('reminders-scroll-top');
    }

    public function clearSearch(): void
    {
        $this->authorizeLog();

        $this->search = '';
        $this->listPage = 1;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        if ($this->isLocked()) {
            return ['locked' => true, 'lock' => $this->lockScreen()];
        }

        $this->authorizeLog();
        $therapistId = $this->therapistId();
        $search = trim($this->search);
        $rows = $this->rows($therapistId, $search, $this->listPage);

        // A page past the last one (fewer rows since the link was made): back to the first.
        if ($rows->isEmpty() && $rows->total() > 0 && $this->listPage > 1) {
            $this->listPage = 1;
            $rows = $this->rows($therapistId, $search, 1);
        }

        $range = $this->pastRange();
        $limited = $range !== null && $range !== TherapistReminderRange::All;

        return [
            'locked' => false,
            'paused' => ! app(AdminSettingService::class)->areWhatsAppRemindersEnabled(),
            'rows' => $rows,
            'filters' => $this->filterOptions($therapistId, $search),
            'ranges' => $this->rangeOptions(),
            // Set while a limited range could be hiding rows, so the empty states can offer "Show all".
            'rangeLabel' => $limited ? $range->label() : null,
            'emptyState' => match (true) {
                $search !== '' => 'search',
                $this->status !== '' => 'filter',
                // Only when older reminders exist; a therapist with no history at all gets the plain Past copy.
                $limited && $rows->isEmpty() && $this->reminderLog->pastCounts($therapistId, '', TherapistReminderRange::All)->all > 0 => 'range',
                default => $this->tab,
            },
        ];
    }

    /**
     * @return LengthAwarePaginator<int, TherapistReminderRowData>
     */
    private function rows(int $therapistId, string $search, int $page): LengthAwarePaginator
    {
        $status = TherapistReminderLabel::tryFrom($this->status);

        return $this->tab === self::TAB_PAST
            ? $this->reminderLog->past($therapistId, $search, $page, $status, $this->pastRange())
            : $this->reminderLog->upcoming($therapistId, $search, $page, $status);
    }

    /** The Past date range, or null on Upcoming (which has none). */
    private function pastRange(): ?TherapistReminderRange
    {
        return $this->tab === self::TAB_PAST ? TherapistReminderRange::fromInput($this->range) : null;
    }

    /**
     * The date range buttons: Past only.
     *
     * @return list<array{value: string, label: string, active: bool}>
     */
    private function rangeOptions(): array
    {
        $current = $this->pastRange();

        if ($current === null) {
            return [];
        }

        return array_map(static fn (TherapistReminderRange $range): array => [
            'value' => $range->value,
            'label' => $range->label(),
            'active' => $range === $current,
        ], TherapistReminderRange::cases());
    }

    /**
     * The status filter buttons with their counts (search applied, status not). Past: All, Not
     * delivered, No confirmation, Delivered, Read always, Sent only while it has rows or is
     * chosen. Upcoming: All, Not delivered and No confirmation, only while either has rows or one
     * is chosen; else none. Upcoming's All has no count (null): counting it would cost a query for
     * a number the "Showing … of …" line already gives.
     *
     * `alert` (red) marks Not delivered with rows; `warn` (amber) marks No confirmation with rows.
     *
     * @return list<array{value: string, label: string, count: int|null, active: bool, alert: bool, warn: bool}>
     */
    private function filterOptions(int $therapistId, string $search): array
    {
        if ($this->tab === self::TAB_PAST) {
            $counts = $this->reminderLog->pastCounts($therapistId, $search, $this->pastRange());
            $options = [['', 'All', $counts->all]];
            $labels = [
                TherapistReminderLabel::NotDelivered,
                TherapistReminderLabel::NoConfirmation,
                TherapistReminderLabel::Sent,
                TherapistReminderLabel::Delivered,
                TherapistReminderLabel::Read,
            ];
        } else {
            $counts = $this->reminderLog->upcomingCounts($therapistId, $search);

            if ($counts->notDelivered === 0 && $counts->noConfirmation === 0 && $this->status === '') {
                return [];
            }

            $options = [['', 'All', null]];
            $labels = [TherapistReminderLabel::NotDelivered, TherapistReminderLabel::NoConfirmation];
        }

        foreach ($labels as $label) {
            $count = $counts->count($label);

            if ($label === TherapistReminderLabel::Sent && $count === 0 && $this->status !== $label->value) {
                continue;
            }

            $options[] = [$label->value, $label->filterLabel(), $count];
        }

        return array_map(fn (array $option): array => [
            'value' => $option[0],
            'label' => $option[1],
            'count' => $option[2],
            'active' => $this->status === $option[0],
            'alert' => $option[0] === TherapistReminderLabel::NotDelivered->value && $option[2] > 0,
            'warn' => $option[0] === TherapistReminderLabel::NoConfirmation->value && $option[2] > 0,
        ], $options);
    }

    /**
     * The lock screen props. Reads only the plan catalogue, never a reminder or an appointment.
     *
     * @return array{title: string, body: string, planName: string|null, buttonLabel: string, buttonUrl: string, footnote: string|null}
     */
    private function lockScreen(): array
    {
        $plan = self::planFeatureUnlockingPlan();

        return [
            'title' => PhysioFeatureLock::current()->lockedTitle(self::gatedPlanFeature()),
            'body' => 'This page shows the WhatsApp reminders TheraLink sends your patients before each appointment, and whether each one was delivered and read. Your reminder history is saved and comes back when you upgrade.',
            'planName' => $plan,
            'buttonLabel' => 'Upgrade plan',
            'buttonUrl' => Subscription::getUrl(panel: 'physio'),
            'footnote' => null,
        ];
    }

    private function normalize(): void
    {
        $this->tab = self::normalizeTab($this->tab);
        // Not trimmed while typing (a space between names would vanish); the query trims.
        $this->search = mb_substr($this->search, 0, 100);
        $this->status = self::normalizeStatus($this->tab, $this->status);
        $this->range = TherapistReminderRange::fromInput($this->range)->value;
        $this->listPage = max(1, $this->listPage);
    }

    private static function normalizeTab(string $tab): string
    {
        return $tab === self::TAB_UPCOMING ? self::TAB_UPCOMING : self::TAB_PAST;
    }

    /** A status this tab can filter by, else '' (all). */
    private static function normalizeStatus(string $tab, string $status): string
    {
        $allowed = $tab === self::TAB_PAST
            ? [TherapistReminderLabel::NotDelivered, TherapistReminderLabel::NoConfirmation, TherapistReminderLabel::Sent, TherapistReminderLabel::Delivered, TherapistReminderLabel::Read]
            : [TherapistReminderLabel::NotDelivered, TherapistReminderLabel::NoConfirmation];

        return in_array(TherapistReminderLabel::tryFrom($status), $allowed, true) ? $status : '';
    }

    private function isLocked(): bool
    {
        return self::isPlanFeatureLocked();
    }

    /** Physio role and the viewOwnLog policy (plan includes reminders), once per request. */
    private function authorizeLog(): void
    {
        if ($this->logAuthorized) {
            return;
        }

        $user = auth()->user();

        abort_unless($user instanceof User && $user->isPhysioTherapist(), 403);

        $this->authorize('viewOwnLog', AppointmentReminderMessage::class);

        $this->logAuthorized = true;
    }

    private function therapistId(): int
    {
        return (int) auth()->id();
    }
}
