<?php

declare(strict_types=1);

namespace App\Core\Support;

/** The day format of API payloads shown as text ("Mar 5, 2026"). Inputs and keys stay `Y-m-d`. */
final class DisplayDate
{
    public const string FORMAT = 'M j, Y';
}
