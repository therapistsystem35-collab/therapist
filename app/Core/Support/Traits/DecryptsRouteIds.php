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

    protected function encryptedPatientIdFromRequest(int $patientId): string
    {
        $raw = request()->query('patient_id');

        if (is_string($raw) && $raw !== '') {
            return $raw;
        }

        return EncryptedId::encode($patientId);
    }

    protected function encryptedCaseIdFromRequest(int $caseId): string
    {
        $raw = request()->query('case_id');

        if (is_string($raw) && $raw !== '') {
            return $raw;
        }

        return EncryptedId::encode($caseId);
    }

    protected function encryptedSessionIdFromRequest(int $sessionId): string
    {
        $raw = request()->query('session_id');

        if (is_string($raw) && $raw !== '') {
            return $raw;
        }

        return EncryptedId::encode($sessionId);
    }

    protected function decryptTemplateId(): int
    {
        $raw = request()->query('template_id');
        abort_if(blank($raw), 404);

        return EncryptedId::decode($raw);
    }

    protected function decryptOptionalTemplateId(): ?int
    {
        $raw = request()->query('template_id');

        if (blank($raw)) {
            return null;
        }

        return EncryptedId::decode($raw);
    }

    protected function encryptedTemplateId(int $templateId): string
    {
        return EncryptedId::encode($templateId);
    }
}
