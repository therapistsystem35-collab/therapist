<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Broadcast;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A user a broadcast can be sent to one by one. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BroadcastUserData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $role,
        public ?string $phone,
        public string $phoneDisplay,
        public ?string $email,
    ) {}

    /** @param  array<string, mixed>  $row  NotificationService::searchBroadcastUsers() row */
    public static function forRow(array $row): self
    {
        return new self(
            id: EncryptedId::encode((int) $row['id']),
            name: (string) $row['name'],
            role: (string) $row['role'],
            phone: $row['phone'],
            phoneDisplay: app(PhoneDisplayFormatter::class)->format($row['phone']),
            email: $row['email'],
        );
    }
}
