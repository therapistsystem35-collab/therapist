<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\Support\ClinicCardSchema;

final class CaseAgentBriefQualityGate
{
    /**
     * @param  array{en: list<array{heading: string, body: string}>, ar: list<array{heading: string, body: string}>}  $sections
     */
    public function passes(string $markdown, array $sections): bool
    {
        if (trim($markdown) === '' || ($sections['en'] === [] && $sections['ar'] === [])) {
            return false;
        }

        if ($sections['en'] === [] || $sections['ar'] === []) {
            return false;
        }

        return $this->localePasses($sections['en'], ClinicCardSchema::EN)
            && $this->localePasses($sections['ar'], ClinicCardSchema::AR);
    }

    /**
     * @param  list<array{heading: string, body: string}>  $cards
     * @param  list<string>  $required
     */
    private function localePasses(array $cards, array $required): bool
    {
        $byHeading = [];

        foreach ($cards as $card) {
            $heading = trim((string) ($card['heading'] ?? ''));
            $body = trim((string) ($card['body'] ?? ''));

            if ($heading === '') {
                return false;
            }

            if (ClinicCardSchema::isForbiddenHeading($heading)) {
                return false;
            }

            $byHeading[$heading] = $body;
        }

        foreach ($required as $heading) {
            if (! isset($byHeading[$heading]) || $byHeading[$heading] === '') {
                return false;
            }
        }

        return true;
    }
}
