<?php

declare(strict_types=1);

namespace App\Domains\Automation\DTO;

use Carbon\CarbonImmutable;

/**
 * The admin WhatsApp Messages filters, already validated by the page. `from` is null for All.
 *
 * status: all, queued, sent (accepted by Meta, any later stage), delivered (delivered or read),
 * read, not_sent (failed before Meta accepted it), failed (failed after Meta accepted it),
 * problems (not_sent or failed).
 */
final readonly class WhatsAppMessageFilterData
{
    public const array STATUSES = ['all', 'queued', 'sent', 'delivered', 'read', 'not_sent', 'failed', 'problems'];

    /** @var array<string, list<string>> type => template keys */
    public const array TYPES = [
        'reminder' => ['reminder_clinic', 'reminder_private'],
        'activation' => ['activation'],
        'login_ready' => ['login_ready'],
        'otp' => ['otp'],
        'account_locked' => ['account_locked'],
        'subscription_expiry' => ['subscription_expiry'],
        'booking_confirmed' => ['booking_confirmed'],
        'auto_reply' => ['auto_reply'],
    ];

    public const array SOURCES = ['all', 'live', 'backfill'];

    public function __construct(
        public ?CarbonImmutable $from,
        public CarbonImmutable $to,
        public string $search = '',
        public string $status = 'all',
        public ?int $therapistId = null,
        public string $type = 'all',
        public string $errorReason = 'all',
        public string $source = 'all',
    ) {}

    /** The same filters with another status: what a summary card counts. */
    public function withStatus(string $status): self
    {
        return new self($this->from, $this->to, $this->search, $status, $this->therapistId, $this->type, $this->errorReason, $this->source);
    }
}
