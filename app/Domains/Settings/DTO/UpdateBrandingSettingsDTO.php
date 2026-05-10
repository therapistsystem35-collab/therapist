<?php

declare(strict_types=1);

namespace App\Domains\Settings\DTO;

/**
 * Branding update payload.
 *
 * Note: `brand_logo_url` is intentionally omitted — the upload feature is not
 * yet implemented, so the column stays at its existing value (null on first
 * save) until the upload feature lands.
 */
final class UpdateBrandingSettingsDTO
{
    public function __construct(
        public readonly string $primaryColor,
        public readonly ?string $emailSignature,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $signature = isset($data['email_signature']) ? trim((string) $data['email_signature']) : '';

        return new self(
            primaryColor: strtolower(trim((string) ($data['primary_color'] ?? '#3e6ab3'))),
            emailSignature: $signature !== '' ? $signature : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'primary_color' => $this->primaryColor,
            'email_signature' => $this->emailSignature,
        ];
    }
}
