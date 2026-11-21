<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

use App\Domains\Automation\DTO\WhatsAppTemplateMessage;

/** Builds the exact Cloud API payload shared by live sends and read-only diagnostics. */
final class WhatsAppTemplatePayloadBuilder
{
    /**
     * @param  list<string>  $body  final, sanitized body parameters
     * @return array<string, mixed>
     */
    public function build(string $toDigits, WhatsAppTemplateMessage $message, array $body): array
    {
        $components = [];

        if ($body !== []) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(
                    static fn (string $text): array => ['type' => 'text', 'text' => $text],
                    $body,
                ),
            ];
        }

        $buttons = $message->buttonParameters;
        ksort($buttons);

        foreach ($buttons as $index => $suffix) {
            $components[] = [
                'type' => 'button',
                'sub_type' => 'url',
                'index' => (string) $index,
                'parameters' => [['type' => 'text', 'text' => trim($suffix)]],
            ];
        }

        $template = [
            'name' => $message->template->metaName(),
            'language' => ['code' => $message->language],
        ];

        if ($components !== []) {
            $template['components'] = $components;
        }

        return [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $toDigits,
            'type' => 'template',
            'template' => $template,
        ];
    }
}
