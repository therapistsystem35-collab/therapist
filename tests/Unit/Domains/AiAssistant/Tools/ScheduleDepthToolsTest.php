<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Actions\ComputeAttendanceRateAction;
use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Support\MapAppointmentRow;
use App\Domains\AiAssistant\Tools\Appointments\GetMissedAppointmentsTool;
use App\Domains\AiAssistant\Tools\Appointments\GetUpcomingAppointmentsTool;
use App\Domains\AiAssistant\Tools\Appointments\SearchAppointmentsTool;
use App\Domains\AiAssistant\Tools\Statistics\AttendanceRateTool;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

function scheduleDepthPhysio(): User
{
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);
    $user->refresh();

    return $user;
}

function scheduleDepthAppointment(int $id = 1001): AppointmentSchedule
{
    $appointment = new AppointmentSchedule([
        'patient_id' => 42,
        'guest_patient_name' => 'Ahmed Hassan',
        'date' => Carbon::parse('2026-08-05'),
        'time' => '10:00:00',
        'status' => AppointmentStatus::Scheduled,
    ]);
    $appointment->id = $id;
    $appointment->setRelation('patient', null);

    return $appointment;
}

it('searches appointments in a date range', function (): void {
    $user = scheduleDepthPhysio();
    $this->actingAs($user);

    $appointment = scheduleDepthAppointment();

    $repo = Mockery::mock(IAppointmentRepository::class);
    $repo->shouldReceive('getForRange')
        ->once()
        ->with((int) $user->id, '2026-08-03', '2026-08-09', null, 42)
        ->andReturn(new Collection([$appointment]));

    $tool = new SearchAppointmentsTool($repo);
    $result = $tool->execute(
        [
            'start_date' => '2026-08-03',
            'end_date' => '2026-08-09',
            'patient_id' => 42,
        ],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe([
        'appointments' => [MapAppointmentRow::map($appointment)],
    ]);
});

it('lists upcoming scheduled appointments', function (): void {
    $user = scheduleDepthPhysio();
    $this->actingAs($user);

    Carbon::setTestNow(Carbon::parse('2026-08-02 09:00:00'));

    $appointment = scheduleDepthAppointment();

    $repo = Mockery::mock(IAppointmentRepository::class);
    $repo->shouldReceive('getForRange')
        ->once()
        ->with((int) $user->id, '2026-08-02', '2026-08-09', 'scheduled')
        ->andReturn(new Collection([$appointment]));

    $tool = new GetUpcomingAppointmentsTool($repo);
    $result = $tool->execute(
        ['days' => 7],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result['appointments'])->toHaveCount(1)
        ->and($result['appointments'][0]['status'])->toBe('scheduled');

    Carbon::setTestNow();
});

it('lists missed appointments', function (): void {
    $user = scheduleDepthPhysio();
    $this->actingAs($user);

    $appointment = scheduleDepthAppointment();
    $appointment->status = AppointmentStatus::Missed;

    $repo = Mockery::mock(IAppointmentRepository::class);
    $repo->shouldReceive('getForRange')
        ->once()
        ->with((int) $user->id, '2026-07-27', '2026-08-02', 'missed', null)
        ->andReturn(new Collection([$appointment]));

    $tool = new GetMissedAppointmentsTool($repo);
    $result = $tool->execute(
        [
            'start_date' => '2026-07-27',
            'end_date' => '2026-08-02',
        ],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result['appointments'][0]['status'])->toBe('missed');
});

it('computes attendance rate from completed and missed counts', function (): void {
    $user = scheduleDepthPhysio();
    $this->actingAs($user);

    $repo = Mockery::mock(IAppointmentRepository::class);
    $repo->shouldReceive('countForRange')
        ->once()
        ->with((int) $user->id, '2026-08-01', '2026-08-31', 'completed')
        ->andReturn(43);
    $repo->shouldReceive('countForRange')
        ->once()
        ->with((int) $user->id, '2026-08-01', '2026-08-31', 'missed')
        ->andReturn(7);

    $tool = new AttendanceRateTool(new ComputeAttendanceRateAction($repo));
    $result = $tool->execute(
        [
            'start_date' => '2026-08-01',
            'end_date' => '2026-08-31',
        ],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe([
        'rate' => 0.86,
        'attended' => 43,
        'total' => 50,
        'start_date' => '2026-08-01',
        'end_date' => '2026-08-31',
    ]);
});

it('returns not_found_or_forbidden for schedule tools when caller is not the therapist', function (): void {
    $user = scheduleDepthPhysio();
    $this->actingAs($user);

    $repo = Mockery::mock(IAppointmentRepository::class);
    $repo->shouldNotReceive('getForRange');
    $repo->shouldNotReceive('countForRange');

    $ctx = new ToolExecutionContext(therapistId: (int) $user->id + 99);

    expect((new SearchAppointmentsTool($repo))->execute([
        'start_date' => '2026-08-01',
        'end_date' => '2026-08-31',
    ], $ctx))->toBe(['error' => 'not_found_or_forbidden'])
        ->and((new GetUpcomingAppointmentsTool($repo))->execute([], $ctx))->toBe(['error' => 'not_found_or_forbidden'])
        ->and((new GetMissedAppointmentsTool($repo))->execute([
            'start_date' => '2026-08-01',
            'end_date' => '2026-08-31',
        ], $ctx))->toBe(['error' => 'not_found_or_forbidden'])
        ->and((new AttendanceRateTool(new ComputeAttendanceRateAction($repo)))->execute([
            'start_date' => '2026-08-01',
            'end_date' => '2026-08-31',
        ], $ctx))->toBe(['error' => 'not_found_or_forbidden']);
});
