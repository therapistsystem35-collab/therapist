{{-- Small (i) next to a label or section title. The explanation lives in the DOM so assistive tech reads it
     through aria-describedby. Hover and keyboard focus show it on desktop (CSS); a tap opens it on touch
     and a tap outside, or Escape, closes it.
     Needs: $id (unique), $label (what it explains), $text. --}}
<span
    class="bkset__info"
    x-data="{ open: false }"
    x-on:click.outside="open = false"
    x-on:keydown.escape="open = false"
    x-bind:class="{ 'is-open': open }"
>
    <button
        type="button"
        class="bkset__info-btn"
        aria-label="{{ __('booking.settings.info_label', ['label' => $label]) }}"
        aria-describedby="{{ $id }}"
        aria-expanded="false"
        x-bind:aria-expanded="open.toString()"
        x-on:click="open = ! open"
    >
        <x-heroicon-o-information-circle class="bkset__info-icon" aria-hidden="true" />
    </button>
    <span id="{{ $id }}" class="bkset__info-tip" role="tooltip">{{ $text }}</span>
</span>
