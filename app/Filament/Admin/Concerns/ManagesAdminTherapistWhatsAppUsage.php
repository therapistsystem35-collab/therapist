<?php

declare(strict_types=1);

namespace App\Filament\Admin\Concerns;

use App\Filament\Concerns\ValidatesCustomDateRangeApply;

/**
 * Admin therapist WhatsApp usage period / custom date range controls.
 *
 * Host must expose `$therapistUserId`, `$whatsappUsageService`, and use
 * {@see ValidatesCustomDateRangeApply} (or include this trait’s composition).
 */
trait ManagesAdminTherapistWhatsAppUsage
{
    use ValidatesCustomDateRangeApply;

    public string $whatsappPeriod = 'monthly';

    public string $whatsappDateFrom = '';

    public string $whatsappDateTo = '';

    /** Backing fields for ValidatesCustomDateRangeApply during WhatsApp custom range Apply. */
    public string $dateFrom = '';

    public string $dateTo = '';

    /** @var array{activation: int, reminders: int, total: int, periodLabel: string} */
    public array $whatsappUsage = [
        'activation' => 0,
        'reminders' => 0,
        'total' => 0,
        'periodLabel' => 'This month',
    ];

    public function setWhatsAppPeriod(string $period): void
    {
        if (! in_array($period, ['daily', 'weekly', 'monthly', 'yearly'], true)) {
            return;
        }

        $this->whatsappPeriod = $period;
        $this->whatsappDateFrom = '';
        $this->whatsappDateTo = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->loadWhatsAppUsage();
    }

    public function applyWhatsAppDateRange(): void
    {
        $this->dateFrom = $this->whatsappDateFrom;
        $this->dateTo = $this->whatsappDateTo;

        $this->applyCustomDateRangeOrNotify(function (): void {
            $this->loadWhatsAppUsage();
        });

        $this->whatsappDateFrom = $this->dateFrom;
        $this->whatsappDateTo = $this->dateTo;
    }

    public function clearWhatsAppDateRange(): void
    {
        $this->whatsappDateFrom = '';
        $this->whatsappDateTo = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->loadWhatsAppUsage();
    }

    public function canApplyWhatsAppCustomDateRange(): bool
    {
        return ! blank($this->whatsappDateFrom) && ! blank($this->whatsappDateTo);
    }

    protected function loadWhatsAppUsage(): void
    {
        if ($this->therapistUserId === null || $this->therapistUserId <= 0) {
            $this->whatsappUsage = [
                'activation' => 0,
                'reminders' => 0,
                'total' => 0,
                'periodLabel' => 'This month',
            ];

            return;
        }

        $this->whatsappUsage = $this->whatsappUsageService->getUsage(
            (int) $this->therapistUserId,
            $this->whatsappPeriod,
            $this->whatsappDateFrom !== '' ? $this->whatsappDateFrom : null,
            $this->whatsappDateTo !== '' ? $this->whatsappDateTo : null,
        )->toArray();
    }
}
