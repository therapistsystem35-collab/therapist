@php
    /** @var bool $includeTherapistCreate */
    $includeTherapistCreate = $includeTherapistCreate ?? false;
    $validationJsPath = public_path('js/filament/form-modal-validation.js');
    $validationJsVer = is_file($validationJsPath) ? (string) filemtime($validationJsPath) : (string) time();
@endphp

<script src="{{ asset('js/filament/form-modal-validation.js') }}?v={{ $validationJsVer }}"></script>
@if ($includeTherapistCreate)
    @php
        $therapistCreateJsPath = public_path('js/filament/Therapist/therapist-create-form.js');
        $therapistCreateJsVer = is_file($therapistCreateJsPath) ? (string) filemtime($therapistCreateJsPath) : (string) time();
    @endphp
    <script data-navigate-once src="{{ asset('js/filament/Therapist/therapist-create-form.js') }}?v={{ $therapistCreateJsVer }}"></script>
@endif
