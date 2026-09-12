@php
    $recordPatient = $this->patient;
    $recordPatientId = \App\Core\Support\EncryptedId::encode((int) $recordPatient->id);
    $recordLinks = [
        'Overview' => \App\Filament\Physio\Patients\Pages\PatientProfile::class,
        'History' => \App\Filament\Physio\Patients\Pages\PatientMedicalHistory::class,
        'Intake' => \App\Filament\Physio\Patients\Pages\PatientSubjectiveInfo::class,
        'Visits' => \App\Filament\Physio\Patients\Pages\PatientAppointmentsChain::class,
    ];
@endphp
<div class="patient-mobile-context">
    @unless ($this instanceof \App\Filament\Physio\Patients\Pages\PatientProfile)
        <p class="patient-mobile-context__name">{{ \App\Domains\Patients\Presenters\PatientPresenter::fullName($recordPatient) }}</p>
    @endunless
    <nav class="patient-mobile-record-nav" aria-label="Patient record sections">
        @foreach ($recordLinks as $label => $pageClass)
            <a href="{{ $pageClass::getUrl(['patient_id' => $recordPatientId], panel: 'physio') }}"
                @if ($this instanceof $pageClass) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
</div>
