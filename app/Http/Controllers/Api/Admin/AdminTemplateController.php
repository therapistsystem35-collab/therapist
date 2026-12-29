<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\DTO\CreateAdminTemplateData;
use App\Domains\Templates\DTO\UpdateAdminTemplateData;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Requests\AdminTemplateRules;
use App\Domains\Templates\Services\TemplateService;
use App\Domains\Templates\Support\TemplateBuilderFields;
use App\Domains\Therapists\Repositories\TherapistUserSelectRepository;
use App\Domains\Users\Models\User;
use App\Http\Data\Admin\Templates\AdminTemplateCardData;
use App\Http\Data\Admin\Templates\AdminTemplateOptionsData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Admin template library.
 */
final class AdminTemplateController
{
    public function __construct(
        private readonly TemplateService $templates,
        private readonly TherapistUserSelectRepository $therapists,
    ) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Template::class);

        return new JsonResponse(['data' => $this->templates->listAllForAdmin()->map(static fn (Template $template): AdminTemplateCardData => AdminTemplateCardData::forTemplate($template))->values()->all()]);
    }

    public function options(): JsonResponse
    {
        Gate::authorize('viewAny', Template::class);

        return new JsonResponse(['data' => AdminTemplateOptionsData::forTherapists(
            $this->therapists->activeTherapistsForAdminSelectOrderedByLabel(),
            TemplateBuilderFields::emptyRow(),
        )]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Template::class);
        [$validated, $ownerId, $isAdminOwner] = $this->validated($request);
        // Fields are optional: no rows keeps the metadata-only create (the normalizer rejects an empty list).
        $rows = $validated['fields'] ?? [];

        $created = $this->templates->createAdminTemplate(new CreateAdminTemplateData(
            userId: $ownerId,
            name: trim($validated['name']),
            description: trim($validated['desc']),
            type: $validated['type'],
            appliesToCase: (bool) $validated['applies_to_case'],
            appliesToSession: (bool) $validated['applies_to_session'],
            isDefault: $isAdminOwner,
            fields: $rows === [] ? [] : TemplateBuilderFields::normalize($rows),
        ));

        return MutationResultResource::created((int) $created->id);
    }

    public function update(Request $request, string $template): JsonResponse
    {
        $record = $this->templates->findWithFields(EncryptedId::decode($template));
        abort_if($record === null, 404);
        Gate::authorize('update', $record);
        [$validated, $ownerId, $isAdminOwner] = $this->validated($request);

        $this->templates->updateAdminTemplate(new UpdateAdminTemplateData(
            templateId: (int) $record->id,
            userId: $ownerId,
            name: trim($validated['name']),
            description: trim($validated['desc']),
            type: $validated['type'],
            appliesToCase: (bool) $validated['applies_to_case'],
            appliesToSession: (bool) $validated['applies_to_session'],
            isDefault: $isAdminOwner,
        ));

        return MutationResultResource::updated();
    }

    /**
     * @return array{0: array<string, mixed>, 1: int, 2: bool} validated fields, owner user id, admin-owned
     */
    private function validated(Request $request): array
    {
        $validated = $request->validate(AdminTemplateRules::rules(), AdminTemplateRules::messages());

        if (! ($validated['applies_to_case'] ?? false) && ! ($validated['applies_to_session'] ?? false)) {
            throw ValidationException::withMessages(['applies_to_case' => 'Select at least one template context.']);
        }

        $admin = $request->user();
        abort_unless($admin instanceof User, 403);

        if ($validated['owner_type'] === 'admin') {
            return [$validated, (int) $admin->id, true];
        }

        $therapistId = EncryptedId::decode((string) $validated['therapist_id']);

        if (! $this->therapists->isActiveTherapistUser($therapistId)) {
            throw ValidationException::withMessages(['therapist_id' => 'Selected therapist is invalid or inactive.']);
        }

        return [$validated, $therapistId, false];
    }
}
