<?php

declare(strict_types=1);

namespace App\Domains\Automation\Channels;

use App\Domains\Automation\DTO\SmsMessageData;
use App\Domains\Automation\Exceptions\SmsDeliveryException;
use App\Domains\Automation\Interface\Channels\ISmsChannel;
use App\Domains\System_Loggings\Models\SystemError;
use Twilio\Exceptions\TwilioException;
use Twilio\Rest\Client;

final class SmsChannel implements ISmsChannel
{
    /**
     * @param  Client|object|null  $client  Pass a real Client in production.
     *                                       An object with a `messages->create()` method
     *                                       can be injected in tests.
     */
    public function __construct(private readonly mixed $client = null) {}

    public function send(SmsMessageData $data): void
    {
        try {
            $this->resolveClient()->messages->create($data->to, [
                'from' => (string) config('services.twilio.from'),
                'body' => $data->body,
            ]);
        } catch (TwilioException $e) {
            try {
                SystemError::create([
                    'message_stack_trace' => $e->getMessage()."\n".$e->getTraceAsString(),
                    'url' => request()?->fullUrl(),
                    'user_id' => auth()->id(),
                ]);
            } catch (\Throwable) {
                // Logging must never mask the original delivery failure.
            }

            throw new SmsDeliveryException(
                'SMS delivery failed: '.$e->getMessage(),
                (int) $e->getCode(),
                $e,
            );
        }
    }

    /**
     * @return Client|object
     */
    private function resolveClient(): object
    {
        return $this->client ?? new Client(
            (string) config('services.twilio.sid'),
            (string) config('services.twilio.token'),
        );
    }
}
