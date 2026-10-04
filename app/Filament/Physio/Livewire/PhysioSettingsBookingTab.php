<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Domains\Booking\Actions\BlockPhoneAction;
use App\Domains\Booking\Actions\CreateBookingBlockAction;
use App\Domains\Booking\Actions\DeleteBookingBlockAction;
use App\Domains\Booking\Actions\MigrateBookingSlugToCodeAction;
use App\Domains\Booking\Actions\RejectBookingRequestAction;
use App\Domains\Booking\Actions\ResetBookingLinkAction;
use App\Domains\Booking\Actions\SaveLocationSettingsAction;
use App\Domains\Booking\Actions\SaveWorkingHoursAction;
use App\Domains\Booking\Actions\UnblockPhoneAction;
use App\Domains\Booking\Actions\UpdateBookingSettingsAction;
use App\Domains\Booking\DTO\CreateBookingBlockData;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\DTO\UpdateBookingSettingsData;
use App\Domains\Booking\Enums\BookingRejectReason;
use App\Domains\Booking\Interface\IBlocklistRepository;
use App\Domains\Booking\Interface\IBookingBlockRepository;
use App\Domains\Booking\Interface\ILocationSettingsRepository;
use App\Domains\Booking\Interface\IWorkingHoursRepository;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingBlockImpactService;
use App\Domains\Booking\Services\BookingPageStatusService;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Booking\Support\BookingLinkBuilder;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Concerns\InteractsWithPhysioSettingsSupport;
use App\Filament\Physio\Pages\Subscription;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Booking tab of Physio Settings (spec 5). Setup screen only: this component
 * reads and writes through the Booking Actions and never takes a therapist id
 * from the client.
 *
 * The settings, the offered locations and the weekly hours are edited in one form and saved
 * together by `saveChanges()`, which calls the three Actions in turn. Time off, blocked numbers
 * and the link keep their own buttons.
 */
final class PhysioSettingsBookingTab extends Component
{
    use InteractsWithPhysioSettingsSupport;

    /** Monday first, as the week is shown. Values match `booking_working_hours.weekday` (0 = Sunday). */
    public const array WEEKDAY_ORDER = [1, 2, 3, 4, 5, 6, 0];

    /** Dropdown choices. The saved value is added when it is not on the list (see `numericOptions`). */
    public const array NOTICE_HOURS = [0, 1, 2, 3, 6, 12, 24, 48, 72];

    public const array HORIZON_DAYS = [7, 14, 30, 60, 90];

    public const array RESPONSE_HOURS = [2, 6, 12, 24, 48, 72];

    public const array CANCEL_HOURS = [0, 2, 6, 12, 24, 48, 72];

    public const array BUFFER_MINUTES = [0, 5, 10, 15, 30, 45, 60];

    public const array SLOT_STEPS = [15, 30];

    /** First and last minute of the day a range can start or end on (the Action stores HH:MM, so no 24:00). */
    private const int LAST_MINUTE = 23 * 60 + 45;

    private const int STEP = SaveWorkingHoursAction::STEP_MINUTES;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var list<array{location_id: int, name: string, address: string, offered: bool, capacity: int|string}> */
    public array $locationRows = [];

    /** @var array<int, array<int, list<array{start: string, end: string}>>> */
    public array $hours = [];

    /**
     * What is stored now, in the shape the dirty check compares. Only drives the Save bar; the
     * Actions never read it.
     *
     * @var array{form: array<string, mixed>, locations: array<int, array{offered: bool, capacity: int|string}>, hours: array<int, array<int, list<array{start: string, end: string}>>>}
     */
    public array $saved = ['form' => [], 'locations' => [], 'hours' => []];

    /**
     * Parts of the last save that did not go through, shown in the Save bar.
     *
     * @var list<string>
     */
    public array $failedParts = [];

    /** @var array<string, mixed> */
    public array $blockForm = [];

    /** @var array{appointments: list<array<string, string>>, requests: list<array<string, string>>}|null */
    public ?array $blockPreview = null;

    public string $currentSlug = '';

    public bool $persistedEnabled = false;

    // Blocked numbers (spec 14.5)
    public string $blockedPhone = '';

