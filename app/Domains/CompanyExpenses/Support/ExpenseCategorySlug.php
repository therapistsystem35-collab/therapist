<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Support;

use App\Domains\CompanyExpenses\Repositories\Contracts\IExpenseCategoryRepository;
use Illuminate\Support\Str;

final class ExpenseCategorySlug
{
    public function __construct(
        private readonly IExpenseCategoryRepository $categoryRepository,
    ) {}

    public function uniqueSlug(string $name, ?int $exceptId = null): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = 'category';
        }

        $slug = $base;
        $suffix = 2;

        while ($this->categoryRepository->slugExists($slug, $exceptId)) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
