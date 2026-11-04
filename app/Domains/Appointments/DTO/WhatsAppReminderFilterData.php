<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

use Carbon\CarbonImmutable;

/**
 * The admin WhatsApp Reminders filters, already validated by the page.
 *
 * status: all, queued, delayed, not_sent, rejected, sent (accepted by Meta, any later stage),
 * delivered (delivered or read), read, failed (failed after sending), problems (rejected or failed).
 */
final readonly class WhatsAppReminderFilterData
{
    public const array STATUSES = ['all', 'queued', 'delayed', 'not_sent', 'rejected', 'sent', 'delivered', 'read', 'failed', 'problems'];

    public const array TEMPLATES = ['all', 'clinic', 'private'];

    public const array SOURCES = ['all', 'live', 'backfill'];

    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public string $search = '',
        public string $status = 'all',
        public ?int $therapistId = null,
        public string $template = 'all',
        public string $errorReason = 'all',
        public string $source = 'all',
    ) {}

    /** The same filters with another status: what a summary card counts. */
    public function withStatus(string $status): self
    {
        return new self($this->from, $this->to, $this->search, $status, $this->therapistId, $this->template, $this->errorReason, $this->source);
    }
}
