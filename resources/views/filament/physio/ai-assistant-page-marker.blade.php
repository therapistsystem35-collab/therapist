@if ($pageClass)
    <div
        data-ai-assistant-page="{{ $pageClass }}"
        @if (! empty($contextJson))
            data-ai-assistant-context="{{ $contextJson }}"
        @endif
        wire:ignore
        style="display: none;"
        aria-hidden="true"
    ></div>
@endif
