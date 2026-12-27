<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Dashboard;

use Spatie\LaravelData\Data;

/** WhatsApp messages sent this month, by kind. */
final class AdminDashboardWhatsappStatsData extends Data
{
    public function __construct(
        public int|float $activation,
        public int|float $reminders,
        public int|float $total,
    ) {}
}
