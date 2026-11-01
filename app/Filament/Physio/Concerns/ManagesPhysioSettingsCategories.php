<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Exceptions\CategoryHasTransactionsException;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Finance\Services\TransactionCategoryService;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

trait ManagesPhysioSettingsCategories
{
    private const CATEGORY_NAME_DISPLAY_LIMIT = 40;

    /** How many locked/system categories to show before the "Show all" toggle. */
    private const LOCKED_CATEGORY_PREVIEW_COUNT = 4;

    public string $categoryFilterType = 'income';

    /** @var array{id: ?int, name: string, type: string} */
    public array $categoryFormData = [
        'id' => null,
        'name' => '',
        'type' => 'income',
    ];

    #[Locked]
    public ?int $deletingCategoryId = null;

    #[Locked]
    public string $deletingCategoryName = '';

    /** @var list<array{id: int, name: string, isSystem: bool, transactionCount: int}> */
    public array $categoryRows = [];

    protected TransactionCategoryService $categoryService;

    protected function mountPhysioSettingsCategories(): void
    {
        $this->loadCategoryTable();
    }

    /**
     * Live validation for category-tab properties.
     * Host `updated()` should call this and stop when it returns true.
     */
    protected function handleCategoryPropertyUpdated(string $propertyName): bool
    {
        if (! str_starts_with($propertyName, 'categoryFormData.')) {
            return false;
        }

        try {
            $this->validateOnly($propertyName, $this->categoryFormRules(false), $this->categoryFormMessages());
        } catch (ValidationException) {
            // Field-level errors only.
        }

        return true;
    }

    public function setCategoryFilterType(string $type): void
    {
        if (! in_array($type, ['income', 'expense'], true)) {
            return;
        }

        $this->categoryFilterType = $type;
        $this->loadCategoryTable();
    }

    public function loadCategoryTable(): void
    {
        $therapistId = $this->resolveTherapistId();

        if ($therapistId === 0) {
            $this->categoryRows = [];

            return;
        }

        $this->categoryRows = $this->categoryService->getCategoriesForManagement(
            $therapistId,
            TransactionType::from($this->categoryFilterType),
        );
    }

    public static function categoryNameDisplayLimit(): int
    {
        return self::CATEGORY_NAME_DISPLAY_LIMIT;
    }

    public static function lockedCategoryPreviewCount(): int
    {
        return self::LOCKED_CATEGORY_PREVIEW_COUNT;
    }

    public function resetCategoryFormForAdd(): void
    {
        $this->resetValidation();
        $this->categoryFormData = [
            'id' => null,
            'name' => '',
            'type' => $this->categoryFilterType,
        ];
    }

    public function loadCategoryFormForEdit(int $categoryId): void
    {
        $this->resetValidation();

        $row = collect($this->categoryRows)->firstWhere('id', $categoryId);

        if ($row === null || ($row['isSystem'] ?? false)) {
            return;
        }

        $this->categoryFormData = [
            'id' => $categoryId,
            'name' => (string) ($row['name'] ?? ''),
            'type' => $this->categoryFilterType,
        ];
    }

    public function resetCategoryForm(): void
    {
        $this->resetValidation();
        $this->categoryFormData = [
            'id' => null,
            'name' => '',
            'type' => $this->categoryFilterType,
        ];
    }

    public function saveCategoryForm(): void
    {
        $therapistId = $this->resolveTherapistId();
        $name = trim($this->categoryFormData['name'] ?? '');
        $type = TransactionType::from($this->categoryFormData['type'] ?? $this->categoryFilterType);
        $categoryId = $this->categoryFormData['id'] ?? null;

        try {
            $this->validate($this->categoryFormRules($categoryId !== null), $this->categoryFormMessages());

            if ($categoryId === null) {
                $this->authorize('create', TransactionCategory::class);
                $this->categoryService->createCustomCategory($name, $type, $therapistId);
                Notification::make()->title('Category added')->success()->seconds(2)->send();
            } else {
                $category = $this->categoryService->findById((int) $categoryId);

                if ($category === null) {
                    throw new AuthorizationException;
                }

                $this->authorize('update', $category);
                $this->categoryService->updateCustomCategory((int) $categoryId, $name, $therapistId);
                Notification::make()->title('Category updated')->success()->seconds(2)->send();
            }

            $this->resetCategoryForm();
            $this->loadCategoryTable();
            $this->dispatchFinanceCategoriesChanged($type);
            $this->dispatch('close-category-form-modal');
        } catch (ValidationException $e) {
            throw $this->remapCategoryFormValidation($e);
        }
    }

    public function openDeleteCategoryModal(int $categoryId, string $name): void
    {
        $this->deletingCategoryId = $categoryId;
        $this->deletingCategoryName = $name;
    }

    public function resetDeleteCategoryModal(): void
    {
        $this->deletingCategoryId = null;
        $this->deletingCategoryName = '';
    }

    public function deleteCustomCategory(?int $categoryId = null): void
    {
        $targetId = $categoryId ?? $this->deletingCategoryId;
        $therapistId = $this->resolveTherapistId();

        if ($targetId === null || $targetId <= 0) {
            return;
        }

        $type = TransactionType::from($this->categoryFilterType);

        try {
            $category = $this->categoryService->findById($targetId);

            if ($category === null) {
                throw new AuthorizationException;
            }

            $this->authorize('delete', $category);

            $this->categoryService->deleteCustomCategory($targetId, $therapistId);

            $this->resetDeleteCategoryModal();
            $this->loadCategoryTable();
            $this->dispatchFinanceCategoriesChanged($type, $targetId);

            Notification::make()->title('Category deleted')->success()->seconds(2)->send();
            $this->dispatch('close-category-delete-modal');
        } catch (CategoryHasTransactionsException) {
            Notification::make()
                ->title('Cannot be deleted — this category has transactions.')
                ->danger()
                ->seconds(4)
                ->send();
        } catch (ValidationException $e) {
            $this->notifySettingsValidationFailure($e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function categoryFormRules(bool $isEdit): array
    {
        $rules = [
            'categoryFormData.name' => ['required', 'string', 'max:100'],
        ];

        if (! $isEdit) {
            $rules['categoryFormData.type'] = ['required', 'string', 'in:income,expense'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function categoryFormMessages(): array
    {
        return [
            'categoryFormData.name.required' => 'Category name is required.',
            'categoryFormData.type.required' => 'Please select a category type.',
        ];
    }

    private function remapCategoryFormValidation(ValidationException $exception): ValidationException
    {
        $errors = $exception->errors();
        $mapped = [];

        foreach ($errors as $key => $messages) {
            $target = match ($key) {
                'newCategoryName', 'categoryName' => 'categoryFormData.name',
                default => $key,
            };
            $mapped[$target] = $messages;
        }

        $remapped = ValidationException::withMessages($mapped);
        $this->notifySettingsValidationFailure($remapped);

        return $remapped;
    }

    private function dispatchFinanceCategoriesChanged(TransactionType $type, ?int $deletedCategoryId = null): void
    {
        $this->dispatch(
            'finance-categories-changed',
            type: $type->value,
            allCategoriesByType: $this->categoryService->optionsGroupedByType($this->resolveTherapistId()),
            deletedCategoryId: $deletedCategoryId,
        );
    }

    protected function resolveTherapistId(): int
    {
        return (int) auth()->id();
    }
}
