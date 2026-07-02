<?php

declare(strict_types=1);

namespace App\Core\Auth\Http\Requests;

use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\LoginRequest as FortifyLoginRequest;

class LoginRequest extends FortifyLoginRequest
{
    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return [
            // Accept both email addresses and phone numbers — the email rule
            // is intentionally removed so phone input is not rejected at the
            // validation layer before the authenticating callback can handle it.
            Fortify::username() => 'required|string|max:255',
            'password' => 'required|string|max:255',
        ];
    }
}
