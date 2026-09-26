<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Patients\Services\PatientSearchService;

/**
 * Add Patient modal search state machine (idle / results / toomany / notfound).
 */
trait ManagesAddPatientSearch
{
    /**
     * Terminal state of the modal's search attempt.
     *
     *  - 'idle'     → form open, search not yet executed (or reset)
     *  - 'results'  → 1–20 candidate matches; therapist picks the
     *                 correct row from the scrollable list (each card
     *                 carries its own 'already_mine' flag, so the old
     *                 single-result 'found'/'mine' split is gone)
     *  - 'toomany'  → > 20 candidate matches; UI asks the therapist
     *                 to narrow the search rather than truncate
     *                 silently and risk hiding the correct row
     *  - 'notfound' → 0 matches; "Create new patient" branch enabled
     */
    public string $searchState = 'idle';

    /**
     * Display payload for the result list — array of plain arrays so
     * Livewire can safely serialize it into the JS snapshot. NEVER
     * store Eloquent collections or model instances here; they leak
     * relations and casts into the wire payload.
     *
     * Capped at 20 entries by searchPatient(); anything over that
     * trips the 'toomany' branch and resets this to an empty array.
     *
     * @var list<array{
     *     encrypted_user_id: string,
     *     full_name: string,
     *     initials: string,
     *     phone: ?string,
     *     email: ?string,
     *     dob: ?string,
     *     already_mine: bool,
     *     profile_url: ?string,
     * }>
     */
    public array $searchResults = [];

    /**
     * Flips true when the candidate set exceeded 20 rows. Drives the
     * 'toomany' warning card in the modal. Reset by every search and
     * by resetAddModal().
     */
    public bool $tooManyResults = false;

    /**
     * Escape hatch from the 'results' branch into the 'notfound'
     * branch — i.e. the therapist scanned the result list, did not
     * recognise any of the matched users as their patient, and wants
     * to create a brand-new record using the same form values they
     * already typed.
     *
     * Without this, a legitimate near-miss (same first name as some
     * unrelated existing user) would force the therapist to clear
     * the form, re-enter the same data, and pray the second search
     * returns zero rows. The form values stay untouched on purpose;
     * createNewPatient() reads them straight off the component.
     */
    public function forceCreateState(): void
    {
        $this->searchState = 'notfound';
        $this->searchResults = [];
    }

    /**
     * Modal search action.
     *
     * Inputs are individually optional, but the form must yield at
     * least TWO eligible identifying values before the search fires.
     * Eligible: phone (≥ 4 digits), first name, last name, DOB,
     * email. Middle name and gender are NOT eligible — neither is
     * unique enough on its own. The guard blocks single-field
     * submissions so the therapist never fans out a per-user PHP
     * loop on a one-token query.
     *
     * Multi-match flow (returns up to 20 cards):
     *
     *  Candidate set: every users row that has at least one patients
     *  row anywhere in the system, regardless of therapist. The User
     *  model exposes `patient` (HasOne) — singular, because the legacy
     *  HasOne predates the per-therapist split. whereHas only needs
     *  to know "at least one patients row exists for this user_id",
     *  so a HasOne or a HasMany on the same FK produces the same
     *  EXISTS subquery. If that relationship ever returns zero (e.g.
     *  a future schema tweak unhooks the FK), the fallback below
     *  loads the candidate user_ids directly from the patients table
     *  so the search keeps working while a developer investigates.
     *
     *  Filter: each candidate is scored against the supplied fields
     *  with case-insensitive substring matching (phone normalised to
     *  digits-only, both directions, to absorb formatting variants).
     *  A candidate appears in the result list when it matches at
     *  least one criterion. Each card carries a precomputed
     *  `already_mine` flag so the blade does not have to re-query.
     *
     *  Outcomes:
     *  - 0 matches  → searchState = 'notfound' (create-new branch)
     *  - 1–20 cards → searchState = 'results' (scored, best first)
     *  - 21+ cards  → searchState = 'toomany' (asks for narrower
     *                 input; results array is cleared because no
     *                 truncated subset would be honest here — the
     *                 correct row might be the one we cut off)
     */
    public function searchPatient(?array $formPayload = null): void
    {
        $this->hydrateAddPatientFormFromPayload($formPayload);
        $this->normalizeAddFormPhonesForValidation();

        // Phone is optional — the therapist may register a patient
        // with only name (+ optional DOB) at the first encounter. The
        // validate() call only fences format/length on whatever WAS
        // supplied; the "did the user enter ANYTHING usable" rule is
        // enforced by the explicit guard below.
        $this->validate([
            'addForm_phone' => ['nullable', 'string', 'min:4'],
            'addForm_firstName' => ['nullable', 'string', 'max:100'],
            'addForm_lastName' => ['nullable', 'string', 'max:100'],
            'addForm_isClinicPatient' => ['boolean'],
            'addForm_isPrivatePatient' => ['boolean'],
        ], [
            'addForm_phone.min' => 'Enter at least 4 digits of phone number to search.',
            'addForm_firstName.max' => 'First name must not exceed 100 characters.',
            'addForm_lastName.max' => 'Last name must not exceed 100 characters.',
        ]);

        // Field-count guard. Phone alone is sufficient (it is unique
        // system-wide), so a ≥ 4-digit phone bypasses the two-field
        // minimum. All other single-field searches are still rejected —
        // a name, DOB, or email alone fans out too broadly and could
        // hide the correct row behind the 20-card cap. Middle name and
        // gender are intentionally excluded from the eligible set.
        $phoneDigits = strlen((string) preg_replace('/\D+/', '', $this->addForm_phone));
        $phoneAlone = ! blank($this->addForm_phone) && $phoneDigits >= 4;

        if (! $phoneAlone) {
            $filledFields = collect([
                'firstName' => ! blank($this->addForm_firstName),
                'lastName' => ! blank($this->addForm_lastName),
                'dob' => ! blank($this->addForm_dob),
                'email' => ! blank($this->addForm_email),
            ])->filter()->count();

            // Allow phone + one other field, or two non-phone fields.
            $totalFields = ($phoneDigits >= 4 ? 1 : 0) + $filledFields;

            if ($totalFields < 2) {
                $this->addError(
                    'addForm_phone',
                    'Enter a phone number, or fill in at least 2 other fields (name, date of birth, or email) to search.',
                );

                return;
            }
        }

        if (! $this->assertAddFormPracticeSettingSelected()) {
            return;
        }

        // All search rules (candidate set, score, 20-row cap,
        // result-payload construction) live in PatientSearchService.
        // This page stays a thin coordinator — read the docblock on
        // the service for the full business contract.
        $result = app(PatientSearchService::class)->search(
            criteria: [
                'phone' => $this->addForm_phone,
                'firstName' => $this->addForm_firstName,
                'lastName' => $this->addForm_lastName,
                'dob' => $this->addForm_dob,
                'email' => $this->addForm_email,
            ],
            therapistUserId: (int) (auth()->id() ?? 0),
        );

        $this->searchState = $result['state'];
        $this->searchResults = $result['results'];
        $this->tooManyResults = $result['too_many'];
    }
}
