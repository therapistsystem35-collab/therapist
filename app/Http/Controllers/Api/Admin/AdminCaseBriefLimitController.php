<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\AgenticAi\Actions\CreateCaseAgentBriefLimitAction;
use App\Core\AgenticAi\Actions\ToggleCaseAgentBriefLimitStatusAction;
use App\Core\AgenticAi\Actions\UpdateCaseAgentBriefLimitAction;
use App\Core\AgenticAi\DTO\CaseAgentBriefLimitFilterData;
use App\Core\AgenticAi\DTO\CaseAgentBriefLimitRowData;
use App\Core\AgenticAi\DTO\CreateCaseAgentBriefLimitData;
use App\Core\AgenticAi\DTO\UpdateCaseAgentBriefLimitData;
use App\Core\AgenticAi\Enums\CaseAgentBriefLimitStatus;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefLimitBelowUsageException;
use App\Core\AgenticAi\Models\CaseAgentBriefLimit;
use App\Core\AgenticAi\Repositories\CaseAgentBriefLimitRepository;
use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Core\AgenticAi\Requests\UpdateCaseAgentBriefLimitRules;
use App\Core\Support\EncryptedId;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class AdminCaseBriefLimitController
{
    private const int PER_PAGE = 15;

    public function __construct(
        private readonly CaseAgentBriefLimitRepository $limits,
        private readonly CaseAgentBriefUsageRepository $usage,
        private readonly CreateCaseAgentBriefLimitAction $createLimit,
        private readonly UpdateCaseAgentBriefLimitAction $updateLimit,
        private readonly ToggleCaseAgentBriefLimitStatusAction $toggleLimit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', CaseAgentBriefLimit::class);

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'all');
        $status = CaseAgentBriefLimitStatus::tryFrom($status) !== null ? $status : 'all';
        $page = max(1, (int) $request->query('page', 1));

        $paginator = $this->limits->paginate(
            new CaseAgentBriefLimitFilterData(
                search: $search !== '' ? $search : null,
                status: CaseAgentBriefLimitStatus::tryFrom($status),
            ),
            $page,
            self::PER_PAGE,
        );

        if ($paginator->isEmpty() && $paginator->total() > 0 && $page > 1) {
            $page = 1;
            $paginator = $this->limits->paginate(
                new CaseAgentBriefLimitFilterData(
                    search: $search !== '' ? $search : null,
                    status: CaseAgentBriefLimitStatus::tryFrom($status),
                ),
                $page,
                self::PER_PAGE,
            );
        }

        return response()->json([
            'data' => [
                'rows' => collect($paginator->items())
                    ->map(fn (CaseAgentBriefLimitRowData $row): array => $row->toArray())
                    ->values()
                    ->all(),
                'eligible_therapists' => $this->limits->eligibleTherapistOptions(),
                'default_limit' => $this->usage->defaultLimit(),
                'max_limit' => CaseAgentBriefLimit::MAX_LIMIT,
                'filters' => [
                    'search' => $search,
                    'status' => $status,
                    'has_active_filters' => $search !== '' || $status !== 'all',
                ],
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', CaseAgentBriefLimit::class);

        $validated = $request->validate([
            'therapist_id' => ['required', 'string'],
            'request_limit' => ['required', 'integer', 'min:1', 'max:'.CaseAgentBriefLimit::MAX_LIMIT],
        ], [
            'therapist_id.required' => 'Select a therapist.',
            'request_limit.required' => 'Enter a request limit.',
            'request_limit.integer' => 'Limit must be a whole number.',
            'request_limit.min' => 'Limit must be at least 1.',
            'request_limit.max' => 'Limit must not exceed '.CaseAgentBriefLimit::MAX_LIMIT.'.',
        ]);

        $therapistUserId = EncryptedId::decode((string) $validated['therapist_id']);

        if (! in_array($therapistUserId, $this->limits->eligibleTherapistUserIds(), true)) {
            throw ValidationException::withMessages([
                'therapist_id' => 'That therapist cannot be added, or already has a limit.',
            ]);
        }

        try {
            $limit = $this->createLimit->execute(new CreateCaseAgentBriefLimitData(
                therapistUserId: $therapistUserId,
                requestLimit: (int) $validated['request_limit'],
                actorId: (int) $request->user()?->id,
            ));
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'therapist_id' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'message' => 'Case brief access added.',
            'data' => [
                'id' => EncryptedId::encode((int) $limit->id),
                'request_limit' => (int) $limit->request_limit,
                'status' => $limit->status->value,
            ],
        ]);
    }

    public function update(Request $request, string $limit): JsonResponse
    {
        $model = $this->find($limit);
        Gate::authorize('update', $model);

        $used = $this->usage->usedCount((int) $model->therapist_id);
        $messages = UpdateCaseAgentBriefLimitRules::messages($used);

        $validated = $request->validate([
            'request_limit' => UpdateCaseAgentBriefLimitRules::rules($used)['editData.requestLimit'],
        ], [
            'request_limit.required' => $messages['editData.requestLimit.required'],
            'request_limit.integer' => $messages['editData.requestLimit.integer'],
            'request_limit.min' => $messages['editData.requestLimit.min'],
            'request_limit.max' => $messages['editData.requestLimit.max'],
        ]);

        try {
            $updated = $this->updateLimit->execute(new UpdateCaseAgentBriefLimitData(
                limitId: (int) $model->id,
                requestLimit: (int) $validated['request_limit'],
                actorId: (int) $request->user()?->id,
            ));
        } catch (CaseAgentBriefLimitBelowUsageException $exception) {
            throw ValidationException::withMessages([
                'request_limit' => $exception->getMessage(),
            ]);
        } catch (ModelNotFoundException) {
            abort(404, 'That limit could not be found.');
        }

        return response()->json([
            'message' => 'Request limit updated.',
            'data' => [
                'id' => EncryptedId::encode((int) $updated->id),
                'request_limit' => (int) $updated->request_limit,
            ],
        ]);
    }

    public function toggle(Request $request, string $limit): JsonResponse
    {
        $model = $this->find($limit);
        Gate::authorize('update', $model);

        try {
            $updated = $this->toggleLimit->execute((int) $model->id, (int) $request->user()?->id);
        } catch (ModelNotFoundException) {
            abort(404, 'That limit could not be found.');
        }

        return response()->json([
            'message' => $updated->status === CaseAgentBriefLimitStatus::Active
                ? 'Case brief access is active.'
                : 'Case brief access is inactive.',
            'data' => [
                'id' => EncryptedId::encode((int) $updated->id),
                'status' => $updated->status->value,
            ],
        ]);
    }

    private function find(string $encrypted): CaseAgentBriefLimit
    {
        $limit = $this->limits->find(EncryptedId::decode($encrypted));

        if ($limit === null) {
            abort(404);
        }

        return $limit;
    }
}
