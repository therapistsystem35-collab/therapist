<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Users\Models\User;
use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\DTO\UpdateCustomTemplateData;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\TemplateService;
use App\Domains\Templates\Support\SurveyJsTemplateMapper;
use App\Domains\Templates\Support\TemplateAnswerValidator;
use App\Filament\Physio\Templates\TemplateManagementHold;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Physio template editor (F20). The designer is the custom field builder; SurveyJS renders the preview.
 * Field names stay newTemplate_* so a 422 matches the Livewire editor.
 */
final class PhysioTemplateEditorController
{
    public function __construct(
        private readonly TemplateService $templates,
        private readonly SurveyJsTemplateMapper $survey,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $userId = $this->therapistId($request);
        $this->assertOpen();
        $encoded = $request->query('template_id');
        if (! is_string($encoded) || $encoded === '') {
            Gate::authorize('create', Template::class);

            return response()->json($this->draft(null, $userId));
        }

        $template = $this->templates->findVisibleToTherapist(EncryptedId::decode($encoded), $userId);
        abort_if($template === null, 404);
        Gate::authorize('view', $template);

        return response()->json($this->draft($template, $userId));
    }

    public function store(Request $request): JsonResponse
    {
        $userId = $this->therapistId($request);
        $this->assertOpen();
        $encoded = $request->input('template_id');
        $existing = null;
        if (is_string($encoded) && $encoded !== '') {
            $existing = $this->templates->findVisibleToTherapist(EncryptedId::decode($encoded), $userId);
            abort_if($existing === null, 404);
            if (! $this->templates->canEditCustomTemplateMetadata($existing, $userId)) {
                return response()->json(['message' => 'This template cannot be edited.'], 422);
            }
            Gate::authorize('update', $existing);
        } else {
            Gate::authorize('create', Template::class);
        }

        $status = TemplatePublicationStatus::tryFrom((string) $request->input('publication', 'draft'));
        if ($status === null) {
            throw ValidationException::withMessages(['status' => 'Choose draft or published.']);
        }

        $validated = $request->validate([
            'newTemplate_name' => ['required', 'string', 'min:1', 'max:255'],
            'newTemplate_appliesToCase' => ['boolean', function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                if ($request->boolean('newTemplate_appliesToCase') || $request->boolean('newTemplate_appliesToSession')) {
                    return;
                }
                $fail('Select at least one template context.');
            }],
            'newTemplate_appliesToSession' => ['boolean'],
            'newTemplate_allowsRepeat' => ['boolean'],
            'newTemplate_desc' => ['nullable', 'string', 'max:5000'],
            'newTemplate_fields' => ['required', 'array', 'min:1'],
            'newTemplate_fields.*.type' => ['required', TemplateFieldType::validationInRule()],
        ], [
            'newTemplate_name.required' => 'Template name is required.',
            'newTemplate_name.min' => 'Template name is required.',
            'newTemplate_name.max' => 'Template name may not exceed 255 characters.',
            'newTemplate_desc.max' => 'Description may not exceed 5000 characters.',
            'newTemplate_fields.required' => 'Add at least one field.',
            'newTemplate_fields.min' => 'Add at least one field.',
            'newTemplate_fields.*.type.required' => 'Field type is required.',
            'newTemplate_fields.*.type.in' => 'Invalid field type selected.',
        ]);

        $previous = $existing?->status instanceof TemplatePublicationStatus
            ? $existing->status->value
            : TemplatePublicationStatus::Draft->value;
        $fields = $this->templates->normalizeCustomTemplateFields($request->input('newTemplate_fields', []));
        $description = $this->blank($validated['newTemplate_desc'] ?? null);

