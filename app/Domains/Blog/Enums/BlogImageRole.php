<?php

declare(strict_types=1);

namespace App\Domains\Blog\Enums;

enum BlogImageRole: string
{
    case Featured = 'featured';
    case Inline = 'inline';
}
