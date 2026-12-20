<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Requests;

/**
 * The profile photo upload of the physio settings (PhysioProfileSettingsController).
 */
final class TherapistPhotoRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'photo.image' => 'Upload a JPEG, PNG or WebP photo.',
            'photo.mimes' => 'Upload a JPEG, PNG or WebP photo.',
            'photo.max' => 'The photo must be 10 MB or smaller.',
        ];
    }
}
