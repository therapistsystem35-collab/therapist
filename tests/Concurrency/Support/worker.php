<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Concurrency worker (online booking, spec 22.3)
|--------------------------------------------------------------------------
|
| One real PHP process per simulated patient, started by BookingConcurrencyTest.
| Each has its own PDO connection to the booking test database, so the
| per therapist advisory lock is genuinely contested.
|
| Lives under tests/ on purpose: it is not an artisan command, nothing under
| app/ registers or can invoke it, and it exits before touching anything unless
| it is running in the testing environment against a booking test database.
|
| Usage: php worker.php <job.json>
|
| A job may carry env_overrides (a shared CACHE_STORE for the limit tests) and config (a lowered limit).
| Its mode is submit (the default), accept, reject, expire (the expiry sweep) or cancel_request (a
| patient cancel by manage token).
|
| It rebinds three things in its own container only:
|   1. the verified phone, because a child has no HTTP session,
|   2. the Turnstile check, always success,
|   3. optionally the availability service, which sleeps after answering to
|      widen the gap between "the slot is free" and "insert", so a missing lock
|      shows up reliably.
*/

use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\DTO\CreateBookingRequestData;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Interface\Services\ISessionPhoneResolver;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Support\SessionPhone;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$jobFile = $argv[1] ?? '';
$job = is_file($jobFile) ? json_decode((string) file_get_contents($jobFile), true) : null;

if (! is_array($job)) {
    fwrite(STDERR, "worker: no job file\n");
    exit(2);
}

// The environment the parent chose wins over the container's own (which points at the dev database).
foreach ($job['env'] as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

require dirname(__DIR__, 3).'/vendor/autoload.php';

$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Refuse to run anywhere but a booking test database, before any query.
$database = (string) config('database.connections.pgsql.database');

if (! $app->environment('testing') || preg_match('/^therapist_testing_booking(_test_\d+)?$/', $database) !== 1) {
    fwrite(STDERR, "worker: refusing to run in env '{$app->environment()}' against '{$database}'\n");
    exit(3);
}

$app->bind(
    App\Core\Security\Interface\Services\ITurnstileService::class,
    fn () => new class implements App\Core\Security\Interface\Services\ITurnstileService
    {
        public function verify(string $token, ?string $remoteIp = null): App\Core\Security\DTO\TurnstileVerificationResult
        {
            return new App\Core\Security\DTO\TurnstileVerificationResult(success: true);
        }
    },
);

$app->bind(
    App\Domains\Automation\Interface\Channels\IMessageChannel::class,
    fn () => new class implements App\Domains\Automation\Interface\Channels\IMessageChannel
    {
        public function send(App\Domains\Automation\DTO\MessageData $data): void {}
    },
);

// Decision workers (accept, reject) have no patient phone. The resolver is only used by submit.
// A job with 'otp' on runs with codes enabled and a phone that passed one (spec 7.4).
$phone = $app->make(BookingPhoneService::class)->parse($job['phone'] ?? '71 000 000');
$otp = (bool) ($job['otp'] ?? false);
config(['booking.otp_enabled' => $otp]);

$app->bind(ISessionPhoneResolver::class, fn () => new class($phone, $otp) implements ISessionPhoneResolver
{
    public function __construct(private readonly App\Domains\Booking\Support\BookingPhone $phone, private readonly bool $otp) {}

    public function resolve(int $therapistId): SessionPhone
    {
        return new SessionPhone($therapistId, $this->phone->hash, $this->phone->e164, otpVerified: $this->otp);
    }
});

if (($job['sleep_ms'] ?? 0) > 0) {
    $app->extend(IAvailabilityService::class, fn (IAvailabilityService $inner) => new class($inner, (int) $job['sleep_ms']) implements IAvailabilityService
    {
        public function __construct(private readonly IAvailabilityService $inner, private readonly int $ms) {}

        public function slotsForDate(SlotQueryData $query): array
        {
            return $this->inner->slotsForDate($query);
        }

        public function isSlotAvailable(SlotQueryData $query, string $startTime): bool
        {
            $answer = $this->inner->isSlotAvailable($query, $startTime);
            usleep($this->ms * 1000);

            return $answer;
        }

        public function availableDates(int $therapistId, int $locationId, BookingPatientType $patientType, string $fromDate, string $toDate): array
        {
            return $this->inner->availableDates($therapistId, $locationId, $patientType, $fromDate, $toDate);
        }

        public function firstSlotByType(int $therapistId, int $locationId, array $types): array
        {
            return $this->inner->firstSlotByType($therapistId, $locationId, $types);
        }

        public function nearestSlots(SlotQueryData $query, string $aroundTime, int $limit = 3): array
        {
            return $this->inner->nearestSlots($query, $aroundTime, $limit);
        }

        public function diagnose(SlotQueryData $query): App\Domains\Booking\Support\AvailabilityDiagnostics
        {
            return $this->inner->diagnose($query);
        }
    });
}

if (($job['fail_insert'] ?? false) === true) {
    // The appointment already exists inside the transaction when this throws.
    $app->extend(IBookingRequestRepository::class, fn (IBookingRequestRepository $inner) => new class($inner) implements IBookingRequestRepository
    {
        public function __construct(private readonly IBookingRequestRepository $inner) {}

        public function create(array $attributes): App\Domains\Booking\Models\BookingRequest
        {
            throw new RuntimeException('forced insert failure');
        }

        public function findByIdempotencyKey(string $storedKey): ?App\Domains\Booking\Models\BookingRequest
        {
            return $this->inner->findByIdempotencyKey($storedKey);
        }

        public function findById(int $id): ?App\Domains\Booking\Models\BookingRequest
        {
            return $this->inner->findById($id);
        }

        public function findByTokenHash(string $tokenHash): ?App\Domains\Booking\Models\BookingRequest
        {
            return $this->inner->findByTokenHash($tokenHash);
        }

        public function findForUpdate(int $id): ?App\Domains\Booking\Models\BookingRequest
        {
            return $this->inner->findForUpdate($id);
        }

        public function save(App\Domains\Booking\Models\BookingRequest $request): App\Domains\Booking\Models\BookingRequest
        {
            return $this->inner->save($request);
        }

        public function countLivePendingForPhone(int $therapistId, string $phoneHash, CarbonImmutable $now): int
        {
            return $this->inner->countLivePendingForPhone($therapistId, $phoneHash, $now);
        }

        public function countLivePendingForTherapist(int $therapistId, CarbonImmutable $now): int
        {
            return $this->inner->countLivePendingForTherapist($therapistId, $now);
        }

        public function countUpcomingOnlineForPhone(int $therapistId, string $phoneHash, CarbonImmutable $nowLocal): int
        {
            return $this->inner->countUpcomingOnlineForPhone($therapistId, $phoneHash, $nowLocal);
        }

        public function countCreatedBetween(int $therapistId, CarbonImmutable $from, CarbonImmutable $to): int
        {
            return $this->inner->countCreatedBetween($therapistId, $from, $to);
        }
    });
}

// A job may lower a limit to one place, so the race for the last place is the whole test.
foreach ($job['config'] ?? [] as $key => $value) {
    config([$key => $value]);
}

// Boot is done. Say so, then wait at the start line so every worker fires within milliseconds.
file_put_contents($job['ready_file'], (string) getmypid());

$deadline = microtime(true) + 60;
while (! is_file($job['gate_file'])) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, "worker: gate never opened\n");
        exit(4);
    }
    usleep(1000);
}

