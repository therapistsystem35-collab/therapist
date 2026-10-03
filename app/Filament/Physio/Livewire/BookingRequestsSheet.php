<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\BlockPhoneAction;
use App\Domains\Booking\Actions\RejectBookingRequestAction;
use App\Domains\Booking\Actions\ResetStrikesAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\Enums\BookingAcceptResolution;
use App\Domains\Booking\Enums\BookingRejectReason;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Filament\Concerns\NotifiesWithFilament;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * "Booking requests" on the Appointments page (spec 10). Its own Livewire component, so
 * accepting or rejecting never re-renders the calendar island: the calendar is told with the
 * `appointments-updated` event and refetches its own events.
 *
 * Holds only what the therapist is doing right now (open, selection, the open dialog). The
 * rows are read from BookingRequestSheetService on every render and conflicts are computed
 * live there. Every write goes through an Action that re-checks under the row lock, so a stale
 * row on screen can never accept or reject the wrong thing.
 */
final class BookingRequestsSheet extends Component
{
    use NotifiesWithFilament;

    public bool $open = false;

    /** @var list<int> */
    public array $selected = [];

    /** @var list<int> */
    public array $expanded = [];

    // Reject dialog: one id, or the selection when $rejectIds has several.
    public bool $rejectOpen = false;

    /** @var list<int> */
    public array $rejectIds = [];

    public string $rejectReason = 'time_unavailable';

    public string $rejectText = '';

    // Accept dialog for rows that need a choice (phone owner, deleted file).
    public ?int $acceptId = null;

    public string $acceptChoice = 'link_existing';

    public string $acceptRelationship = '';

    public string $acceptName = '';

