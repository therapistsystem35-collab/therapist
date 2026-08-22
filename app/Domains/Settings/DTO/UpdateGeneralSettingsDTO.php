<?php

declare(strict_types=1);

namespace App\Domains\Settings\DTO;

final class UpdateGeneralSettingsDTO
{
    public function __construct(
        public readonly bool $maintenanceMode,
        public readonly bool $plansPurchaseEnabled,
        public readonly bool $waitingListEnabled,
        public readonly bool $whatsappRemindersEnabled,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            maintenanceMode: (bool) ($data['maintenance_mode'] ?? false),
            plansPurchaseEnabled: (bool) ($data['plans_purchase_enabled'] ?? true),
            waitingListEnabled: (bool) ($data['waiting_list_enabled'] ?? true),
            whatsappRemindersEnabled: (bool) ($data['whatsapp_reminders_enabled'] ?? true),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'maintenance_mode' => $this->maintenanceMode,
            'plans_purchase_enabled' => $this->plansPurchaseEnabled,
            'waiting_list_enabled' => $this->waitingListEnabled,
            'whatsapp_reminders_enabled' => $this->whatsappRemindersEnabled,
        ];
    }
}
