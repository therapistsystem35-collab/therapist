<?php

declare(strict_types=1);

namespace App\Core\Support;

/** The day format of API payloads shown as text ("Mar 5, 2026"). Inputs and keys stay `Y-m-d`. */
final class DisplayDate
{
    public const string FORMAT = 'M j, Y';

    /** The patient-flow screens zero-pad the day, as the Filament panel did ("Mar 05, 2026"). */
    public const string PADDED = 'M d, Y';

    /** Padded day plus the clock ("Mar 05, 2026 3:05 PM"), for "Last filled". */
    public const string PADDED_TIME = 'M d, Y g:i A';
}
