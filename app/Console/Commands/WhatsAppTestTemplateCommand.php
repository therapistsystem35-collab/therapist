<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Appointments\Support\LevantineArabicDate;
use App\Domains\Automation\Channels\MetaWhatsAppChannel;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Support\WhatsAppRecipientNumber;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Dev and staging helper: sends one approved Meta template with sample values to a phone, so a
 * developer can see the real message. Goes through the Meta channel whatever WHATSAPP_PROVIDER
 * says. Button codes are random and stored nowhere, so map and contact buttons open the 404 page.
 */
final class WhatsAppTestTemplateCommand extends Command
{
    protected $signature = 'whatsapp:test-template
                            {template : Approved Meta template name, for example appointment_reminder}
                            {phone : The WhatsApp number to send to (E.164, or a Lebanese local number)}';

    protected $description = 'Send one approved Meta WhatsApp template with sample values (not in production)';

    /** Short names accepted next to the exact approved names. */
    private const array ALIASES = [
        'subscription_expiry' => WhatsAppTemplate::SubscriptionExpiry,
    ];

    public function handle(MetaWhatsAppChannel $channel, WhatsAppRecipientNumber $recipientNumber): int
    {
        if (app()->isProduction()) {
            $this->error('whatsapp:test-template is a test helper and does not run in production.');

            return self::FAILURE;
        }

        $name = trim((string) $this->argument('template'));
        $template = self::ALIASES[$name] ?? $this->templateNamed($name);

        if ($template === null) {
            $this->error("Unknown template \"{$name}\". Approved templates:");

            foreach (WhatsAppTemplate::cases() as $case) {
                $this->line('  '.$case->metaName());
            }

            return self::FAILURE;
        }

        $phone = $recipientNumber->toE164((string) $this->argument('phone'));

        if ($phone === null) {
            $this->error('Phone refused: it is not a valid international number.');

            return self::FAILURE;
        }

        try {
            $channel->send(new MessageData(to: $phone, body: '', template: $this->sample($template)));
        } catch (MessageDeliveryException $e) {
            // Already redacted by the channel: no parameter, phone or token in it.
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Sent '.$template->metaName().' to ******'.substr($phone, -3).'.');

        return self::SUCCESS;
    }

    private function templateNamed(string $name): ?WhatsAppTemplate
    {
        foreach (WhatsAppTemplate::cases() as $case) {
            if ($case->metaName() === $name) {
                return $case;
            }
        }

        return null;
    }

    /**
     * Sample values in the order and count each approved template expects.
     */
    private function sample(WhatsAppTemplate $template): WhatsAppTemplateMessage
    {
        $at = CarbonImmutable::now()->addDay()->setTime(14, 30);
        $english = ['Rana Haddad', $at->format('M j, Y'), $at->format('g:i A'), 'Maya Khoury'];
        $arabic = ['Rana Haddad', LevantineArabicDate::date($at), LevantineArabicDate::time($at), 'Maya Khoury'];
        $address = 'Hamra Street, Beirut';
        $phone = '+961 1 234 567';

        return match ($template) {
            WhatsAppTemplate::AppointmentReminder, WhatsAppTemplate::BookingConfirmed => new WhatsAppTemplateMessage(
                $template,
                WhatsAppTemplate::LANGUAGE,
                [...$english, $address, $phone, ...$arabic, $address, $phone],
                [0 => self::sampleCode(), 1 => self::sampleCode()],
            ),
            WhatsAppTemplate::AppointmentReminderPrivate => new WhatsAppTemplateMessage(
                $template,
                WhatsAppTemplate::LANGUAGE,
                [...$english, $phone, ...$arabic, $phone],
                [0 => self::sampleCode()],
            ),
            WhatsAppTemplate::SubscriptionExpiry => new WhatsAppTemplateMessage($template, WhatsAppTemplate::LANGUAGE, ['Maya Khoury', 'Maya Khoury']),
            WhatsAppTemplate::LoginReady => new WhatsAppTemplateMessage($template, buttonParameters: [0 => 'login']),
            WhatsAppTemplate::AccountLocked => new WhatsAppTemplateMessage($template),
            WhatsAppTemplate::AccountActivation => new WhatsAppTemplateMessage($template, buttonParameters: [0 => 'sample-activation-token']),
            WhatsAppTemplate::VerificationCode => WhatsAppTemplateMessage::verificationCode('123456'),
        };
    }

    /** The shape of a real map or contact code (22 URL safe characters), pointing nowhere. */
    private static function sampleCode(): string
    {
        return substr(strtr(base64_encode(random_bytes(17)), '+/', '-_'), 0, 22);
    }
}
