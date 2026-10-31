<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\RejectBookingRequestAction;
use App\Domains\Booking\Actions\ResetStrikesAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\Enums\BookingAcceptResolution;
use App\Domains\Booking\Enums\BookingRejectReason;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingPatientResolver;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Filament\Concerns\NotifiesWithFilament;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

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

    /** @var list<int> Changed only through toggleSelected(), selectAll() and clearSelection(). */
    #[Locked]
    public array $selected = [];

    // Reject dialog: one id, or the selection when $rejectIds has several.
    public bool $rejectOpen = false;

    /**
     * Set only by startReject() and startBulkReject(). Locked like $acceptId: the browser never names the
     * request a decision is about, and the Actions still check each id against the signed in therapist.
     *
     * @var list<int>
     */
    #[Locked]
    public array $rejectIds = [];

    public string $rejectReason = 'time_unavailable';

    public string $rejectText = '';

    // Accept dialog for rows that need a choice (phone owner, removed file). Nothing is picked for the
    // therapist (spec 11.1 step 4): the choice starts empty and Accept stays off until one is made.
    #[Locked]
    public ?int $acceptId = null;

    /** A choice `value` from the row's dialog, for example "create_new" or "book_file:12". */
    public string $acceptChoice = '';

    public string $acceptRelationship = '';

    public string $acceptRelationshipNote = '';

    public string $acceptName = '';

    /**
     * The waiting requests the last render saw, as their ids. The sheet polls (booking.sheet_poll_seconds)
     * and checks again as soon as its browser tab is shown; when a patient sends, cancels or lets a request
     * run out in between, the ids move and the calendar is told to fetch again, so the faded placeholder
     * appears (or goes) without a page reload. Ids, not the count: one request arriving while another runs
     * out keeps the count and still has to redraw. Null before the first render.
     */
    public ?string $knownIds = null;

    /** The rows could not be read on the last render: the sheet says so and offers Try again. */
    public bool $loadFailed = false;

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

    /** Try again after the rows failed to load: a render reads them again. Its own name, so the poll shows no spinner. */
    public function retryLoad(): void {}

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
            $this->notifyWarning(__('booking.sheet.notify_gone'));

            return;
        }

        if (! $row['needsChoice']) {
            $this->runAccept(new AcceptBookingRequestData($id));

            return;
        }

        $this->openAcceptDialog($id, $row);
    }

    public function confirmAccept(): void
    {
        if ($this->acceptId === null) {
            return;
        }

        $this->resetErrorBag();

        // "book_file:12" books file 12, every other value is a resolution on its own.
        [$value, $fileId] = array_pad(explode(':', $this->acceptChoice, 2), 2, null);
        $choice = BookingAcceptResolution::tryFrom((string) $value);

        if ($choice === null || $choice === BookingAcceptResolution::Auto) {
            $this->addError('acceptChoice', __('booking.accept.error_choose'));

            return;
        }

        $this->runAccept(new AcceptBookingRequestData(
            requestId: $this->acceptId,
            resolution: $choice,
            relationship: $this->acceptRelationship,
            fullName: trim($this->acceptName) !== '' ? trim($this->acceptName) : null,
            patientId: $fileId !== null && ctype_digit($fileId) ? (int) $fileId : null,
            relationshipNote: $this->acceptRelationshipNote,
        ));
    }

    /** Reject from inside the accept dialog: the third way on for a removed file (edge 35). */
    public function rejectFromAccept(): void
    {
        if ($this->acceptId === null) {
            return;
        }

        $id = $this->acceptId;
        $this->acceptId = null;
        $this->startReject($id);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function openAcceptDialog(int $id, array $row): void
    {
        $this->acceptId = $id;
        $this->acceptChoice = '';
        $this->acceptRelationship = '';
        $this->acceptRelationshipNote = '';
        $this->acceptName = (string) ($row['accept']['name'] ?? '');
    }

    private function runAccept(AcceptBookingRequestData $data): void
    {
        $this->resetErrorBag();

        $result = app(AcceptBookingRequestAction::class)->execute($data);

        if ($result->accepted()) {
            $this->acceptId = null;
            $this->selected = array_values(array_diff($this->selected, [$data->requestId]));
            $this->notifySuccess(__('booking.sheet.notify_accepted'));
            $this->refreshCalendar();

            return;
        }

        // The phone's owner changed since the row was drawn: open the dialog instead of a dead end.
        if ($this->acceptId === null && $result->status === AcceptBookingRequestResult::CHOICE_REQUIRED) {
            $row = $this->rowFor($data->requestId);

            if ($row !== null) {
                $this->openAcceptDialog($data->requestId, $row);
                $this->addError('accept', $result->message);

                return;
            }
        }

        // A choice the therapist can still make keeps the dialog open with the reason. A choice that is no
        // longer offered is cleared, so a fresh one has to be picked.
        if ($this->acceptId !== null && in_array($result->status, [AcceptBookingRequestResult::INVALID_INPUT, AcceptBookingRequestResult::CHOICE_REQUIRED], true)) {
            if ($result->status === AcceptBookingRequestResult::CHOICE_REQUIRED) {
                $this->acceptChoice = '';
            }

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
        // The ones that had run out expired instead (spec 9.3): said on their own, not as "already handled".
        $expired = count($result->expiredIds);
        $skipped = count($result->skippedIds) - $expired;

        $this->selected = array_values(array_diff($this->selected, $result->rejectedIds, $result->skippedIds));
        $this->rejectOpen = false;
        $this->rejectIds = [];

        if ($count > 0) {
            $this->notifySuccess(trans_choice('booking.sheet.notify_rejected', $count, ['count' => $count]));
        }

        if ($expired > 0) {
            $this->notifyWarning($expired === 1 ? __('booking.reject_result.expired_one') : __('booking.reject_result.expired_many', ['count' => $expired]));
        }

        if ($skipped > 0) {
            $this->notifyWarning(trans_choice('booking.sheet.notify_handled', $skipped, ['count' => $skipped]));
        }

        $this->refreshCalendar();
    }

    // ─── No-shows (spec 14.4) ────────────────────────────────────────────────

    public function resetStrikes(int $id): void
    {
        $request = $this->decidableRequest($id);

        if ($request === null) {
            return;
        }

        $removed = app(ResetStrikesAction::class)->execute(bookingRequestId: (int) $request->id);

        $removed > 0
            ? $this->notifySuccess(__('booking.sheet.notify_strikes_reset'))
            : $this->notifyWarning(__('booking.sheet.notify_no_strikes'));
    }

    private function decidableRequest(int $id): ?BookingRequest
    {
        $request = app(IBookingRequestRepository::class)->findById($id);

        if ($request === null || (int) $request->therapist_id !== (int) auth()->id()) {
            return null;
        }

        Gate::authorize('decide', $request);

        return $request;
    }

    public function closeDialogs(): void
    {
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
                // The rows are this therapist's already; the policy still has the last word.
                return $this->decidableRequest($id) !== null ? $row : null;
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
        $rows = [];
        $this->loadFailed = false;

        // A failed read (a dropped connection, a bad row) shows a message with Try again, not a broken page.
        try {
            $rows = $this->open ? $this->rows() : [];
            $ids = $this->open ? array_column($rows, 'id') : app(BookingRequestSheetService::class)->pendingIds((int) auth()->id());
            sort($ids);
            $known = implode(',', $ids);

            if ($this->knownIds !== null && $this->knownIds !== $known) {
                $this->refreshCalendar();
            }

            $this->knownIds = $known;
            $pendingCount = count($ids);
        } catch (Throwable $e) {
            report($e);
            $this->loadFailed = true;
            $pendingCount = 0;
        }

        $acceptRow = $this->acceptId !== null ? collect($rows)->firstWhere('id', $this->acceptId) : null;

        return view('filament.physio.livewire.booking-requests-sheet', [
            'rows' => $rows,
            'pendingCount' => $pendingCount,
            'pollSeconds' => max(10, (int) config('booking.sheet_poll_seconds')),
            'rejectReasons' => array_map(
                fn (BookingRejectReason $reason): array => ['value' => $reason->value, 'label' => __('booking.sheet.reject_reasons.'.$reason->value)],
                BookingRejectReason::cases(),
            ),
            'acceptRow' => $acceptRow,
            // The picked choice decides which fields show: a name for a new person, a relationship for a dependent.
            'acceptPicked' => $acceptRow !== null ? collect($acceptRow['accept']['choices'])->firstWhere('value', $this->acceptChoice) : null,
            'relationships' => array_map(
                fn (string $value): array => ['value' => $value, 'label' => __('booking.accept.relationships.'.str_replace(' ', '_', $value))],
                BookingPatientResolver::RELATIONSHIPS,
            ),
            'noteMax' => (int) config('booking.relationship_note_max_length'),
        ]);
    }
}
