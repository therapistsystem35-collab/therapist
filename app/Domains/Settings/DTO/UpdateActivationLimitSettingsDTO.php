<?php

declare(strict_types=1);

namespace App\Domains\Settings\DTO;

final class UpdateActivationLimitSettingsDTO
{
    public function __construct(
        public readonly int $activationSendsPerTherapistPerHour,
        public readonly int $activationSendsPerPatientPer15Min,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            activationSendsPerTherapistPerHour: max(1, (int) ($data['activation_sends_per_therapist_per_hour'] ?? 30)),
            activationSendsPerPatientPer15Min: max(1, (int) ($data['activation_sends_per_patient_per_15min'] ?? 3)),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'activation_sends_per_therapist_per_hour' => $this->activationSendsPerTherapistPerHour,
            'activation_sends_per_patient_per_15min' => $this->activationSendsPerPatientPer15Min,
        ];
    }
}
