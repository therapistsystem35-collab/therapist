<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\PhoneNumberRules;

/**
 * Admin patients API: the directory query, the add-patient search and create, the account toggle,
 * unlink / hard delete confirmations, the activation link and guardian contacts.
 * Identity edits use AdminPatientIdentityRules.
 */
final class AdminPatientRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function list(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'therapist_search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'case_status' => ['sometimes', 'string', 'in:all,open,closed'],
            'account_status' => ['sometimes', 'string', 'in:all,active,disabled'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function therapists(): array
    {
        return ['q' => ['required', 'string', 'max:100']];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function search(): array
    {
        return [
            'phone' => ['nullable', 'string', 'min:4'],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date'],
            'email' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function searchMessages(): array
    {
        return ['phone.min' => 'Enter at least 4 digits of phone number to search.'];
    }

    /**
     * @return array<string, mixed>
     */
    public static function store(): array
    {
        return [
            'first_name' => PersonNameRules::required(),
            'last_name' => PersonNameRules::required(),
            'middle_name' => PersonNameRules::optional(),
            'date_of_birth' => ['required', 'date', 'before:today'],
            'gender' => ['required', 'in:male,female'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => PhoneNumberRules::optional(),
            'therapist_id' => ['required', 'string'],
            'is_clinic_patient' => ['sometimes', 'boolean'],
            'is_private_patient' => ['sometimes', 'boolean'],
            'guardian_first_name' => PersonNameRules::optional(),
            'guardian_last_name' => PersonNameRules::optional(),
            'guardian_phone' => PhoneNumberRules::optional(),
            'guardian_relationship' => ['nullable', 'string', 'max:100'],
            'password' => ['nullable', 'string', 'min:8'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function active(): array
    {
        return ['is_active' => ['required', 'boolean']];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function unlink(): array
    {
        return ['confirm' => ['required', 'in:DELETE']];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function destroy(): array
    {
        return [
            'confirm' => ['required', 'in:DELETE'],
            'guardian_ack' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function activation(): array
    {
        return ['phone' => PhoneNumberRules::required()];
    }

    /**
     * @return array<string, mixed>
     */
    public static function guardian(): array
    {
        return [
            'first_name' => PersonNameRules::required(),
            'last_name' => PersonNameRules::required(),
            'phone' => PhoneNumberRules::required(),
            'relationship' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function guardianMessages(): array
    {
        return ['phone.regex' => PhoneNumberRules::invalidMessage()];
    }
}
