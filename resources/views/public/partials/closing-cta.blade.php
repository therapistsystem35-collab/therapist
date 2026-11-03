<section class="tl-section tl-section--close" id="get-started" aria-labelledby="tl-close-heading">
    <div class="tl-close">
        <h2 id="tl-close-heading">{{ __('marketing.features.close_heading') }}</h2>
        <p>{{ __('marketing.features.close_lead') }}</p>
        <div class="tl-close__actions">
            <a href="{{ route('public.home', ['locale' => $locale ?? 'en']) }}#waiting-list" class="tl-btn tl-btn--primary">
                {{ __('marketing.waitlist.join_cta') }}
            </a>
            <a href="{{ route('contact.show', ['locale' => $locale ?? 'en']) }}" class="tl-btn tl-close__secondary">
                {{ __('marketing.features.contact_us') }}
            </a>
        </div>
    </div>
</section>
