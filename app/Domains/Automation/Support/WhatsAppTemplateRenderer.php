<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

use App\Domains\Automation\DTO\RenderedWhatsAppTemplate;
use App\Domains\Automation\Enums\WhatsAppTemplate;

/**
 * The message as the patient received it: the approved copy with {{n}} replaced by the exact body
 * parameters that went to Meta. WhatsApp's *bold* markers and the Unicode isolates around the
 * Arabic half's values are kept as sent.
 */
final class WhatsAppTemplateRenderer
{
    /**
     * @param  list<string>  $bodyParameters  in template order, {{1}} first
     */
    public function render(WhatsAppTemplate $template, array $bodyParameters): ?RenderedWhatsAppTemplate
    {
        $copy = WhatsAppTemplateCopy::for($template);

        if ($copy === null) {
            return null;
        }

        $values = array_values($bodyParameters);
        $body = (string) preg_replace_callback(
            '/\{\{(\d+)\}\}/',
            static fn (array $match): string => $values[(int) $match[1] - 1] ?? $match[0],
            $copy['body'],
        );

        return new RenderedWhatsAppTemplate(
            header: $copy['header'],
            body: $body,
            footer: $copy['footer'],
            buttons: $copy['buttons'],
            version: (string) WhatsAppTemplateCopy::version($template),
        );
    }
}
