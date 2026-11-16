<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\DTO;

/**
 * The numbers found in one phone cell. primary is the E.164 number stored on the lead; others and
 * fax are the remaining E.164 numbers (never repeating primary); unparsed is the text of segments
 * that are not a phone number. faxUsedAsPrimary is true when the cell had only fax numbers.
 */
final readonly class TherapistLeadPhoneListData
{
    /**
     * @param  list<string>  $others
     * @param  list<string>  $fax
     * @param  list<string>  $unparsed
     */
    public function __construct(
        public ?string $primary,
        public array $others = [],
        public array $fax = [],
        public array $unparsed = [],
        public bool $faxUsedAsPrimary = false,
    ) {}

    public function hasNumbers(): bool
    {
        return $this->primary !== null || $this->others !== [] || $this->fax !== [];
    }
}
