<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Enums;

enum ExerciseSide: string
{
    case Left = 'left';
    case Right = 'right';
    case Both = 'both';
    case EachSide = 'each_side';

    public function label(): string
    {
        return match ($this) {
            self::Left => 'Left side',
            self::Right => 'Right side',
            self::Both => 'Both sides',
            self::EachSide => 'Each side',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $side): string => $side->value, self::cases());
    }
}
