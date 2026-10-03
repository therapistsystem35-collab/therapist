<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Domains\Booking\Actions\BlockPhoneAction;
use App\Domains\Booking\Actions\ChangeBookingSlugAction;
use App\Domains\Booking\Actions\CreateBookingBlockAction;
use App\Domains\Booking\Actions\DeleteBookingBlockAction;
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
use App\Domains\Booking\Interface\IBookingSettingsRepository;
use App\Domains\Booking\Interface\ILocationSettingsRepository;
use App\Domains\Booking\Interface\IWorkingHoursRepository;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingBlockImpactService;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Booking\Support\BookingLinkBuilder;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Concerns\InteractsWithPhysioSettingsSupport;
use Carbon\CarbonImmutable;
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
 */
final class PhysioSettingsBookingTab extends Component
{
    use InteractsWithPhysioSettingsSupport;

    /** Monday first, as the week is shown. Values match `booking_working_hours.weekday` (0 = Sunday). */
    public const array WEEKDAY_ORDER = [1, 2, 3, 4, 5, 6, 0];

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var list<array{location_id: int, name: string, address: string, offered: bool, capacity: int|string}> */
    public array $locationRows = [];

    /** @var array<int, array<int, list<array{start: string, end: string}>>> */
    public array $hours = [];

    /** @var array<string, mixed> */
    public array $blockForm = [];

    /** @var array{appointments: list<array<string, string>>, requests: list<array<string, string>>}|null */
    public ?array $blockPreview = null;

    public string $slugInput = '';

    public bool $slugEditing = false;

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

