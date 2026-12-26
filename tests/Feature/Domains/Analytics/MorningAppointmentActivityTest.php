<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow('2026-06-16 09:00:00');
    $this->therapist = User::factory()->therapist()->create();
    $this->patient = Patient::factory()->create(['therapist_id' => $this->therapist->id]);
    $this->service = app(AnalyticsService::class);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('builds cumulative morning appointment activity from 8am to 12pm for the filter window', function (): void {
    foreach ([
        ['date' => '2026-06-02', 'time' => '08:00:00'],
        ['date' => '2026-06-02', 'time' => '10:00:00'],
        ['date' => '2026-06-03', 'time' => '10:00:00'],
        ['date' => '2026-06-03', 'time' => '10:30:00'],
        ['date' => '2026-06-04', 'time' => '12:00:00'],
        ['date' => '2026-06-04', 'time' => '14:00:00'], // outside the morning card
        ['date' => '2026-06-05', 'time' => '09:00:00', 'status' => 'cancelled'],
    ] as $row) {
        AppointmentSchedule::factory()->create([
            'therapist_id' => $this->therapist->id,
            'patient_id' => $this->patient->id,
            'status' => $row['status'] ?? 'completed',
            'date' => $row['date'],
            'time' => $row['time'],
        ]);
    }

    $result = $this->service->getMorningAppointmentActivity(new AnalyticsFilterData(
        (int) $this->therapist->id,
        Carbon::parse('2026-06-01')->startOfDay(),
        Carbon::parse('2026-06-30')->endOfDay(),
    ));

    expect($result['has_data'])->toBeTrue()
        ->and($result['labels'])->toBe(['8am', '9am', '10am', '11am', '12pm'])
        ->and($result['counts'])->toBe([1, 0, 3, 0, 1])
        ->and($result['cumulative'])->toBe([1, 1, 4, 4, 5])
        ->and($result['total'])->toBe(5)
        ->and($result['rate'])->toBe(1.0)
        ->and($result['peak_index'])->toBe(2)
        ->and($result['peak_label'])->toBe('10am')
        ->and($result['peak_value'])->toBe(3);
});
