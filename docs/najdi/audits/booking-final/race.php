<?php

/*
 * Real parallel requests for scenarios O01 to O15: every contender is its own forked process with its
 * own database connection, all released at the same instant. Each scenario runs 20 times.
 *
 * Test database only:
 *   docker exec -e DB_DATABASE=therapist_testing_booking -e APP_ENV=testing -e CACHE_STORE=array \
 *     -e SESSION_DRIVER=array -e QUEUE_CONNECTION=null -e MAIL_MAILER=array -e MESSAGE_CHANNEL=log \
 *     -e BROADCAST_CONNECTION=null -e TURNSTILE_ENABLED=false \
 *     myproject-app-1 php docs/najdi/audits/booking-final/race.php [O01 O02 ...]
 */

declare(strict_types=1);

require __DIR__.'/../../../../vendor/autoload.php';
$app = require __DIR__.'/../../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Booking\Actions;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\CreateBookingBlockData;
use App\Domains\Booking\DTO\CreateBookingRequestData;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Models\BookingBlockedPhone;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Services\BookingOtpService;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Support\BookingFlowState;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

if (DB::connection()->getDatabaseName() !== 'therapist_testing_booking' || ! app()->environment('testing')) {
    fwrite(STDERR, "Refusing to run: this needs APP_ENV=testing and the therapist_testing_booking database.\n");
    exit(1);
}

config()->set('booking.enabled', true);
config()->set('booking.otp_enabled', true);
config()->set('booking.patient_updates', false);

const REPEATS = 20;
const DAY = '+9 days';

$date = CarbonImmutable::now('Asia/Beirut')->modify(DAY)->toDateString();

/** @return array{0: User, 1: list<TherapistLocation>} */
function scene(int $capacity = 1, int $locations = 1): array
{
    $user = User::factory()->therapist()->create(['phone' => '+9613'.random_int(100000, 999999)]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id, 'timezone' => 'Asia/Beirut']);
    BookingSettings::factory()->create(['therapist_id' => $user->id, 'enabled' => true, 'slot_step_min' => 30, 'max_upcoming_per_phone' => 5]);
    $made = [];

    for ($i = 0; $i < $locations; $i++) {
        $location = TherapistLocation::factory()->create(['therapist_profile_id' => $profile->id, 'name' => 'Clinic '.($i + 1), 'is_default' => $i === 0]);
        BookingLocationSettings::factory()->create(['therapist_id' => $user->id, 'therapist_location_id' => $location->id, 'offered' => true, 'capacity' => $capacity]);

        foreach (range(0, 6) as $weekday) {
            BookingWorkingHours::factory()->create(['therapist_id' => $user->id, 'therapist_location_id' => $location->id, 'weekday' => $weekday, 'start_time' => '08:00:00', 'end_time' => '20:00:00']);
        }

        $made[] = $location;
    }

    return [$user, $made];
}

function phoneNumber(): string
{
    return '71'.random_int(100000, 999999);
}

/** @return array{0: Patient, 1: string} */
function patientFile(User $therapist): array
{
    $raw = phoneNumber();
    $user = User::factory()->patient()->create(['phone' => app(BookingPhoneService::class)->parse($raw)->e164]);

    return [Patient::factory()->create(['user_id' => $user->id, 'therapist_id' => $therapist->id]), $raw];
}

/** Submits like the public page: the phone in the session, verified. Returns the result. */
function submit(User $therapist, TherapistLocation $location, string $rawPhone, string $date, string $time, ?Patient $patient = null)
{
    $phone = app(BookingPhoneService::class)->parse($rawPhone);
    BookingFlowState::for((int) $therapist->id)->setPhone($phone);
    session()->put(BookingOtpService::SESSION_PREFIX.$therapist->id, ['phone_hash' => $phone->hash, 'e164' => $phone->e164, 'expires_at' => time() + 1800]);

    return app(Actions\CreateBookingRequestAction::class)->execute(new CreateBookingRequestData(
        therapistId: $therapist->id,
        therapistLocationId: $location->id,
        date: $date,
        startTime: $time,
        patientType: $patient !== null ? BookingPatientType::Returning : BookingPatientType::New,
        patientId: null,
        fullName: $patient !== null ? null : 'Rami Khoury',
        consent: true,
        idempotencyKey: (string) Str::uuid(),
        turnstileToken: 'race',
        honeypot: null,
        ip: '203.0.113.'.random_int(1, 250),
        utm: null,
        bookingCode: $patient?->booking_code,
    ));
}

/**
 * Forks one process per contender and releases them together.
 *
 * @param  list<Closure>  $contenders
 * @return list<string> what each returned, or "ERROR ..." for an exception
 */
