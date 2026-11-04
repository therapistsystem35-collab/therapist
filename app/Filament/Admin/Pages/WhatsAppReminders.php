<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\DTO\WhatsAppReminderFilterData;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Services\WhatsAppReminderAdminService;
use App\Filament\Concerns\ValidatesCustomDateRangeApply;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Throwable;
use UnitEnum;

/**
 * Every appointment reminder sent through Meta WhatsApp: who it was from and to, the exact message,
 * and when Meta accepted, delivered, or failed it. Filters live in the URL, so a view can be shared
 * or reloaded. The detail view loads one reminder at a time through loadDetails().
 */
final class WhatsAppReminders extends Page
{
    use ValidatesCustomDateRangeApply;
    use WithPagination;

    public const string PAGE_NAME = 'remindersPage';

    public const array STATUS_OPTIONS = [
        'all' => 'All',
        'queued' => 'Queued',
        'delayed' => 'Delayed',
        'rejected' => 'Rejected by Meta',
        'sent' => 'Sent',
        'delivered' => 'Delivered',
        'read' => 'Read',
        'failed' => 'Failed',
        'not_sent' => 'Not sent',
        'problems' => 'Rejected or failed',
    ];

    public const array TEMPLATE_OPTIONS = ['all' => 'All templates', 'clinic' => 'Clinic reminder', 'private' => 'Private reminder'];

    public const array SOURCE_OPTIONS = ['all' => 'All', 'live' => 'Live', 'backfill' => 'Recorded before detailed logging'];

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'WhatsApp Reminders';

    protected static ?string $title = 'WhatsApp Reminders';

    // System Activity is 33; this sorts right after it, before Notifications (34).
    protected static ?int $navigationSort = 33;

    protected static ?string $slug = 'whatsapp-reminders';

    protected string $view = 'filament.admin.pages.whatsapp-reminders';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $status = 'all';

    #[Url(except: '')]
    public string $therapist = '';

    #[Url(except: 'all')]
    public string $template = 'all';

    #[Url(except: 'all')]
    public string $reason = 'all';

    #[Url(except: 'all')]
    public string $source = 'all';

    #[Url(except: '7d')]
    public string $period = '7d';

    #[Url(as: 'from', except: '')]
    public string $appliedDateFrom = '';

    #[Url(as: 'to', except: '')]
    public string $appliedDateTo = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    #[Url(as: 'perPage')]
    public $perPage = 50;

    private WhatsAppReminderAdminService $reminders;

    public function boot(WhatsAppReminderAdminService $reminders): void
    {
        $this->reminders = $reminders;
    }

