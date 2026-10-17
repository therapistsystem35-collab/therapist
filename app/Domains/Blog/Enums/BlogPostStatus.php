<?php

declare(strict_types=1);

namespace App\Domains\Blog\Enums;

enum BlogPostStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
}
