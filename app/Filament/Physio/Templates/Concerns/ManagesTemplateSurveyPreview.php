<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates\Concerns;

use App\Domains\Templates\Services\TemplateService;
use App\Domains\Templates\Support\SurveyJsTemplateMapper;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * SurveyJS fill-preview chrome for {@see \App\Filament\Physio\Templates\EditTemplate}.
 */
trait ManagesTemplateSurveyPreview
{
    /** @var array<string, mixed> */
    public array $previewSurveyJson = [];

    /** @var list<array<string, mixed>> */
    #[Locked]
    public array $previewNormalizedFields = [];

    /** @var array<string, string> */
    public array $previewFillErrors = [];

    /**
     * @param  array<string, mixed>  $surveyJson
     */
    public function previewFromSurvey(array $surveyJson): void
    {
        $this->newTemplate_fields = (new SurveyJsTemplateMapper)->toBuilderRows($surveyJson);
        $this->previewTemplate();
    }

    public function previewTemplate(): void
    {
        try {
            $fields = app(TemplateService::class)->normalizeCustomTemplateFields($this->newTemplate_fields);
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);
            $this->resetPreviewFill();

            throw $exception;
        }

        $this->previewNormalizedFields = $fields;
        $this->previewFillErrors = [];
        $this->previewSurveyJson = (new SurveyJsTemplateMapper)->fromDraftFields(
            $fields,
            trim($this->newTemplate_name),
        );

        $this->dispatch('open-template-survey-preview', schema: $this->previewSurveyJson);
    }

    /**
     * @param  array<string, mixed>  $surveyData
     */
    public function completePreviewFill(array $surveyData): void
    {
        if ($this->previewNormalizedFields === []) {
            return;
        }

        $errors = app(TemplateService::class)->validatePreviewSurveyAnswers(
            $this->previewNormalizedFields,
            $surveyData,
        );

        if ($errors !== []) {
            $this->previewFillErrors = $errors;
            $this->dispatch('template-survey-preview-errors', errors: $errors);

            return;
        }

        $this->previewFillErrors = [];
        $this->notifySuccess('Preview looks valid.');
        $this->resetPreviewFill();
        $this->dispatch('close-template-survey-preview');
    }

    public function resetPreviewFill(): void
    {
        $this->previewSurveyJson = [];
        $this->previewNormalizedFields = [];
        $this->previewFillErrors = [];
    }
}