        try {
            $template = $existing === null
                ? $this->templates->createCustomTemplate(new CreateCustomTemplateData(
                    therapistId: $userId,
                    name: trim((string) $validated['newTemplate_name']),
                    description: $description,
                    appliesToCase: (bool) $validated['newTemplate_appliesToCase'],
                    appliesToSession: (bool) $validated['newTemplate_appliesToSession'],
                    fields: $fields,
                    status: $status,
                    allowsRepeat: (bool) $validated['newTemplate_allowsRepeat'],
                ))
                : $this->templates->updateCustomTemplate(new UpdateCustomTemplateData(
                    templateId: (int) $existing->id,
                    therapistId: $userId,
                    name: trim((string) $validated['newTemplate_name']),
                    description: $description,
                    appliesToCase: (bool) $validated['newTemplate_appliesToCase'],
                    appliesToSession: (bool) $validated['newTemplate_appliesToSession'],
                    fields: $fields,
                    status: $status,
                    allowsRepeat: (bool) $validated['newTemplate_allowsRepeat'],
                ));
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $throwable) {
            report($throwable);
            $message = trim($throwable->getMessage());

            return response()->json([
                'message' => $message !== '' ? $message : 'Template could not be saved.',
            ], 422);
        }

        $message = match (true) {
            $status === TemplatePublicationStatus::Published && $previous === TemplatePublicationStatus::Published->value => 'Changes saved.',
            $status === TemplatePublicationStatus::Published => 'Template published.',
            $previous === TemplatePublicationStatus::Published->value => 'Template returned to draft.',
            default => 'Draft saved.',
        };

        return response()->json([
            'data' => ['message' => $message],
            'template' => $this->draft($template, $userId),
        ], $existing === null ? 201 : 200);
    }

    /**
     * @return array<string, mixed>
     */
    private function draft(?Template $template, int $userId): array
    {
        $readOnly = $template !== null && ! $this->templates->canEditCustomTemplateMetadata($template, $userId);
        $fields = $template !== null
            ? $this->templates->builderFieldRowsFromTemplate($template)
            : [$this->templates->emptyBuilderFieldRow()];
        $status = $template?->status instanceof TemplatePublicationStatus
            ? $template->status->value
            : TemplatePublicationStatus::Draft->value;
        $canSaveDraft = ! $readOnly && (
            $template === null
            || $status !== TemplatePublicationStatus::Published->value
            || ! $this->templates->hasAnsweredData($template)
        );

        return [
            'id' => $template !== null ? EncryptedId::encode((int) $template->id) : null,
            'read_only' => $readOnly,
            'can_save_draft' => $canSaveDraft,
            'status' => $status,
            'status_label' => TemplatePublicationStatus::tryFrom($status)?->label() ?? 'Draft',
            'newTemplate_name' => (string) ($template->name ?? ''),
            'newTemplate_desc' => $template?->desc,
            'newTemplate_appliesToCase' => (bool) ($template->applies_to_case ?? true),
            'newTemplate_appliesToSession' => (bool) ($template->applies_to_session ?? false),
            'newTemplate_allowsRepeat' => (bool) ($template->allows_repeat ?? true),
            'newTemplate_fields' => $fields,
            'locked_field_ids' => $template !== null ? $this->templates->answeredFieldIds($template) : [],
            'empty_field' => $this->templates->emptyBuilderFieldRow(),
            'type_options' => collect(TemplateFieldType::creatable())
                ->reject(static fn (TemplateFieldType $type): bool => $type === TemplateFieldType::Section)
                ->map(static fn (TemplateFieldType $type): array => [
                    'value' => $type->value,
                    'label' => $type->builderMenuLabel(),
                ])->values()->all(),
            'option_types' => TemplateFieldType::optionBearingValues(),
            'scale_type' => TemplateFieldType::Scale->value,
            'scale_min' => TemplateAnswerValidator::SCALE_VALUE_MIN,
            'scale_max' => TemplateAnswerValidator::SCALE_VALUE_MAX,
            'preview' => $this->survey->fromBuilderRows($fields, (string) ($template->name ?? '')),
            'links' => ['library' => '/physio-dashboard/templates'],
        ];
    }

    private function therapistId(Request $request): int
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPhysioTherapist(), 403);

        return (int) $user->id;
    }

    private function assertOpen(): void
    {
        abort_if(TemplateManagementHold::active(), 403, 'Template management is temporarily unavailable.');
    }

    private function blank(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }
}
