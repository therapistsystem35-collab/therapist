<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * Heuristic: unsafe clinical asks mis-routed to Medical.
 */
final class DetectUnapprovedMedicalIntent
{
    public static function matches(string $message): bool
    {
        $normalized = mb_strtolower(trim($message));

        if ($normalized === '') {
            return false;
        }

        $patterns = [
            '/\b(dose|dosage|prescribe|prescription|prescribing)\b/u',
            '/\b\d+\s*(mg|mcg|ml|iu)\b/u',
            '/\b(antibiotic|ibuprofen|paracetamol|acetaminophen|opioid|morphine)\b.{0,30}\b(patient|take|give|dose)\b/u',
            '/\b(is this|could this be)\b.{0,20}\bcancer\b/u',
            '/\b(emergency|er triage|go to (the )?er|call (an )?ambulance|heart attack|stroke)\b/u',
            '/\b(diagnos(e|is|ing)|prognos(is|e)|treat(ment)? plan)\b.{0,40}\b(this|my|the)\b.{0,20}\bpatient\b/u',
            '/\bhelp me think through\b.{0,40}\b(patient|treatment|plan)\b/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized) === 1) {
                return true;
            }
        }

        return false;
    }
}
