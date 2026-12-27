<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\AgenticAi\Actions\CreateCaseAgentBriefLimitAction;
use App\Core\AgenticAi\Actions\ToggleCaseAgentBriefLimitStatusAction;
use App\Core\AgenticAi\Actions\UpdateCaseAgentBriefLimitAction;
use App\Core\AgenticAi\DTO\CaseAgentBriefLimitFilterData;
use App\Core\AgenticAi\DTO\CreateCaseAgentBriefLimitData;
use App\Core\AgenticAi\DTO\UpdateCaseAgentBriefLimitData;
use App\Core\AgenticAi\Enums\CaseAgentBriefLimitStatus;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefLimitBelowUsageException;
use App\Core\AgenticAi\Models\CaseAgentBriefLimit;
use App\Core\AgenticAi\Repositories\CaseAgentBriefLimitRepository;
use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Core\AgenticAi\Requests\CreateCaseAgentBriefLimitRules;
use App\Core\AgenticAi\Requests\UpdateCaseAgentBriefLimitRules;
use App\Core\Support\EncryptedId;
use App\Http\Data\Admin\CaseBriefLimits\CaseBriefLimitListData;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\NumberedPageMeta;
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
        $filters = new CaseAgentBriefLimitFilterData(
            search: $search !== '' ? $search : null,
            status: CaseAgentBriefLimitStatus::tryFrom($status),
        );

        $paginator = $this->limits->paginate($filters, $page, self::PER_PAGE);

        if ($paginator->isEmpty() && $paginator->total() > 0 && $page > 1) {
            $paginator = $this->limits->paginate($filters, 1, self::PER_PAGE);
        }

        return new JsonResponse([
            'data' => CaseBriefLimitListData::forPage(
                rows: array_values($paginator->items()),
                eligibleTherapists: $this->limits->eligibleTherapistOptions(),
                defaultLimit: $this->usage->defaultLimit(),
                search: $search,
                status: $status,
            ),
            'meta' => NumberedPageMeta::of($paginator),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', CaseAgentBriefLimit::class);

        $validated = $request->validate(CreateCaseAgentBriefLimitRules::rules(), CreateCaseAgentBriefLimitRules::messages());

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
            throw ValidationException::withMessages(['therapist_id' => $exception->getMessage()]);
        }

        return MutationResultResource::created((int) $limit->id);
    }

    public function update(Request $request, string $limit): JsonResponse
    {
        $model = $this->find($limit);
        Gate::authorize('update', $model);

        $used = $this->usage->usedCount((int) $model->therapist_id);
        $validated = $request->validate(UpdateCaseAgentBriefLimitRules::rules($used), UpdateCaseAgentBriefLimitRules::messages($used));

        try {
            $this->updateLimit->execute(new UpdateCaseAgentBriefLimitData(
                limitId: (int) $model->id,
                requestLimit: (int) $validated['request_limit'],
                actorId: (int) $request->user()?->id,
            ));
        } catch (CaseAgentBriefLimitBelowUsageException $exception) {
            throw ValidationException::withMessages(['request_limit' => $exception->getMessage()]);
        } catch (ModelNotFoundException) {
            abort(404, 'That limit could not be found.');
        }

        return MutationResultResource::updated();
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

        return MutationResultResource::of([
            'id' => EncryptedId::encode((int) $updated->id),
            'status' => $updated->status->value,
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
