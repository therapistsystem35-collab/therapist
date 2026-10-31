<?php

declare(strict_types=1);

use App\Core\Auth\Jobs\DispatchPasswordResetOtpJob;
use App\Domains\Automation\Channels\MetaWhatsAppChannel;
use App\Domains\Automation\Channels\TwilioWhatsAppChannel;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\MetaWhatsAppApiException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Support\WhatsAppParameterRedactor;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Users\Models\User;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Twilio\Exceptions\TwilioException;

beforeEach(function (): void {
    config([
        'services.whatsapp_provider' => 'meta',
        'services.message_channel' => 'whatsapp',
        'services.meta_whatsapp.access_token' => 'test-system-user-token',
        'services.meta_whatsapp.phone_number_id' => '1448175831706017',
        'services.meta_whatsapp.base_url' => 'https://graph.facebook.com',
    ]);

    app()->instance(IMessageChannel::class, app(MetaWhatsAppChannel::class));

    $this->logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e): void {
        $this->logged[] = $e->message.' '.json_encode($e->context, JSON_UNESCAPED_UNICODE);
    });
});

/**
 * Graph refuses the send and echoes every parameter it was given in the error, as a 132000
 * parameter mismatch can.
 */
function graphRefusesEchoing(string ...$values): void
{
    Http::fake([
        'graph.facebook.com/*' => Http::response(['error' => [
            'message' => '(#132000) Number of parameters does not match the expected number of params',
            'type' => 'OAuthException',
            'code' => 132000,
            'error_data' => ['messaging_product' => 'whatsapp', 'details' => 'body: got '.json_encode($values, JSON_UNESCAPED_UNICODE).' button: '.implode(',', $values)],
            'fbtrace_id' => 'AbCdEf123',
        ]], 400),
    ]);
}

function systemErrorsText(): string
{
    return DB::table('system_errors')->get()->map(fn (object $row): string => json_encode($row, JSON_UNESCAPED_UNICODE))->implode("\n");
}

it('keeps a booking OTP out of system_errors, the log and failed_jobs when Graph echoes it', function (): void {
    config()->set('queue.default', 'database');
    graphRefusesEchoing('482913');

    SendBookingOtpJob::dispatch('+96171123456', '482913', null);

    $work = fn () => Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true]);
    $work();
    $this->travel(11)->seconds();
    $work();
    $this->travel(31)->seconds();
    $work();

    Http::assertSentCount(3);

    $failed = DB::table('failed_jobs')->first();
    $errors = systemErrorsText();

    expect($failed)->not->toBeNull()
        ->and((string) $failed->exception)->toContain('132000')->not->toContain('482913')
        ->and((string) $failed->payload)->not->toContain('482913')
        ->and($errors)->toContain('whatsapp.send_failed')->toContain('132000')->toContain(WhatsAppParameterRedactor::MASK)
        ->and($errors)->not->toContain('482913')
        ->and($this->logged)->not->toBe([])
        ->and(implode("\n", $this->logged))->not->toContain('482913');
});

it('hands the caller a redacted delivery failure that still reads as a provider refusal', function (): void {
    graphRefusesEchoing('482913', 'Rana Haddad', 'abcDEF123');

    $message = new MessageData(
        to: 'whatsapp:+96171123456',
        body: '',
        template: new WhatsAppTemplateMessage(WhatsAppTemplate::AppointmentReminder, 'en', ['Rana Haddad', '482913'], [0 => 'abcDEF123']),
    );

    try {
        app(MetaWhatsAppChannel::class)->send($message);
        $this->fail('Expected a delivery failure.');
    } catch (MessageDeliveryException $e) {
        $previous = $e->getPrevious();

        expect($e->providerRejected())->toBeTrue()
            ->and($previous)->toBeInstanceOf(MetaWhatsAppApiException::class)
            ->and($previous->graphCode)->toBe(132000)
            ->and($previous->traceId)->toBe('AbCdEf123');

        foreach ([$e->getMessage(), $previous->getMessage(), systemErrorsText(), implode("\n", $this->logged)] as $text) {
            expect($text)->not->toContain('482913')->not->toContain('Rana Haddad')->not->toContain('abcDEF123');
        }
    }
});

it('keeps a password reset code out of the log, the audit row, system_errors and the queued payload', function (): void {
    graphRefusesEchoing('731905');
    $user = User::factory()->therapist()->create(['phone' => '+96171222333']);

    config()->set('queue.default', 'database');
    DispatchPasswordResetOtpJob::dispatch((int) $user->id, '731905', 'whatsapp', '+96171222333');

    expect((string) DB::table('jobs')->value('payload'))->not->toContain('731905');

    Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true]);

    $audit = DB::table('audit_logs')->get()->map(fn (object $row): string => json_encode($row))->implode("\n");

    Http::assertSentCount(1);
    expect($audit)->toContain('password_recovery.whatsapp_delivery_failed')->not->toContain('731905')
        ->and(systemErrorsText())->not->toContain('731905')
        ->and(implode("\n", $this->logged))->toContain('OTP: delivery failed')->not->toContain('731905');
});

it('redacts Twilio content variables before reporting', function (): void {
    config(['services.twilio.whatsapp_from' => 'whatsapp:+96181000000']);
    $client = new class
    {
        public object $messages;

        public function __construct()
        {
            $this->messages = new class
            {
                public function create(string $to, array $options): never
                {
                    throw new TwilioException('Invalid parameter ContentVariables: '.$options['contentVariables']);
                }
            };
        }
    };

    try {
        (new TwilioWhatsAppChannel($client))->send(new MessageData(
            to: '+96171123456',
            body: '',
            variables: ['1' => '482913'],
            contentSid: 'HXbookingotpen000000000000000000',
        ));
        $this->fail('Expected a delivery failure.');
    } catch (MessageDeliveryException $e) {
        expect($e->providerRejected())->toBeTrue()
            ->and($e->getMessage())->toContain(WhatsAppParameterRedactor::MASK)->not->toContain('482913')
            ->and($e->getPrevious()?->getMessage())->not->toContain('482913')
            ->and(systemErrorsText())->toContain('whatsapp.send_failed')->not->toContain('482913')
            ->and(implode("\n", $this->logged))->not->toContain('482913');
    }
});

it('leaves values too short to matter alone and catches the JSON escaped form', function (): void {
    $text = 'error 132000 for "1" and "رنا" and رنا';

    expect(WhatsAppParameterRedactor::redact($text, ['1', 'رنا']))
        ->toBe('error 132000 for "1" and "[redacted]" and [redacted]');
});
