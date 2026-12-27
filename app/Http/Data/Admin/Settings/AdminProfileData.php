<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Settings;

use App\Domains\Users\Models\User;
use Spatie\LaravelData\Data;

/** The signed-in admin's own contact details. */
final class AdminProfileData extends Data
{
    public function __construct(
        public string $email,
        public string $phone,
    ) {}

    public static function forUser(User $admin): self
    {
        return new self((string) $admin->email, (string) ($admin->phone ?? ''));
    }
}
