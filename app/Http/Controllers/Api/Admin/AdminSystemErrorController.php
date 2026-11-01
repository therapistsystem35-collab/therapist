<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Audit\Actions\ClearSystemErrorsAction;
use App\Core\Audit\Actions\DeleteSystemErrorAction;
use App\Core\Audit\Models\SystemError;
use App\Core\Audit\Repositories\SystemErrorRepository;
use App\Core\Support\EncryptedId;
use App\Domains\Users\Presenters\UserNamePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Admin system errors (Filament SystemErrors).
 *
 * GET    /api/admin/system-errors
 * DELETE /api/admin/system-errors/{error}
 * POST   /api/admin/system-errors/clear
 */
final class AdminSystemErrorController
{
    private const int PER_PAGE = 20;

    public function index(Request $request, SystemErrorRepository $errors): JsonResponse
    {
        $this->authorizeViewAny();

        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:254'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $page = (int) ($validated['page'] ?? 1);
        $result = $errors->paginate(page: $page, perPage: self::PER_PAGE, search: $search);

        if ($result->isEmpty() && $result->total() > 0 && $page > 1) {
            $page = 1;
            $result = $errors->paginate(page: 1, perPage: self::PER_PAGE, search: $search);
        }

        return response()->json([
            'data' => collect($result->items())->map(fn (SystemError $error): array => $this->present($error))->values()->all(),
            'meta' => [
                'total' => $result->total(),
                'per_page' => $result->perPage(),
                'current_page' => $result->currentPage(),
                'last_page' => $result->lastPage(),
                'from' => $result->firstItem(),
                'to' => $result->lastItem(),
            ],
        ]);
    }

    public function destroy(string $error, SystemErrorRepository $errors, DeleteSystemErrorAction $action): JsonResponse
    {
        $record = $errors->find(EncryptedId::decode($error));
        abort_if($record === null, 404);
        $this->authorizeDelete($record);

        $action->execute($record);

        return response()->json([
            'title' => 'Error deleted.',
        ]);
    }

    public function clear(ClearSystemErrorsAction $action): JsonResponse
    {
        $this->authorizeDeleteAny();

        $deleted = $action->execute();

        return response()->json([
            'deleted' => $deleted,
            'title' => $deleted === 0 ? 'No errors to clear.' : "Cleared {$deleted} error(s).",
        ]);
    }

    private function authorizeViewAny(): void
    {
        Gate::authorize('viewAny', SystemError::class);
    }

    private function authorizeDelete(SystemError $error): void
    {
        Gate::authorize('delete', $error);
    }

    private function authorizeDeleteAny(): void
    {
        Gate::authorize('deleteAny', SystemError::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(SystemError $error): array
    {
        $userLabel = 'System';
        if ($error->user !== null) {
            $name = trim(UserNamePresenter::format($error->user));
            $userLabel = $name !== '' ? $name : (string) $error->user->email;
        }

        $trace = (string) $error->message_stack_trace;
        $url = (string) ($error->url ?? '—');

        return [
            'id' => EncryptedId::encode((int) $error->id),
            'datetime_full' => $error->created_at?->timezone((string) config('app.timezone'))->format('Y-m-d H:i:s') ?? '—',
            'url' => $url,
            'url_preview' => Str::limit($url, 48),
            'user' => $userLabel,
            'message_stack_trace' => $trace,
            'preview' => Str::limit(preg_replace('/\s+/', ' ', $trace) ?? $trace, 120),
        ];
    }
}
