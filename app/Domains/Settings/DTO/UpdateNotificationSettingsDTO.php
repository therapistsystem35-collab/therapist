<?php

declare(strict_types=1);

namespace App\Domains\Settings\DTO;

final class UpdateNotificationSettingsDTO
{
    public function __construct(
        public readonly bool $paymentReminder,
        public readonly bool $expiryReminders,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            paymentReminder: (bool) ($data['payment_reminder'] ?? false),
            expiryReminders: (bool) ($data['expiry_reminders'] ?? false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'payment_reminder' => $this->paymentReminder,
            'expiry_reminders' => $this->expiryReminders,
        ];
    }
}
