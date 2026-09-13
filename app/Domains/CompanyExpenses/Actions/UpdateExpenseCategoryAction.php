<?php

declare(strict_types=1);

namespace App\Domains\CompanyExpenses\Actions;

use App\Domains\CompanyExpenses\DTO\ExpenseCategoryData;
use App\Domains\CompanyExpenses\Models\ExpenseCategory;
use App\Domains\CompanyExpenses\Repositories\Contracts\IExpenseCategoryRepository;
use App\Domains\CompanyExpenses\Support\ExpenseCategorySlug;
use InvalidArgumentException;

final class UpdateExpenseCategoryAction
{
    public function __construct(
        private readonly IExpenseCategoryRepository $categoryRepository,
        private readonly ExpenseCategorySlug $slugGenerator,
    ) {}

    public function execute(int $categoryId, ExpenseCategoryData $data): ExpenseCategory
    {
        $category = $this->categoryRepository->find($categoryId);

        if ($category === null) {
            throw new InvalidArgumentException('Category not found.');
        }

        $attributes = [];

        if ($data->name !== '') {
            $attributes['name'] = $data->name;
            $attributes['slug'] = $this->slugGenerator->uniqueSlug($data->name, $categoryId);
        }

        if ($data->isActive !== null) {
            $attributes['is_active'] = $data->isActive;
        }

        if ($attributes === []) {
            return $category;
        }

        return $this->categoryRepository->update($category, $attributes);
    }
}