    public function mount(): void
    {
        abort_unless((bool) config('booking.enabled'), 404);
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);
    }

    #[On('open-booking-requests')]
    public function openSheet(): void
    {
        $this->open = true;
    }

    public function closeSheet(): void
    {
        $this->open = false;
        $this->closeDialogs();
    }

    public function toggleSelected(int $id): void
    {
        $this->selected = in_array($id, $this->selected, true)
            ? array_values(array_diff($this->selected, [$id]))
            : [...$this->selected, $id];
    }

    public function toggleExpanded(int $id): void
    {
        $this->expanded = in_array($id, $this->expanded, true)
            ? array_values(array_diff($this->expanded, [$id]))
            : [...$this->expanded, $id];
    }

    public function selectAll(): void
    {
        $this->selected = array_map(fn (array $row): int => $row['id'], $this->rows());
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    // ─── Accept ──────────────────────────────────────────────────────────────

    public function startAccept(int $id): void
    {
        $row = $this->rowFor($id);

        if ($row === null) {
            $this->notifyWarning('That request is no longer waiting.');

            return;
        }

        if (! $row['needsChoice']) {
            $this->runAccept($id, BookingAcceptResolution::Auto, null, null);

            return;
        }

        $this->acceptId = $id;
        $this->acceptChoice = 'link_existing';
        $this->acceptRelationship = '';
        $this->acceptName = '';
    }

    public function confirmAccept(): void
    {
        if ($this->acceptId === null) {
            return;
        }

        $choice = BookingAcceptResolution::tryFrom($this->acceptChoice);

        if (! in_array($choice, [BookingAcceptResolution::LinkExisting, BookingAcceptResolution::CreateDependent], true)) {
            $this->addError('acceptChoice', 'Choose how to add this patient.');

            return;
        }

        $this->runAccept($this->acceptId, $choice, $this->acceptRelationship, $this->acceptName);
    }

    private function runAccept(int $id, BookingAcceptResolution $choice, ?string $relationship, ?string $name): void
    {
        $this->resetErrorBag();

        $result = app(AcceptBookingRequestAction::class)->execute(
            new AcceptBookingRequestData($id, $choice, $relationship, $name !== null && trim($name) !== '' ? trim($name) : null),
        );

        if ($result->accepted()) {
            $this->acceptId = null;
            $this->selected = array_values(array_diff($this->selected, [$id]));
            $this->notifySuccess('Appointment booked. It is in your calendar.');
            $this->refreshCalendar();

            return;
        }

        // A choice the therapist can still make keeps the dialog open with the reason.
        if ($this->acceptId !== null && in_array($result->status, [AcceptBookingRequestResult::INVALID_INPUT, AcceptBookingRequestResult::CHOICE_REQUIRED], true)) {
            $this->addError('accept', $result->message);

            return;
        }

        $this->acceptId = null;
        $this->notifyError($result->message);
        $this->refreshCalendar();
    }

    // ─── Reject ──────────────────────────────────────────────────────────────

    public function startReject(int $id): void
    {
        $this->rejectIds = [$id];
        $this->openRejectDialog();
    }

    public function startBulkReject(): void
    {
        if ($this->selected === []) {
            return;
        }

        $this->rejectIds = $this->selected;
        $this->openRejectDialog();
    }

    private function openRejectDialog(): void
    {
        $this->resetErrorBag();
        $this->rejectReason = BookingRejectReason::TimeUnavailable->value;
        $this->rejectText = '';
        $this->rejectOpen = true;
    }

    public function confirmReject(): void
    {
        $this->resetErrorBag();

        try {
            $result = app(RejectBookingRequestAction::class)->execute(
                new RejectBookingRequestData($this->rejectIds, $this->rejectReason, $this->rejectText),
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError($key, (string) $messages[0]);
            }

            return;
        }

        $count = count($result->rejectedIds);
        $skipped = count($result->skippedIds);

        $this->selected = array_values(array_diff($this->selected, $result->rejectedIds, $result->skippedIds));
        $this->rejectOpen = false;
        $this->rejectIds = [];

        if ($count > 0) {
            $this->notifySuccess($count === 1 ? 'Request rejected.' : $count.' requests rejected.');
        }

        if ($skipped > 0) {
            $this->notifyWarning($skipped === 1 ? 'One request was already handled.' : $skipped.' requests were already handled.');
        }

        $this->refreshCalendar();
    }

    // ─── No-shows and blocking (spec 14.4, 14.5) ─────────────────────────────

    public ?int $blockId = null;

    public string $blockNote = '';

    public function resetStrikes(int $id): void
    {
        $request = $this->decidableRequest($id);

        if ($request === null) {
            return;
        }

        $removed = app(ResetStrikesAction::class)->execute((string) $request->phone_hash);

        $removed > 0
            ? $this->notifySuccess('No-shows reset. This number can book online again.')
            : $this->notifyWarning('This number has no no-shows.');
    }

    public function startBlock(int $id): void
    {
        if ($this->decidableRequest($id) === null) {
            return;
        }

        $this->resetErrorBag();
        $this->blockId = $id;
        $this->blockNote = '';
    }

    public function confirmBlock(): void
    {
        $request = $this->blockId !== null ? $this->decidableRequest($this->blockId) : null;

        if ($request === null) {
            $this->blockId = null;

            return;
        }

        try {
            app(BlockPhoneAction::class)->executeForHash((string) $request->phone_hash, $this->blockNote);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError($key, (string) $messages[0]);
            }

            return;
        }

        $this->blockId = null;
        $this->notifySuccess('Number blocked from online booking. Reject this request if you do not want it.');
    }

    private function decidableRequest(int $id): ?BookingRequest
    {
        $request = BookingRequest::query()->find($id);

        if ($request === null || (int) $request->therapist_id !== (int) auth()->id()) {
            return null;
        }

        Gate::authorize('decide', $request);

        return $request;
    }

    public function closeDialogs(): void
    {
        $this->blockId = null;
        $this->rejectOpen = false;
        $this->rejectIds = [];
        $this->acceptId = null;
        $this->resetErrorBag();
    }

    // ─── Rendering ───────────────────────────────────────────────────────────

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        return app(BookingRequestSheetService::class)->rows((int) auth()->id());
    }

    /**
     * @return array<string, mixed>|null
     */
    private function rowFor(int $id): ?array
    {
        foreach ($this->rows() as $row) {
            if ($row['id'] === $id) {
                Gate::authorize('decide', BookingRequest::query()->findOrFail($id));

                return $row;
            }
        }

        return null;
    }

    private function refreshCalendar(): void
    {
        $this->dispatch('appointments-updated');
        $this->dispatch('appointment-saved');
    }

    public function render(): View
    {
        $rows = $this->open ? $this->rows() : [];

        return view('filament.physio.livewire.booking-requests-sheet', [
            'rows' => $rows,
            'pendingCount' => $this->open ? count($rows) : app(BookingRequestSheetService::class)->pendingCount((int) auth()->id()),
            'rejectReasons' => BookingRejectReason::cases(),
            'acceptRow' => $this->acceptId !== null ? collect($rows)->firstWhere('id', $this->acceptId) : null,
        ]);
    }
}