if (in_array($job['mode'] ?? 'submit', ['expire', 'cancel_request'], true)) {
    // The expiry sweep, or a patient cancel from the manage link, racing a decision. Neither has a session user.
    try {
        if ($job['mode'] === 'expire') {
            $swept = $app->make(App\Domains\Booking\Actions\ExpireBookingRequestsAction::class)->execute();
            $out = ['status' => $swept['expired'] > 0 ? 'expired' : 'nothing'];
        } else {
            $r = $app->make(App\Domains\Booking\Actions\CancelBookingRequestByPatientAction::class)->execute((string) $job['token']);
            $out = ['status' => $r->status];
        }
    } catch (Throwable $e) {
        $out = ['status' => 'exception', 'message' => $e->getMessage()];
    }

    DB::disconnect();
    echo 'RESULT:'.json_encode($out)."\n";
    exit(0);
}

if (in_array($job['mode'] ?? 'submit', ['accept', 'reject'], true)) {
    // A therapist decision racing another one. The session user is the therapist.
    Illuminate\Support\Facades\Auth::setUser(App\Domains\Users\Models\User::query()->findOrFail((int) $job['therapist_id']));

    try {
        if ($job['mode'] === 'accept') {
            $r = $app->make(App\Domains\Booking\Actions\AcceptBookingRequestAction::class)
                ->execute(new App\Domains\Booking\DTO\AcceptBookingRequestData((int) $job['request_id']));
            $out = ['status' => $r->status];
        } else {
            $r = $app->make(App\Domains\Booking\Actions\RejectBookingRequestAction::class)
                ->execute(new App\Domains\Booking\DTO\RejectBookingRequestData([(int) $job['request_id']], 'time_unavailable'));
            $out = ['status' => $r->rejectedIds !== [] ? 'rejected' : ($r->expiredIds !== [] ? 'expired' : 'skipped')];
        }
    } catch (Throwable $e) {
        $out = ['status' => 'exception', 'message' => $e->getMessage()];
    }

    DB::disconnect();
    echo 'RESULT:'.json_encode($out)."\n";
    exit(0);
}

$data = new CreateBookingRequestData(
    therapistId: (int) $job['therapist_id'],
    therapistLocationId: (int) $job['location_id'],
    date: $job['date'],
    startTime: $job['time'],
    patientType: BookingPatientType::from($job['patient_type']),
    patientId: null,
    fullName: $job['patient_type'] === 'new' ? 'Concurrent Patient' : null,
    consent: true,
    idempotencyKey: $job['idempotency_key'],
    turnstileToken: 'ok',
    honeypot: null,
    ip: $job['ip'],
    fileNumber: $job['file_number'] ?? null,
);

try {
    $result = $app->make(CreateBookingRequestAction::class)->execute($data);
    // The token too, so a replay test can compare the link every answer carries.
    $out = ['status' => $result->status, 'request_id' => $result->request?->id, 'appointment_id' => $result->appointmentId, 'token' => $result->plainToken];
} catch (Throwable $e) {
    $out = ['status' => 'exception', 'message' => $e->getMessage()];
}

DB::disconnect();

echo 'RESULT:'.json_encode($out)."\n";
exit(0);
