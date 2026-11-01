<?php

declare(strict_types=1);

namespace App\Domains\Automation\Repositories;

use App\Domains\Automation\Interface\Repositories\IWhatsAppRecipientWindow;
use App\Domains\Automation\Models\OutboundMessage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class WhatsAppRecipientWindow implements IWhatsAppRecipientWindow
{
    private const int WINDOW_HOURS = 24;

    public function count(): int
    {
        return (int) $this->window()->distinct()->count('recipient_hash');
    }

    public function contains(string $recipientHash): bool
    {
        return $this->window()->where('recipient_hash', $recipientHash)->exists();
    }

    public function oldestAt(): ?CarbonImmutable
    {
        $oldest = $this->window()->min('created_at');

        return $oldest !== null ? CarbonImmutable::parse($oldest) : null;
    }

    /**
     * @return Builder<OutboundMessage>
     */
    private function window(): Builder
    {
        return OutboundMessage::query()
            ->where('created_at', '>=', now()->subHours(self::WINDOW_HOURS))
            ->whereNotNull('recipient_hash')
            ->where('status', '!=', OutboundMessage::STATUS_FAILED);
    }
}
