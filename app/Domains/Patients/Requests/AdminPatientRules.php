<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\PhoneNumberRules;
use Illuminate\Validation\Rule;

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
        return ['q' => ['sometimes', 'nullable', 'string', 'max:100']];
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
     * The add-patient rules of the physio modal with the admin differences: phone and guardian are
     * optional (the action needs one of them), and the admin form sends no password confirmation.
     *
     * @return array<string, mixed>
     */
    public static function store(bool $linkingExistingUser = false): array
    {
        return [
            ...StorePhysioPatientRules::rules(
                linkingExistingUser: $linkingExistingUser,
                phoneRequired: false,
                withGuardian: true,
                withPassword: true,
                withPracticeFlags: true,
                guardianRequired: false,
                passwordConfirmed: false,
                fields: StorePhysioPatientRules::ADMIN_FIELDS,
            ),
            'therapist_id' => ['required', 'string'],
            'direct_create' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function storeMessages(): array
    {
        return StorePhysioPatientRules::messages(StorePhysioPatientRules::ADMIN_FIELDS);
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
            'relationship' => ['required', 'string', Rule::in(StorePhysioPatientRules::GUARDIAN_RELATIONSHIPS)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function guardianMessages(): array
    {
        return [
            'phone.regex' => PhoneNumberRules::invalidMessage(),
            'relationship.in' => 'Please select a valid guardian relationship.',
        ];
    }
}
