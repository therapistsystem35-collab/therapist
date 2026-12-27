<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use App\Core\Support\EncryptedId;
use Spatie\LaravelData\Data;

/** A therapist the patient can be added to (by therapist profile id). Email and phone only on the full list. */
final class TherapistOptionData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $type,
        public ?string $email,
        public ?string $phone,
    ) {}

    /** @param  array<string, mixed>  $row */
    public static function forRow(array $row): self
    {
        return new self(
            id: EncryptedId::encode((int) $row['profile_id']),
            name: (string) $row['name'],
            type: isset($row['type']) ? (string) $row['type'] : null,
            email: isset($row['email']) && $row['email'] !== '' ? (string) $row['email'] : null,
            phone: isset($row['phone']) && $row['phone'] !== '' ? (string) $row['phone'] : null,
        );
    }
}
