<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Support;

final class CaseBodyAreas
{
    /**
     * Body-area options for the case form select.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return [
            'Face',
            'Neck',
            'Shoulder',
            'Elbow',
            'Wrist',
            'Hand',
            'Upper Back',
            'Lower Back',
            'Hip',
            'Knee',
            'Ankle',
            'Foot',
            'Other',
        ];
    }
}
