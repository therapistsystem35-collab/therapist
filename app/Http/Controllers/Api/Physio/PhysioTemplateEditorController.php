<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\BlankToNull;
use App\Core\Support\EncryptedId;
use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\DTO\UpdateCustomTemplateData;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Presenters\TemplateEditorPresenter;
use App\Domains\Templates\Requests\PreviewTemplateRules;
use App\Domains\Templates\Requests\SaveCustomTemplateRules;
use App\Domains\Templates\Services\TemplateService;
use App\Domains\Templates\Support\TemplateBuilderFields;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\Physio\Templates\TemplateEditorResource;
use App\Http\Resources\Physio\Templates\TemplatePreviewResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Physio template editor (F20). The designer is the custom field builder; SurveyJS renders the preview.
 * Field names stay newTemplate_* so a 422 matches the React editor; a template that cannot be edited or
 * saved is a 422 on `template`. A save answers
 * `{data: {message, template}}` (201 for a new template).
 */
final class PhysioTemplateEditorController
{
    public function __construct(
        private readonly TemplateService $templates,
        private readonly TemplateEditorPresenter $editor,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $userId = (int) PhysioRecords::therapist()->id;
        $encoded = $request->query('template_id');
        if (! is_string($encoded) || $encoded === '') {
            Gate::authorize('create', Template::class);

            return (new TemplateEditorResource($this->editor->draft(null, $userId)))->response();
        }

        $template = $this->templates->findVisibleToTherapist(EncryptedId::decode($encoded), $userId);
        abort_if($template === null, 404);
        Gate::authorize('view', $template);

        return (new TemplateEditorResource($this->editor->draft($template, $userId)))->response();
    }

    /**
     * The live preview of unsaved rows: the same SurveyJS mapping a save would show, nothing stored.
     */
    public function preview(Request $request): JsonResponse
    {
        Gate::authorize('create', Template::class);

        $validated = $request->validate(PreviewTemplateRules::rules());

        /** @var array<int, mixed> $rows */
        $rows = $validated['newTemplate_fields'];

        return (new TemplatePreviewResource($this->editor->preview($rows, (string) ($validated['newTemplate_name'] ?? ''))))->response();
    }

    public function store(Request $request): JsonResponse
    {
        $userId = (int) PhysioRecords::therapist()->id;
        $encoded = $request->input('template_id');
        $existing = null;
        if (is_string($encoded) && $encoded !== '') {
            $existing = $this->templates->findVisibleToTherapist(EncryptedId::decode($encoded), $userId);
            abort_if($existing === null, 404);
            if (! $this->templates->canEditCustomTemplateMetadata($existing, $userId)) {
                throw ValidationException::withMessages(['template' => 'This template cannot be edited.']);
            }
            Gate::authorize('update', $existing);
        } else {
            Gate::authorize('create', Template::class);
        }

        $status = TemplatePublicationStatus::tryFrom((string) $request->input('publication', 'draft'));
        if ($status === null) {
            throw ValidationException::withMessages(['status' => 'Choose draft or published.']);
        }

        $validated = $request->validate(
            SaveCustomTemplateRules::rules(
                $request->boolean('newTemplate_appliesToCase') || $request->boolean('newTemplate_appliesToSession'),
            ),
            SaveCustomTemplateRules::messages(),
        );

        $fields = TemplateBuilderFields::normalize($request->input('newTemplate_fields', []));
        $description = BlankToNull::string($validated['newTemplate_desc'] ?? null);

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
            throw ValidationException::withMessages(['template' => $message !== '' ? $message : 'Template could not be saved.']);
        }

        return (new TemplateEditorResource($this->editor->draft($template, $userId)))
            ->response()
            ->setStatusCode($existing === null ? 201 : 200);
    }
}
