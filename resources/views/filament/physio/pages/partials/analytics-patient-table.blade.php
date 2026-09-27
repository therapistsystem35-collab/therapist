{{--
    Named-patient list for the Analysis page (mid-treatment, nothing booked).
    Every row links to the patient profile and offers a Book action that opens
    the shared booking modal pre-filled with the patient (host x-data provides
    bookPatient()).

    One table inside the scroll box with a sticky header. It used to be two
    tables — a static header above a scrolling body — so once the body grew a
    scrollbar its columns sat that many pixels left of their headings.

    @param list<array<string, mixed>> $patients
    @param string $keyPrefix
    @param string $daysLabel     column heading for days_inactive
    @param string $emptyText
--}}
<div class="analytics-inactive-scroll inactive-scroll">
    <table class="analytics-table analytics-inactive-table">
        <thead>
            <tr>
                <th scope="col" class="analytics-inactive-col-patient">Patient</th>
                <th scope="col" class="analytics-inactive-col-session">Last activity</th>
                <th scope="col" class="analytics-inactive-col-days">{{ $daysLabel }}</th>
                <th scope="col" class="analytics-inactive-col-cases">Open cases</th>
                <th scope="col" class="analytics-inactive-col-actions"><span class="analytics-sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($patients as $patient)
                @php
                    $profileUrl = \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(
                        ['patient_id' => \App\Core\Support\EncryptedId::encode((int) $patient['patient_id'])],
                        panel: 'physio',
                    );
                    $days = (int) $patient['days_inactive'];
                    $openCases = (int) ($patient['open_cases_count'] ?? 0);
                @endphp
                <tr wire:key="{{ $keyPrefix }}-{{ $patient['patient_id'] }}">
                    <td class="analytics-inactive-col-patient">
                        <a href="{{ $profileUrl }}" class="analytics-patient-cell analytics-patient-link" wire:navigate>
                            <span class="analytics-avatar" aria-hidden="true">{{ $patient['initials'] }}</span>
                            <span class="analytics-patient-name" title="{{ $patient['full_name'] }}">{{ $patient['full_name'] }}</span>
                        </a>
                    </td>
                    <td class="analytics-inactive-col-session">
                        @if (filled($patient['last_session_date']))
                            {{ $patient['last_session_date'] }}
                        @else
                            <span class="analytics-null">No visits yet</span>
                        @endif
                    </td>
                    <td class="analytics-inactive-col-days">
                        <span class="analytics-pill {{ $days > 35 ? 'analytics-pill--red' : 'analytics-pill--amber' }}">{{ $days }} {{ \Illuminate\Support\Str::plural('day', $days) }}</span>
                    </td>
                    <td class="analytics-inactive-col-cases">
                        <span @class(['analytics-inactive-open-cases--muted' => $openCases === 0])>{{ $openCases }} open</span>
                    </td>
                    <td class="analytics-inactive-col-actions">
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--secondary pcd-btn--compact analytics-row-book"
                            x-on:click="bookPatient({{ (int) $patient['patient_id'] }}, @js($patient['full_name']))"
                            aria-label="Book an appointment for {{ $patient['full_name'] }}"
                        >
                            <span class="pcd-btn__label">Book</span>
                        </button>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="analytics-inactive-empty">
                        <x-ui.icon name="check-circle" class="analytics-inactive-empty__icon" aria-hidden="true" />
                        <p>{{ $emptyText }}</p>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
