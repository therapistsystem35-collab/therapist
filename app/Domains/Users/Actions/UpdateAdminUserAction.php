<?php

declare(strict_types=1);

namespace App\Domains\Users\Actions;

use App\Domains\Users\DTO\UpdateAdminUserData;
use App\Domains\Users\Events\AdminUserUpdated;
use App\Domains\Users\Exceptions\AdminUserNotFoundException;
use App\Domains\Users\Exceptions\InvalidAdminUserDataException;
use App\Domains\Users\Interface\Repositories\IAdminUserRepository;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\AdminUserFieldGuard;
use App\Domains\Users\Support\DuplicateUserCredentialMapper;
use App\Domains\Users\Support\NameCasing;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class UpdateAdminUserAction
{
    public function __construct(
        private readonly IAdminUserRepository $adminUserRepository,
        private readonly AdminUserFieldGuard $fieldGuard,
    ) {}

    public function execute(UpdateAdminUserData $dto): User
    {
        $user = $this->adminUserRepository->findAdminById($dto->userId);

        if ($user === null) {
            throw new AdminUserNotFoundException;
        }

        $this->fieldGuard->assertValidForUpdate($dto);
        $dto = new UpdateAdminUserData(
            userId: $dto->userId,
            firstName: NameCasing::format($dto->firstName) ?? $dto->firstName,
            middleName: NameCasing::format($dto->middleName),
            lastName: NameCasing::format($dto->lastName) ?? $dto->lastName,
            email: $dto->email,
            phone: $dto->phone,
            password: $dto->password,
            actorId: $dto->actorId,
        );

        $oldValues = [
            'first_name' => $user->first_name,
            'middle_name' => $user->middle_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'phone' => $user->phone,
        ];

        $newValues = [
            'first_name' => $dto->firstName,
            'middle_name' => $dto->middleName,
            'last_name' => $dto->lastName,
            'email' => $dto->email,
            'phone' => $dto->phone,
        ];

        try {
            $user = DB::transaction(function () use ($user, $dto, $newValues): User {
                $payload = $newValues;

                if ($dto->password !== null) {
                    $payload['password'] = $dto->password;
                }

                $user->forceFill($payload)->save();

                return $user->refresh();
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw new InvalidAdminUserDataException(
                DuplicateUserCredentialMapper::message($exception),
                previous: $exception,
            );
        }

        $changedOld = [];
        $changedNew = [];

        foreach ($newValues as $field => $newValue) {
            if ($oldValues[$field] === $newValue) {
                continue;
            }

            $changedOld[$field] = $oldValues[$field];
            $changedNew[$field] = $newValue;
        }

        if ($dto->password !== null) {
            $changedNew['password'] = 'updated';
        }

        if ($changedNew !== []) {
            AdminUserUpdated::dispatch($user, $dto->actorId, $changedOld, $changedNew);
        }

        return $user;
    }
}
