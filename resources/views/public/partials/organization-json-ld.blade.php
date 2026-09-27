@php
    $organizationSocialLinks = config('services.theralink.social_links', []);
    $organizationSchemaName = $organizationName ?? __('public/seo.organization_name');
@endphp
<script type="application/ld+json" nonce="{{ $cspNonce }}">
{
    "@@context": "https://schema.org",
    "@@type": "Organization",
    "name": @json($organizationSchemaName),
    "url": @json(rtrim((string) config('app.url'), '/')),
    "logo": @json(asset('Images/Logo-dashboards.webp'))@if ($organizationSocialLinks !== []),
    "sameAs": @json($organizationSocialLinks)@endif
}
</script>
