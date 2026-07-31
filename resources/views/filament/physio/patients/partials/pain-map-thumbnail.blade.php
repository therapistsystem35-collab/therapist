@php
    $hasPoints = $case->painPoints->isNotEmpty();
@endphp
<button
    type="button"
    class="pcd-pain-map-thumb"
    wire:click="openPainMapModal"
    aria-label="{{ $hasPoints ? 'View pain map' : 'Not yet assessed — open pain map' }}"
>
    <div class="pcd-pain-map-thumb__canvas" aria-hidden="true">
        <img
            src="{{ asset('Images/pain_image.png') }}"
            alt=""
            class="pcd-pain-map-thumb__image"
        >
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