function race(array $contenders): array
{
    DB::disconnect();
    $start = microtime(true) + 0.25 + count($contenders) * 0.03;
    $pids = [];
    $files = [];

    foreach ($contenders as $i => $contender) {
        $files[$i] = tempnam(sys_get_temp_dir(), 'race');
        $pid = pcntl_fork();

        if ($pid === 0) {
            DB::purge();
            DB::connection()->getPdo();
            time_sleep_until($start);

            try {
                $out = (string) $contender();
            } catch (Throwable $e) {
                $out = 'ERROR '.$e::class.': '.substr($e->getMessage(), 0, 200);
            }

            file_put_contents($files[$i], $out);
            // Skip destructors: the parent's connections must not be closed by a child.
            posix_kill(getmypid(), SIGKILL);
        }

        $pids[] = $pid;
    }

    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
    }

    DB::purge();

    return array_map(static function (string $file): string {
        $out = (string) file_get_contents($file);
        unlink($file);

        return $out === '' ? 'ERROR no answer' : $out;
    }, $files);
}

function appointmentsAt(User $therapist, string $date, string $time): int
{
    return AppointmentSchedule::query()->where('therapist_id', $therapist->id)->whereDate('date', $date)
        ->where('time', 'like', $time.'%')->where('status', AppointmentStatus::Scheduled->value)->count();
}

/** A verified pending request from a new number, made before the race. */
function pending(User $therapist, TherapistLocation $location, string $date, string $time = '10:00'): array
{
    $result = submit($therapist, $location, $raw = phoneNumber(), $date, $time);

    return [BookingRequest::query()->findOrFail($result->request->id), $result->plainToken, $raw];
}

function booked(User $therapist, TherapistLocation $location, string $date, string $time = '10:00'): array
{
    [$patient, $raw] = patientFile($therapist);
    $result = submit($therapist, $location, $raw, $date, $time, $patient);

    return [AppointmentSchedule::query()->findOrFail($result->appointmentId), $result->plainToken, $patient, $raw];
}

function accept(User $therapist, int $requestId): string
{
    auth()->setUser($therapist);

    return 'accept:'.app(Actions\AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($requestId))->status;
}

