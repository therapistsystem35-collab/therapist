@php
    $validationJsPath = public_path('js/filament/form-modal-validation.js');
    $therapistCreateJsPath = public_path('js/filament/Therapist/therapist-create-form.js');
    $validationJsVer = is_file($validationJsPath) ? (string) filemtime($validationJsPath) : (string) time();
    $therapistCreateJsVer = is_file($therapistCreateJsPath) ? (string) filemtime($therapistCreateJsPath) : (string) time();
@endphp

<script src="{{ asset('js/filament/form-modal-validation.js') }}?v={{ $validationJsVer }}"></script>
<script src="{{ asset('js/filament/Therapist/therapist-create-form.js') }}?v={{ $therapistCreateJsVer }}"></script>
