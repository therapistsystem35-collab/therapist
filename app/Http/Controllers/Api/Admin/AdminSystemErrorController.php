<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Audit\Actions\ClearSystemErrorsAction;
use App\Core\Audit\Actions\DeleteSystemErrorAction;
use App\Core\Audit\Models\SystemError;
use App\Core\Audit\Repositories\SystemErrorRepository;
use App\Core\Audit\Requests\SystemErrorListRules;
use App\Core\Support\EncryptedId;
use App\Http\Data\Admin\System\SystemErrorRowData;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Admin system errors.
 *
 * GET    /api/admin/system-errors
 * DELETE /api/admin/system-errors/{error}
 * POST   /api/admin/system-errors/clear   answers `data.deleted` = the number of rows removed
 */
final class AdminSystemErrorController
{
    private const int PER_PAGE = 20;

    public function index(Request $request, SystemErrorRepository $errors): JsonResponse
    {
        Gate::authorize('viewAny', SystemError::class);

        $validated = $request->validate(SystemErrorListRules::rules());

        $search = trim((string) ($validated['search'] ?? ''));
        $page = (int) ($validated['page'] ?? 1);
        $result = $errors->paginate(page: $page, perPage: self::PER_PAGE, search: $search);

        if ($result->isEmpty() && $result->total() > 0 && $page > 1) {
            $result = $errors->paginate(page: 1, perPage: self::PER_PAGE, search: $search);
        }

        return new JsonResponse([
            'data' => array_map(SystemErrorRowData::forError(...), array_values($result->items())),
            'meta' => NumberedPageMeta::withRange($result),
        ]);
    }

    public function destroy(string $error, SystemErrorRepository $errors, DeleteSystemErrorAction $action): JsonResponse
    {
        $record = $errors->find(EncryptedId::decode($error));
        abort_if($record === null, 404);
        Gate::authorize('delete', $record);

        $action->execute($record);

        return MutationResultResource::deleted();
    }

    public function clear(ClearSystemErrorsAction $action): JsonResponse
    {
        Gate::authorize('deleteAny', SystemError::class);

        return MutationResultResource::of(['deleted' => $action->execute()]);
    }
}
