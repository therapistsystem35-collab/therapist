<?php

declare(strict_types=1);

namespace App\Core\Seeds\Requests;

/**
 * The admin "Run seeder" request: a CatalogSeederKey value (an unknown key is a 422 on `key`).
 */
final class RunCatalogSeederRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'key' => ['required', 'string', 'max:64'],
        ];
    }
}
