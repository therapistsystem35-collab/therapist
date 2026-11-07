<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Enums;

/** Status of a case (`injuries.status`). On hold is still open: only a closed case has a report and an end date. */
enum CaseStatus: string
{
    case Active = 'active';
    case OnHold = 'on_hold';
    case Closed = 'closed';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }

    /**
     * The statuses of a case that is still being treated.
     *
     * @return list<string>
     */
    public static function openValues(): array
    {
        return [self::Active->value, self::OnHold->value];
    }

    /** The label of a stored value; a value outside the enum is shown humanized ("" when blank). */
    public static function labelFor(?string $value): string
    {
        return self::tryFrom((string) $value)?->label() ?? ucfirst(str_replace('_', ' ', trim((string) $value)));
    }

    public static function toneFor(?string $value): string
    {
        return self::tryFrom((string) $value)?->tone() ?? 'neutral';
    }

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::OnHold => 'On hold',
            self::Closed => 'Closed',
        };
    }

    /** Badge tone on printed reports. */
    public function tone(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::OnHold => 'warning',
            self::Closed => 'neutral',
        };
    }

    /** Active first, then on hold, then closed. */
    public function sortOrder(): int
    {
        return match ($this) {
            self::Active => 0,
            self::OnHold => 1,
            self::Closed => 2,
        };
    }
}
