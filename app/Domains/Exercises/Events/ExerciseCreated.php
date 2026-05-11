<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Events;

use App\Domains\Exercises\Models\Exercise;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ExerciseCreated
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public Exercise $exercise,
    ) {}
}
