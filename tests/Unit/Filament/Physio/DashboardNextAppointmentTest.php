<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Filament\Physio\Pages\Dashboard;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

uses(Tests\TestCase::class);

afterEach(fn () => Carbon::setTestNow());

it('finds the next scheduled booking beyond the preview and skips past or closed bookings', function (): void {
    Carbon::setTestNow('2026-09-10 12:00:00');
    $page = new class extends Dashboard
    {
        public function getTodayScheduleProperty(): Collection
        {
            return new Collection(array_map(
                fn (array $row) => new AppointmentSchedule(['time' => $row[0], 'status' => $row[1]]),
                [
                    ['08:00:00', 'scheduled'], ['09:00:00', 'completed'],
                    ['10:00:00', 'missed'], ['11:00:00', 'scheduled'],
                    ['12:30:00', 'cancelled'], ['13:00:00', 'completed'],
                    ['14:00:00', 'scheduled'], ['15:00:00', 'scheduled'],
                ],
            ));
        }
    };

    expect($page->getNextTodayAppointmentProperty()?->time)->toBe('14:00:00');
    Carbon::setTestNow('2026-09-10 16:00:00');
    expect($page->getNextTodayAppointmentProperty())->toBeNull();
});

it('has no next appointment when the day is empty', function (): void {
    $page = new class extends Dashboard
    {
        public function getTodayScheduleProperty(): Collection
        {
            return new Collection;
        }
    };

    expect($page->getNextTodayAppointmentProperty())->toBeNull();
});
