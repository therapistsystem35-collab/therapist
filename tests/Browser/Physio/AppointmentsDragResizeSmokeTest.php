<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\DomClick;
use Tests\Browser\Support\PhysioAppointmentsBrowser;

/**
 * Phase 5 — Calendar drag/resize chrome (editable FC events in Week view).
 *
 * Livewire `rescheduleFromCalendar` / `resizeFromCalendar` stay covered in
 * Feature AppointmentsPageTest — Browser owns editable event / resizer paint.
 */
test('physio calendar week view paints editable events with resize handles', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-appt-drag-'.uniqid('', false).'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->withDefaultLocation()->create([
        'user_id' => $therapist->id,
        'currency' => 'USD',
    ]);

    $patient = makePatient((int) $therapist->id);
    $patient->user->update([
        'first_name' => 'E2eDrag',
        'middle_name' => null,
        'last_name' => 'Resize',
    ]);
    $patient->load('user');
    $patientName = $patient->fullName() ?? 'E2eDrag Resize';
    $apptDate = now()->format('Y-m-d');

    AppointmentSchedule::factory()->scheduled()->clinic()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => $apptDate,
        'time' => '10:00:00',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'status' => AppointmentStatus::Scheduled->value,
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => $therapist->therapistProfile?->locations()->first()?->id,
    ]);

    $page = PhysioAppointmentsBrowser::loginAndOpen($therapist);
    $page->resize(1280, 900)
        ->assertPresent('#appt-fullcalendar');
    PhysioAppointmentsBrowser::assertEventForPatient($page, $patientName);

    DomClick::text($page, 'Week');
    $page->assertPresent('.fc-timeGridWeek-view');

    $page->script(<<<'JS'
        (() => {
            if (!window.__apptCalendar) {
                throw new Error('FullCalendar __apptCalendar not ready');
            }
            const events = window.__apptCalendar.getEvents();
            if (events.length === 0) {
                throw new Error('no calendar events for drag/resize smoke');
            }
            const ev = events[0];
            if (ev.startEditable === false || ev.durationEditable === false) {
                throw new Error('calendar event is not editable for drag/resize');
            }
        })()
    JS);

    $page->assertPresent('.fc-event')
        ->assertPresent('.fc-event-resizer');
})->group('e2e', 'e2e-phase-5');
