<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Export\ExportResponse;
use App\Core\Support\EncryptedId;
use App\Domains\PublicIntake\TherapistLeads\Actions\BulkDeleteTherapistLeadsAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\BulkUpdateTherapistLeadsAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\CreateTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\DeleteTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\ExportTherapistLeadsAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\ImportTherapistLeadsAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\UpdateTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\UpdateTherapistLeadFollowUpAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\UpdateTherapistLeadStatusAction;
use App\Domains\PublicIntake\TherapistLeads\DTO\CreateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadBulkActionData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadBulkUpdateData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadFilterData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportData;
use App\Domains\PublicIntake\TherapistLeads\DTO\UpdateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadEmailException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadInstagramException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadPhoneException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\TherapistLeadImportException;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Repositories\TherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Requests\TherapistLeadChangeRules;
use App\Domains\PublicIntake\TherapistLeads\Requests\TherapistLeadImportRules;
use App\Domains\PublicIntake\TherapistLeads\Requests\TherapistLeadListRules;
use App\Domains\PublicIntake\TherapistLeads\Requests\TherapistLeadRules;
use App\Domains\PublicIntake\TherapistLeads\Services\TherapistLeadImportService;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadContactResolver;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadDate;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadImportFileStore;
use App\Http\Resources\Admin\Leads\TherapistLeadImportPreviewResource;
use App\Http\Resources\Admin\Leads\TherapistLeadImportResultResource;
use App\Http\Resources\Admin\Leads\TherapistLeadListResource;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class AdminLeadController
{
    private const string GONE = 'That lead is no longer available.';

    public function __construct(
        private readonly TherapistLeadRepository $leads,
        private readonly CreateTherapistLeadAction $createLead,
        private readonly UpdateTherapistLeadAction $updateLead,
        private readonly DeleteTherapistLeadAction $deleteLead,
        private readonly UpdateTherapistLeadStatusAction $updateStatus,
        private readonly UpdateTherapistLeadFollowUpAction $updateFollowUp,
        private readonly BulkUpdateTherapistLeadsAction $bulkUpdate,
        private readonly BulkDeleteTherapistLeadsAction $bulkDelete,
        private readonly ExportTherapistLeadsAction $exportLeads,
        private readonly ImportTherapistLeadsAction $importLeads,
        private readonly TherapistLeadImportService $importService,
        private readonly TherapistLeadImportFileStore $importFiles,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', TherapistLead::class);

        $validated = $request->validate(TherapistLeadListRules::rules());
        $filters = TherapistLeadFilterData::fromArray(TherapistLeadListRules::filterInput($validated));
        $page = max(1, (int) ($validated['page'] ?? 1));
        $paginator = $this->leads->paginate($filters, $filters->perPage, $page);

        if ($paginator->isEmpty() && $paginator->total() > 0 && $page > 1) {
            $paginator = $this->leads->paginate($filters, $filters->perPage, 1);
        }

        return (new TherapistLeadListResource(
            collect($paginator->items()),
            $filters,
            $this->leads->stats(),
            $this->leads->regionOptions(),
            $this->leads->importBatchOptions(),
        ))
            ->additional(['meta' => NumberedPageMeta::of($paginator)])
            ->response();
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', TherapistLead::class);

        $validated = $request->validate(TherapistLeadRules::form(), TherapistLeadRules::formMessages());

        try {
            $lead = $this->createLead->execute(CreateTherapistLeadData::fromArray($validated));
        } catch (DuplicateTherapistLeadPhoneException|DuplicateTherapistLeadInstagramException|DuplicateTherapistLeadEmailException|InvalidTherapistLeadDataException $exception) {
            throw $this->contactError($exception);
        }

        return MutationResultResource::created((int) $lead->id);
    }

    public function update(Request $request, string $lead): JsonResponse
    {
        $model = $this->find($lead);
        Gate::authorize('update', $model);

        $validated = $request->validate(TherapistLeadRules::form(), TherapistLeadRules::formMessages());

        try {
            $this->updateLead->execute(UpdateTherapistLeadData::fromArray([
                ...$validated,
                'lead_id' => $model->id,
            ]));
        } catch (ModelNotFoundException) {
            abort(404, self::GONE);
        } catch (DuplicateTherapistLeadPhoneException|DuplicateTherapistLeadInstagramException|DuplicateTherapistLeadEmailException|InvalidTherapistLeadDataException $exception) {
            throw $this->contactError($exception);
        }

        return MutationResultResource::updated();
    }

    public function destroy(Request $request, string $lead): JsonResponse
    {
        $model = $this->find($lead);
        Gate::authorize('delete', $model);

        try {
            $this->deleteLead->execute((int) $model->id, $request->user()?->id);
        } catch (ModelNotFoundException) {
            abort(404, self::GONE);
        }

        return MutationResultResource::deleted();
    }

    public function status(Request $request, string $lead): JsonResponse
    {
        $model = $this->find($lead);
        Gate::authorize('update', $model);

        $validated = $request->validate(TherapistLeadChangeRules::status());

        try {
            $this->updateStatus->execute((int) $model->id, TherapistLeadStatus::from($validated['status']));
        } catch (ModelNotFoundException) {
            abort(404, self::GONE);
        }

        return MutationResultResource::updated();
    }

    public function followUp(Request $request, string $lead): JsonResponse
    {
        $model = $this->find($lead);
        Gate::authorize('update', $model);

        $validated = $request->validate(TherapistLeadChangeRules::followUp());

        try {
            $this->updateFollowUp->execute((int) $model->id, $validated['follow_up_date']);
        } catch (ModelNotFoundException) {
            abort(404, self::GONE);
        } catch (InvalidTherapistLeadDataException $exception) {
            throw ValidationException::withMessages(['follow_up_date' => $exception->getMessage()]);
        }

        return MutationResultResource::updated();
    }

    public function bulkUpdate(Request $request): JsonResponse
    {
        Gate::authorize('updateAny', TherapistLead::class);

        $validated = $request->validate(TherapistLeadChangeRules::bulk());
        $status = isset($validated['status']) ? TherapistLeadStatus::from($validated['status']) : null;

        try {
            $count = $this->bulkUpdate->execute(TherapistLeadBulkUpdateData::make(
                leadIds: $this->decodeIds($validated['ids']),
                status: $status,
                changeFollowUp: (bool) ($validated['change_follow_up'] ?? false),
                followUpDate: $validated['follow_up_date'] ?? null,
                actorId: $request->user()?->id,
            ));
        } catch (InvalidTherapistLeadDataException $exception) {
            throw ValidationException::withMessages(['ids' => $exception->getMessage()]);
        }

        return MutationResultResource::of(['updated' => true, 'count' => $count]);
    }

    public function bulkDestroy(Request $request): JsonResponse
    {
        Gate::authorize('deleteAny', TherapistLead::class);

        $validated = $request->validate(TherapistLeadChangeRules::selection());

        try {
            $count = $this->bulkDelete->execute(TherapistLeadBulkActionData::fromIds(
                $this->decodeIds($validated['ids']),
                $request->user()?->id,
            ));
        } catch (InvalidTherapistLeadDataException $exception) {
            throw ValidationException::withMessages(['ids' => $exception->getMessage()]);
        }

        return MutationResultResource::of(['deleted' => true, 'count' => $count]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', TherapistLead::class);

        $validated = $request->validate(TherapistLeadChangeRules::selection());

        try {
            $binary = $this->exportLeads->execute(TherapistLeadBulkActionData::fromIds(
                $this->decodeIds($validated['ids']),
                $request->user()?->id,
            ));
        } catch (InvalidTherapistLeadDataException $exception) {
            throw ValidationException::withMessages(['ids' => $exception->getMessage()]);
        }

        return ExportResponse::stream($binary);
    }

    /**
     * Step one of the import: keep the upload on the server and say what confirming it would do.
     */
    public function importPreview(Request $request): JsonResponse
    {
        Gate::authorize('create', TherapistLead::class);

        $request->validate(TherapistLeadImportRules::preview());

        $adminId = (int) $request->user()?->id;
        $file = $request->file('file');
        $stored = $this->importFiles->put($adminId, $file);

        try {
            $preview = $this->importService->preview($stored['path'], (string) $file->getClientOriginalName());
        } catch (TherapistLeadImportException $exception) {
            $this->importFiles->forget($adminId, $stored['token']);

            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        return (new TherapistLeadImportPreviewResource($preview, $stored['token']))->response();
    }

    /**
     * Step two: the same server-side file is read again; nothing the client previewed is trusted.
     */
    public function importConfirm(Request $request): JsonResponse
    {
        Gate::authorize('create', TherapistLead::class);

        $validated = $request->validate(TherapistLeadImportRules::confirm());

        $adminId = (int) $request->user()?->id;
        $path = $this->importFiles->path($adminId, $validated['token']);

        if ($path === null) {
            throw ValidationException::withMessages(['token' => 'This import has expired. Upload the file again.']);
        }

        try {
            $result = $this->importLeads->execute(new TherapistLeadImportData(
                path: $path,
                originalFileName: (string) ($validated['file_name'] ?? 'leads.xlsx'),
                actorId: $adminId,
            ));
        } catch (TherapistLeadImportException $exception) {
            throw ValidationException::withMessages(['token' => $exception->getMessage()]);
        } finally {
            $this->importFiles->forget($adminId, $validated['token']);
        }

        return (new TherapistLeadImportResultResource($result))->response();
    }

    /**
     * @param  array<int, mixed>  $ids  encrypted ids from the page; anything that is not one of ours is dropped
     * @return list<int>
     */
    private function decodeIds(array $ids): array
    {
        $decoded = [];

        foreach ($ids as $id) {
            $value = is_string($id) ? EncryptedId::tryDecode($id) : null;

            if ($value !== null) {
                $decoded[] = $value;
            }
        }

        return $decoded;
    }

    private function contactError(Throwable $exception): ValidationException
    {
        $field = match (true) {
            $exception instanceof DuplicateTherapistLeadInstagramException => 'instagram_handle',
            $exception instanceof DuplicateTherapistLeadEmailException => 'email',
            $exception->getMessage() === TherapistLeadContactResolver::MESSAGE_INSTAGRAM_INVALID => 'instagram_handle',
            $exception->getMessage() === TherapistLeadContactResolver::MESSAGE_EMAIL_INVALID => 'email',
            $exception->getMessage() === TherapistLeadContactResolver::MESSAGE_WEBSITE_INVALID => 'website',
            $exception->getMessage() === TherapistLeadDate::MESSAGE_INVALID => 'follow_up_date',
            default => 'phone',
        };

        return ValidationException::withMessages([$field => $exception->getMessage()]);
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
