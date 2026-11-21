<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class RecentPatientData
{
    /**
     * @param  string|null  $profileUrl  Null from the service; set by ListRecentPatientsAction.
     */
    public function __construct(
        public int $id,
        public string $displayName,
        public string $initials,
        public ?string $fileNo,
        public ?string $profileUrl = null,
    ) {}

    public function withProfileUrl(string $profileUrl): self
    {
        return new self(
            id: $this->id,
            displayName: $this->displayName,
            initials: $this->initials,
            fileNo: $this->fileNo,
            profileUrl: $profileUrl,
        );
    }

    /** @return array{id: int, name: string, initials: string, file_no: ?string, url: ?string} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->displayName,
            'initials' => $this->initials,
            'file_no' => $this->fileNo,
            'url' => $this->profileUrl,
        ];
    }
}
