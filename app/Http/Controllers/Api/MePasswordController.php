<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domains\Users\DTO\UpdateAuthenticatedUserPasswordDTO;
use App\Domains\Users\Models\User;
use App\Domains\Users\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * PUT /api/me/password — Profile::savePassword for the signed-in user.
 */
final class MePasswordController
{
    public function __invoke(Request $request, UserService $users): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        Gate::authorize('updatePassword', $user);

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', Password::min(8)],
            'password_confirmation' => ['required', 'string', 'same:password'],
        ]);

        if (! Hash::check((string) $validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'The current password is incorrect.',
            ]);
        }

        $users->updatePassword($user, UpdateAuthenticatedUserPasswordDTO::fromArray([
            'password' => (string) $validated['password'],
            'password_confirmation' => (string) $validated['password_confirmation'],
        ]));

        return response()->noContent();
    }
}
