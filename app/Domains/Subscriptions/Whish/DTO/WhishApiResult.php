<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Whish\DTOs;

readonly class WhishApiResult
{
    /**
     * @param  array<string, mixed>|null  $data
     * @param  array<string, mixed>|null  $dialog
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public bool $ok,
        public ?string $code,
        public ?array $data,
        public ?array $dialog,
        public array $raw,
        public bool $pendingUnknown = false,
        public ?string $httpError = null,
    ) {}

    public function dialogMessage(): ?string
    {
        if (! is_array($this->dialog)) {
            return null;
        }

        $message = $this->dialog['message'] ?? $this->dialog['title'] ?? null;

        return is_string($message) && $message !== '' ? $message : null;
    }

    public function errorSummary(): string
    {
        if ($this->httpError !== null && $this->httpError !== '') {
            return $this->httpError;
        }

        if ($this->pendingUnknown) {
            return 'Whish returned pending/unknown (code 500). Reconcile with Get payment status.';
        }

        $parts = array_filter([
            $this->code,
            $this->dialogMessage(),
        ], static fn (?string $v): bool => $v !== null && $v !== '');

        return $parts !== [] ? implode(' — ', $parts) : 'Whish request failed.';
    }
}
