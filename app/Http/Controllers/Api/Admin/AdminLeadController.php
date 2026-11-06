<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\PublicIntake\TherapistLeads\Actions\CreateTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\UpdateTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\DTO\CreateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadFilterData;
use App\Domains\PublicIntake\TherapistLeads\DTO\UpdateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadPhoneException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Repositories\TherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Requests\TherapistLeadRules;
use App\Http\Resources\Admin\Leads\TherapistLeadListResource;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class AdminLeadController
{
    private const int PER_PAGE = 10;

    private const string GONE = 'That lead is no longer available.';

    public function __construct(
        private readonly TherapistLeadRepository $leads,
        private readonly CreateTherapistLeadAction $createLead,
        private readonly UpdateTherapistLeadAction $updateLead,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', TherapistLead::class);

        $filters = $this->filters($request);
        $page = max(1, (int) $request->query('page', 1));
        $paginator = $this->leads->paginate($filters, self::PER_PAGE, $page);

        if ($paginator->isEmpty() && $paginator->total() > 0 && $page > 1) {
            $paginator = $this->leads->paginate($filters, self::PER_PAGE, 1);
        }

        return (new TherapistLeadListResource(collect($paginator->items()), $filters))
            ->additional(['meta' => NumberedPageMeta::of($paginator)])
            ->response();
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', TherapistLead::class);

        $validated = $request->validate(TherapistLeadRules::form(), TherapistLeadRules::messages());

        try {
            $lead = $this->createLead->execute(CreateTherapistLeadData::fromArray($validated));
        } catch (DuplicateTherapistLeadPhoneException|InvalidTherapistLeadDataException $exception) {
            throw ValidationException::withMessages(['phone' => $exception->getMessage()]);
        }

        return MutationResultResource::created((int) $lead->id);
    }

    public function update(Request $request, string $lead): JsonResponse
    {
        $model = $this->find($lead);
        Gate::authorize('update', $model);

        $validated = $request->validate(TherapistLeadRules::form(), TherapistLeadRules::messages());

        try {
            $this->updateLead->execute(UpdateTherapistLeadData::fromArray([
                ...$validated,
                'lead_id' => $model->id,
            ]));
        } catch (ModelNotFoundException) {
            abort(404, self::GONE);
        } catch (DuplicateTherapistLeadPhoneException|InvalidTherapistLeadDataException $exception) {
            throw ValidationException::withMessages(['phone' => $exception->getMessage()]);
        }

        return MutationResultResource::updated();
    }

    public function destroy(string $lead): JsonResponse
    {
        $model = $this->find($lead);
        Gate::authorize('delete', $model);

        if (! $this->leads->delete((int) $model->id)) {
            abort(404, self::GONE);
        }

        return MutationResultResource::deleted();
    }

    private function filters(Request $request): TherapistLeadFilterData
    {
        $search = trim((string) $request->query('search', ''));

        return new TherapistLeadFilterData(
            search: $search !== '' ? $search : null,
            status: TherapistLeadStatus::tryFrom((string) $request->query('status', 'all')),
            source: TherapistLeadSource::tryFrom((string) $request->query('source', 'all')),
            overdueOnly: $request->boolean('overdue'),
        );
    }

    private function find(string $lead): TherapistLead
    {
        $model = $this->leads->find(EncryptedId::decode($lead));

        if ($model === null) {
            abort(404, self::GONE);
        }

        return $model;
    }
}
