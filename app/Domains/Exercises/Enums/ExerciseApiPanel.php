<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Enums;

enum ExerciseApiPanel: string
{
    case Admin = 'admin';
    case Physio = 'physio';
}