/** Each scenario returns [passed, detail] for one round. */
$scenarios = [
    'O01' => function (string $date): array {
        [$therapist, [$location]] = scene(1);
        $contenders = [];
        for ($i = 0; $i < 10; $i++) {
            [$patient, $raw] = patientFile($therapist);
            $contenders[] = fn () => submit($therapist, $location, $raw, $date, '10:00', $patient)->status;
        }
        $out = race($contenders);
        $n = appointmentsAt($therapist, $date, '10:00');

        return [$n === 1 && count(array_keys($out, 'confirmed')) === 1, "appointments=$n ".json_encode(array_count_values($out))];
    },
    'O02' => function (string $date): array {
        [$therapist, [$location]] = scene(3);
        $contenders = [];
        for ($i = 0; $i < 10; $i++) {
            [$patient, $raw] = patientFile($therapist);
            $contenders[] = fn () => submit($therapist, $location, $raw, $date, '10:00', $patient)->status;
        }
        $out = race($contenders);
        $n = appointmentsAt($therapist, $date, '10:00');

        return [$n === 3 && count(array_keys($out, 'confirmed')) === 3, "appointments=$n ".json_encode(array_count_values($out))];
    },
    'O03' => function (string $date): array {
        [$therapist, [$location]] = scene(3);
        [$patient, $raw] = patientFile($therapist);
        $one = fn () => submit($therapist, $location, $raw, $date, '10:00', $patient)->status;
        $out = race([$one, $one]);
        $n = appointmentsAt($therapist, $date, '10:00');

        return [$n === 1, "appointments=$n ".json_encode($out)];
    },
    'O04' => function (string $date): array {
        [$therapist, [$a, $b]] = scene(3, 2);
        [$patient, $raw] = patientFile($therapist);
        $out = race([
            fn () => submit($therapist, $a, $raw, $date, '10:00', $patient)->status,
            fn () => submit($therapist, $b, $raw, $date, '10:00', $patient)->status,
        ]);
        $n = appointmentsAt($therapist, $date, '10:00');

        return [$n === 1, "appointments=$n ".json_encode($out)];
    },
    'O05' => function (string $date): array {
        [$therapist, [$location]] = scene(3);
        $raw = phoneNumber();
        $out = race([
            fn () => submit($therapist, $location, $raw, $date, '10:00')->status,
            fn () => submit($therapist, $location, $raw, $date, '11:00')->status,
        ]);
        $n = BookingRequest::query()->where('therapist_id', $therapist->id)->where('status', 'pending')->count();

        return [$n === 1, "pending=$n ".json_encode($out)];
    },
    'O06' => function (string $date): array {
        [$therapist, [$location]] = scene(1);
        [$patient, $raw] = patientFile($therapist);
        [$walkIn] = patientFile($therapist);
        $out = race([
            fn () => submit($therapist, $location, $raw, $date, '10:00', $patient)->status,
            function () use ($therapist, $location, $walkIn, $date) {
                auth()->setUser($therapist);
                app(AppointmentService::class)->create(new CreateAppointmentData($therapist->id, $walkIn->id, null, $date, '10:00', 30, AppointmentType::Initial, null, null, AppointmentLocationType::Clinic, $location->id));

                return 'manual';
            },
        ]);
        $n = appointmentsAt($therapist, $date, '10:00');
        // The therapist may always book over (decision): the manual one is saved, and the public one is either refused or was first.
        $ok = ($out[1] === 'manual') && (($out[0] === 'confirmed' && $n === 2) || ($out[0] === 'slot_unavailable' && $n === 1));

        return [$ok, "appointments=$n ".json_encode($out)];
    },
    'O07' => function (string $date): array {
        [$therapist, [$location]] = scene(1);
        [$patient, $raw] = patientFile($therapist);
        $out = race([
            fn () => submit($therapist, $location, $raw, $date, '10:00', $patient)->status,
            function () use ($therapist, $date) {
                auth()->setUser($therapist);
                app(Actions\CreateBookingBlockAction::class)->execute(new CreateBookingBlockData('full_day', $date, null, null, null, null, 'race'));

                return 'blocked-day';
            },
        ]);
        $n = appointmentsAt($therapist, $date, '10:00');
        $ok = $out[1] === 'blocked-day' && (($out[0] === 'confirmed' && $n === 1) || ($out[0] !== 'confirmed' && $n === 0 && ! str_starts_with($out[0], 'ERROR')));

        return [$ok, "appointments=$n ".json_encode($out)];
    },
    'O08' => function (string $date): array {
        [$therapist, [$location]] = scene(3);
        [$request] = pending($therapist, $location, $date);
        $one = fn () => accept($therapist, $request->id);
        $out = race([$one, $one]);
        $n = appointmentsAt($therapist, $date, '10:00');

        return [$n === 1 && count(array_keys($out, 'accept:accepted')) === 1, "appointments=$n ".json_encode($out)];
    },
    'O09' => function (string $date): array {
        [$therapist, [$location]] = scene(1);
        [$request] = pending($therapist, $location, $date);
        $out = race([
            fn () => accept($therapist, $request->id),
            function () use ($therapist, $request) {
                auth()->setUser($therapist);
                app(Actions\RejectBookingRequestAction::class)->execute(new RejectBookingRequestData([$request->id], 'time_unavailable'));

                return 'reject-done';
            },
        ]);
        $status = $request->refresh()->status->value;
        $n = appointmentsAt($therapist, $date, '10:00');

        return [($status === 'accepted' && $n === 1) || ($status === 'rejected' && $n === 0), "status=$status appointments=$n ".json_encode($out)];
    },
    'O10' => function (string $date): array {
        [$therapist, [$location]] = scene(1);
        [$request] = pending($therapist, $location, $date);
        $request->forceFill(['expires_at' => now()->addMilliseconds(300)])->save();
        $out = race([
            function () use ($therapist, $request) {
                usleep(random_int(0, 120000));

                return accept($therapist, $request->id);
            },
            function () {
                usleep(random_int(0, 120000));

                return 'expired:'.json_encode(app(Actions\ExpireBookingRequestsAction::class)->execute());
            },
        ]);
        $status = $request->refresh()->status->value;
        $n = appointmentsAt($therapist, $date, '10:00');
        $ok = ($status === 'accepted' && $n === 1) || (in_array($status, ['expired', 'pending'], true) && $n === 0);

        return [$ok && ! str_contains(implode('', $out), 'ERROR'), "status=$status appointments=$n ".json_encode($out)];
    },
    'O11' => function (string $date): array {
        [$therapist, [$location]] = scene(1);
        [$request, $token] = pending($therapist, $location, $date);
        $out = race([
            fn () => accept($therapist, $request->id),
            fn () => 'cancel:'.app(Actions\CancelBookingRequestByPatientAction::class)->execute($token)->status,
        ]);
        $status = $request->refresh()->status->value;
        $n = appointmentsAt($therapist, $date, '10:00');

        return [($status === 'accepted' && $n === 1) || ($status === 'cancelled_by_patient' && $n === 0), "status=$status appointments=$n ".json_encode($out)];
    },
    'O12' => function (string $date): array {
        [$therapist, [$location]] = scene(1);
        [$appointment, $token] = booked($therapist, $location, $date);
        $out = race([
            fn () => 'change:'.app(Actions\ChangeAppointmentByPatientAction::class)->execute($token, $location->id, $date, '14:00')->status,
            fn () => 'cancel:'.app(Actions\CancelAppointmentByPatientAction::class)->execute($token)->status,
        ]);
        $status = $appointment->refresh()->status->value;
        $rows = AppointmentSchedule::query()->where('therapist_id', $therapist->id)->count();

        return [$status === AppointmentStatus::Cancelled->value && $rows === 1, "status=$status rows=$rows ".json_encode($out)];
    },
    'O13' => function (string $date): array {
        [$therapist, [$location]] = scene(1);
        [$appointment, $token] = booked($therapist, $location, $date);
        [$other, $raw] = patientFile($therapist);
        $out = race([
            fn () => 'change:'.app(Actions\ChangeAppointmentByPatientAction::class)->execute($token, $location->id, $date, '14:00')->status,
            fn () => 'book:'.submit($therapist, $location, $raw, $date, '14:00', $other)->status,
        ]);
        $n = appointmentsAt($therapist, $date, '14:00');
        $time = substr((string) $appointment->refresh()->time, 0, 5);
        $mine = AppointmentSchedule::query()->where('therapist_id', $therapist->id)->where('patient_id', $appointment->patient_id)->where('status', AppointmentStatus::Scheduled->value)->count();
        $ok = $n === 1 && $mine === 1 && (in_array('change:changed', $out, true) ? $time === '14:00' : $time === '10:00');

        return [$ok, "at14=$n mine=$mine time=$time ".json_encode($out)];
    },
    'O14' => function (string $date): array {
        [$therapist, [$location]] = scene(1);
        [$patient, $raw] = patientFile($therapist);
        $admin = User::factory()->admin()->create();
        $out = race([
            fn () => submit($therapist, $location, $raw, $date, '10:00', $patient)->status,
            function () use ($admin, $therapist, $raw) {
                auth()->setUser($admin);
                app(Actions\BlockBookingPhoneAction::class)->execute($admin, $raw, $therapist->id, 'race');

                return 'number-blocked';
            },
        ]);
        $n = appointmentsAt($therapist, $date, '10:00');
        $rows = BookingBlockedPhone::query()->where('therapist_id', $therapist->id)->count();
        // Whichever wins: the block is saved, and an appointment exists only if the submit was answered "confirmed".
        $ok = $rows === 1 && $out[1] === 'number-blocked' && (($out[0] === 'confirmed' && $n === 1) || ($out[0] === 'blocked' && $n === 0));

        return [$ok, "blocks=$rows appointments=$n ".json_encode($out)];
    },
    'O15' => function (string $date): array {
        [$therapist, [$location]] = scene(3);
        $ids = [pending($therapist, $location, $date)[0]->id, pending($therapist, $location, $date, '11:00')[0]->id];
        BookingRequest::query()->whereKey($ids)->update(['expires_at' => now()->subMinute()]);
        $job = fn () => json_encode(app(Actions\ExpireBookingRequestsAction::class)->execute());
        $out = race([$job, $job]);
        $expired = BookingRequest::query()->whereKey($ids)->where('status', 'expired')->count();
        $audits = DB::table('audit_logs')->where('action', 'like', 'booking_request.expired%')->whereIn('entity_id', $ids)->count();

        return [$expired === 2 && $audits === 2 && ! str_contains(implode('', $out), 'ERROR'), "expired=$expired audits=$audits ".json_encode($out)];
    },
];

$only = array_slice($argv, 1);
$failed = 0;

foreach ($scenarios as $id => $round) {
    if ($only !== [] && ! in_array($id, $only, true)) {
        continue;
    }

    $passed = 0;
    $seen = [];
    $firstFailure = null;

    for ($i = 0; $i < REPEATS; $i++) {
        try {
            [$ok, $detail] = $round($date);
        } catch (Throwable $e) {
            [$ok, $detail] = [false, 'SETUP '.$e::class.': '.substr($e->getMessage(), 0, 300).' @'.basename($e->getFile()).':'.$e->getLine()];
        }

        $ok ? $passed++ : $firstFailure ??= $detail;
        $seen[preg_replace('/\{.*"expired".*\}/', '', $detail)] = true;
    }

    $failed += $passed === REPEATS ? 0 : 1;
    printf("%s %s %d/%d%s\n", $id, $passed === REPEATS ? 'PASS' : 'FAIL', $passed, REPEATS, $firstFailure !== null ? '  first failure: '.$firstFailure : '  e.g. '.array_key_first($seen));
}

exit($failed === 0 ? 0 : 1);
