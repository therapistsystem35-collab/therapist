<?php

declare(strict_types=1);

namespace App\Filament\Admin\Concerns;

use App\Domains\Patients\Support\AdminPatientSearchRateLimiter;
use Filament\Notifications\Notification;
use Livewire\Attributes\Locked;

/**
 * Admin Add Patient modal search state machine (idle / results / notfound).
 */
trait ManagesAdminPatientSearch
{
    #[Locked]
    public int $addTherapistProfileId = 0;

    #[Locked]
    public int $addExistingUserId = 0;

    /** @var list<array<string, mixed>> */
    public array $searchResults = [];

    public string $searchState = 'idle';

    public bool $addExistingSelected = false;

    public function searchPatient(): void
    {
        if (! $this->guardPatientSearchRateLimit()) {
            return;
        }

        $this->normalizeAddFormPhonesForValidation();

        $this->validate([
            'addForm_phone' => ['nullable', 'string', 'min:4'],
            'addForm_firstName' => ['nullable', 'string', 'max:100'],
            'addForm_lastName' => ['nullable', 'string', 'max:100'],
            'addForm_isClinicPatient' => ['boolean'],
            'addForm_isPrivatePatient' => ['boolean'],
        ], [
            'addForm_phone.min' => 'Enter at least 4 digits of phone number to search.',
        ]);

        $criteria = [
            'phone' => $this->addForm_phone,
            'firstName' => $this->addForm_firstName,
            'lastName' => $this->addForm_lastName,
            'dob' => $this->addForm_dob,
            'email' => $this->addForm_email,
        ];

        if (! $this->service->hasSufficientSearchCriteria($criteria)) {
            $this->addError(
                'addForm_phone',
                $this->service->insufficientSearchCriteriaMessage(),
            );

            return;
        }

        if (! $this->assertAddFormPracticeSettingSelected()) {
            return;
        }

        $result = $this->service->searchUsersForCreate($criteria);

        $this->searchState = $result['state'];
        $this->searchResults = $result['results'];
        $this->addExistingSelected = false;
        $this->addExistingUserId = 0;
    }

    public function selectExistingUser(int $userId): void
    {
        $match = collect($this->searchResults)->firstWhere('user_id', $userId);

        if ($match === null) {
            return;
        }

        $this->addExistingUserId = $userId;
        $this->addExistingSelected = true;
        $this->addForm_firstName = (string) ($match['first_name'] ?? '');
        $this->addForm_lastName = (string) ($match['last_name'] ?? '');
        $this->addForm_middleName = (string) ($match['middle_name'] ?? '');
        $this->addForm_phone = (string) ($match['phone'] ?? '');
        $this->addForm_dob = (string) ($match['dob_raw'] ?? '');
        $this->addForm_gender = (string) ($match['gender'] ?? '');
        $this->addForm_email = (string) ($match['email'] ?? '');
    }

    public function forceCreateState(): void
    {
        $this->searchState = 'notfound';
        $this->searchResults = [];
        $this->addExistingSelected = false;
        $this->addExistingUserId = 0;
    }

    public function resetSearchState(): void
    {
        $this->searchState = 'idle';
        $this->searchResults = [];
        $this->addExistingUserId = 0;
        $this->addExistingSelected = false;
    }

    public function selectAddTherapist(int $profileId, string $name): void
    {
        $this->addTherapistProfileId = $profileId;
        $this->addTherapistSearch = $name;
    }

    private function guardPatientSearchRateLimit(): bool
    {
        if (AdminPatientSearchRateLimiter::attempt()) {
            return true;
        }

        Notification::make()
            ->title('Too many searches')
            ->body('Please wait a moment before searching again.')
            ->warning()
            ->duration(5000)
            ->send();

        return false;
    }
}
