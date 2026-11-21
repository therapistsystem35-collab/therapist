<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Services\WhatsAppReminderAdminService;
use App\Domains\Automation\DTO\WhatsAppMessageFilterData;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Services\WhatsAppMessageAdminService;
use App\Filament\Concerns\ValidatesCustomDateRangeApply;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Throwable;
use UnitEnum;

/**
 * Every WhatsApp message sent through Meta, of every type, from outbound_messages: who it was
 * from and to, and when Meta accepted, delivered, or failed it. A reminder also shows the exact
 * text and its timeline from the reminder log. Filters live in the URL, so a view can be shared or
 * reloaded. The detail view loads one message at a time through loadDetails().
 */
final class WhatsAppMessages extends Page
{
    use ValidatesCustomDateRangeApply;
    use WithPagination;

    public const string PAGE_NAME = 'messagesPage';

    public const array STATUS_OPTIONS = [
        'all' => 'All',
        'queued' => 'Queued',
        'sent' => 'Sent',
        'delivered' => 'Delivered',
        'read' => 'Read',
        'not_sent' => 'Not sent',
        'failed' => 'Failed after sending',
        'problems' => 'Not sent or failed',
    ];

    public const array TYPE_OPTIONS = [
        'all' => 'All types',
        'reminder' => 'Appointment reminder',
        'activation' => 'Activation link',
        'login_ready' => 'Login ready',
        'otp' => 'Verification code',
        'account_locked' => 'Account locked',
        'subscription_expiry' => 'Subscription expiry',
        'booking_confirmed' => 'Booking confirmed',
        'auto_reply' => 'Auto reply',
        'other' => 'Other',
    ];

    public const array SOURCE_OPTIONS = ['all' => 'All', 'live' => 'Live', 'backfill' => 'Recorded from older records'];

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'WhatsApp Messages';

    protected static ?string $title = 'WhatsApp Messages';

    // System Activity is 33; this sorts right after it, before Notifications (34).
    protected static ?int $navigationSort = 33;

    protected static ?string $slug = 'whatsapp-messages';

    protected string $view = 'filament.admin.pages.whatsapp-messages';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $status = 'all';

    #[Url(except: '')]
    public string $therapist = '';

    #[Url(as: 'type', except: 'all')]
    public string $messageType = 'all';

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

    private WhatsAppMessageAdminService $messages;

    public function boot(WhatsAppMessageAdminService $messages): void
    {
        $this->messages = $messages;
    }

    public function mount(): void
    {
        $this->authorize('viewAny', OutboundMessage::class);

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
        if (in_array($property, ['search', 'status', 'therapist', 'messageType', 'reason', 'source', 'perPage'], true)) {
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

        if (! array_key_exists($period, WhatsAppMessageAdminService::PERIODS)) {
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
            'messageType' => $this->messageType = 'all',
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
        $this->messageType = 'all';
        $this->reason = 'all';
        $this->source = 'all';
        $this->resetPage(self::PAGE_NAME);
    }

    public function goToMessagesPage(int $page): void
    {
        $this->setPage(max(1, $page), self::PAGE_NAME);
        $this->dispatch('whatsapp-messages-scroll-top');
    }

    /**
     * One message for the detail view, decrypted on request and only for an admin. Never sends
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

        $message = OutboundMessage::query()->find($id);

        if ($message === null) {
            return null;
        }

        $this->authorize('view', $message);

        $details = $this->messages->details($id);

        if ($details === null) {
            return null;
        }

        $reminderId = $details['reminder_id'];
        unset($details['reminder_id']);
        $reminder = $reminderId !== null ? app(WhatsAppReminderAdminService::class)->details($reminderId) : null;

        return $reminder !== null ? WhatsAppMessageAdminService::withReminder($details, $reminder) : $details;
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

        if ($this->messageType !== 'all') {
            $chips[] = ['key' => 'messageType', 'label' => 'Type: '.self::TYPE_OPTIONS[$this->messageType]];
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
        return $this->messages->therapistOptions();
    }

    /**
     * @return array<string, string>
     */
    public function getErrorReasonOptionsProperty(): array
    {
        return $this->messages->errorReasonOptions();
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
        $rows = $this->messages->paginate($filters, $page, $this->normalizePerPage($this->perPage));

        if ($rows->isEmpty() && $rows->total() > 0 && $page > 1) {
            $this->resetPage(self::PAGE_NAME);
            $rows = $this->messages->paginate($filters, 1, $this->normalizePerPage($this->perPage));
        }

        return [
            'rows' => $rows,
            'summary' => $this->messages->summary($filters),
            'periodLabel' => $this->periodLabel($filters),
        ];
    }

    private function filters(): WhatsAppMessageFilterData
    {
        [$from, $to] = $this->messages->periodRange($this->period, $this->appliedDateFrom, $this->appliedDateTo);

        return new WhatsAppMessageFilterData(
            from: $from,
            to: $to,
            search: $this->search,
            status: $this->status,
            therapistId: $this->therapist !== '' ? (int) $this->therapist : null,
            type: $this->messageType,
            errorReason: $this->reason,
            source: $this->source,
        );
    }

    private function periodLabel(WhatsAppMessageFilterData $filters): string
    {
        if ($this->period === 'custom' && $this->appliedDateFrom !== '' && $filters->from !== null) {
            return $filters->from->format('M j, Y').' to '.$filters->to->format('M j, Y');
        }

        if ($this->period === 'all') {
            $first = $this->messages->firstMessageAt();

            return $first !== null ? 'All time, since '.$first->format('M j, Y') : 'All time';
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
        $this->status = in_array($this->status, WhatsAppMessageFilterData::STATUSES, true) ? $this->status : 'all';
        $this->messageType = array_key_exists($this->messageType, self::TYPE_OPTIONS) ? $this->messageType : 'all';
        $this->source = in_array($this->source, WhatsAppMessageFilterData::SOURCES, true) ? $this->source : 'all';
        $this->therapist = ctype_digit($this->therapist) ? $this->therapist : '';
        $this->reason = $this->reason === 'all' || preg_match('/^[a-z0-9_]{1,40}$/', $this->reason) === 1 ? $this->reason : 'all';

        if (! in_array($this->period, [...array_keys(WhatsAppMessageAdminService::PERIODS), 'custom'], true)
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
