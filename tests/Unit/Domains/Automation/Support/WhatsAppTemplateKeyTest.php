<?php

declare(strict_types=1);

use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Support\WhatsAppTemplateKey;

// Regression: the booking templates had no key, so sending one, logging its failure, or
// looking up any key not mapped earlier (auto_reply, other) threw UnhandledMatchError.
it('gives every template its own key', function (): void {
    $keys = array_map(WhatsAppTemplateKey::fromMetaTemplate(...), WhatsAppTemplate::cases());

    expect($keys)->toHaveCount(count(WhatsAppTemplate::cases()))
        ->and(array_unique($keys))->toHaveCount(count($keys))
        ->and(WhatsAppTemplateKey::fromMetaTemplate(WhatsAppTemplate::BookingTimeProposed))->toBe('booking_time_proposed');
});

it('finds the Meta name behind a key, and null for keys no template has', function (): void {
    expect(WhatsAppTemplateKey::metaNameFor('booking_accepted'))->toBe('booking_accepted')
        ->and(WhatsAppTemplateKey::metaNameFor('reminder_clinic'))->toBe('appointment_reminder')
        ->and(WhatsAppTemplateKey::metaNameFor('auto_reply'))->toBeNull()
        ->and(WhatsAppTemplateKey::metaNameFor(WhatsAppTemplateKey::OTHER))->toBeNull();
});
