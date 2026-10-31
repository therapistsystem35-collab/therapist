<?php

declare(strict_types=1);

namespace App\Domains\Automation\DTO;

use App\Domains\Automation\Enums\WhatsAppTemplate;

/**
 * A Meta template send: name, language and parameters in template order. Body parameters fill
 * {{1}}, {{2}} and so on. Button parameters are keyed by button index and fill the dynamic URL
 * suffix of that button.
 */
final readonly class WhatsAppTemplateMessage
{
    /**
     * @param  list<string>  $bodyParameters
     * @param  array<int, string>  $buttonParameters
     */
    public function __construct(
        public WhatsAppTemplate $template,
        public string $language = WhatsAppTemplate::LANGUAGE,
        public array $bodyParameters = [],
        public array $buttonParameters = [],
    ) {}

    /**
     * Authentication template, English only: the code is body {{1}} and the copy code button
     * parameter. Password reset and booking codes both use it.
     */
    public static function verificationCode(string $code): self
    {
        return new self(WhatsAppTemplate::VerificationCode, WhatsAppTemplate::LANGUAGE, [$code], [0 => $code]);
    }
}
