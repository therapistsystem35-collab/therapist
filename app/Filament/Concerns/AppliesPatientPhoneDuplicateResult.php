<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Domains\Patients\Actions\Patient\CheckPatientPhoneDuplicateAction;
use App\Domains\Patients\DTO\Patient\CheckPatientPhoneDuplicateData;
use App\Domains\Patients\DTO\Patient\PatientPhoneDuplicateResult;
use App\Domains\Patients\Enums\PatientPhoneDuplicateAudience;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use Illuminate\Support\Facades\Cache;

/**
 * Applies {@see CheckPatientPhoneDuplicateAction} results onto Livewire
 * add-patient modal state. No Eloquent here — domain Action owns queries.
 *
 * Host must expose `$searchState` and `$searchResults` when the Action
 * requests a search-state reset.
 */
trait AppliesPatientPhoneDuplicateResult
{
    /**
     * @return bool true when blocked (caller should abort the create path)
     */
    private function checkPhoneDuplicateAgainstAudience(
        bool $forDirectCreate,
        PatientPhoneDuplicateAudience $audience,
        int $therapistUserId,
    ): bool {
        $result = app(CheckPatientPhoneDuplicateAction::class)->execute(
            new CheckPatientPhoneDuplicateData(
                phone: (string) $this->addForm_phone,
                forDirectCreate: $forDirectCreate,
                audience: $audience,
                therapistUserId: $therapistUserId,
            ),
        );

        return $this->applyPatientPhoneDuplicateResult($result);
    }

    /**
     * @return bool true when blocked
     */
    private function applyPatientPhoneDuplicateResult(PatientPhoneDuplicateResult $result): bool
    {
        if (! $result->blocked) {
            return false;
        }

        if ($result->shouldForgetPatientUserListCache) {
            Cache::forget(PhysioPatientListRepository::PATIENT_USER_LIST_KEY);
        }

        $this->addError($result->errorField, $result->message);

        if ($result->shouldResetSearchState) {
            $this->searchState = 'idle';
            $this->searchResults = [];
        }

        return true;
    }
}
