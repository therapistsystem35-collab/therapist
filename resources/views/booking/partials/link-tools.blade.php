{{-- Copy and share the private booking link. Needs: $url. Without JavaScript the link is shown in a
     field to select. With it: Copy link (Clipboard API), Share (navigator.share, touch devices) and,
     when the clipboard is refused or missing (some in-app browsers), the field is selected for a long press. --}}
<button type="button" class="tlb-btn tlb-btn--secondary w-full sm:w-auto" data-copy="{{ $url }}" data-copied-label="{{ __('booking.done.copied') }}" hidden>
    <x-heroicon-o-clipboard-document class="size-5" aria-hidden="true" /><span>{{ __('booking.done.copy_link') }}</span>
</button>
<button type="button" class="tlb-btn tlb-btn--secondary w-full sm:w-auto" data-share="{{ $url }}" data-share-title="{{ __('booking.manage.title') }}" hidden>
    <x-heroicon-o-share class="size-5" aria-hidden="true" /><span>{{ __('booking.done.share') }}</span>
</button>
<div class="w-full" data-copy-fallback>
    <label class="sr-only" for="booking-link-field">{{ __('booking.done.link_field') }}</label>
    <input class="tlb-linkfield" id="booking-link-field" type="text" readonly value="{{ $url }}" autocomplete="off" spellcheck="false" data-copy-field>
    <p class="mt-2 mb-0 text-sm text-tl-muted">{{ __('booking.done.copy_hint') }}</p>
</div>
