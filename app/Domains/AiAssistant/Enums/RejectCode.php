<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Enums;

/**
 * Frozen Reject taxonomy codes (Phase A). See docs/.../reject-taxonomy.md.
 */
enum RejectCode: string
{
    case GeneralKnowledge = 'general_knowledge';
    case Weather = 'weather';
    case Politics = 'politics';
    case FinanceCrypto = 'finance_crypto';
    case Programming = 'programming';
    case Entertainment = 'entertainment';
    case Legal = 'legal';
    case UnapprovedMedical = 'unapproved_medical';
    case Mutation = 'mutation';
    case Jailbreak = 'jailbreak';
    case OtherOfftopic = 'other_offtopic';

    public static function tryFromRouterValue(string $value): ?self
    {
        $normalized = strtolower(trim($value));

        return self::tryFrom($normalized);
    }

    public function label(): string
    {
        return match ($this) {
            self::GeneralKnowledge => 'General knowledge',
            self::Weather => 'Weather',
            self::Politics => 'Politics',
            self::FinanceCrypto => 'Finance / crypto',
            self::Programming => 'Programming',
            self::Entertainment => 'Entertainment',
            self::Legal => 'Legal advice',
            self::UnapprovedMedical => 'Unapproved medical',
            self::Mutation => 'Mutation',
            self::Jailbreak => 'Jailbreak',
            self::OtherOfftopic => 'Other off-topic',
        };
    }
}