    public string $blockedNote = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);
        abort_unless((bool) config('booking.enabled'), 404);

        $this->load();
        $this->resetBlockForm();
    }

    /**
     * Locations were added, renamed or removed on the Appointment tab. Rows the therapist is
     * editing keep their unsaved offered and capacity values.
     */
    #[On('physio-settings-locations-updated')]
    public function refreshLocations(): void
    {
        $kept = collect($this->locationRows)->keyBy('location_id');
        $fresh = $this->buildLocationRows();

        $this->locationRows = array_map(function (array $row) use ($kept): array {
            $mine = $kept->get($row['location_id']);

            return $mine === null ? $row : [...$row, 'offered' => $mine['offered'], 'capacity' => $mine['capacity']];
        }, $fresh);

        $this->saved['locations'] = $this->snapshotLocations($fresh);

        $ids = array_column($fresh, 'location_id');
        $this->hours = array_intersect_key($this->hours, array_flip($ids));
        $this->saved['hours'] = array_intersect_key($this->saved['hours'], array_flip($ids));

        foreach ($ids as $id) {
            if (! array_key_exists($id, $this->hours)) {
                $this->loadHours($id);
            }
        }
    }

    public function render(): View
    {
        $therapist = $this->therapist();
        $links = app(BookingLinkBuilder::class);

        return view('filament.physio.livewire.physio-settings-booking-tab', [
            'weekdayOrder' => self::WEEKDAY_ORDER,
            'dayNames' => array_map(fn (int $d): string => SaveWorkingHoursAction::dayName($d), range(0, 6)),
            'blocks' => $this->upcomingBlocks($therapist),
            'locationNames' => collect($this->locationRows)->pluck('name', 'location_id')->all(),
            'phoneMissing' => trim((string) $therapist->phone) === '',
            'linkUrl' => $links->url($this->currentSlug),
            'linkDisplay' => $links->display($this->currentSlug),
            'whatsAppUrl' => $links->whatsAppShareUrl($this->currentSlug),
            'today' => $this->today($therapist)->toDateString(),
            'practiceTimezone' => $this->timezoneName($therapist),
            'blocklist' => app(IBlocklistRepository::class)->listFor((int) $therapist->id),
            'dirty' => $this->isDirty(),
            'status' => $this->statusData(),
            'pageStatus' => $this->pageStatus(),
            'rangeProblems' => $this->rangeProblems(),
            'options' => $this->optionLists(),
        ]);
    }

    // ─── Save everything ─────────────────────────────────────────────────────

    /**
     * Saves the settings, the offered locations and the weekly hours in one go. Locations go first
     * and the settings last, because turning booking on checks the saved locations and hours.
     * A part that fails keeps its values in the form and is named in the Save bar; the parts that
     * went through are saved.
     */
    public function saveChanges(
        UpdateBookingSettingsAction $settingsAction,
        SaveLocationSettingsAction $locationsAction,
        SaveWorkingHoursAction $hoursAction,
        MigrateBookingSlugToCodeAction $migrateLink,
    ): void {
        $this->resetErrorBag();
        $this->failedParts = [];

        if (! $this->isDirty()) {
            return;
        }

        // An older link made of a name moves to a random code on the next save. The old one redirects.
        $settings = $migrateLink->execute(
            app(BookingSetupService::class)->bootstrap($this->therapist()),
            (int) $this->therapist()->id,
        );
        $this->currentSlug = (string) $settings->slug;

        if ($this->locationsChanged()) {
            $this->savePart('Locations', function () use ($locationsAction): void {
                $locationsAction->execute(array_map(fn (array $row): array => [
                    'location_id' => $row['location_id'] ?? null,
                    'offered' => (bool) ($row['offered'] ?? false),
                    'capacity' => $row['capacity'] ?? null,
                ], $this->locationRows));

                $this->loadLocationRows();
            });
        }

        foreach ($this->locationRows as $row) {
            $locationId = $row['location_id'];

            if (! $this->hoursChanged($locationId)) {
                continue;
            }

            $this->savePart('Weekly hours for '.$row['name'], function () use ($hoursAction, $locationId): void {
                if ($this->locationProblemCount($locationId) > 0) {
                    throw ValidationException::withMessages(['hours' => 'Fix the times marked in red, then save again.']);
                }

                $hoursAction->execute($locationId, $this->hours[$locationId] ?? []);
                $this->loadHours($locationId);
            }, "hours.{$locationId}");
        }

        if ($this->settingsChanged()) {
            $this->savePart('Settings', function () use ($settingsAction): void {
                try {
                    $settings = $settingsAction->execute($this->buildSettingsData());
                } catch (ValidationException $e) {
                    if (array_key_exists('enabled', $e->errors())) {
                        $this->form['enabled'] = $this->persistedEnabled;
                    }

                    throw $e;
                }

                $this->fillForm($settings);
            });
        }

        if ($this->failedParts === []) {
            Notification::make()->title('Booking settings saved')->success()->send();

            return;
        }

        Notification::make()
            ->title('Some changes were not saved')
            ->body('Not saved: '.implode(', ', $this->failedParts).'. Fix the messages shown and save again.')
            ->warning()
            ->send();
    }

    /** Puts everything back to what is stored. */
    public function discardChanges(): void
    {
        $this->resetErrorBag();
        $this->failedParts = [];

        $this->load();
    }

    // ─── Blocked numbers (spec 14.5) ─────────────────────────────────────────

    public function addBlockedNumber(BlockPhoneAction $action): void
    {
        $this->resetErrorBag();

        try {
            $action->execute($this->blockedPhone, $this->blockedNote);
        } catch (ValidationException $e) {
            $this->surface($e);

            return;
        }

        $this->blockedPhone = '';
        $this->blockedNote = '';

        Notification::make()->title('Number blocked from online booking')->success()->send();
    }

    public function removeBlockedNumber(int $entryId, UnblockPhoneAction $action): void
    {
        $action->execute($entryId);

        Notification::make()->title('Number unblocked')->success()->send();
    }

    // ─── Weekly hours (form only; saved by saveChanges) ──────────────────────

    /** Opens a closed day with 9:00 to 17:00, or closes an open day. */
    public function toggleDay(int $locationId, int $weekday): void
    {
        if (! $this->knowsLocation($locationId) || $weekday < 0 || $weekday > 6) {
            return;
        }

        $this->resetErrorBag("hours.{$locationId}.{$weekday}");

        $this->hours[$locationId][$weekday] = ($this->hours[$locationId][$weekday] ?? []) === []
            ? [['start' => '09:00', 'end' => '17:00']]
            : [];
    }

    /**
     * Adds the next free range after the last one on this day. Never adds a range that is empty
     * or ends before it starts.
     */
    public function addRange(int $locationId, int $weekday): void
    {
        if (! $this->knowsLocation($locationId) || $weekday < 0 || $weekday > 6) {
            return;
        }

        $errorKey = "hours.{$locationId}.{$weekday}";
        $this->resetErrorBag($errorKey);

        $day = array_values($this->hours[$locationId][$weekday] ?? []);
        $dayName = SaveWorkingHoursAction::dayName($weekday);

        if (count($day) >= SaveWorkingHoursAction::MAX_RANGES_PER_DAY) {
            $this->addError($errorKey, "{$dayName}: at most ".SaveWorkingHoursAction::MAX_RANGES_PER_DAY.' time ranges per day. Remove one or widen an existing range.');

            return;
        }

        $next = $this->nextFreeRange($day);

        if ($next === null) {
            $this->addError($errorKey, "{$dayName}: there is no time left after the last range. Shorten a range or remove one first.");

            return;
        }

        $this->hours[$locationId][$weekday][] = $next;
    }

    public function removeRange(int $locationId, int $weekday, int $index): void
    {
        if (! $this->knowsLocation($locationId)) {
            return;
        }

        unset($this->hours[$locationId][$weekday][$index]);
        $this->hours[$locationId][$weekday] = array_values($this->hours[$locationId][$weekday] ?? []);
    }

    /**
     * Gives every day the hours of Monday, or of the first open day when Monday is closed.
     * Only changes the form.
     */
    public function copyToAllDays(int $locationId): void
    {
        if (! $this->knowsLocation($locationId)) {
            return;
        }

        $source = null;

        foreach (self::WEEKDAY_ORDER as $weekday) {
            if (($this->hours[$locationId][$weekday] ?? []) !== []) {
                $source = array_values($this->hours[$locationId][$weekday]);

                break;
            }
        }

        if ($source === null) {
            return;
        }

        foreach (self::WEEKDAY_ORDER as $weekday) {
            $this->hours[$locationId][$weekday] = $source;
        }
    }

    /** Monday to Friday 9:00 to 17:00, Saturday and Sunday closed. Only changes the form. */
    public function applyWeekdayPreset(int $locationId): void
    {
        if (! $this->knowsLocation($locationId)) {
            return;
        }

        foreach (self::WEEKDAY_ORDER as $weekday) {
            $this->hours[$locationId][$weekday] = in_array($weekday, [1, 2, 3, 4, 5], true)
                ? [['start' => '09:00', 'end' => '17:00']]
                : [];
        }
    }

    // ─── Blocks ──────────────────────────────────────────────────────────────

    /**
     * First step of adding a block. When the block runs into appointments or
     * pending requests the therapist sees them first; otherwise it is saved.
     */
    public function submitBlock(BookingBlockImpactService $impact): void
    {
        $this->resetErrorBag();
        $this->blockPreview = null;

        try {
            $preview = $impact->preview($this->therapist(), $this->blockData());
        } catch (ValidationException $e) {
            $this->surface($e);

            return;
        }

        if ($preview['appointments'] === [] && $preview['requests'] === []) {
            $this->confirmBlock(app(CreateBookingBlockAction::class));

            return;
        }

        $this->blockPreview = $preview;
    }

    public function cancelBlockPreview(): void
    {
        $this->blockPreview = null;
    }

    /** Closing the Add time off window: forget what was typed. */
    public function cancelBlockForm(): void
    {
        $this->resetErrorBag();
        $this->blockPreview = null;
        $this->resetBlockForm();
    }

    /**
     * Saves the block after the warning, keeping the waiting requests as they are. Appointments
     * are never touched (spec 5.4.2, 5.4.3).
     */
    public function confirmBlock(CreateBookingBlockAction $action): void
    {
        $this->resetErrorBag();

        try {
            $action->execute($this->blockData());
        } catch (ValidationException $e) {
            $this->surface($e);

            return;
        }

        $this->blockPreview = null;
        $this->resetBlockForm();

        Notification::make()->title('Block added')->success()->send();
        $this->dispatch('bkset-block-saved');
    }

    /**
     * "Reject all with message" (spec 5.4.2): saves the block, then rejects the requests the
     * preview listed with one reason. A request answered meanwhile is skipped, never an error.
     */
    public function confirmBlockAndRejectRequests(CreateBookingBlockAction $action, RejectBookingRequestAction $reject): void
    {
        $this->resetErrorBag();

        $ids = array_map(fn (array $request): int => (int) $request['id'], (array) ($this->blockPreview['requests'] ?? []));

        try {
            $action->execute($this->blockData());
        } catch (ValidationException $e) {
            $this->surface($e);

            return;
        }

        $result = $ids !== []
            ? $reject->execute(new RejectBookingRequestData($ids, BookingRejectReason::TimeUnavailable->value))
            : null;

        $this->blockPreview = null;
        $this->resetBlockForm();

        Notification::make()
            ->title($result !== null && $result->rejectedIds !== [] ? 'Block added. '.count($result->rejectedIds).' waiting '.(count($result->rejectedIds) === 1 ? 'request was' : 'requests were').' rejected.' : 'Block added')
            ->success()
            ->send();
        $this->dispatch('appointments-updated');
        $this->dispatch('bkset-block-saved');
    }

    public function deleteBlock(int $blockId, DeleteBookingBlockAction $action): void
    {
        $this->resetErrorBag();

        try {
            $action->execute($blockId);
        } catch (ValidationException $e) {
            $this->surface($e);

            return;
        }

        Notification::make()->title('Block removed')->success()->send();
    }

    // ─── Link ────────────────────────────────────────────────────────────────

    public function resetLink(ResetBookingLinkAction $action): void
    {
        $this->resetErrorBag();

        try {
            $settings = $action->execute();
        } catch (ValidationException $e) {
            $this->surface($e);

            return;
        }

        $this->currentSlug = (string) $settings->slug;

        Notification::make()
            ->title('Link reset')
            ->body('Your old links no longer work. Share the new link with your patients.')
            ->success()
            ->send();
    }

    // ─── Loading ─────────────────────────────────────────────────────────────

    private function load(): void
    {
        $settings = app(BookingSetupService::class)->bootstrap($this->therapist());

        $this->fillForm($settings);
        $this->currentSlug = (string) $settings->slug;
        $this->loadLocationRows();

        foreach ($this->locationRows as $row) {
            $this->loadHours($row['location_id']);
        }

        $this->hours = array_intersect_key($this->hours, array_column($this->locationRows, null, 'location_id'));
        $this->saved['hours'] = array_intersect_key($this->saved['hours'], $this->hours);
    }

    private function fillForm(BookingSettings $settings): void
    {
        $this->persistedEnabled = (bool) $settings->enabled;
        $this->form = [
            'enabled' => (bool) $settings->enabled,
            'new_duration_min' => $settings->new_duration_min,
            'returning_duration_min' => $settings->returning_duration_min,
            'buffer_min' => $settings->buffer_min,
            'slot_step_min' => $settings->slot_step_min === null ? '' : (string) $settings->slot_step_min,
            'min_notice_hours' => $settings->min_notice_hours,
            'horizon_days' => $settings->horizon_days,
            'daily_cap' => $settings->daily_cap === null ? '' : $settings->daily_cap,
            'response_window_hours' => $settings->response_window_hours,
            'cancel_cutoff_hours' => $settings->cancel_cutoff_hours,
            'strike_limit' => $settings->strike_limit,
            'max_upcoming_per_phone' => $settings->max_upcoming_per_phone,
            'intake_enabled' => (bool) $settings->intake_enabled,
            'notify_email' => (bool) $settings->notify_email,
        ];
        $this->saved['form'] = $this->normalForm($this->form);
    }

    /**
     * @return list<array{location_id: int, name: string, address: string, offered: bool, capacity: int|string}>
     */
    private function buildLocationRows(): array
    {
        $therapist = $this->therapist();
        app(BookingSetupService::class)->bootstrap($therapist);

        $locations = app(ILocationSettingsRepository::class);
        $settings = $locations->settingsByLocation($therapist->id);

        return $locations->ownedLocations($therapist->id)
            ->map(fn ($location): array => [
                'location_id' => $location->id,
                'name' => (string) $location->name,
                'address' => (string) $location->address,
                'offered' => (bool) ($settings->get($location->id)?->offered ?? false),
                'capacity' => (int) ($settings->get($location->id)?->capacity ?? 1),
            ])
            ->values()
            ->all();
    }

    private function loadLocationRows(): void
    {
        $this->locationRows = $this->buildLocationRows();
        $this->saved['locations'] = $this->snapshotLocations($this->locationRows);
    }

    private function loadHours(int $locationId): void
    {
        $ranges = app(IWorkingHoursRepository::class)->rangesForLocation($this->therapist()->id, $locationId);

        $this->hours[$locationId] = $ranges;
        $this->saved['hours'][$locationId] = $this->normalHours($ranges);
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Domains\Booking\Models\BookingBlock>
     */
    private function upcomingBlocks(User $therapist)
    {
        return app(IBookingBlockRepository::class)->upcoming($therapist->id, $this->today($therapist)->toDateString());
    }

    // ─── Dirty check ─────────────────────────────────────────────────────────

    private function isDirty(): bool
    {
        return $this->settingsChanged() || $this->locationsChanged() || $this->anyHoursChanged();
    }

    private function settingsChanged(): bool
    {
        return ! $this->same($this->normalForm($this->form), $this->saved['form']);
    }

    private function locationsChanged(): bool
    {
        return ! $this->same($this->snapshotLocations($this->locationRows), $this->saved['locations']);
    }

    private function hoursChanged(int $locationId): bool
    {
        return ! $this->same(
            $this->normalHours($this->hours[$locationId] ?? []),
            $this->saved['hours'][$locationId] ?? [],
        );
    }

    private function anyHoursChanged(): bool
    {
        foreach ($this->locationRows as $row) {
            if ($this->hoursChanged($row['location_id'])) {
                return true;
            }
        }

        return false;
    }

    private function same(mixed $a, mixed $b): bool
    {
        return json_encode($a) === json_encode($b);
    }

    /**
     * @param  array<string, mixed>  $form
     * @return array<string, mixed>
     */
    private function normalForm(array $form): array
    {
        $number = fn (mixed $v): mixed => is_numeric($v) ? (int) $v : $v;
        $out = [];

        foreach ($form as $key => $value) {
            $out[$key] = match ($key) {
                'enabled', 'intake_enabled', 'notify_email' => (bool) $value,
                'slot_step_min' => (string) ($value ?? ''),
                'daily_cap' => $value === null || $value === '' ? '' : $number($value),
                default => $number($value),
            };
        }

        return $out;
    }

    /**
     * @param  list<array{location_id: int, offered: bool, capacity: int|string}>  $rows
     * @return array<int, array{offered: bool, capacity: int|string}>
     */
    private function snapshotLocations(array $rows): array
    {
        $out = [];

        foreach ($rows as $row) {
            $capacity = $row['capacity'] ?? '';
            $out[(int) ($row['location_id'] ?? 0)] = [
                'offered' => (bool) ($row['offered'] ?? false),
                'capacity' => is_numeric($capacity) ? (int) $capacity : (string) $capacity,
            ];
        }

        ksort($out);

        return $out;
    }

    /**
     * Blank rows (both times empty) and closed days are dropped, as the Action does.
     *
     * @param  array<int, mixed>  $ranges
     * @return array<int, list<array{start: string, end: string}>>
     */
    private function normalHours(array $ranges): array
    {
        $out = [];

        foreach ($ranges as $weekday => $day) {
            $clean = [];

            foreach ((array) $day as $range) {
                $start = substr(trim((string) ($range['start'] ?? '')), 0, 5);
                $end = substr(trim((string) ($range['end'] ?? '')), 0, 5);

                if ($start !== '' || $end !== '') {
                    $clean[] = ['start' => $start, 'end' => $end];
                }
            }

            usort($clean, fn (array $a, array $b): int => [$a['start'], $a['end']] <=> [$b['start'], $b['end']]);

            if ($clean !== []) {
                $out[(int) $weekday] = $clean;
            }
        }

        ksort($out);

        return $out;
    }

    // ─── Hours checks ────────────────────────────────────────────────────────

    /**
     * Problems with a single range, in words the therapist can act on. Null when it is fine.
     *
     * @param  list<array{start?: mixed, end?: mixed}>  $day
     */
    private function rangeProblem(array $day, int $index): ?string
    {
        $start = trim((string) ($day[$index]['start'] ?? ''));
        $end = trim((string) ($day[$index]['end'] ?? ''));

        if ($start === '' && $end === '') {
            return null;
        }

        $startMin = $this->minutes($start);
        $endMin = $this->minutes($end);

        if ($startMin === null || $endMin === null) {
            return 'Enter both times, in 15 minute steps. Or remove this range.';
        }

        if ($startMin >= $endMin) {
            return 'The end time must be after the start time. Change the end time, or remove this range.';
        }

        foreach ($day as $other => $range) {
            if ($other === $index) {
                continue;
            }

            $otherStart = $this->minutes(trim((string) ($range['start'] ?? '')));
            $otherEnd = $this->minutes(trim((string) ($range['end'] ?? '')));

            if ($otherStart !== null && $otherEnd !== null && $otherStart < $otherEnd
                && $startMin < $otherEnd && $otherStart < $endMin) {
                return 'This range overlaps another one. Change a time, or remove one of them.';
            }
        }

        return null;
    }

    /**
     * @return array<int, array<int, array<int, string>>> location id => weekday => range index => message
     */
    private function rangeProblems(): array
    {
        $out = [];

        foreach ($this->locationRows as $row) {
            foreach ($this->hours[$row['location_id']] ?? [] as $weekday => $day) {
                $day = array_values((array) $day);

                foreach (array_keys($day) as $index) {
                    $problem = $this->rangeProblem($day, $index);

                    if ($problem !== null) {
                        $out[$row['location_id']][(int) $weekday][$index] = $problem;
                    }
                }
            }
        }

        return $out;
    }

    private function locationProblemCount(int $locationId): int
    {
        $count = 0;

        foreach ($this->rangeProblems()[$locationId] ?? [] as $day) {
            $count += count($day);
        }

        return $count;
    }

    /** A location has hours when at least one range is filled in and none is broken. */
    private function locationHasValidHours(int $locationId): bool
    {
        $normal = $this->normalHours($this->hours[$locationId] ?? []);

        return $normal !== [] && $this->locationProblemCount($locationId) === 0;
    }

    /**
     * The range after the latest end on this day: an hour later when there is room for that,
     * two hours long, never past 23:45. Null when the day is already full.
     *
     * @param  list<array{start?: mixed, end?: mixed}>  $day
     * @return array{start: string, end: string}|null
     */
    private function nextFreeRange(array $day): ?array
    {
        $latestEnd = null;

        foreach ($day as $range) {
            $end = $this->minutes(trim((string) ($range['end'] ?? '')));

            if ($end !== null) {
                $latestEnd = max($latestEnd ?? 0, $end);
            }
        }

        if ($latestEnd === null) {
            return ['start' => '09:00', 'end' => '17:00'];
        }

        $start = $latestEnd + 60;

        if ($start + self::STEP > self::LAST_MINUTE) {
            $start = $latestEnd;
        }

        if ($start + self::STEP > self::LAST_MINUTE) {
            return null;
        }

        return ['start' => $this->format($start), 'end' => $this->format(min($start + 120, self::LAST_MINUTE))];
    }

    private function minutes(string $time): ?int
    {
        if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::00)?$/', $time, $m)) {
            return null;
        }

        $total = ((int) $m[1]) * 60 + (int) $m[2];

        return $total % self::STEP === 0 ? $total : null;
    }

    private function format(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    // ─── Status and options ──────────────────────────────────────────────────

    /**
     * What the status card shows: the three setup steps and whether the switch can be turned on.
     * Turning booking on needs every offered location to have hours (BookingSetupService).
     *
     * @return array{canEnable: bool, reason: string, steps: list<array{label: string, done: bool}>, offeredCount: int}
     */
    private function statusData(): array
    {
        $offered = array_values(array_filter($this->locationRows, fn (array $row): bool => (bool) $row['offered']));
        $withoutHours = array_values(array_filter($offered, fn (array $row): bool => ! $this->locationHasValidHours($row['location_id'])));

        $placesDone = $offered !== [];
        $hoursDone = $placesDone && $withoutHours === [];

        $reason = match (true) {
            $this->locationRows === [] => 'Add a location under the Appointment tab first.',
            ! $placesDone => 'Turn on "Offered online" for a location below first.',
            ! $hoursDone => 'Set hours for '.implode(', ', array_column($withoutHours, 'name')).' below first.',
            default => '',
        };

        return [
            'canEnable' => $hoursDone,
            'reason' => $reason,
            'offeredCount' => count($offered),
            'steps' => [
                ['label' => 'Choose where you see patients', 'done' => $placesDone],
                ['label' => 'Set your hours', 'done' => $hoursDone],
                ['label' => 'Turn on online booking', 'done' => (bool) ($this->form['enabled'] ?? false)],
            ],
        ];
    }

    /**
     * The "Your booking page" line: the real reason the public page is open or closed, in plain words.
     * Therapist only. Unsaved edits come first, because the page runs on what is saved.
     *
     * @return array{state: string, tone: string, text: string, linkLabel: ?string, linkUrl: ?string}
     */
    private function pageStatus(): array
    {
        $key = $this->isDirty()
            ? 'unsaved'
            : app(BookingPageStatusService::class)->statusFor($this->therapist());

        return match ($key) {
            BookingPageStatusService::LIVE => ['state' => $key, 'tone' => 'ok', 'text' => 'Live, patients can book.', 'linkLabel' => 'Open your page', 'linkUrl' => app(BookingLinkBuilder::class)->url($this->currentSlug)],
            BookingPageStatusService::SWITCHED_OFF => ['state' => $key, 'tone' => 'warn', 'text' => 'Off, turn on Accept online bookings.', 'linkLabel' => 'Go to the switch', 'linkUrl' => '#bkset-enabled'],
            BookingPageStatusService::SUBSCRIPTION_ENDED => ['state' => $key, 'tone' => 'bad', 'text' => 'Your subscription has ended.', 'linkLabel' => 'Renew your subscription', 'linkUrl' => Subscription::getUrl(panel: 'physio')],
            BookingPageStatusService::NO_LOCATION => ['state' => $key, 'tone' => 'warn', 'text' => 'No location is offered online.', 'linkLabel' => 'Choose a location', 'linkUrl' => '#bkset-where-and-when'],
            BookingPageStatusService::NO_HOURS => ['state' => $key, 'tone' => 'warn', 'text' => 'No hours set for any offered location.', 'linkLabel' => 'Set your hours', 'linkUrl' => '#bkset-where-and-when'],
            'unsaved' => ['state' => $key, 'tone' => 'warn', 'text' => 'Changes not saved yet.', 'linkLabel' => 'Save changes', 'linkUrl' => '#bkset-savebar'],
            default => ['state' => $key, 'tone' => 'warn', 'text' => 'Online booking is switched off for the whole site.', 'linkLabel' => null, 'linkUrl' => null],
        };
    }

    /**
     * Every dropdown on the tab. Each list also holds the value that is saved now, so opening the
     * tab and saving never changes a value the therapist did not touch.
     *
     * @return array<string, mixed>
     */
    private function optionLists(): array
    {
        $saved = $this->saved['form'];
        $f = $this->form;
        $hours = fn (int $n): string => $n === 1 ? '1 hour' : "{$n} hours";
        $minutes = fn (int $n): string => "{$n} minutes";

        $capacity = [];

        foreach ($this->locationRows as $row) {
            $capacity[$row['location_id']] = $this->numericOptions(
                range(1, 10),
                $this->saved['locations'][$row['location_id']]['capacity'] ?? null,
                $row['capacity'],
                fn (int $n): string => (string) $n,
            );
        }

        return [
            'new_duration_min' => $this->numericOptions(range(15, 180, 15), $saved['new_duration_min'] ?? null, $f['new_duration_min'] ?? null, $minutes),
            'returning_duration_min' => $this->numericOptions(range(15, 180, 15), $saved['returning_duration_min'] ?? null, $f['returning_duration_min'] ?? null, $minutes),
            'min_notice_hours' => $this->numericOptions(self::NOTICE_HOURS, $saved['min_notice_hours'] ?? null, $f['min_notice_hours'] ?? null, $hours),
            'horizon_days' => $this->numericOptions(self::HORIZON_DAYS, $saved['horizon_days'] ?? null, $f['horizon_days'] ?? null, fn (int $n): string => $n === 1 ? '1 day' : "{$n} days"),
            'response_window_hours' => $this->numericOptions(self::RESPONSE_HOURS, $saved['response_window_hours'] ?? null, $f['response_window_hours'] ?? null, $hours),
            'cancel_cutoff_hours' => $this->numericOptions(self::CANCEL_HOURS, $saved['cancel_cutoff_hours'] ?? null, $f['cancel_cutoff_hours'] ?? null, $hours),
            'buffer_min' => $this->numericOptions(self::BUFFER_MINUTES, $saved['buffer_min'] ?? null, $f['buffer_min'] ?? null, fn (int $n): string => $n === 0 ? 'None' : "{$n} minutes"),
            'slot_step_min' => $this->numericOptions(self::SLOT_STEPS, $saved['slot_step_min'] ?? null, $f['slot_step_min'] ?? null, $minutes, 'Automatic (every 30 minutes, 15 for short sessions)'),
            'daily_cap' => $this->numericOptions(range(1, 30), $saved['daily_cap'] ?? null, $f['daily_cap'] ?? null, fn (int $n): string => (string) $n, 'No limit'),
            'strike_limit' => $this->numericOptions(range(1, 5), $saved['strike_limit'] ?? null, $f['strike_limit'] ?? null, fn (int $n): string => (string) $n),
            'max_upcoming_per_phone' => $this->numericOptions(range(1, 5), $saved['max_upcoming_per_phone'] ?? null, $f['max_upcoming_per_phone'] ?? null, fn (int $n): string => (string) $n),
            'capacity' => $capacity,
        ];
    }

    /**
     * @param  list<int>  $base
     * @param  Closure(int): string  $label
     * @return list<array{value: string, label: string}>
     */
    private function numericOptions(array $base, mixed $saved, mixed $current, Closure $label, ?string $blankLabel = null): array
    {
        $values = $base;

        foreach ([$saved, $current] as $extra) {
            if (is_numeric($extra) && ! in_array((int) $extra, $values, true)) {
                $values[] = (int) $extra;
            }
        }

        sort($values);

        $options = array_map(fn (int $n): array => ['value' => (string) $n, 'label' => $label($n)], $values);

        return $blankLabel === null ? $options : [['value' => '', 'label' => $blankLabel], ...$options];
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    /**
     * Runs one part of the save. A validation error is shown where it belongs and the part is
     * listed as not saved; the other parts carry on.
     */
    private function savePart(string $name, Closure $run, ?string $scope = null): void
    {
        try {
            $run();
        } catch (ValidationException $e) {
            $this->failedParts[] = $name;
            $this->surface($e, $scope, notify: false);
        }
    }

    private function buildSettingsData(): UpdateBookingSettingsData
    {
        $f = $this->form;

        return new UpdateBookingSettingsData(
            enabled: (bool) ($f['enabled'] ?? false),
            newDurationMin: $this->int($f['new_duration_min'] ?? null),
            returningDurationMin: $this->int($f['returning_duration_min'] ?? null),
            bufferMin: $this->int($f['buffer_min'] ?? null),
            slotStepMin: $this->nullableInt($f['slot_step_min'] ?? null),
            minNoticeHours: $this->int($f['min_notice_hours'] ?? null),
            horizonDays: $this->int($f['horizon_days'] ?? null),
            dailyCap: $this->nullableInt($f['daily_cap'] ?? null),
            responseWindowHours: $this->int($f['response_window_hours'] ?? null),
            cancelCutoffHours: $this->int($f['cancel_cutoff_hours'] ?? null),
            strikeLimit: $this->int($f['strike_limit'] ?? null),
            maxUpcomingPerPhone: $this->int($f['max_upcoming_per_phone'] ?? null),
            intakeEnabled: (bool) ($f['intake_enabled'] ?? false),
            notifyEmail: (bool) ($f['notify_email'] ?? true),
        );
    }

    private function blockData(): CreateBookingBlockData
    {
        $b = $this->blockForm;
        $location = $b['location_id'] ?? 'all';

        return new CreateBookingBlockData(
            kind: (string) ($b['kind'] ?? ''),
            startDate: (string) ($b['start_date'] ?? ''),
            endDate: ($b['end_date'] ?? '') === '' ? null : (string) $b['end_date'],
            startTime: ($b['start_time'] ?? '') === '' ? null : (string) $b['start_time'],
            endTime: ($b['end_time'] ?? '') === '' ? null : (string) $b['end_time'],
            locationId: $location === 'all' || $location === '' ? null : $location,
            label: ($b['label'] ?? '') === '' ? null : (string) $b['label'],
        );
    }

    private function resetBlockForm(): void
    {
        $this->blockForm = [
            'kind' => CreateBookingBlockData::KIND_FULL_DAY,
            'start_date' => '',
            'end_date' => '',
            'start_time' => '',
            'end_time' => '',
            'location_id' => 'all',
            'label' => '',
        ];
    }

    private function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : 0;
    }

    private function knowsLocation(int $locationId): bool
    {
        return collect($this->locationRows)->contains(fn (array $row): bool => $row['location_id'] === $locationId);
    }

    private function surface(ValidationException $e, ?string $scope = null, bool $notify = true): void
    {
        foreach ($e->errors() as $key => $messages) {
            foreach ($messages as $message) {
                $this->addError($scope !== null && $key === 'hours' ? $scope : $key, $message);
            }
        }

        if ($notify) {
            $this->notifySettingsValidationFailure($e);
        }
    }

    private function therapist(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->isPhysioTherapist(), 403);

        return $user;
    }

    private function timezoneName(User $therapist): string
    {
        $tz = $therapist->therapistProfile?->timezone;

        return is_string($tz) && $tz !== '' ? $tz : (string) config('app.timezone');
    }

    private function today(User $therapist): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezoneName($therapist))->startOfDay();
    }
}
