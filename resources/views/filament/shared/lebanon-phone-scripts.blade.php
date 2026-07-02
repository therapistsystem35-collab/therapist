@php
    $lebanonPhoneJsPath = public_path('js/shared/lebanon-phone-input.js');
    $lebanonPhoneJsVer = is_file($lebanonPhoneJsPath) ? (string) filemtime($lebanonPhoneJsPath) : (string) time();
@endphp

<script src="{{ asset('js/shared/lebanon-phone-input.js') }}?v={{ $lebanonPhoneJsVer }}"></script>
