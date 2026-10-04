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
        <a class="pt-back-link" href="{{ \App\Filament\Patient\Pages\Reports::getUrl(panel: 'patient') }}">← Back to your treatment</a>

        @if ($options === [])
            <div class="ba-card">
                <p class="ba-title">No clinic is taking online bookings for you right now.</p>
                <p class="ba-muted">Your therapist may have turned online booking off. Please contact the clinic to book.</p>
            </div>
        @else
            <div class="ba-card">
                <h2 class="ba-title">Book an appointment</h2>

                @if (count($options) > 1)
                    <label class="ba-label" for="ba-therapist">Therapist</label>
                    <select id="ba-therapist" class="ba-input" wire:model.live="therapistId">
                        @foreach ($options as $o)
                            <option value="{{ $o['therapist']->id }}">{{ $o['therapist']->fullName() }}</option>
                        @endforeach
                    </select>
                @else
                    <p class="ba-muted">With {{ $options[0]['therapist']->fullName() }}</p>
                @endif

                @if ($option && count($option['patients']) > 1)
                    <label class="ba-label" for="ba-patient">Who is it for?</label>
                    <select id="ba-patient" class="ba-input" wire:model.live="patientId">
                        @foreach ($option['patients'] as $p)
                            <option value="{{ $p['id'] }}">{{ $p['name'] }}@if ($p['fileNo'] !== '') (file {{ $p['fileNo'] }})@endif</option>
                        @endforeach
                    </select>
                @endif

                {{-- The file number books online from the clinic's public link too (online booking spec 7.5). --}}
                @php($chosenFile = collect($option['patients'] ?? [])->firstWhere('id', (int) $patientId)['fileNo'] ?? '')
                @if ($chosenFile !== '')
                    <p class="ba-muted" data-file-no>File number: <span dir="ltr">{{ $chosenFile }}</span></p>
                @endif

                @if ($option && count($option['locations']) > 1)
                    <label class="ba-label" for="ba-location">Location</label>
                    <select id="ba-location" class="ba-input" wire:model.live="locationId">
                        @foreach ($option['locations'] as $l)
                            <option value="{{ $l->id }}">{{ $l->name }}</option>
                        @endforeach
                    </select>
                @elseif ($option)
                    <p class="ba-muted">At {{ $option['locations'][0]->name }}</p>
                @endif

                <label class="ba-label" for="ba-date">Day</label>
                @if ($schedule['days'] === [])
                    <p class="ba-muted">There are no online times in the next weeks. Please contact the clinic to book.</p>
                @else
                    <select id="ba-date" class="ba-input" wire:model.live="date">
                        <option value="">Pick a day</option>
                        @foreach ($schedule['days'] as $day)
                            <option value="{{ $day }}">{{ \Carbon\CarbonImmutable::parse($day)->format('l j F') }}</option>
                        @endforeach
                    </select>
                @endif

                @if ($date && $schedule['slots'] !== [])
                    <p class="ba-muted">{{ $schedule['duration'] }} min · {{ $schedule['zone'] }}</p>
                    <div class="ba-slots">
                        @foreach ($schedule['slots'] as $slot)
                            <button type="button" class="ba-slot @if ($time === $slot['start']) ba-slot--on @endif" wire:click="chooseTime('{{ $slot['start'] }}')">{{ $slot['label'] }}</button>
                        @endforeach
                    </div>
                @endif

                @if ($time)
                    <label class="ba-check">
                        <input type="checkbox" wire:model="consent">
                        <span>I agree to the clinic's cancellation policy and to share these details with the clinic.</span>
                    </label>
                    <button type="button" class="ba-button" wire:click="book" wire:loading.attr="disabled">Confirm booking</button>
                @endif

                @if ($outcome)
                    <div class="ba-alert ba-alert--{{ $outcome['status'] }}" role="status">{{ $outcome['message'] }}</div>
                @endif
            </div>
        @endif

        @if ($bookings !== [])
            <div class="ba-card">
                <h2 class="ba-title">Your bookings</h2>
                <ul class="ba-list">
                    @foreach ($bookings as $row)
                        @php($v = $row['view'])
                        @php($r = $row['request'])
                        <li class="ba-row" wire:key="ba-booking-{{ $r->id }}">
                            <div>
                                <strong>{{ \Carbon\CarbonImmutable::parse($r->date->toDateString())->format('D j M Y') }}, {{ \Carbon\CarbonImmutable::createFromFormat('H:i', substr((string) $r->start_time, 0, 5))->format('g:i A') }}</strong>
                                <span class="ba-muted">· {{ $v->therapist?->fullName() }}@if ($v->location) · {{ $v->location->name }}@endif</span>
                                <div class="ba-status ba-status--{{ $v->state }}">
                                    {{ match ($v->state) {
                                        'pending' => 'Waiting for the clinic',
                                        'confirmed' => 'Confirmed',
                                        'passed' => 'Passed',
                                        'rejected', 'expired' => 'Not confirmed. Please book another time or contact the clinic.',
                                        'voided' => 'Not confirmed. The clinic isn\'t accepting online bookings right now.',
                                        'cancelled_by_patient' => 'You cancelled this request',
                                        'appointment_cancelled' => 'Cancelled',
                                        default => 'Closed',
                                    } }}
                                </div>
                                @if ($v->insideCutoff)
                                    <div class="ba-muted">Starts soon. Please contact the clinic to change it.</div>
                                @endif
                            </div>
                            <div>
                                @if ($v->canCancelRequest)
                                    <button type="button" class="ba-link" wire:click="cancelRequest({{ $r->id }})" wire:confirm="Cancel this request?">Cancel request</button>
                                @endif
                                @if ($v->canCancelAppointment)
                                    <button type="button" class="ba-link" wire:click="cancelAppointment({{ $r->id }})" wire:confirm="Cancel this appointment? The clinic is told right away.">Cancel appointment</button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</x-filament::page>
