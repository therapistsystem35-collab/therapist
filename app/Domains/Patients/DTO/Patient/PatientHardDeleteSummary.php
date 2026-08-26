<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class PatientHardDeleteSummary
{
    public function __construct(
        public int $userId,
        public int $relationshipCount = 0,
        public int $injuries = 0,
        public int $sessions = 0,
        public int $patientDocuments = 0,
        public int $injuryDocuments = 0,
        public int $sessionDocuments = 0,
        public int $exerciseDocuments = 0,
        public int $formEntries = 0,
        public int $appointmentSchedules = 0,
        public int $medicalHistory = 0,
        public int $medicationHistory = 0,
        public int $surgicalHistory = 0,
        public int $previousRehabilitation = 0,
        public int $guardianOfOthersCount = 0,
        public int $soleGuardianOfOthersCount = 0,
        public int $reminders = 0,
        public int $notifications = 0,
        public int $accountActivationTokens = 0,
    ) {}

    public function totalDocuments(): int
    {
        return $this->patientDocuments + $this->injuryDocuments + $this->sessionDocuments;
    }

    public function hasClinicalHistory(): bool
    {
        return $this->medicalHistory > 0
            || $this->medicationHistory > 0
            || $this->surgicalHistory > 0
            || $this->previousRehabilitation > 0;
    }

    public function isGuardianOfOthers(): bool
    {
        return $this->guardianOfOthersCount > 0;
    }

    /**
     * Plain-language lines for the confirmation summary, most significant first.
     * Empty categories are omitted entirely.
     *
     * @return list<string>
     */
    public function toSummaryLines(): array
    {
        $lines = [];

        if ($this->injuries > 0) {
            $lines[] = $this->injuries === 1 ? '1 case' : "{$this->injuries} cases";
        }

        if ($this->sessions > 0) {
            $lines[] = $this->sessions === 1 ? '1 session' : "{$this->sessions} sessions";
        }

        if ($this->totalDocuments() > 0) {
            $count = $this->totalDocuments();
            $lines[] = $count === 1 ? '1 document' : "{$count} documents";
        }

        if ($this->exerciseDocuments > 0) {
            $lines[] = $this->exerciseDocuments === 1
                ? '1 exercise attachment used in sessions (not deleted — shared library content)'
                : "{$this->exerciseDocuments} exercise attachments used in sessions (not deleted — shared library content)";
        }

        if ($this->appointmentSchedules > 0) {
            $lines[] = $this->appointmentSchedules === 1 ? '1 appointment' : "{$this->appointmentSchedules} appointments";
        }

        if ($this->formEntries > 0) {
            $lines[] = $this->formEntries === 1 ? '1 form entry' : "{$this->formEntries} form entries";
        }

        if ($this->hasClinicalHistory()) {
            $lines[] = 'full medical history';
        }

        if ($this->reminders > 0) {
            $lines[] = $this->reminders === 1 ? '1 reminder' : "{$this->reminders} reminders";
        }

        if ($this->notifications > 0) {
            $lines[] = $this->notifications === 1 ? '1 notification' : "{$this->notifications} notifications";
        }

        return $lines;
    }

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return [
            'user_id' => $this->userId,
            'relationship_count' => $this->relationshipCount,
            'injuries' => $this->injuries,
            'sessions' => $this->sessions,
            'patient_documents' => $this->patientDocuments,
            'injury_documents' => $this->injuryDocuments,
            'session_documents' => $this->sessionDocuments,
            'exercise_documents' => $this->exerciseDocuments,
            'form_entries' => $this->formEntries,
            'appointment_schedules' => $this->appointmentSchedules,
            'medical_history' => $this->medicalHistory,
            'medication_history' => $this->medicationHistory,
            'surgical_history' => $this->surgicalHistory,
            'previous_rehabilitation' => $this->previousRehabilitation,
            'guardian_of_others_count' => $this->guardianOfOthersCount,
            'sole_guardian_of_others_count' => $this->soleGuardianOfOthersCount,
            'reminders' => $this->reminders,
            'notifications' => $this->notifications,
            'account_activation_tokens' => $this->accountActivationTokens,
        ];
    }
}
