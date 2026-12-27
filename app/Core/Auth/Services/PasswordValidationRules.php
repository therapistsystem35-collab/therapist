<?php

declare(strict_types=1);

namespace App\Core\Auth\Services;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Validation\Rules\Password;

trait PasswordValidationRules
{
    public const int PASSWORD_MAX_LENGTH = 255;

    /**
     * Get the validation rules used to validate passwords.
     *
     * @return array<int, Rule|array<mixed>|string>
     */
    protected function passwordRules(): array
    {
        return [
            'required',
            'string',
            'max:'.self::PASSWORD_MAX_LENGTH,
            Password::default(),
            'confirmed',
        ];
    }
}
