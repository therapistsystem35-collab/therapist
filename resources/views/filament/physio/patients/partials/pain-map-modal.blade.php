@php
    $painMapIsCaseClosed = $case->status === 'closed';
    $painMapSeverities = [
        'mild' => 'Mild',
        'moderate' => 'Moderate',
        'severe' => 'Severe',
    ];
@endphp

{{-- Pattern A — always rendered; Livewire owns open via showPainMapModal. --}}
<div
    x-data="{
        painMapSaving: false,
        async savePainMap() {
            if (this.painMapSaving) {
                return;
            }
            this.painMapSaving = true;
            try {
                await $wire.savePainMap();
            } finally {
                this.painMapSaving = false;
            }
        },
    }"
>
    <x-form-modal
        title="Pain Map"
        subtitle="Case Info"
        alpine-show="$wire.showPainMapModal"
        alpine-close-method="$wire.closePainMapModal()"
        lock-when="painMapSaving"
        dialog-id="pain-map"
        dirty-key="case.pain-map"
        modal-class="tm-modal--wide"
        teleport
    >
        @if ($painMapIsCaseClosed)
            <p class="pcd-case-info-hint tm-help-text">
                This case is closed — the pain map is read-only.
            </p>
        @endif

        {{-- Pattern A shell stays mounted; heavy artwork mounts on first open (B1). --}}
        @if ($painMapBodyMounted)
            <div class="pcd-pain-map-editor">
                @unless ($painMapIsCaseClosed)
                    <div class="pcd-pain-map-editor__severities">
                        @foreach ($painMapSeverities as $value => $label)
                            <button
                                type="button"
                                class="pcd-pain-map-severity-btn pcd-pain-map-severity-btn--{{ $value }}{{ $value === 'mild' ? ' is-active' : '' }}"
                                data-pain-severity="{{ $value }}"
                                data-severity="{{ $value }}"
                            >
                                <span class="pcd-pain-map-severity-btn__dot"></span>
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>
                @endunless

                <div class="pcd-pain-map-editor__canvas-wrap">
                    <div
                        id="pain-map-overlay"
                        class="pcd-pain-map-editor__canvas{{ $painMapIsCaseClosed ? ' is-readonly' : '' }}"
                        wire:ignore
                        data-readonly="{{ $painMapIsCaseClosed ? '1' : '' }}"
                    >
                        @include('filament.physio.patients.partials.pain-map-artwork', [
                            'id' => 'pain-map-image',
                            'class' => 'pcd-pain-map-editor__image',
                            'alt' => 'Pain map body chart',
                            'loading' => 'lazy',
                            'variant' => 'full',
                        ])
                        <div class="pcd-pain-map-editor__markers" aria-hidden="true"></div>
                    </div>
                </div>
            </div>
        @else
            <div class="pcd-pain-map-editor pcd-pain-map-editor--deferred" aria-hidden="true"></div>
        @endif

        <div class="tm-footer tm-footer--split">
            <span class="pcd-pain-map-editor__count" wire:key="pain-map-count-{{ count($painMapPoints) }}">
                {{ count($painMapPoints) }} point{{ count($painMapPoints) === 1 ? '' : 's' }} marked
            </span>
            <div class="tm-footer__actions">
                @unless ($painMapIsCaseClosed)
                    <button
                        type="button"
                        class="tm-btn tm-btn--cancel"
                        wire:click="undoLastPoint"
                        x-bind:disabled="painMapSaving"
                    >Undo</button>
                    <button
                        type="button"
                        class="tm-btn tm-btn--cancel"
                        wire:click="clearPainMapPoints"
                        x-bind:disabled="painMapSaving"
                    >Clear all</button>
                    <button
                        type="button"
                        class="tm-btn tm-btn--primary"
                        x-on:click="savePainMap()"
                        x-bind:disabled="painMapSaving"
                    >
                        <x-loading.busy-button alpine-busy="painMapSaving" idle-label="Save" busy-label="Saving…" />
                    </button>
                @else
                    <button
                        type="button"
                        class="tm-btn tm-btn--cancel"
                        x-on:click="$wire.closePainMapModal()"
                    >Close</button>
                @endunless
            </div>
        </div>
    </x-form-modal>
</div>

{{--
    Placed unconditionally so this runs once for the page lifetime.
    Markers sync on pain-map-opened because the canvas is wire:ignore
    (always-mounted Pattern A shell does not remount markers from PHP).
--}}
@script
<script nonce="{{ $cspNonce }}">
(function () {
    if (window.__painMapEditorInitialized) {
        return;
    }
    window.__painMapEditorInitialized = true;

    var currentSeverity = 'mild';
    var initialPoints = '[]';

    function pointsSnapshot() {
        return JSON.stringify(($wire.painMapPoints || []).map(function (point) {
            return [Number(point.x), Number(point.y), String(point.severity)];
        }));
    }

    function updatePainMapDirty() {
        var store = window.Alpine?.store('unsavedChanges');
        if (! store) return;
        pointsSnapshot() === initialPoints
            ? store.markClean('case.pain-map')
            : store.markDirty('case.pain-map');
    }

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

    function syncMarkersFromWire() {
        var markersLayer = document.querySelector('#pain-map-overlay .pcd-pain-map-editor__markers');
        if (! markersLayer) {
            return;
        }

        markersLayer.replaceChildren();
        var points = $wire.painMapPoints || [];
        points.forEach(function (point) {
            drawMarker(markersLayer, point.x, point.y, point.severity);
        });
    }

    document.addEventListener('click', function (event) {
        var severityBtn = event.target.closest('[data-pain-severity]');
        if (severityBtn) {
            setActiveSeverity(severityBtn.dataset.painSeverity);
            return;
        }

        var container = event.target.closest('#pain-map-overlay');
        if (! container || container.dataset.readonly === '1') {
            return;
        }

        var image = document.getElementById('pain-map-image');
        var markersLayer = container.querySelector('.pcd-pain-map-editor__markers');
        if (! image || ! markersLayer) {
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
        $wire.call('addPoint', x, y, currentSeverity).then(updatePainMapDirty);
    }, true);

    $wire.on('pain-map-opened', function () {
        setActiveSeverity('mild');
        syncMarkersFromWire();
        initialPoints = pointsSnapshot();
        Alpine.store('unsavedChanges')?.markClean('case.pain-map');
    });

    $wire.on('pain-map-cleared', function () {
        document.querySelectorAll('.pcd-pain-map-editor__markers .pcd-pain-map-marker').forEach(function (marker) {
            marker.remove();
        });
        window.setTimeout(updatePainMapDirty, 0);
    });

    $wire.on('pain-map-undo', function () {
        var markersLayer = document.querySelector('#pain-map-overlay .pcd-pain-map-editor__markers');
        if (! markersLayer) {
            return;
        }

        var markers = markersLayer.querySelectorAll('.pcd-pain-map-marker');
        if (markers.length > 0) {
            markers[markers.length - 1].remove();
        }
        window.setTimeout(updatePainMapDirty, 0);
    });
})();
</script>
@endscript
