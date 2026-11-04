<?php

declare(strict_types=1);

namespace App\Domains\Automation\DTO;

/**
 * A template message filled in with what was sent. The body holds the patient's details; header,
 * footer and button labels are the template's own fixed text.
 */
final readonly class RenderedWhatsAppTemplate
{
    /**
     * @param  list<string>  $buttons
     */
    public function __construct(
        public string $header,
        public string $body,
        public string $footer,
        public array $buttons,
        public string $version,
    ) {}
}
