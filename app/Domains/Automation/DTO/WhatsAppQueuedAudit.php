<?php

declare(strict_types=1);

namespace App\Domains\Automation\DTO;

/**
 * The audit a synchronous caller writes after a send, kept for SendQueuedWhatsAppJob so a queued
 * message logs the same `*_sent` action when it goes out.
 */
final readonly class WhatsAppQueuedAudit
{
    /**
     * @param  array<string, mixed>  $newValues
     */
    public function __construct(
        public string $action,
        public ?string $entityType,
        public ?int $entityId,
        public ?int $actorId = null,
        public array $newValues = [],
    ) {}
}
