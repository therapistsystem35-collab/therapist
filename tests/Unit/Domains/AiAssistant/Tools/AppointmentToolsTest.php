<?php

declare(strict_types=1);

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Support\MapAppointmentRow;
use App\Domains\AiAssistant\Tools\Appointments\GetTodayAppointmentsTool;
use App\Domains\AiAssistant\Tools\Statistics\AppointmentCountTool;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

it('counts appointments for the authenticated therapist', function (): void {
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);
    $user->refresh();
    $this->actingAs($user);

    $repo = Mockery::mock(IAppointmentRepository::class);
    $repo->shouldReceive('countForRange')
        ->once()
        ->with((int) $user->id, '2026-08-01', '2026-08-31', 'scheduled')
        ->andReturn(12);

    $tool = new AppointmentCountTool($repo);
    $result = $tool->execute(
        [
            'start_date' => '2026-08-01',
            'end_date' => '2026-08-31',
            'status' => 'scheduled',
        ],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe([
        'count' => 12,
        'start_date' => '2026-08-01',
        'end_date' => '2026-08-31',
        'status' => 'scheduled',
    ]);
});

it('lists today appointments mapped to catalog shape', function (): void {
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);
    $user->refresh();
    $this->actingAs($user);

    $appointment = new AppointmentSchedule([
        'patient_id' => 42,
        'guest_patient_name' => null,
        'date' => Carbon::parse('2026-08-02'),
        'time' => '10:30:00',
        'status' => AppointmentStatus::Scheduled,
    ]);
    $appointment->id = 1001;
    $appointment->setRelation('patient', null);

    $repo = Mockery::mock(IAppointmentRepository::class);
    $repo->shouldReceive('getForDate')
        ->once()
        ->with((int) $user->id, '2026-08-02')
        ->andReturn(new Collection([$appointment]));

    Carbon::setTestNow(Carbon::parse('2026-08-02 09:00:00'));

    $tool = new GetTodayAppointmentsTool($repo);
    $result = $tool->execute(
        [],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe([
        'appointments' => [
            MapAppointmentRow::map($appointment),
        ],
        'date' => '2026-08-02',
    ])->and($result['appointments'][0])->toMatchArray([
        'id' => 1001,
        'date' => '2026-08-02',
        'start_time' => '10:30',
        'status' => 'scheduled',
        'patient_id' => 42,
    ]);

    Carbon::setTestNow();
});

it('returns not_found_or_forbidden for appointment tools when caller is not the therapist', function (): void {
    $user = User::factory()->therapist()->create(['is_active' => true]);
    $this->actingAs($user);

    $repo = Mockery::mock(IAppointmentRepository::class);
    $repo->shouldNotReceive('countForRange');
    $repo->shouldNotReceive('getForDate');

    $countTool = new AppointmentCountTool($repo);
    $todayTool = new GetTodayAppointmentsTool($repo);
    $ctx = new ToolExecutionContext(therapistId: (int) $user->id + 99);

    expect($countTool->execute([
        'start_date' => '2026-08-01',
        'end_date' => '2026-08-31',
    ], $ctx))->toBe(['error' => 'not_found_or_forbidden'])
        ->and($todayTool->execute([], $ctx))->toBe(['error' => 'not_found_or_forbidden']);
});
