<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Repositories\BlogCategoryRepository;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CreateBlogCategoryAction
{
    public function __construct(private readonly BlogCategoryRepository $categories) {}

    /**
     * The slug comes from the English name and must be free; a blank Arabic name falls back to it.
     *
     * @param  array<string,mixed>  $data
     */
    public function execute(array $data): BlogCategory
    {
        $data['slug'] = Str::slug((string) $data['name_en']);
        if ($data['slug'] === '' || $this->categories->slugTaken($data['slug'])) {
            throw ValidationException::withMessages([
                'name_en' => 'A category with this name already exists.',
            ]);
        }
        if (! filled($data['name_ar'] ?? null)) {
            $data['name_ar'] = (string) $data['name_en'];
        }
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        return BlogCategory::query()->create($data);
    }
}
