<?php

declare(strict_types=1);

namespace App\Core\Auth\Services;

use App\Domains\Users\Actions\AssignUserRoleAction;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\UserCredentialGuard;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    public function __construct(
        private readonly AssignUserRoleAction $assignUserRole,
    ) {}

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                UserCredentialGuard::uniqueEmailRule(),
            ],
            'password' => $this->passwordRules(),
        ])->validate();

        $user = User::create([
            'first_name' => trim((string) $input['first_name']),
            'middle_name' => isset($input['middle_name']) && trim((string) $input['middle_name']) !== ''
                ? trim((string) $input['middle_name'])
                : null,
            'last_name' => trim((string) $input['last_name']),
            'email' => $input['email'],
            'password' => $input['password'],
            'is_active' => true,
        ]);

        return $this->assignUserRole->execute($user, UserRole::Therapist);
    }
}
