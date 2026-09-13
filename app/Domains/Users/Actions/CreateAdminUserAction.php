<?php

declare(strict_types=1);

namespace App\Domains\Users\Actions;

use App\Domains\Users\DTO\CreateAdminUserData;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Events\AdminUserCreated;
use App\Domains\Users\Exceptions\InvalidAdminUserDataException;
use App\Domains\Users\Models\User;
use App\Domains\Users\Services\UserService;
use App\Domains\Users\Support\AdminUserFieldGuard;
use App\Domains\Users\Support\DuplicateUserCredentialMapper;
use App\Domains\Users\Support\NameCasing;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class CreateAdminUserAction
{
    public function __construct(
        private readonly AdminUserFieldGuard $fieldGuard,
        private readonly UserService $userService,
    ) {}

    public function execute(CreateAdminUserData $dto): User
    {
        $this->fieldGuard->assertValidForCreate($dto);
        $dto = new CreateAdminUserData(
            firstName: NameCasing::format($dto->firstName) ?? $dto->firstName,
            middleName: NameCasing::format($dto->middleName),
            lastName: NameCasing::format($dto->lastName) ?? $dto->lastName,
            email: $dto->email,
            phone: $dto->phone,
            password: $dto->password,
            actorId: $dto->actorId,
        );

        try {
            $user = DB::transaction(function () use ($dto): User {
                $user = User::query()->create([
                    'first_name' => $dto->firstName,
                    'middle_name' => $dto->middleName,
                    'last_name' => $dto->lastName,
                    'email' => $dto->email,
                    'phone' => $dto->phone,
                    'password' => $dto->password,
                    'is_active' => true,
                    'portal_enabled_at' => now(),
                    'email_verified_at' => now(),
                ]);

                $this->userService->assignRole($user, UserRole::Admin);

                return $user;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw new InvalidAdminUserDataException(
                DuplicateUserCredentialMapper::message($exception),
                previous: $exception,
            );
        }

        AdminUserCreated::dispatch($user, $dto->actorId, [
            'first_name' => $user->first_name,
            'middle_name' => $user->middle_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'phone' => $user->phone,
        ]);

        return $user;
    }
}
