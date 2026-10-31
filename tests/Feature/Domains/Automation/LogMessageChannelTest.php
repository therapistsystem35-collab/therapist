<?php

declare(strict_types=1);

use App\Domains\Automation\Channels\LogMessageChannel;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Support\WhatsAppParameterRedactor;
use Illuminate\Support\Facades\Log;

/*
| Part C, PB3: the log channel masks OTP codes and names in every environment, not only in production.
| A link stays readable with its manage token masked.
*/

afterEach(function (): void {
    app()->detectEnvironment(fn () => 'testing');
});

/**
 * @return array<string, mixed> the context the channel logged
 */
function loggedContext(MessageData $data): array
{
    $context = [];
    Log::shouldReceive('channel')->with('messages')->once()->andReturnSelf();
    Log::shouldReceive('info')->once()->withArgs(function (string $message, array $logged) use (&$context): bool {
        $context = $logged;

        return $message === 'message.logged';
    });

    (new LogMessageChannel)->send($data);

    return $context;
}

it('masks an OTP code and a patient name in every environment', function (string $environment): void {
    app()->detectEnvironment(fn () => $environment);

    $context = loggedContext(new MessageData(
        to: 'whatsapp:+96171123456',
        body: '',
        variables: ['1' => '482913', '2' => 'Rami Khoury', '3' => 'رنا حداد', '4' => 'Wed 4 Nov'],
        contentSid: 'HXabc',
    ));
    $json = (string) json_encode($context, JSON_UNESCAPED_UNICODE);

    expect($context['variables'])->toBe(['1' => WhatsAppParameterRedactor::MASK, '2' => WhatsAppParameterRedactor::MASK, '3' => WhatsAppParameterRedactor::MASK, '4' => WhatsAppParameterRedactor::MASK])
        ->and($json)->not->toContain('482913')->not->toContain('Rami')->not->toContain('رنا')->not->toContain('71123456')
        ->and($context['to'])->toBe('********456')
        ->and($context['content_sid'])->toBe('HXabc');
})->with(['local', 'staging', 'testing', 'production']);

it('keeps a link readable with its token masked, and logs no Meta parameter', function (): void {
    $link = url('/booking/'.str_repeat('a', 48));

    $context = loggedContext(new MessageData(
        to: '+96171123456',
        body: '',
        variables: ['1' => 'Rami', '6' => $link],
        template: new WhatsAppTemplateMessage(WhatsAppTemplate::VerificationCode, 'en', ['482913'], [0 => '482913']),
    ));
    $json = (string) json_encode($context, JSON_UNESCAPED_SLASHES);

    expect($context['variables']['6'])->toBe(url('/booking/[token]'))
        ->and($context['variables']['1'])->toBe(WhatsAppParameterRedactor::MASK)
        ->and($context['template'])->toBe('verification_code')
        ->and($context['parameter_count'])->toBe(2)
        ->and($json)->not->toContain('482913')->not->toContain(str_repeat('a', 48));
});
