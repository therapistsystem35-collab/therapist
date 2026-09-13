<?php

declare(strict_types=1);

namespace App\Filament\Admin\Concerns;

use App\Domains\Storage\DTO\UpdateStorageQuotaData;
use App\Domains\Storage\Exceptions\QuotaBelowCurrentUsageException;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Therapists\DTO\AddQuotaLimitData;
use App\Domains\Therapists\DTO\RemoveQuotaLimitData;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Models\QuotaLimit;
use Filament\Notifications\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Admin therapist storage quota adjust + patient quota limit CRUD.
 *
 * Host must expose `$therapistId`, `$therapistUserId`, `$storageService`,
 * `$addQuotaLimitAction`, `$removeQuotaLimitAction`, `$quotaLimitRepository`,
 * `$therapistRepository`, and `loadTherapist()`.
 */
trait ManagesAdminTherapistQuota
{
    public const ADJUST_STORAGE_QUOTA_ENABLED = false;

    public ?int $pendingRemoveQuotaLimitId = null;

    public string $pendingRemoveQuotaLimitLabel = '';

    public bool $showAdjustQuotaModal = false;

    public string $adjustQuotaInput = '';

    public string $adjustQuotaError = '';

    /** @var array<string, mixed> */
    public array $storageStats = [
        'used_bytes' => 0,
        'quota_mb' => 5120,
        'quota_bytes' => 5120 * 1024 * 1024,
        'file_count' => 0,
        'used_percent' => 0.0,
        'usage_label' => '0 B',
        'quota_label' => '5.0 GB',
        'used_label' => '0 B / 5.0 GB',
        'status' => 'normal',
        'remaining_label' => '5.0 GB',
    ];

    public int $storageStatsVersion = 0;

    public int $quotaLimitsTableVersion = 0;

    /** @var array<string, mixed> */
    public array $quotaLimitData = [
        'type' => 'patients',
        'nb' => '',
        'note' => '',
    ];

    protected function validateAdminTherapistQuotaRealtime(string $propertyName): void
    {
        if (str_starts_with($propertyName, 'quotaLimitData.')) {
            $this->validateOnly($propertyName, $this->quotaLimitRules(), $this->quotaLimitMessages());
        }
    }

