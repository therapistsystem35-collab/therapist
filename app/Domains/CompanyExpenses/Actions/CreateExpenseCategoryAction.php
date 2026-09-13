<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Actions;

use App\Domains\CompanyExpenses\DTO\ExpenseCategoryData;
use App\Domains\CompanyExpenses\Models\ExpenseCategory;
use App\Domains\CompanyExpenses\Repositories\Contracts\IExpenseCategoryRepository;
use App\Domains\CompanyExpenses\Support\ExpenseCategorySlug;
use InvalidArgumentException;

final class CreateExpenseCategoryAction
{
    public function __construct(
        private readonly IExpenseCategoryRepository $categoryRepository,
        private readonly ExpenseCategorySlug $slugGenerator,
    ) {}

    public function execute(ExpenseCategoryData $data): ExpenseCategory
    {
        if ($data->name === '') {
            throw new InvalidArgumentException('Category name is required.');
        }

        $slug = $this->slugGenerator->uniqueSlug($data->name);

        return $this->categoryRepository->create([
            'name' => $data->name,
            'slug' => $slug,
            'is_active' => $data->isActive ?? true,
        ]);
    }
}
