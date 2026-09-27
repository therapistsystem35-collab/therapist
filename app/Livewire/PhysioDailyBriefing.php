<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Services\TherapistSubscriptionPopupService;
use App\Domains\Therapists\Actions\GetDailyBriefingAction;
use App\Domains\Therapists\DTO\DailyBriefingData;
use App\Domains\Therapists\Services\DailyBriefingSeenStore;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Analysis;
use App\Filament\Physio\Pages\Appointments;
use App\Filament\Physio\Pages\Finance\IncomeStatement;
use App\Filament\Physio\Pages\Notifications;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

final class PhysioDailyBriefing extends Component
{
    public bool $open = false;

    public bool $pendingAutoOpen = false;

    public bool $deferOpen = false;

    public bool $loaded = false;

    public string $greeting = '';

    public string $dateLabel = '';

    public int $todayAppointmentCount = 0;

    /** @var list<array{timeLabel: string, patientName: string, typeLabel: string, status: string}> */
    public array $todayAppointments = [];

    /** @var list<array{patientName: string, caseTitle: string, daysSinceLastSession: int|null, caseUrl: string|null}> */
    public array $followUps = [];

    public int $followUpTotal = 0;

    public int $openCaseCount = 0;

    public int $unreadNotificationCount = 0;

    public int $upcomingWeekCount = 0;

    public int $missedWeekCount = 0;

    public string $insightMessage = '';

    public string $monthRevenueFormatted = '';

    public string $monthExpensesFormatted = '';

    public string $monthNetFormatted = '';

    public string $appointmentsUrl = '';

    public string $patientsUrl = '';

    public string $notificationsUrl = '';

    public string $analysisUrl = '';

    public string $incomeStatementUrl = '';

    public function mount(
        DailyBriefingSeenStore $seenStore,
        TherapistSubscriptionPopupService $popupService,
        GetDailyBriefingAction $action,
    ): void {
        $user = Auth::user();

        if (! $user instanceof User || ! $user->isPhysioTherapist()) {
            return;
        }

        $this->appointmentsUrl = Appointments::getUrl(panel: 'physio');
        $this->patientsUrl = PatientsList::getUrl(panel: 'physio');
        $this->notificationsUrl = Notifications::getUrl(panel: 'physio');
        $this->analysisUrl = Analysis::getUrl(panel: 'physio');
        $this->incomeStatementUrl = IncomeStatement::getUrl(panel: 'physio');

        if ($seenStore->hasSeenToday((int) $user->id)) {
            return;
        }

        if ($this->higherPriorityPopupPending($user, $popupService)) {
            $this->deferOpen = true;

            return;
        }

        // Prefetch so auto-open only toggles visibility (no heavy Livewire morph mid-slide).
        $this->loadBriefing($action, $user);
        $this->pendingAutoOpen = true;
    }

    #[On('open-daily-briefing')]
    public function openFromHeader(
        GetDailyBriefingAction $action,
        DailyBriefingSeenStore $seenStore,
    ): void {
        $this->openBriefing($action, $seenStore);
    }

    #[On('referral-gift-popup-dismissed')]
    public function onReferralGiftDismissed(
        TherapistSubscriptionPopupService $popupService,
        GetDailyBriefingAction $action,
        DailyBriefingSeenStore $seenStore,
    ): void {
        $this->tryAutoOpenAfterHigherPriority($popupService, $action, $seenStore);
    }

    #[On('expiry-notice-popup-dismissed')]
    public function onExpiryNoticeDismissed(
        TherapistSubscriptionPopupService $popupService,
        GetDailyBriefingAction $action,
        DailyBriefingSeenStore $seenStore,
    ): void {
        $this->tryAutoOpenAfterHigherPriority($popupService, $action, $seenStore);
    }

    /**
     * Called from the client after confirming desktop viewport (and no blocking overlays).
     */
    public function openBriefing(
        GetDailyBriefingAction $action,
        DailyBriefingSeenStore $seenStore,
    ): void {
        $user = Auth::user();

        if (! $user instanceof User || ! $user->isPhysioTherapist()) {
            $this->pendingAutoOpen = false;
            $this->deferOpen = false;

            return;
        }

        $this->loadBriefing($action, $user);
        $seenStore->markSeenToday((int) $user->id);
        $this->open = true;
        $this->pendingAutoOpen = false;
        $this->deferOpen = false;
    }

    public function close(): void
    {
        $this->open = false;
    }

    public function render(): View
    {
        return view('livewire.physio-daily-briefing');
    }

    private function tryAutoOpenAfterHigherPriority(
        TherapistSubscriptionPopupService $popupService,
        GetDailyBriefingAction $action,
        DailyBriefingSeenStore $seenStore,
    ): void {
        if (! $this->deferOpen && ! $this->pendingAutoOpen) {
            return;
        }

        $user = Auth::user();

        if (! $user instanceof User || ! $user->isPhysioTherapist()) {
            $this->deferOpen = false;
            $this->pendingAutoOpen = false;

            return;
        }

        if ($seenStore->hasSeenToday((int) $user->id)) {
            $this->deferOpen = false;
            $this->pendingAutoOpen = false;

            return;
        }

        if ($this->higherPriorityPopupPending($user, $popupService)) {
            $this->deferOpen = true;
            $this->pendingAutoOpen = false;

            return;
        }

        // Prefetch then hand off to client desktop gate via pendingAutoOpen.
        $this->loadBriefing($action, $user);
        $this->deferOpen = false;
        $this->pendingAutoOpen = true;
    }

    private function higherPriorityPopupPending(
        User $user,
        TherapistSubscriptionPopupService $popupService,
    ): bool {
        if ($popupService->shouldShowReferralGift($user)) {
            return true;
        }

        return $popupService->resolveExpiryNotice($user) !== null;
    }

    private function loadBriefing(GetDailyBriefingAction $action, User $user): void
    {
        if ($this->loaded) {
            return;
        }

        $data = $action->execute($user->loadMissing('therapistProfile'));
        $this->applyData($data);
        $this->loaded = true;
    }

    private function applyData(DailyBriefingData $data): void
    {
        $this->greeting = $data->greeting;
        $this->dateLabel = $data->dateLabel;
        $this->todayAppointmentCount = $data->todayAppointmentCount;
        $this->todayAppointments = array_map(
            static fn ($row): array => [
                'timeLabel' => $row->timeLabel,
                'patientName' => $row->patientName,
                'typeLabel' => $row->typeLabel,
                'status' => $row->status,
            ],
            $data->todayAppointments,
        );
        $this->followUps = array_map(
            static fn ($row): array => [
                'patientName' => $row->patientName,
                'caseTitle' => $row->caseTitle,
                'daysSinceLastSession' => $row->daysSinceLastSession,
                'caseUrl' => $row->patientId > 0 && $row->caseId > 0
                    ? PatientCaseDetail::getUrl([
                        'patient_id' => EncryptedId::encode($row->patientId),
                        'case_id' => EncryptedId::encode($row->caseId),
                    ], panel: 'physio')
                    : null,
            ],
            $data->followUps,
        );
        $this->followUpTotal = $data->followUpTotal;
        $this->openCaseCount = $data->openCaseCount;
        $this->unreadNotificationCount = $data->unreadNotificationCount;
        $this->upcomingWeekCount = $data->upcomingWeekCount;
        $this->missedWeekCount = $data->missedWeekCount;
        $this->insightMessage = $data->insightMessage;
        $this->monthRevenueFormatted = $data->monthRevenueFormatted;
        $this->monthExpensesFormatted = $data->monthExpensesFormatted;
        $this->monthNetFormatted = $data->monthNetFormatted;
    }
}
