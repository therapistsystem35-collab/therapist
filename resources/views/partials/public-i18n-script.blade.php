@php
    use App\Support\Localization\PublicTranslator;

    $tlI18n = array_merge([
        'closeNavigation' => PublicTranslator::trans('public/nav.close_navigation'),
        'openNavigation' => PublicTranslator::trans('public/nav.open_navigation'),
    ], $extraI18n ?? []);

    if ($includeFlagSelect ?? false) {
        $tlI18n = array_merge($tlI18n, [
            'countrySelectPlaceholder' => PublicTranslator::trans('public/waitlist.country_select_placeholder'),
            'lebaneseDigitsError' => PublicTranslator::trans('public/waitlist.lebanese_digits_error'),
        ]);
    }
@endphp

<script nonce="{{ $cspNonce }}">
window.TL_I18N = @json($tlI18n);
</script>

@if ($includeFlagSelect ?? false)
    <script defer src="{{ asset('js/shared/flag-searchable-select.js') }}?v={{ filemtime(public_path('js/shared/flag-searchable-select.js')) }}"></script>
@endif
