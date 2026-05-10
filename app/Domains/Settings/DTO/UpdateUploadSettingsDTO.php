<?php

declare(strict_types=1);

namespace App\Domains\Settings\DTO;

use App\Domains\Settings\Support\UploadAllowedExtensions;

final class UpdateUploadSettingsDTO
{
    /**
     * @param  list<string>  $allowedFileTypes
     */
    public function __construct(
        public readonly int $maxUploadSize,
        public readonly array $allowedFileTypes,
    ) {}

    /**
     * Expects validated `allowed_file_types` as a list of extensions from {@see UploadAllowedExtensions}.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $raw = $data['allowed_file_types'] ?? [];
        if (! is_array($raw)) {
            $raw = [];
        }

        $whitelist = array_flip(UploadAllowedExtensions::extensions());
        $types = [];
        foreach ($raw as $item) {
            $clean = strtolower(trim((string) $item));
            if ($clean !== '' && isset($whitelist[$clean]) && ! in_array($clean, $types, true)) {
                $types[] = $clean;
            }
        }

        sort($types);

        return new self(
            maxUploadSize: (int) ($data['max_upload_size'] ?? 20),
            allowedFileTypes: $types,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'max_upload_size' => $this->maxUploadSize,
            'allowed_file_types' => $this->allowedFileTypes,
        ];
    }
}
