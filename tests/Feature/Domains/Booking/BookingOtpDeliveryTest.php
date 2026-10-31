<?php

declare(strict_types=1);

use App\Domains\Automation\AutomationServiceProvider;
use App\Domains\Automation\Channels\LogMessageChannel;
use App\Domains\Automation\Channels\TwilioWhatsAppChannel;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Support\WhatsAppParameterRedactor;
use App\Domains\Booking\Actions\VerifyBookingOtpAction;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/OtpTestHelpers.php';

beforeEach(function (): void {
    $this->channel = otpSetUp();
});

afterEach(function (): void {
    app()->detectEnvironment(fn () => 'testing');
});

/**
 * Points the "messages" channel at a throwaway file and returns its path.
 */
function otpMessagesLogFile(): string
{
    $path = storage_path('logs/test-messages-'.uniqid().'.log');
    config()->set('logging.channels.messages', ['driver' => 'single', 'path' => $path, 'level' => 'info']);
    Log::forgetChannel('messages');

    return $path;
}

// ─── 7.5 Channel ───────────────────────────────────────────────────────────

it('binds the log channel for MESSAGE_CHANNEL=log and the Twilio WhatsApp channel otherwise', function (): void {
    (new AutomationServiceProvider(app()))->register();
    config()->set('services.whatsapp_provider', 'twilio');

    config()->set('services.message_channel', 'log');
    expect(app(IMessageChannel::class))->toBeInstanceOf(LogMessageChannel::class);

    config()->set('services.message_channel', 'whatsapp');
    expect(app(IMessageChannel::class))->toBeInstanceOf(TwilioWhatsAppChannel::class);
});

it('refuses to boot with the log channel in production', function (): void {
    config()->set('services.message_channel', 'log');
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => (new AutomationServiceProvider(app()))->boot())
        ->toThrow(RuntimeException::class, 'MESSAGE_CHANNEL=log is not allowed in production');

    config()->set('services.message_channel', 'whatsapp');
    (new AutomationServiceProvider(app()))->boot();

    config()->set('services.message_channel', 'log');
    app()->detectEnvironment(fn () => 'staging');
    (new AutomationServiceProvider(app()))->boot();
});

it('logs messages with only the last 3 digits of the recipient', function (): void {
    $path = otpMessagesLogFile();

    (new LogMessageChannel)->send(new MessageData('whatsapp:+96171123456', '', ['1' => '482913'], 'HXabc'));

    $written = (string) file_get_contents($path);
    @unlink($path);

    // The code is masked outside production too (Part C, PB3).
    expect($written)->toContain('********456')
        ->toContain('HXabc')
        ->toContain('[redacted]')
        ->not->toContain('482913')
        ->not->toContain('71123456')
        ->and(LogMessageChannel::maskRecipient('whatsapp:+96171123456'))->toBe('********456')
        ->and(LogMessageChannel::maskRecipient('12'))->toBe('**');
});

it('never writes variables from the log channel in production', function (): void {
    $path = otpMessagesLogFile();
    app()->detectEnvironment(fn () => 'production');

    (new LogMessageChannel)->send(new MessageData('whatsapp:+96171123456', '', ['1' => '482913'], 'HXabc'));

    $written = (string) file_get_contents($path);
    @unlink($path);

    expect($written)->toContain('[redacted]')->not->toContain('482913');
});

// ─── 7.6 The code stays secret ─────────────────────────────────────────────

it('never puts the code in regular logs or audit_logs, even when delivery fails', function (): void {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged): void {
        $logged[] = $e->message.' '.json_encode($e->context);
    });

    $therapist = otpTherapist();
    $this->channel->throw = new RuntimeException('Provider rejected it');
    otpSend($therapist->id, '71 123 456');
    $code = $this->channel->sent[0]->variables['1'];

    app(VerifyBookingOtpAction::class)->execute($therapist->id, '71 123 456', $code === '111111' ? '222222' : '111111');
    app(VerifyBookingOtpAction::class)->execute($therapist->id, '71 123 456', $code);

    expect($logged)->not->toBe([]);
    foreach ($logged as $line) {
        expect($line)->not->toContain($code);
    }

    $audit = DB::table('audit_logs')->get()->map(fn ($row) => json_encode($row))->implode("\n");
    expect($audit)->not->toContain($code);
});

