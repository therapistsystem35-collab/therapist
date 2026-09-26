@php
    $hasPoints = $case->painPoints->isNotEmpty();
@endphp
<button
    type="button"
    class="pcd-pain-map-thumb"
    x-on:click="if ($wire.showPainMapModal) { return; } $wire.openPainMapModal()"
    wire:loading.attr="disabled"
    wire:target="openPainMapModal"
    aria-label="{{ $hasPoints ? 'View pain map' : 'Not yet assessed — open pain map' }}"
>
    <div class="pcd-pain-map-thumb__canvas" aria-hidden="true">
        @include('filament.physio.patients.partials.pain-map-artwork', [
            'class' => 'pcd-pain-map-thumb__image',
            'alt' => '',
            'loading' => 'lazy',
            'variant' => 'thumb',
        ])
        <div class="pcd-pain-map-thumb__markers">
            @foreach ($case->painPoints as $point)
                <span
                    class="pcd-pain-map-marker pcd-pain-map-marker--{{ $point->severity }}"
                    style="--pm-left: {{ (float) $point->x * 100 }}%; --pm-top: {{ (float) $point->y * 100 }}%;"
                ></span>
            @endforeach
        </div>
    </div>
    <span class="pcd-pain-map-thumb__label">
        {{ $hasPoints ? 'Pain map' : 'Not yet assessed' }}
    </span>
</button>
