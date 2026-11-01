<?php

declare(strict_types=1);

use App\Domains\Automation\Channels\GuardedMessageChannel;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\MetaWhatsAppApiException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Services\WhatsAppSendBudget;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A provider channel that records what reached it and, per call, either accepts the message or
 * throws the next scripted failure. The time of every accepted message is kept.
 */
final class ScriptedWhatsAppChannel implements IMessageChannel
{
    /** @var list<MessageData> */
    public array $messages = [];

    /** @var list<Carbon> */
    public array $sentAt = [];

    public int $attempts = 0;

    /** @var list<Throwable> */
    public array $failures = [];

    public function send(MessageData $data): void
    {
        $this->attempts++;

        $failure = array_shift($this->failures);

        if ($failure !== null) {
            throw $failure;
        }

        $this->messages[] = $data;
        $this->sentAt[] = now()->copy();
    }
}

/**
 * Binds the shared send budget around a scripted provider channel, the way the provider binds it
 * around Twilio or Meta.
 */
function waSafetyGuard(?ScriptedWhatsAppChannel $inner = null): ScriptedWhatsAppChannel
{
    $inner ??= new ScriptedWhatsAppChannel;

    app()->instance(IMessageChannel::class, new GuardedMessageChannel(
        $inner,
        app(WhatsAppSendBudget::class),
        app(WhatsAppRecipientHash::class),
    ));

    return $inner;
}

/**
 * What the Meta channel throws when Graph refuses a send with the given code.
 */
function waSafetyMetaFailure(int $graphCode): MessageDeliveryException
{
    $graph = new MetaWhatsAppApiException("Meta Graph API error {$graphCode} (HTTP 400): refused", $graphCode, null, null, 400);

    return new MessageDeliveryException('WhatsApp delivery failed: '.$graph->getMessage(), $graphCode, $graph);
}

/**
 * Uses up the standard share of the per second window, so a standard send is deferred and an
 * urgent one still has the reserve.
 */
function waSafetyFillStandardSecond(): void
{
    $standard = max(1, intdiv((int) config('whatsapp.limits.per_second') * (100 - (int) config('whatsapp.limits.urgent_reserve_percent')), 100));

    for ($i = 0; $i < $standard; $i++) {
        RateLimiter::hit('whatsapp:send:second', 1);
    }
}

/**
 * Accepted outbound rows for $count distinct numbers, so the 24 hour recipient window holds them.
 *
 * @return list<string> the hashes written
 */
function waSafetyFillRecipientWindow(int $count, ?Carbon $at = null): array
{
    $hashes = [];

    for ($i = 0; $i < $count; $i++) {
        $hash = WhatsAppRecipientHash::fromE164('+9617'.str_pad((string) (1_000_000 + $i), 7, '0', STR_PAD_LEFT));
        $hashes[] = $hash;

        $row = OutboundMessage::query()->create([
            'provider' => 'meta',
            'template_key' => 'reminder_clinic',
            'recipient_hash' => $hash,
            'status' => OutboundMessage::STATUS_SENT,
            'queued_at' => now(),
            'sent_at' => now(),
        ]);

        if ($at !== null) {
            $row->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
        }
    }

    return $hashes;
}

/**
 * Runs every job of $class pushed on the fake queue, in the order they become due, moving the
 * test clock forward to each one's delay. Copies a job pushes while it runs join the line. Each run
 * also moves the clock by $secondsPerRun, the time a worker spends on one send. Stops after
 * $maxRuns so a job that never stops deferring fails the test instead of hanging it.
 *
 * @param  callable(object): void  $run
 * @return int how many runs it took
 */
function waSafetyDrain(string $class, callable $run, int $maxRuns = 20_000, float $secondsPerRun = 0.0): int
{
    $line = new SplPriorityQueue;
    $line->setExtractFlags(SplPriorityQueue::EXTR_DATA);
    $seen = 0;
    $order = 0;
    $runs = 0;

    $collect = static function () use ($class, $line, &$seen, &$order): void {
        $pushed = Queue::pushedJobs()[$class] ?? [];

        for (; $seen < count($pushed); $seen++) {
            $job = $pushed[$seen]['job'];
            $due = $job->delay instanceof DateTimeInterface ? $job->delay->getTimestamp() : now()->getTimestamp();
            // Earliest first; ties in push order.
            $line->insert($job, [-$due, -$order++]);
        }
    };

    $collect();

    while (! $line->isEmpty()) {
        if (++$runs > $maxRuns) {
            throw new RuntimeException("waSafetyDrain: more than {$maxRuns} runs; a job keeps deferring.");
        }

        $job = $line->extract();
        $due = $job->delay instanceof DateTimeInterface ? Carbon::instance($job->delay) : null;

        if ($due !== null && $due->gt(now())) {
            Carbon::setTestNow($due);
        }

        $run($job);

        if ($secondsPerRun > 0) {
            Carbon::setTestNow(now()->addMicroseconds((int) round($secondsPerRun * 1_000_000)));
        }

        $collect();
    }

    return $runs;
}

/**
 * The job serialised as it was before this change: without the listed properties. Unserialising it
 * gives what a worker would run from a payload queued before the deploy. A job using
 * SerializesModels already leaves out properties still at their default, so there may be nothing
 * to remove.
 *
 * @param  list<string>  $properties
 */
function waSafetySerializedWithout(object $job, array $properties): string
{
    $serialized = serialize($job);
    $removed = 0;

    foreach ($properties as $property) {
        $serialized = preg_replace_callback(
            '/s:\d+:"(?:\x00[^\x00]*\x00)?'.preg_quote($property, '/').'";(?:i:-?\d+;|N;|b:[01];|a:0:\{\})/',
            static function () use (&$removed): string {
                $removed++;

                return '';
            },
            $serialized,
            1,
        );
    }

    return (string) preg_replace_callback(
        '/^O:(\d+):"([^"]+)":(\d+):/',
        static fn (array $m): string => 'O:'.$m[1].':"'.$m[2].'":'.((int) $m[3] - $removed).':',
        $serialized,
        1,
    );
}
