<?php

declare(strict_types=1);

namespace App\Core\Support\Traits;

use App\Core\Support\EncryptedId;

trait DecryptsRouteIds
{
    protected function decryptPatientId(): int
    {
        $raw = request()->query('patient_id');
        abort_if(blank($raw), 404);

        return EncryptedId::decode($raw);
    }

    protected function decryptCaseId(): int
    {
        $raw = request()->query('case_id');
        abort_if(blank($raw), 404);

        return EncryptedId::decode($raw);
    }

    protected function decryptSessionId(): int
    {
        $raw = request()->query('session_id');
        abort_if(blank($raw), 404);

        return EncryptedId::decode($raw);
    }
}