it('scrubs the code from a provider error that echoes it back', function (): void {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged): void {
        $logged[] = $e->message.' '.json_encode($e->context);
    });
    $this->channel->throw = new RuntimeException('Invalid contentVariables {"1":"482913"}');

    (new SendBookingOtpJob('+96171123456', '482913', 'HXbookingotpen000000000000000000'))->handle($this->channel);

    expect(implode("\n", $logged))->toContain(WhatsAppParameterRedactor::MASK)->not->toContain('482913');
});

// ─── 7.7 The job ───────────────────────────────────────────────────────────

it('retries twice with backoff, then lands in failed_jobs without the code or phone in it', function (): void {
    config()->set('queue.default', 'database');
    $this->channel->throw = new RuntimeException('Twilio said: bad variable {"1":"482913"}');

    SendBookingOtpJob::dispatch('+96171123456', '482913', 'HXbookingotpen000000000000000000');

    $work = fn () => Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true]);

    $work();
    expect($this->channel->sent)->toHaveCount(1)->and(DB::table('failed_jobs')->count())->toBe(0);

    // Released with a 10 second backoff: not yet available.
    $work();
    expect($this->channel->sent)->toHaveCount(1);

    $this->travel(11)->seconds();
    $work();
    expect($this->channel->sent)->toHaveCount(2)->and(DB::table('failed_jobs')->count())->toBe(0);

    $this->travel(31)->seconds();
    $work();

    expect($this->channel->sent)->toHaveCount(3)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(1);

    $failed = DB::table('failed_jobs')->first();
    expect((string) $failed->exception)->toContain('Booking OTP delivery failed')
        ->toContain(WhatsAppParameterRedactor::MASK)
        ->not->toContain('482913')
        ->and((string) $failed->payload)->not->toContain('482913')
        ->not->toContain('96171123456');
});

it('dispatches the job only after the code row is committed', function (): void {
    config()->set('queue.default', 'database');
    $therapist = otpTherapist();

    DB::transaction(function () use ($therapist): void {
        otpSend($therapist->id, '71 123 456');

        expect(DB::table('booking_otps')->count())->toBe(1)
            ->and(DB::table('jobs')->count())->toBe(0);
    });

    expect(DB::table('jobs')->count())->toBe(1);

    // Deferred by the job itself too, not only by the connection's after_commit.
    Queue::fake([SendBookingOtpJob::class]);
    $this->travel(61)->seconds();
    otpSend($therapist->id, '71 123 456');
    expect(Queue::pushed(SendBookingOtpJob::class)->first()->afterCommit)->toBeTrue();
});

// ─── 7.8 Dev command ───────────────────────────────────────────────────────

it('runs the real send flow from booking:test-otp without printing the code', function (): void {
    $therapist = otpTherapist();
    Queue::fake([SendBookingOtpJob::class]);

    $exit = Artisan::call('booking:test-otp', ['therapistId' => $therapist->id, 'phone' => '71 123 456']);
    $output = Artisan::output();
    $code = Queue::pushed(SendBookingOtpJob::class)->first()->code;

    expect($exit)->toBe(0)
        ->and($output)->toContain('Result: sent')
        ->toContain('******456')
        ->not->toContain($code)
        ->not->toContain('71123456');
});

it('reports a refused phone from booking:test-otp', function (): void {
    $therapist = otpTherapist();

    expect(Artisan::call('booking:test-otp', ['therapistId' => $therapist->id, 'phone' => '01 123 456']))->toBe(1)
        ->and(Artisan::output())->toContain('not_mobile');
});

it('refuses to run booking:test-otp in production', function (): void {
    $therapist = otpTherapist();
    Queue::fake([SendBookingOtpJob::class]);
    app()->detectEnvironment(fn () => 'production');

    expect(Artisan::call('booking:test-otp', ['therapistId' => $therapist->id, 'phone' => '71 123 456']))->toBe(1)
        ->and(Artisan::output())->toContain('does not run in production');
    Queue::assertNothingPushed();
});
