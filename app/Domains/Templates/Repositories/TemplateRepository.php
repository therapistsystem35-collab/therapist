<?php

declare(strict_types=1);

namespace App\Domains\Templates\Repositories;

use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class TemplateRepository
{
    public function getSystemTemplates(string $context, int $therapistId): Collection
    {
        $hiddenIds = $this->hiddenSystemTemplateIdsForTherapist($therapistId);

        return Template::query()
            ->active()
            ->published()
            ->where('type', TemplateType::System->value)
            ->where($this->contextColumn($context), true)
            ->when($hiddenIds !== [], fn ($query) => $query->whereNotIn('id', $hiddenIds))
            ->orderBy('name')
            ->get();
    }

    public function getCustomTemplates(int $therapistId, string $context): Collection
    {
        return Template::query()
            ->active()
            ->published()
            ->where('type', TemplateType::Custom->value)
            ->where('user_id', $therapistId)
            ->where($this->contextColumn($context), true)
            ->orderBy('name')
            ->get();
    }

    public function getAllCustomTemplates(int $therapistId): Collection
    {
        return Template::query()
            ->where('type', TemplateType::Custom->value)
            ->where('user_id', $therapistId)
            ->withCount('fields')
            ->orderByDesc('applies_to_case')
            ->orderByDesc('applies_to_session')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Template>
     */
    public function listVisibleToTherapist(int $therapistId): Collection
    {
        return Template::query()
            ->withCount(['fields' => fn ($query) => $query->active()])
            ->where(function ($query) use ($therapistId): void {
                $query
                    ->where(function ($systemQuery): void {
                        $systemQuery
                            ->where('type', TemplateType::System->value)
                            ->where('is_active', true);
                    })
                    ->orWhere(function ($customQuery) use ($therapistId): void {
                        $customQuery
                            ->where('type', TemplateType::Custom->value)
                            ->where('user_id', $therapistId);
                    });
            })
            ->orderByDesc('is_default')
            ->orderByDesc('applies_to_case')
            ->orderByDesc('applies_to_session')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Template>
     */
    public function listAllForAdmin(): Collection
    {
        return Template::query()
            ->with(['user:id,first_name,middle_name,last_name,email,role'])
            ->withCount('fields')
            ->where('is_default', true)
            // A deactivated system template (the retired ROM & Strength Assessment) is no longer offered anywhere.
            ->where(static fn (Builder $query): Builder => $query
                ->where('type', '!=', TemplateType::System->value)
                ->orWhere('is_active', true))
            ->orderBy('name')
            ->get();
    }

    public function findWithFields(int $templateId): ?Template
    {
        return Template::query()
            ->with(['fields' => fn ($query) => $query->orderBy('order_indx')])
            ->find($templateId);
    }

    public function findVisibleToTherapistWithFields(int $templateId, int $therapistId): ?Template
    {
        return Template::query()
            ->with([
                'fields' => fn ($query) => $query->orderBy('order_indx'),
            ])
            ->whereKey($templateId)
            ->where(function ($query) use ($therapistId): void {
                $query
                    ->where(function ($systemQuery): void {
                        $systemQuery
                            ->where('type', TemplateType::System->value)
                            ->where('is_active', true);
                    })
                    ->orWhere(function ($customQuery) use ($therapistId): void {
                        $customQuery
                            ->where('type', TemplateType::Custom->value)
                            ->where('user_id', $therapistId);
                    });
            })
            ->first();
    }

    public function createTemplate(array $attributes): Template
    {
        return Template::query()->create($attributes);
    }

    public function updateTemplate(Template $template, array $attributes): Template
    {
        $template->update($attributes);

        return $template->fresh(['user']);
    }

    public function createField(array $attributes): TemplateField
    {
        return TemplateField::query()->create($attributes);
    }

    public function deleteTemplate(Template $template): void
    {
        $template->delete();
    }

    public function templateHasAnsweredData(Template|int $template): bool
    {
        $templateId = $template instanceof Template ? (int) $template->id : $template;

        return FormAnswer::query()
            ->whereHas('templateField', fn ($query) => $query->where('template_id', $templateId))
            ->exists();
    }

    public function fieldHasAnsweredData(TemplateField|int $field): bool
    {
        $fieldId = $field instanceof TemplateField ? (int) $field->id : $field;

        return FormAnswer::query()->where('template_field_id', $fieldId)->exists();
    }

    public function answeredFieldIds(array $fieldIds): array
    {
        if ($fieldIds === []) {
            return [];
        }

        return FormAnswer::query()
            ->whereIn('template_field_id', $fieldIds)
            ->distinct()
            ->pluck('template_field_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    public function deactivateTemplate(Template $template): Template
    {
        $template->update(['is_active' => false]);

        return $template->fresh();
    }

    public function activateTemplate(Template $template): Template
    {
        $template->update(['is_active' => true]);

        return $template->fresh();
    }

    public function archiveField(TemplateField $field): TemplateField
    {
        $field->update(['archived_at' => now()]);

        return $field->fresh();
    }

    public function updateField(TemplateField $field, array $attributes): TemplateField
    {
        $field->update($attributes);

        return $field->fresh();
    }

    public function deleteField(TemplateField $field): void
    {
        $field->delete();
    }

    public function hideSystemTemplateForTherapist(int $templateId, int $therapistId): void
    {
        DB::table('therapist_hidden_templates')->updateOrInsert(
            [
                'therapist_id' => $therapistId,
                'template_id' => $templateId,
            ],
            [
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    public function unhideSystemTemplateForTherapist(int $templateId, int $therapistId): void
    {
        DB::table('therapist_hidden_templates')
            ->where('therapist_id', $therapistId)
            ->where('template_id', $templateId)
            ->delete();
    }

    public function isSystemTemplateHiddenForTherapist(int $templateId, int $therapistId): bool
    {
        return DB::table('therapist_hidden_templates')
            ->where('therapist_id', $therapistId)
            ->where('template_id', $templateId)
            ->exists();
    }

    public function hiddenSystemTemplateIdsForTherapist(int $therapistId): array
    {
        return DB::table('therapist_hidden_templates')
            ->where('therapist_id', $therapistId)
            ->pluck('template_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  list<int>  $templateIds
     * @return list<int>
     */
    public function templateIdsWithAnsweredData(array $templateIds): array
    {
        if ($templateIds === []) {
            return [];
        }

        return DB::table('form_answers')
            ->join('template_fields', 'template_fields.id', '=', 'form_answers.template_field_id')
            ->whereIn('template_fields.template_id', $templateIds)
            ->distinct()
            ->pluck('template_fields.template_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    private function contextColumn(string $context): string
    {
        return match ($context) {
            'case' => 'applies_to_case',
            'session' => 'applies_to_session',
            default => throw new \InvalidArgumentException('Template context must be case or session.'),
        };
    }
}
