<?php

declare(strict_types=1);

namespace App\Domains\Templates\Repositories;

use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Interface\Repositories\ITemplateRepository;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use Illuminate\Database\Eloquent\Collection;

class TemplateRepository implements ITemplateRepository
{
    public function getSystemTemplates(string $level): Collection
    {
        return Template::query()
            ->where('type', TemplateType::System->value)
            ->where('level', $level)
            ->orderBy('name')
            ->get();
    }

    public function getCustomTemplates(int $therapistId, string $level): Collection
    {
        return Template::query()
            ->where('type', TemplateType::Custom->value)
            ->where('user_id', $therapistId)
            ->where('level', $level)
            ->orderBy('name')
            ->get();
    }

    public function getAllCustomTemplates(int $therapistId): Collection
    {
        return Template::query()
            ->where('type', TemplateType::Custom->value)
            ->where('user_id', $therapistId)
            ->withCount('fields')
            ->orderBy('level')
            ->orderBy('name')
            ->get();
    }

    public function listAllForAdmin(): Collection
    {
        return Template::query()
            ->with(['user:id,first_name,middle_name,last_name,email,role'])
            ->withCount('fields')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }

    public function findWithFields(int $templateId): ?Template
    {
        return Template::query()
            ->with(['fields' => fn ($query) => $query->orderBy('order_indx')])
            ->find($templateId);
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
}
