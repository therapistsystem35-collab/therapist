<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin\Support;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Repositories\TherapistRepository;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Throwable;

final class AdminTherapistLocator
{
    public function __construct(private readonly TherapistRepository $therapists) {}

    public function profile(string $encryptedId): TherapistProfile
    {
        $profile = $this->therapists->find($this->id($encryptedId));
        abort_if($profile === null, 404);

        return $profile;
    }

    /** The Filament admin linked to a therapist with Laravel `encrypt()` of the profile id; those old links still open. */
    private function id(string $encrypted): int
    {
        $id = EncryptedId::tryDecode($encrypted);

        if ($id !== null) {
            return $id;
        }

        try {
            // Unserialize off: `encrypt($id)` of an int is the string `i:123;`, parsed below instead of unserialized.
            $legacy = Crypt::decrypt($encrypted, false);
        } catch (Throwable) {
            abort(404);
        }

        if (! is_string($legacy) || preg_match('/^i:(\d+);$/', $legacy, $matches) !== 1) {
            abort(404);
        }

        return (int) $matches[1] > 0 ? (int) $matches[1] : abort(404);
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