    public function resetQuotaLimitForm(): void
    {
        $this->resetValidation();
        $this->quotaLimitData = [
            'type' => 'patients',
            'nb' => '',
            'note' => '',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitQuotaLimit(array $data = []): void
    {
        if ($this->therapistId === null || $this->therapistUserId === null) {
            $this->failQuotaLimitSubmission('Therapist context is missing. Please reload the page and try again.');

            return;
        }

        if ($data !== []) {
            $this->quotaLimitData = array_merge($this->quotaLimitData, [
                'type' => $data['type'] ?? ($this->quotaLimitData['type'] ?? 'patients'),
                'nb' => $data['nb'] ?? ($this->quotaLimitData['nb'] ?? ''),
                'note' => $data['note'] ?? ($this->quotaLimitData['note'] ?? ''),
            ]);
        }

        try {
            $this->validate($this->quotaLimitRules(), $this->quotaLimitMessages());
        } catch (ValidationException $exception) {
            $this->failQuotaLimitSubmission(
                collect($exception->errors())->flatten()->first()
                    ?? 'Please correct the errors and try again.',
            );

            return;
        }

        $type = QuotaLimitType::tryFrom((string) $this->quotaLimitData['type']);

        if ($type === null) {
            $this->failQuotaLimitSubmission('Invalid quota type selected.');

            return;
        }

        $this->authorize('create', QuotaLimit::class);

        try {
            $this->addQuotaLimitAction->execute(new AddQuotaLimitData(
                therapistProfileId: (int) $this->therapistId,
                therapistUserId: (int) $this->therapistUserId,
                type: $type,
                nb: (int) $this->quotaLimitData['nb'],
                note: trim((string) ($this->quotaLimitData['note'] ?? '')) !== ''
                    ? trim((string) $this->quotaLimitData['note'])
                    : null,
            ));
        } catch (Throwable $throwable) {
            report($throwable);
            $this->failQuotaLimitSubmission(
                $throwable instanceof \DomainException
                    ? $throwable->getMessage()
                    : 'Could not add the quota increase. Please try again.',
            );

            return;
        }

        $this->resetQuotaLimitForm();
        $this->quotaLimitsTableVersion++;
        $this->loadTherapist((int) $this->therapistId);
        $this->dispatch('therapist-quota-limits-changed');
        $this->dispatch('therapist-updated');

        Notification::make()
            ->title('Quota increase recorded')
            ->success()
            ->send();

        $this->dispatch('close-quota-limit-modal');
    }

    public function removeQuotaLimit(): void
    {
        if ($this->therapistId === null || $this->therapistUserId === null) {
            Notification::make()
                ->title('Therapist context is missing. Please reload the page and try again.')
                ->danger()
                ->send();

            return;
        }

        if ($this->pendingRemoveQuotaLimitId === null || $this->pendingRemoveQuotaLimitId <= 0) {
            Notification::make()
                ->title('No quota increase selected to remove.')
                ->danger()
                ->send();

            return;
        }

        $quotaLimit = $this->quotaLimitRepository->findOwnedByTherapist(
            (int) $this->pendingRemoveQuotaLimitId,
            (int) $this->therapistUserId,
        );

        if ($quotaLimit === null) {
            Notification::make()
                ->title('No quota increase selected to remove.')
                ->danger()
                ->send();

            return;
        }

        $this->authorize('delete', $quotaLimit);

        try {
            $this->removeQuotaLimitAction->execute(new RemoveQuotaLimitData(
                therapistProfileId: (int) $this->therapistId,
                therapistUserId: (int) $this->therapistUserId,
                quotaLimitId: (int) $this->pendingRemoveQuotaLimitId,
            ));
        } catch (Throwable $throwable) {
            report($throwable);
            Notification::make()
                ->title(
                    $throwable instanceof \DomainException
                        ? $throwable->getMessage()
                        : 'Could not remove the quota increase. Please try again.',
                )
                ->danger()
                ->send();

            $this->dispatch('close-remove-quota-limit-modal');

            return;
        }

        $this->pendingRemoveQuotaLimitId = null;
        $this->pendingRemoveQuotaLimitLabel = '';
        $this->quotaLimitsTableVersion++;
        $this->loadTherapist((int) $this->therapistId);
        $this->dispatch('therapist-quota-limits-changed');
        $this->dispatch('therapist-updated');

        Notification::make()
            ->title('Quota increase removed')
            ->success()
            ->send();

        $this->dispatch('close-remove-quota-limit-modal');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function storageQuotaRules(): array
    {
        return [
            'adjustQuotaInput' => [
                'required',
                'numeric',
                'min:'.StorageService::MIN_QUOTA_MB,
                'max:'.StorageService::MAX_QUOTA_MB,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function storageQuotaMessages(): array
    {
        return [
            'adjustQuotaInput.required' => 'Storage quota is required.',
            'adjustQuotaInput.numeric' => 'Storage quota must be a number.',
            'adjustQuotaInput.min' => 'Storage quota must be at least '.StorageService::MIN_QUOTA_MB.' MB (1 GB).',
            'adjustQuotaInput.max' => 'Storage quota must not exceed '.StorageService::MAX_QUOTA_MB.' MB (100 GB).',
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function quotaLimitRules(): array
    {
        $type = (string) ($this->quotaLimitData['type'] ?? 'patients');

        $nbRules = [
            'required',
            'integer',
            'min:1',
        ];

        if ($type === QuotaLimitType::Storage->value) {
            $nbRules[] = 'max:102400';
        } else {
            $nbRules[] = 'max:1000';
        }

        return [
            'quotaLimitData.type' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (QuotaLimitType $case): string => $case->value,
                    QuotaLimitType::cases(),
                )),
            ],
            'quotaLimitData.nb' => $nbRules,
            'quotaLimitData.note' => [
                'nullable',
                'string',
                'max:500',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function quotaLimitMessages(): array
    {
        return [
            'quotaLimitData.type.required' => 'Select a quota type.',
            'quotaLimitData.type.in' => 'Invalid quota type selected.',
            'quotaLimitData.nb.required' => 'Enter the amount to add.',
            'quotaLimitData.nb.integer' => 'Amount must be a whole number.',
            'quotaLimitData.nb.min' => 'Add at least 1.',
            'quotaLimitData.nb.max' => 'Amount exceeds the allowed maximum for this type.',
            'quotaLimitData.note.max' => 'Note must not exceed 500 characters.',
        ];
    }

    private function notifyQuotaLimitFailed(?string $message = null): void
    {
        Notification::make()
            ->title('Could not add quota increase')
            ->body($message ?? 'Please correct the errors and try again.')
            ->danger()
            ->send();
    }

    private function failQuotaLimitSubmission(?string $message = null): void
    {
        $this->notifyQuotaLimitFailed($message);
        $this->dispatch('close-quota-limit-modal');
    }

    private function failStorageQuotaSave(string $message, bool $keepModalOpen = false): void
    {
        if ($keepModalOpen) {
            $this->adjustQuotaError = $message;
            $this->showAdjustQuotaModal = true;

            return;
        }

        $this->closeAdjustQuotaModal();
        $this->notifyError($message);
    }

    public function openAdjustQuotaModal(): void
    {
        if (! self::ADJUST_STORAGE_QUOTA_ENABLED) {
            return;
        }

        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $stats = $this->storageService->getStats($this->therapistId);

        $this->adjustQuotaInput = (string) $stats['quota_mb'];
        $this->adjustQuotaError = '';
        $this->showAdjustQuotaModal = true;
    }

    public function closeAdjustQuotaModal(): void
    {
        $this->showAdjustQuotaModal = false;
        $this->adjustQuotaInput = '';
        $this->adjustQuotaError = '';
    }

    public function addToAdjustQuota(int $mb): void
    {
        if (! self::ADJUST_STORAGE_QUOTA_ENABLED) {
            return;
        }

        $current = (int) $this->adjustQuotaInput;

        if ($current <= 0 && $this->therapistId !== null && $this->therapistId > 0) {
            $current = (int) $this->storageService->getStats($this->therapistId)['quota_mb'];
        }

        $this->adjustQuotaInput = (string) ($current + $mb);
    }

    public function saveStorageQuota(?string $quotaInput = null): void
    {
        if (! self::ADJUST_STORAGE_QUOTA_ENABLED) {
            return;
        }

        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $profile = $this->therapistRepository->find((int) $this->therapistId);

        if ($profile === null) {
            return;
        }

        $this->authorize('update', $profile);

        if ($quotaInput !== null) {
            $this->adjustQuotaInput = $quotaInput;
        }

        try {
            $this->validate($this->storageQuotaRules(), $this->storageQuotaMessages());
        } catch (ValidationException $exception) {
            $this->failStorageQuotaSave(
                collect($exception->errors())->flatten()->first()
                    ?? 'Invalid storage quota.',
            );

            return;
        }

        try {
            $this->storageService->updateQuota(new UpdateStorageQuotaData(
                therapistProfileId: $this->therapistId,
                quotaMb: (int) $this->adjustQuotaInput,
            ));
        } catch (QuotaBelowCurrentUsageException|InvalidArgumentException $exception) {
            $this->failStorageQuotaSave($exception->getMessage(), keepModalOpen: true);

            return;
        }

        $this->closeAdjustQuotaModal();

        $this->refreshStorageStats();

        $this->dispatch('therapist-updated');

        $this->notifySuccess('Storage quota updated.');
    }

    protected function refreshStorageStats(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $this->storageStats = $this->storageService->getStats($this->therapistId);
        $this->storageStatsVersion++;
    }
}
