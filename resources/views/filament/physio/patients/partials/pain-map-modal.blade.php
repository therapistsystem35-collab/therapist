@php
    $painMapIsCaseClosed = $case->status === 'closed';
    $painMapSeverities = [
        'mild' => 'Mild',
        'moderate' => 'Moderate',
        'severe' => 'Severe',
    ];
@endphp

@if ($showPainMapModal)
<template x-teleport="body">
    <div class="tl-modal-overlay is-open" wire:click.self="closePainMapModal">
        <div class="pcd-modal-dialog pcd-modal-dialog--wide mx-4 md:mx-0 p-5! md:p-8!" style="position: relative; z-index: 10000;" wire:click.stop>
            <div class="pcd-modal-header">
                <div>
                    <p class="pcd-modal-kicker">Case Info</p>
                    <p class="pcd-modal-title">Pain Map</p>
                </div>
                <button type="button" class="pcd-modal-close" wire:click="closePainMapModal" aria-label="Close">
                    <x-physio.icon name="x-mark" class="pcd-icon pcd-icon--md" aria-hidden="true" />
                </button>
            </div>

            @if ($painMapIsCaseClosed)
                <p class="pcd-case-info-hint" style="margin-bottom: 12px;">
                    This case is closed — the pain map is read-only.
                </p>
            @endif

            <div class="pcd-pain-map-editor">
                @unless ($painMapIsCaseClosed)
                <div class="pcd-pain-map-editor__severities">
                    @foreach ($painMapSeverities as $value => $label)
                        <button type="button"
                                class="pcd-pain-map-severity-btn pcd-pain-map-severity-btn--{{ $value }}{{ $value === 'mild' ? ' is-active' : '' }}"
                                data-pain-severity="{{ $value }}"
                                data-severity="{{ $value }}">
                            <span class="pcd-pain-map-severity-btn__dot"></span>
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
                @endunless

                <div class="pcd-pain-map-editor__canvas-wrap">
                    <div id="pain-map-overlay"
                         class="pcd-pain-map-editor__canvas{{ $painMapIsCaseClosed ? ' is-readonly' : '' }}"
                         wire:ignore
                         data-readonly="{{ $painMapIsCaseClosed ? '1' : '' }}">
                        @include('filament.physio.patients.partials.pain-map-artwork', [
                            'id' => 'pain-map-image',
                            'class' => 'pcd-pain-map-editor__image',
                            'alt' => 'Pain map body chart',
                            'loading' => 'eager',
                            'variant' => 'full',
                        ])
                        <div class="pcd-pain-map-editor__markers" aria-hidden="true">
                            @foreach ($painMapPoints as $point)
                                <span
                                    class="pcd-pain-map-marker pcd-pain-map-marker--{{ $point['severity'] }}"
                                    style="--pm-left: {{ $point['x'] * 100 }}%; --pm-top: {{ $point['y'] * 100 }}%;"
                                ></span>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <div class="pcd-pain-map-editor__actions">
                <span class="pcd-pain-map-editor__count">
                    {{ count($painMapPoints) }} point{{ count($painMapPoints) === 1 ? '' : 's' }} marked
                </span>
                <div class="pcd-form-actions pcd-form-actions--compact" style="margin-top: 0;">
                    @unless ($painMapIsCaseClosed)
                        <button type="button" class="pcd-btn pcd-btn--ghost" wire:click="undoLastPoint">Undo</button>
                        <button type="button" class="pcd-btn pcd-btn--ghost" wire:click="clearPainMapPoints">Clear all</button>
                        <button type="button"
                                class="pcd-btn pcd-btn--primary"
                                wire:click="savePainMap"
                                wire:loading.attr="disabled"
                                wire:target="savePainMap">
                            <x-loading.busy-button wire-target="savePainMap" idle-label="Save" busy-label="Saving…" />
                        </button>
                    @else
                        <button type="button" class="pcd-btn pcd-btn--ghost" wire:click="closePainMapModal">Close</button>
                    @endunless
                </div>
            </div>
        </div>
    </div>
</template>
@endif

{{--
    Placed unconditionally (not inside the @if above) so this runs exactly
    once for the page's lifetime, per the project's @script/wire:ignore SPA
    convention (see Income Statement / Analytics charts). The modal's own
    markup is mounted/torn down by the @if — since Alpine's x-teleport moves
    that markup to <body> outside of Livewire's normal morph tree, we don't
    bind directly to the canvas/button elements (their mount timing relative to
    this script isn't guaranteed); instead we delegate from `document`, which
    only needs the elements to exist by the time a click actually happens.
    window.__painMapEditorInitialized guards against double-binding if this
    partial is ever re-mounted.
--}}
@script
<script nonce="{{ $cspNonce }}">
(function () {
    if (window.__painMapEditorInitialized) {
        return;
    }
    window.__painMapEditorInitialized = true;

    var currentSeverity = 'mild';

    function setActiveSeverity(value) {
        currentSeverity = value;
        document.querySelectorAll('[data-pain-severity]').forEach(function (btn) {
            btn.classList.toggle('is-active', btn.dataset.painSeverity === value);
        });
    }

    function drawMarker(markersLayer, x, y, severity) {
        var marker = document.createElement('span');
        marker.className = 'pcd-pain-map-marker pcd-pain-map-marker--' + severity;
        marker.style.setProperty('--pm-left', String(x * 100) + '%');
        marker.style.setProperty('--pm-top', String(y * 100) + '%');
        markersLayer.appendChild(marker);
    }

    document.addEventListener('click', function (event) {
        var severityBtn = event.target.closest('[data-pain-severity]');
        if (severityBtn) {
            setActiveSeverity(severityBtn.dataset.painSeverity);
            return;
        }

        var container = event.target.closest('#pain-map-overlay');
        if (!container || container.dataset.readonly === '1') {
            return;
        }

        var image = document.getElementById('pain-map-image');
        var markersLayer = container.querySelector('.pcd-pain-map-editor__markers');
        if (!image || !markersLayer) {
            return;
        }

        var rect = image.getBoundingClientRect();
        if (rect.width <= 0 || rect.height <= 0) {
            return;
        }

        var x = (event.clientX - rect.left) / rect.width;
        var y = (event.clientY - rect.top) / rect.height;

        if (x < 0 || x > 1 || y < 0 || y > 1) {
            return;
        }

        drawMarker(markersLayer, x, y, currentSeverity);
        $wire.call('addPoint', x, y, currentSeverity);
    }, true);

    $wire.on('pain-map-opened', function () {
        setActiveSeverity('mild');
    });

    $wire.on('pain-map-cleared', function () {
        document.querySelectorAll('.pcd-pain-map-editor__markers .pcd-pain-map-marker').forEach(function (marker) {
            marker.remove();
        });
    });

    $wire.on('pain-map-undo', function () {
        var markersLayer = document.querySelector('#pain-map-overlay .pcd-pain-map-editor__markers');
        if (!markersLayer) {
            return;
        }

        var markers = markersLayer.querySelectorAll('.pcd-pain-map-marker');
        if (markers.length > 0) {
            markers[markers.length - 1].remove();
        }
    });
})();
</script>
@endscript
