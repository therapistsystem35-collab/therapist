<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class PhysioPatientListFilterData
{
    public function __construct(
        public ?string $search = null,
        public ?string $caseStatusFilter = null,
        public ?string $accountStatusFilter = null,
        public ?string $practiceTypeFilter = null,
    ) {}

    public function cacheFingerprint(): string
    {
        $payload = json_encode([
            'search' => trim((string) ($this->search ?? '')),
            'case' => (string) ($this->caseStatusFilter ?? ''),
            'account' => (string) ($this->accountStatusFilter ?? ''),
            'practice' => (string) ($this->practiceTypeFilter ?? ''),
        ], JSON_THROW_ON_ERROR);

        return hash('xxh128', $payload);
    }

    public function isDefault(): bool
    {
        return $this->search === null
            && $this->caseStatusFilter === null
            && $this->accountStatusFilter === null
            && $this->practiceTypeFilter === null;
    }
}
