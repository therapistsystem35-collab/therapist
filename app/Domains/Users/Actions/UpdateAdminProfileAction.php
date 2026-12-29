<?php

declare(strict_types=1);

namespace App\Domains\Users\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Users\DTO\UpdateAdminProfileDTO;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

final class UpdateAdminProfileAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(User $user, UpdateAdminProfileDTO $dto): void
    {
        DB::transaction(function () use ($user, $dto): void {
            $oldValues = [
                'email' => $user->email,
                'phone' => $user->phone,
            ];

            $newValues = [
                'email' => $dto->email,
                'phone' => $dto->phone,
            ];

            $changedOldValues = [];
            $changedNewValues = [];

            foreach ($newValues as $field => $newValue) {
                if ($oldValues[$field] === $newValue) {
                    continue;
                }

                $changedOldValues[$field] = $oldValues[$field];
                $changedNewValues[$field] = $newValue;
            }

            $user->forceFill($newValues)->save();

            if ($changedNewValues === []) {
                return;
            }

            $this->auditLogService->log(
                AuditAction::AdminProfileUpdated,
                $user,
                (int) $user->id,
                $changedOldValues,
                $changedNewValues,
            );
        });
    }
}
