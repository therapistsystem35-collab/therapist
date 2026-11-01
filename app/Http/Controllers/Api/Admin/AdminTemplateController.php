<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\DTO\CreateAdminTemplateData;
use App\Domains\Templates\DTO\UpdateAdminTemplateData;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\TemplateService;
use App\Domains\Therapists\Repositories\TherapistUserSelectRepository;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin template library (Filament Templates).
 */
final class AdminTemplateController
{
    public function index(TemplateService $templates): JsonResponse
    {
        Gate::authorize('viewAny', Template::class);

        return response()->json([
            'data' => $templates->listAllForAdmin()->map(function (Template $template): array {
                $owner = $template->user;
                $isAdminOwner = $owner?->isAdmin() ?? (bool) $template->is_default;
                $type = $template->type instanceof TemplateType
                    ? $template->type
                    : TemplateType::tryFrom((string) $template->type);
                $applies = collect([
                    $template->applies_to_case ? 'Case' : null,
                    $template->applies_to_session ? 'Session' : null,
                ])->filter()->implode(', ');
                $ownerName = $owner?->fullName() ?? '';

                return [
                    'id' => EncryptedId::encode((int) $template->id),
                    'name' => (string) $template->name,
                    'desc' => (string) ($template->desc ?? ''),
                    'is_default' => (bool) $template->is_default,
                    'type' => $type?->value ?? (string) $template->type,
                    'type_label' => $type?->label() ?? ucfirst((string) $template->type),
                    'applies_to' => $applies !== '' ? $applies : 'None',
                    'fields_count' => (int) ($template->fields_count ?? 0),
                    'owner_label' => $owner === null
                        ? 'Unassigned'
                        : ($owner->isAdmin() ? $ownerName.' (Admin)' : $ownerName),
                    'edit' => [
                        'owner_type' => $isAdminOwner ? 'admin' : 'therapist',
                        'therapist_id' => $isAdminOwner || $owner === null ? '' : EncryptedId::encode((int) $owner->id),
                        'name' => (string) $template->name,
                        'desc' => (string) ($template->desc ?? ''),
                        'type' => $type?->value ?? (string) $template->type,
                        'applies_to_case' => (bool) $template->applies_to_case,
                        'applies_to_session' => (bool) $template->applies_to_session,
                    ],
                ];
            })->values()->all(),
        ]);
    }

    public function options(TherapistUserSelectRepository $therapists): JsonResponse
    {
        Gate::authorize('viewAny', Template::class);

        return response()->json([
            'data' => [
                'types' => collect(TemplateType::cases())->map(static fn (TemplateType $type): array => [
                    'value' => $type->value,
                    'label' => $type->label(),
                ])->all(),
                'therapists' => array_map(static fn (array $row): array => [
                    'id' => EncryptedId::encode((int) $row['user_id']),
                    'label' => (string) $row['label'],
                ], $therapists->activeTherapistsForAdminSelectOrderedByLabel()),
            ],
        ]);
    }

    public function store(Request $request, TemplateService $templates): JsonResponse
    {
        Gate::authorize('create', Template::class);
        $validated = $this->validated($request);
        $admin = $request->user();
        abort_unless($admin instanceof User, 403);

        $isAdminOwner = $validated['owner_type'] === 'admin';
        $created = $templates->createAdminTemplate(new CreateAdminTemplateData(
            userId: $isAdminOwner ? (int) $admin->id : EncryptedId::decode((string) $validated['therapist_id']),
            name: trim($validated['name']),
            description: trim($validated['desc']),
            type: $validated['type'],
            appliesToCase: (bool) $validated['applies_to_case'],
            appliesToSession: (bool) $validated['applies_to_session'],
            isDefault: $isAdminOwner,
        ));

        return response()->json(['data' => ['id' => EncryptedId::encode((int) $created->id)]], 201);
    }

    public function update(Request $request, string $template, TemplateService $templates): JsonResponse
    {
        $record = Template::query()->find(EncryptedId::decode($template));
        abort_if($record === null, 404);
        Gate::authorize('update', $record);
        $validated = $this->validated($request);
        $admin = $request->user();
        abort_unless($admin instanceof User, 403);

        $isAdminOwner = $validated['owner_type'] === 'admin';
        $templates->updateAdminTemplate(new UpdateAdminTemplateData(
            templateId: (int) $record->id,
            userId: $isAdminOwner ? (int) $admin->id : EncryptedId::decode((string) $validated['therapist_id']),
            name: trim($validated['name']),
            description: trim($validated['desc']),
            type: $validated['type'],
            appliesToCase: (bool) $validated['applies_to_case'],
            appliesToSession: (bool) $validated['applies_to_session'],
            isDefault: $isAdminOwner,
        ));

        return response()->json(['data' => ['updated' => true]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'owner_type' => ['required', 'string', Rule::in(['admin', 'therapist'])],
            'therapist_id' => ['nullable', 'string', 'required_if:owner_type,therapist'],
            'name' => ['required', 'string', 'min:1', 'max:255'],
            'desc' => ['required', 'string', 'min:1', 'max:5000'],
            'type' => ['required', 'string', Rule::in(TemplateType::values())],
            'applies_to_case' => ['boolean'],
            'applies_to_session' => ['boolean'],
        ], [
            'owner_type.required' => 'Please choose who owns this template.',
            'therapist_id.required_if' => 'Please select an active therapist.',
            'name.required' => 'Template name is required.',
            'desc.required' => 'Description is required.',
            'type.required' => 'Please select a template type.',
        ]);

        if (! ($validated['applies_to_case'] ?? false) && ! ($validated['applies_to_session'] ?? false)) {
            throw ValidationException::withMessages(['applies_to_case' => 'Select at least one template context.']);
        }

        if ($validated['owner_type'] === 'therapist') {
            $userId = EncryptedId::decode((string) $validated['therapist_id']);
            $active = User::query()
                ->whereKey($userId)
                ->where('is_active', true)
                ->where('role', UserRole::Therapist->value)
                ->exists();

            if (! $active) {
                throw ValidationException::withMessages(['therapist_id' => 'Selected therapist is invalid or inactive.']);
            }
        }

        return $validated;
    }
}
