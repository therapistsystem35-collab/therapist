<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Patient/Pages/book-appointment.css') }}?v={{ filemtime(public_path('css/filament/Patient/Pages/book-appointment.css')) }}" rel="stylesheet">
    @endpush

    @php
        $options = $this->options();
        $option = $this->selectedOption();
        $schedule = $this->schedule();
        $bookings = $this->myBookings();
    @endphp

    <div class="ba-page">
        <a class="pt-back-link" href="{{ \App\Filament\Patient\Pages\Reports::getUrl(panel: 'patient') }}">← {{ __('booking_portal.back') }}</a>

        @if ($options === [])
            <div class="ba-card">
                <p class="ba-title">{{ __('booking_portal.none_title') }}</p>
                <p class="ba-muted">{{ __('booking_portal.none_lead') }}</p>
            </div>
        @else
            <div class="ba-card">
                <h2 class="ba-title">{{ __('booking_portal.heading') }}</h2>

                @if (count($options) > 1)
                    <label class="ba-label" for="ba-therapist">{{ __('booking_portal.therapist') }}</label>
                    <select id="ba-therapist" class="ba-input" wire:model.live="therapistId">
                        @foreach ($options as $o)
                            <option value="{{ $o['therapist']->id }}">{{ $o['therapist']->fullName() }}</option>
                        @endforeach
                    </select>
                @else
                    <p class="ba-muted">{{ __('booking_portal.with', ['name' => $options[0]['therapist']->fullName()]) }}</p>
                @endif

                @if ($option && count($option['patients']) > 1)
                    <label class="ba-label" for="ba-patient">{{ __('booking_portal.who') }}</label>
                    <select id="ba-patient" class="ba-input" wire:model.live="patientId">
                        @foreach ($option['patients'] as $p)
                            <option value="{{ $p['id'] }}">{{ $p['fileNo'] !== '' ? __('booking_portal.patient_with_file', ['name' => $p['name'], 'file' => $p['fileNo']]) : $p['name'] }}</option>
                        @endforeach
                    </select>
                @endif

                {{-- The file number books online from the clinic's public link too (online booking spec 7.5). --}}
                @php($chosenFile = collect($option['patients'] ?? [])->firstWhere('id', (int) $patientId)['fileNo'] ?? '')
                @if ($chosenFile !== '')
                    <p class="ba-muted" data-file-no>{{ __('booking_portal.file_number') }} <span dir="ltr">{{ $chosenFile }}</span></p>
                @endif

                @if ($option && count($option['locations']) > 1)
                    <label class="ba-label" for="ba-location">{{ __('booking_portal.location') }}</label>
                    <select id="ba-location" class="ba-input" wire:model.live="locationId">
                        @foreach ($option['locations'] as $l)
                            <option value="{{ $l->id }}">{{ $l->name }}</option>
                        @endforeach
                    </select>
                @elseif ($option)
                    <p class="ba-muted">{{ __('booking_portal.at', ['name' => $option['locations'][0]->name]) }}</p>
                @endif

                <label class="ba-label" for="ba-date">{{ __('booking_portal.day') }}</label>
                @if ($schedule['days'] === [])
                    <p class="ba-muted">{{ __('booking_portal.no_days') }}</p>
                @else
                    <select id="ba-date" class="ba-input" wire:model.live="date">
                        <option value="">{{ __('booking_portal.pick_day') }}</option>
                        @foreach ($schedule['days'] as $day)
                            <option value="{{ $day }}">{{ $this->dayLabel($day) }}</option>
                        @endforeach
                    </select>
                @endif

                @if ($date && $schedule['slots'] !== [])
                    <p class="ba-muted">{{ __('booking_portal.length_zone', ['minutes' => $schedule['duration'], 'zone' => $schedule['zone']]) }}</p>
                    <div class="ba-slots">
                        @foreach ($schedule['slots'] as $slot)
                            <button type="button" class="ba-slot @if ($time === $slot['start']) ba-slot--on @endif" wire:click="chooseTime('{{ $slot['start'] }}')">{{ $slot['label'] }}</button>
                        @endforeach
                    </div>
                @endif

                @if ($time)
                    <label class="ba-check">
                        <input type="checkbox" wire:model="consent">
                        <span>{{ __('booking_portal.consent') }}</span>
                    </label>
                    <button type="button" class="ba-button" wire:click="book" wire:loading.attr="disabled">{{ __('booking_portal.confirm') }}</button>
                @endif

                @if ($outcome)
                    <div class="ba-alert ba-alert--{{ $outcome['status'] }}" role="status">{{ $outcome['message'] }}</div>
                @endif
            </div>
        @endif

        @if ($bookings !== [])
            <div class="ba-card">
                <h2 class="ba-title">{{ __('booking_portal.bookings_title') }}</h2>
                <ul class="ba-list">
                    @foreach ($bookings as $row)
                        @php($v = $row['view'])
                        @php($r = $row['request'])
                        <li class="ba-row" wire:key="ba-booking-{{ $r->id }}">
                            <div>
                                {{-- The appointment's date, time and place once there is one (a reschedule shows here).
                                     A booking the clinic moved to another patient shows none of them. --}}
                                @if ($v->date && $v->time)
                                    <strong>{{ $this->whenLabel($v->date, $v->time) }}</strong>
                                @endif
                                {{-- Whose appointment it is, when it is not the viewer's own (a dependent's). --}}
                                @if (filled($row['patientName']) && $row['patientName'] !== trim((string) auth()->user()?->fullName()))
                                    <span class="ba-muted">{{ __('booking_portal.for', ['name' => $row['patientName']]) }}</span>
                                @endif
                                <span class="ba-muted">@if ($v->date)· @endif{{ $v->therapist?->fullName() }}@if ($v->location) · {{ $v->location->name }}@endif</span>
                                <div class="ba-status ba-status--{{ $v->state }}">
                                    {{ match ($v->state) {
                                        'pending' => __('booking_portal.status.pending'),
                                        'confirmed' => __('booking_portal.status.confirmed'),
                                        'passed' => __('booking_portal.status.passed'),
                                        'rejected', 'expired' => __('booking_portal.status.not_confirmed'),
                                        'voided' => __('booking_portal.status.voided'),
                                        'cancelled_by_patient' => __('booking_portal.status.cancelled_by_patient'),
                                        'appointment_cancelled' => __('booking_portal.status.appointment_cancelled'),
                                        'clinic_cancelled' => __('booking.manage.status_clinic_cancelled'),
                                        'completed' => __('booking.manage.status_completed'),
                                        'reassigned' => __('booking.manage.lead_reassigned'),
                                        default => __('booking_portal.status.closed'),
                                    } }}
                                </div>
                                @if ($v->insideCutoff)
                                    <div class="ba-muted">{{ __('booking_portal.starts_soon') }}</div>
                                @endif
                            </div>
                            <div>
                                @if ($v->canCancelRequest)
                                    <button type="button" class="ba-link" wire:click="cancelRequest({{ $r->id }})" wire:confirm="{{ __('booking_portal.cancel_request_confirm') }}">{{ __('booking_portal.cancel_request') }}</button>
                                @endif
                                @if ($v->canCancelAppointment)
                                    <button type="button" class="ba-link" wire:click="cancelAppointment({{ $r->id }})" wire:confirm="{{ __('booking_portal.cancel_appointment_confirm') }}">{{ __('booking_portal.cancel_appointment') }}</button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</x-filament::page>
