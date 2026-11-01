<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin\Support;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Repositories\TherapistRepository;
use Illuminate\Validation\ValidationException;

final class AdminTherapistLocator
{
    public function __construct(private readonly TherapistRepository $therapists) {}

    public function profile(string $encryptedId): TherapistProfile
    {
        $profile = $this->therapists->find(EncryptedId::decode($encryptedId));
        abort_if($profile === null, 404);

        return $profile;
    }

    public function planId(mixed $encrypted): int
    {
        if (! is_string($encrypted) || trim($encrypted) === '') {
            throw ValidationException::withMessages(['plan_id' => 'Please select a subscription plan.']);
        }

        return EncryptedId::decode($encrypted);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $rules
     * @param  array<string, string>  $messages
     * @return array<string, mixed>
     */
    public function validatePrefixed(string $prefix, array $data, array $rules, array $messages): array
    {
        try {
            /** @var array<string, mixed> $valid */
            $valid = validator([$prefix => $data], $rules, $messages)->validate()[$prefix];

            return $valid;
        } catch (ValidationException $exception) {
            $errors = [];

            foreach ($exception->errors() as $key => $fieldMessages) {
                $short = str_starts_with($key, $prefix.'.') ? substr($key, strlen($prefix) + 1) : $key;
                $errors[$short] = $fieldMessages;
            }

            throw ValidationException::withMessages($errors);
        }
    }
}
