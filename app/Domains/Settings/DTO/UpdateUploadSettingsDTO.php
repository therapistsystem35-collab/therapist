<?php

declare(strict_types=1);

namespace App\Domains\Settings\DTO;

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
     * Accepts either a CSV string or an array for allowed_file_types.
     * Normalizes to lowercase, deduplicated, alpha-numeric extensions.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $raw = $data['allowed_file_types'] ?? [];

        if (is_string($raw)) {
            $raw = preg_split('/[,\s]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }

        if (! is_array($raw)) {
            $raw = [];
        }

        $types = [];
        foreach ($raw as $item) {
            $clean = preg_replace('/[^a-z0-9]/', '', strtolower(trim((string) $item))) ?? '';
            if ($clean !== '' && ! in_array($clean, $types, true)) {
                $types[] = $clean;
            }
        }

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
