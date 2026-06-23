<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Events;

use App\Domains\Users\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class TherapistAccountCreated
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly User $user) {}
}
