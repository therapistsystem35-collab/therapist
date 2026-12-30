<?php

declare(strict_types=1);

namespace App\Domains\AssessmentDictionary\Support;

/**
 * A category's stable UI identity: the same string on every request (EncryptedId is not; each encoding has a fresh
 * IV), so the client can link a category to its parent, keep the open folder in the URL across refetches, and match
 * a document to its category. Never accepted by the API: requests still carry EncryptedId strings.
 */
final class AssessmentCategoryKey
{
    public static function make(int $id): string
    {
        return substr(hash_hmac('sha256', 'assessment-category|'.$id, (string) config('app.key')), 0, 24);
    }
}
