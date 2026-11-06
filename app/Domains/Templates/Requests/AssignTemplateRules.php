<?php

declare(strict_types=1);

namespace App\Domains\Templates\Requests;

/**
 * Assign a template to a case or a session (physio case page). `template_id` is an EncryptedId.
 */
final class AssignTemplateRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return ['template_id' => ['required', 'string']];
    }
}
