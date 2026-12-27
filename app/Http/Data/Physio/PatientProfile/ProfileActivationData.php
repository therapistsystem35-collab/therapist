<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientProfile;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Whether the profile can send (or resend) the portal activation link, and to which number. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ProfileActivationData extends Data
{
    public function __construct(
        public bool $canSend,
        public bool $canResend,
        public string $phone,
    ) {}
}
