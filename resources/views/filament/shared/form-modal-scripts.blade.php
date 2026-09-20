@php
    $validationJsPath = public_path('js/filament/form-modal-validation.js');
    $therapistCreateJsPath = public_path('js/filament/Therapist/therapist-create-form.js');
    $animatedCoverJsPath = public_path('js/filament/shared/animated-cover.js');
    $validationJsVer = is_file($validationJsPath) ? (string) filemtime($validationJsPath) : (string) time();
    $therapistCreateJsVer = is_file($therapistCreateJsPath) ? (string) filemtime($therapistCreateJsPath) : (string) time();
    $animatedCoverJsVer = is_file($animatedCoverJsPath) ? (string) filemtime($animatedCoverJsPath) : (string) time();
@endphp

<script src="{{ asset('js/filament/form-modal-validation.js') }}?v={{ $validationJsVer }}"></script>
<script src="{{ asset('js/filament/Therapist/therapist-create-form.js') }}?v={{ $therapistCreateJsVer }}"></script>
<script src="{{ asset('js/filament/shared/animated-cover.js') }}?v={{ $animatedCoverJsVer }}"></script>
