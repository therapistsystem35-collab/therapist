<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Core\Auth\Services\PasswordValidationRules;
use App\Domains\PatientPortal\DTO\ActivateAccountData;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Validator;

final class ActivateAccountAction
{
    use PasswordValidationRules;

    public function __construct(
        private readonly IAccountActivationService $activationService,
    ) {}

    public function execute(ActivateAccountData $data): User
    {
        Validator::make(
            [
                'password' => $data->password,
                'password_confirmation' => $data->passwordConfirmation,
            ],
            [
                'password' => $this->passwordRules(),
            ],
        )->validate();

        return $this->activationService->activateAccountWithPassword(
            $data->token,
            $data->password,
        );
    }
}
