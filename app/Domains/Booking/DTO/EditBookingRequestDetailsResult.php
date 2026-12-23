<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

/** `field` is the input a refusal belongs to: `request` when the request itself can no longer be edited. */
final readonly class EditBookingRequestDetailsResult
{
    private function __construct(
        public ?string $field = null,
        public ?string $message = null,
        public bool $moved = false,
    ) {}

    public static function saved(bool $moved = false): self
    {
        return new self(moved: $moved);
    }

    public static function refused(string $message, string $field = 'request'): self
    {
        return new self($field, $message);
    }

    public function ok(): bool
    {
        return $this->field === null;
    }
}
