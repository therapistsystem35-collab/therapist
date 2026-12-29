<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Users\Actions\CreateAdminUserAction;
use App\Domains\Users\Actions\UpdateAdminUserAction;
use App\Domains\Users\DTO\CreateAdminUserData;
use App\Domains\Users\DTO\UpdateAdminUserData;
use App\Domains\Users\Exceptions\AdminUserNotFoundException;
use App\Domains\Users\Exceptions\InvalidAdminUserDataException;
use App\Domains\Users\Models\User;
use App\Domains\Users\Repositories\AdminUserRepository;
use App\Domains\Users\Requests\AdminUserListRules;
use App\Domains\Users\Requests\StoreAdminUserRules;
use App\Domains\Users\Requests\UpdateAdminUserRules;
use App\Http\Data\Admin\Admins\AdminUserData;
use App\Http\Data\Shared\PhoneCountryData;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Administrator accounts.
 *
 * GET  /api/admin/admins
 * POST /api/admin/admins
 * PUT  /api/admin/admins/{admin}   EncryptedId
 */
final class AdminUserController
{
    public function index(Request $request, AdminUserRepository $users): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $validated = $request->validate(AdminUserListRules::rules());

        $paginator = $users->paginateAdmins((int) ($validated['page'] ?? 1));

        return new JsonResponse([
            'data' => array_map(AdminUserData::forUser(...), array_values($paginator->items())),
            'meta' => NumberedPageMeta::of($paginator),
            'phone_countries' => PhoneCountryData::options(),
        ]);
    }

    public function store(Request $request, CreateAdminUserAction $action): JsonResponse
    {
        Gate::authorize('create', User::class);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $validated = $request->validate(StoreAdminUserRules::rules(), StoreAdminUserRules::messages());

        try {
            $user = $action->execute(CreateAdminUserData::fromArray([
                ...$validated,
                'actor_id' => (int) $actor->id,
            ]));
        } catch (InvalidAdminUserDataException $exception) {
            throw ValidationException::withMessages([
                $this->credentialField($exception->getMessage()) => $exception->getMessage(),
            ]);
        }

        return new JsonResponse(['data' => AdminUserData::forUser($user)], 201);
    }

    public function update(Request $request, string $admin, AdminUserRepository $users, UpdateAdminUserAction $action): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $target = $users->findAdminById(EncryptedId::decode($admin));

        if ($target === null) {
            abort(404);
        }

        Gate::authorize('update', $target);

        $validated = $request->validate(
            UpdateAdminUserRules::rules((int) $target->id),
            UpdateAdminUserRules::messages(),
        );

        try {
            $user = $action->execute(UpdateAdminUserData::fromArray([
                ...$validated,
                'user_id' => (int) $target->id,
                'actor_id' => (int) $actor->id,
            ]));
        } catch (AdminUserNotFoundException) {
            abort(404);
        } catch (InvalidAdminUserDataException $exception) {
            throw ValidationException::withMessages([
                $this->credentialField($exception->getMessage()) => $exception->getMessage(),
            ]);
        }

        return new JsonResponse(['data' => AdminUserData::forUser($user)]);
    }

    private function credentialField(string $message): string
    {
        $lower = strtolower($message);

        if (str_contains($lower, 'phone')) {
            return 'phone';
        }

        return 'email';
    }
}
