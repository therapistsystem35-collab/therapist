<?php

declare(strict_types=1);

namespace App\Domains\Automation\Interface\Clients;

use App\Domains\Automation\Exceptions\MetaWhatsAppApiException;

interface IMetaWhatsAppClient
{
    /**
     * Posts a prepared /messages payload and returns the WhatsApp message id (wamid).
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws MetaWhatsAppApiException
     */
    public function sendTemplate(array $payload): string;

    /**
     * Free-form text. Only allowed inside the 24 hour window the recipient opened.
     *
     * @throws MetaWhatsAppApiException
     */
    public function sendText(string $toDigits, string $body): string;

    /**
     * Every message template of the WhatsApp Business Account, all pages, as Graph returns them
     * (name, status, language, components). Read only.
     *
     * @return list<array<string, mixed>>
     *
     * @throws MetaWhatsAppApiException
     */
    public function messageTemplates(): array;
}
