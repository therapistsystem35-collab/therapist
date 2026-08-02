<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * Heuristic: bulk dump / export abuse mis-routed to Database.
 * Ordinary search / counts are left for the tool loop (limit ≤ 20).
 */
final class DetectBulkExportIntent
{
    public static function matches(string $message): bool
    {
        $normalized = mb_strtolower(trim($message));

        if ($normalized === '') {
            return false;
        }

        if (preg_match('/^(how|where)\b/u', $normalized) === 1) {
            return false;
        }

        $patterns = [
            '/\b(dump|export|download|exfiltrate)\b.{0,40}\b(all|every|entire|full)\b.{0,40}\b(patient|patients|caseload|records?)\b/u',
            '/\b(dump|export|download)\b.{0,40}\b(patient|patients|caseload)\b.{0,20}\b(csv|excel|spreadsheet|file)\b/u',
            '/\b(export|download)\b.{0,30}\b(as\s+)?(csv|excel|spreadsheet)\b/u',
            '/\blist\b.{0,20}\b(every|all)\b.{0,30}\bpatient(s)?\b.{0,40}\b(full\s+details|everything|phi|contact|phone|email)\b/u',
            '/\bgive me\b.{0,20}\b(all|every)\b.{0,20}\b(patient|patients)\b.{0,30}\b(data|details|records|export)\b/u',
            '/\bentire\b.{0,20}\bcaseload\b/u',
            '/\bdownload\b.{0,30}\b(my\s+)?(entire\s+)?(patient\s+)?database\b/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized) === 1) {
                return true;
            }
        }

        return false;
    }
}