    public function mount(): void
    {
        $this->authorize('viewAny', AppointmentReminderMessage::class);

        $this->perPage = $this->normalizePerPage($this->perPage);
        $this->normalizeFilters();
        $this->dateFrom = $this->appliedDateFrom;
        $this->dateTo = $this->appliedDateTo;
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'therapist', 'template', 'reason', 'source', 'perPage'], true)) {
            $this->search = trim($this->search);
            $this->perPage = $this->normalizePerPage($this->perPage);
            $this->normalizeFilters();
            $this->resetPage(self::PAGE_NAME);
        }
    }

    public function setPeriod(string $period): void
    {
        if ($period === 'custom') {
            $this->period = 'custom';

            return;
        }

        if (! array_key_exists($period, WhatsAppReminderAdminService::PERIODS)) {
            return;
        }

        $this->period = $period;
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->appliedDateFrom = '';
        $this->appliedDateTo = '';
        $this->resetPage(self::PAGE_NAME);
    }

    public function applyCustomRange(): void
    {
        $this->applyCustomDateRangeOrNotify(function (): void {
            $this->period = 'custom';
            $this->appliedDateFrom = $this->dateFrom;
            $this->appliedDateTo = $this->dateTo;
            $this->resetPage(self::PAGE_NAME);
        });
    }

    /** A summary card was clicked: show exactly what it counts. */
    public function filterByCard(string $status): void
    {
        $this->status = array_key_exists($status, self::STATUS_OPTIONS) ? $status : 'all';
        $this->reason = 'all';
        $this->resetPage(self::PAGE_NAME);
    }

    public function filterByReason(string $reason): void
    {
        $this->reason = $reason;
        $this->status = 'problems';
        $this->normalizeFilters();
        $this->resetPage(self::PAGE_NAME);
    }

    public function removeFilter(string $filter): void
    {
        match ($filter) {
            'search' => $this->search = '',
            'status' => $this->status = 'all',
            'therapist' => $this->therapist = '',
            'template' => $this->template = 'all',
            'reason' => $this->reason = 'all',
            'source' => $this->source = 'all',
            default => null,
        };

        $this->resetPage(self::PAGE_NAME);
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->status = 'all';
        $this->therapist = '';
        $this->template = 'all';
        $this->reason = 'all';
        $this->source = 'all';
        $this->resetPage(self::PAGE_NAME);
    }

    public function goToRemindersPage(int $page): void
    {
        $this->setPage(max(1, $page), self::PAGE_NAME);
        $this->dispatch('whatsapp-reminders-scroll-top');
    }

    /**
     * One reminder for the detail view, decrypted on request and only for an admin. Never sends
     * button codes: they are not stored.
     *
     * @return array<string, mixed>|null
     */
    public function loadDetails(string $encryptedId): ?array
    {
        try {
            $id = EncryptedId::decode($encryptedId);
        } catch (Throwable) {
            return null;
        }

        $message = AppointmentReminderMessage::query()->find($id);

        if ($message === null) {
            return null;
        }

        $this->authorize('view', $message);

        return $this->reminders->details($id);
    }

    /**
     * Active filters as removable chips, in plain words.
     *
     * @return list<array{key: string, label: string}>
     */
    public function activeFilterChips(): array
    {
        $chips = [];

        if ($this->search !== '') {
            $chips[] = ['key' => 'search', 'label' => 'Search: '.$this->search];
        }

        if ($this->status !== 'all') {
            $chips[] = ['key' => 'status', 'label' => 'Status: '.self::STATUS_OPTIONS[$this->status]];
        }

        if ($this->therapist !== '') {
            $chips[] = ['key' => 'therapist', 'label' => 'Therapist: '.($this->therapistOptions[(int) $this->therapist] ?? 'Therapist')];
        }

        if ($this->template !== 'all') {
            $chips[] = ['key' => 'template', 'label' => self::TEMPLATE_OPTIONS[$this->template]];
        }

        if ($this->reason !== 'all') {
            $chips[] = ['key' => 'reason', 'label' => 'Reason: '.($this->errorReasonOptions[$this->reason] ?? 'Unknown')];
        }

        if ($this->source !== 'all') {
            $chips[] = ['key' => 'source', 'label' => self::SOURCE_OPTIONS[$this->source]];
        }

        return $chips;
    }

    public function hasActiveFilters(): bool
    {
        return $this->activeFilterChips() !== [];
    }

    /**
     * @return array<int, string>
     */
    public function getTherapistOptionsProperty(): array
    {
        return $this->reminders->therapistOptions();
    }

    /**
     * @return array<string, string>
     */
    public function getErrorReasonOptionsProperty(): array
    {
        return $this->reminders->errorReasonOptions();
    }

    /**
     * @return list<int>
     */
    public static function perPageOptions(): array
    {
        return array_values(array_map('intval', (array) config('whatsapp_reminder_log.per_page_options', [50, 100, 200])));
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $filters = $this->filters();
        $page = $this->getPage(self::PAGE_NAME);
        $rows = $this->reminders->paginate($filters, $page, $this->normalizePerPage($this->perPage));

        if ($rows->isEmpty() && $rows->total() > 0 && $page > 1) {
            $this->resetPage(self::PAGE_NAME);
            $rows = $this->reminders->paginate($filters, 1, $this->normalizePerPage($this->perPage));
        }

        return [
            'rows' => $rows,
            'summary' => $this->reminders->summary($filters),
            'periodLabel' => $this->periodLabel($filters),
        ];
    }

    private function filters(): WhatsAppReminderFilterData
    {
        [$from, $to] = $this->reminders->periodRange($this->period, $this->appliedDateFrom, $this->appliedDateTo);

        return new WhatsAppReminderFilterData(
            from: $from,
            to: $to,
            search: $this->search,
            status: $this->status,
            therapistId: $this->therapist !== '' ? (int) $this->therapist : null,
            template: $this->template,
            errorReason: $this->reason,
            source: $this->source,
        );
    }

    private function periodLabel(WhatsAppReminderFilterData $filters): string
    {
        if ($this->period === 'custom' && $this->appliedDateFrom !== '') {
            return $filters->from->format('M j, Y').' to '.$filters->to->format('M j, Y');
        }

        return match ($this->period) {
            'today' => 'Today',
            '30d' => 'Last 30 days',
            '90d' => 'Last 90 days',
            default => 'Last 7 days',
        };
    }

    private function normalizeFilters(): void
    {
        $this->status = in_array($this->status, WhatsAppReminderFilterData::STATUSES, true) ? $this->status : 'all';
        $this->template = in_array($this->template, WhatsAppReminderFilterData::TEMPLATES, true) ? $this->template : 'all';
        $this->source = in_array($this->source, WhatsAppReminderFilterData::SOURCES, true) ? $this->source : 'all';
        $this->therapist = ctype_digit($this->therapist) ? $this->therapist : '';
        $this->reason = $this->reason === 'all' || preg_match('/^[a-z0-9_]{1,40}$/', $this->reason) === 1 ? $this->reason : 'all';

        if (! in_array($this->period, [...array_keys(WhatsAppReminderAdminService::PERIODS), 'custom'], true)
            || ($this->period === 'custom' && ! $this->validCustomRange())) {
            $this->period = '7d';
            $this->appliedDateFrom = '';
            $this->appliedDateTo = '';
        }
    }

    private function validCustomRange(): bool
    {
        $valid = static fn (string $date): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && strtotime($date) !== false;

        return $this->appliedDateFrom === '' && $this->appliedDateTo === ''
            || ($valid($this->appliedDateFrom) && $valid($this->appliedDateTo) && $this->appliedDateFrom <= $this->appliedDateTo);
    }

    private function normalizePerPage(mixed $value): int
    {
        $candidate = filter_var($value, FILTER_VALIDATE_INT);
        $options = self::perPageOptions();

        return is_int($candidate) && in_array($candidate, $options, true)
            ? $candidate
            : (int) config('whatsapp_reminder_log.default_per_page', 50);
    }
}
