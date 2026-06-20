<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Core\Auth\Services\PasswordValidationRules;
use App\Domains\PatientPortal\DTO\ActivateAccountData;
use App\Domains\PatientPortal\Exceptions\ActivationTokenConsumedException;
use App\Domains\PatientPortal\Exceptions\ActivationTokenExpiredException;
use App\Domains\PatientPortal\Exceptions\ActivationTokenInvalidException;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class ActivateAccountAction
{
    use PasswordValidationRules;

    public function __construct(
        private readonly AccountActivationService $activationService,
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

        return DB::transaction(function () use ($data): User {
            $record = AccountActivationToken::query()
                ->where('token_hash', $this->activationService->hashToken($data->token))
                ->lockForUpdate()
                ->first();

            if ($record === null) {
                throw new ActivationTokenInvalidException('This activation link is not valid.');
            }

            if ($record->isConsumed()) {
                throw new ActivationTokenConsumedException('This account has already been activated.');
            }

            if ($record->isExpired()) {
                throw new ActivationTokenExpiredException('This activation link has expired.');
            }

            /** @var User $user */
            $user = User::query()->lockForUpdate()->findOrFail($record->user_id);

            $user->forceFill([
                'password' => $data->password,
                'is_temporary_password' => false,
            ])->save();

            $record->forceFill(['consumed_at' => now()])->save();

            return $user;
        });
    }
}