    #[On('physio-settings-locations-updated')]
    public function refreshLocations(): void
    {
        $this->loadLocations();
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
        ]);
    }

    // ─── General ─────────────────────────────────────────────────────────────

    public function saveGeneral(UpdateBookingSettingsAction $action): void
    {
        $this->resetErrorBag();

        try {
            $settings = $action->execute($this->buildSettingsData());
        } catch (ValidationException $e) {
            $this->form['enabled'] = $this->persistedEnabled;
            $this->surface($e);

            return;
        }

        $this->fillForm($settings);

        Notification::make()->title('Booking settings saved')->success()->send();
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

    // ─── Notifications (spec 5.5) ────────────────────────────────────────────

    /**
     * Saves only the booking email toggle. Everything else is sent as it is
     * stored, so unsaved edits in the General card are not saved by accident.
     */
    public function saveNotifications(UpdateBookingSettingsAction $action): void
    {
        $this->resetErrorBag();

        $stored = app(IBookingSettingsRepository::class)->findForTherapist($this->therapist()->id);

        if ($stored === null) {
            $stored = app(BookingSetupService::class)->bootstrap($this->therapist());
        }

        try {
            $settings = $action->execute(
                UpdateBookingSettingsData::fromSettings($stored, (bool) ($this->form['notify_email'] ?? true)),
            );
        } catch (ValidationException $e) {
            $this->form['notify_email'] = (bool) $stored->notify_email;
            $this->surface($e);

            return;
        }

        $this->form['notify_email'] = (bool) $settings->notify_email;

        Notification::make()->title('Notification setting saved')->success()->send();
    }

    // ─── Locations ───────────────────────────────────────────────────────────

    public function saveLocations(SaveLocationSettingsAction $action): void
    {
        $this->resetErrorBag();

        $rows = array_map(fn (array $row): array => [
            'location_id' => $row['location_id'] ?? null,
            'offered' => (bool) ($row['offered'] ?? false),
            'capacity' => $row['capacity'] ?? null,
        ], $this->locationRows);

        try {
            $action->execute($rows);
        } catch (ValidationException $e) {
            $this->surface($e);

            return;
        }

        $this->loadLocations();

        Notification::make()->title('Locations saved')->success()->send();
    }

    // ─── Weekly hours ────────────────────────────────────────────────────────

    public function addRange(int $locationId, int $weekday): void
    {
        if (! $this->knowsLocation($locationId) || $weekday < 0 || $weekday > 6) {
            return;
        }

        $day = $this->hours[$locationId][$weekday] ?? [];

        if (count($day) >= SaveWorkingHoursAction::MAX_RANGES_PER_DAY) {
            return;
        }

        $last = $day === [] ? null : end($day);
        $this->hours[$locationId][$weekday][] = $last === null
            ? ['start' => '09:00', 'end' => '13:00']
            : ['start' => $last['end'], 'end' => $last['end']];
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
     * Fills Tuesday to Saturday from Monday. Only changes the form; nothing is
     * stored until the therapist saves.
     */
    public function copyMondayToWeekdays(int $locationId): void
    {
        if (! $this->knowsLocation($locationId)) {
            return;
        }

        $monday = array_values($this->hours[$locationId][1] ?? []);

        foreach ([2, 3, 4, 5, 6] as $weekday) {
            $this->hours[$locationId][$weekday] = $monday;
        }
    }

    public function saveHours(int $locationId, SaveWorkingHoursAction $action): void
    {
        $this->resetErrorBag();

        try {
            $action->execute($locationId, $this->hours[$locationId] ?? []);
        } catch (ValidationException $e) {
            $this->surface($e, "hours.{$locationId}");

            return;
        }

        $this->loadHours();

        Notification::make()->title('Weekly hours saved')->success()->send();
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

    public function startSlugEdit(): void
    {
        $this->slugEditing = true;
        $this->slugInput = $this->currentSlug;
    }

    public function cancelSlugEdit(): void
    {
        $this->slugEditing = false;
        $this->slugInput = '';
        $this->resetErrorBag('slug');
    }

    public function changeSlug(ChangeBookingSlugAction $action): void
    {
        $this->resetErrorBag();

        try {
            $settings = $action->execute($this->slugInput);
        } catch (ValidationException $e) {
            $this->surface($e);

            return;
        }

        $this->currentSlug = (string) $settings->slug;
        $this->slugEditing = false;
        $this->slugInput = '';

        Notification::make()
            ->title('Link changed')
            ->body('Your old link now forwards to the new one.')
            ->success()
            ->send();
    }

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
        $this->slugEditing = false;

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
        $this->loadLocations();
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
    }

    private function loadLocations(): void
    {
        $therapist = $this->therapist();
        app(BookingSetupService::class)->bootstrap($therapist);

        $locations = app(ILocationSettingsRepository::class);
        $settings = $locations->settingsByLocation($therapist->id);

        $this->locationRows = $locations->ownedLocations($therapist->id)
            ->map(fn ($location): array => [
                'location_id' => $location->id,
                'name' => (string) $location->name,
                'address' => (string) $location->address,
                'offered' => (bool) ($settings->get($location->id)?->offered ?? false),
                'capacity' => (int) ($settings->get($location->id)?->capacity ?? 1),
            ])
            ->values()
            ->all();

        $this->loadHours();
    }

    private function loadHours(): void
    {
        $therapistId = $this->therapist()->id;
        $repo = app(IWorkingHoursRepository::class);

        $this->hours = [];

        foreach ($this->locationRows as $row) {
            $this->hours[$row['location_id']] = $repo->rangesForLocation($therapistId, $row['location_id']);
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Domains\Booking\Models\BookingBlock>
     */
    private function upcomingBlocks(User $therapist)
    {
        return app(IBookingBlockRepository::class)->upcoming($therapist->id, $this->today($therapist)->toDateString());
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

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

    private function surface(ValidationException $e, ?string $scope = null): void
    {
        foreach ($e->errors() as $key => $messages) {
            foreach ($messages as $message) {
                $this->addError($scope !== null && $key === 'hours' ? $scope : $key, $message);
            }
        }

        $this->notifySettingsValidationFailure($e);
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
