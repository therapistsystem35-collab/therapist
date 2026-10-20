{{-- Profile photo. Picking a file opens a crop step first (like WhatsApp): drag the photo inside the round
     frame and zoom with the slider, the mouse wheel or a pinch. Only the framed square is uploaded, so the
     server's square crop never cuts the face. Saved on upload (no Save button); removing asks first. --}}
<div
    class="tm-settings-form-section pph"
    x-data="{
        uploading: false,
        progress: 0,
        viewOpen: false,
        largeSrc: @js($photoLargeUrl),
        removeOpen: false,
        removeBusy: false,
        cropOpen: false,
        cropError: '',
        src: null,
        img: null,
        stage: 0,
        zoom: 1,
        x: 0,
        y: 0,
        drag: null,
        pointers: {},
        pinchFrom: null,
        maxBytes: 10 * 1024 * 1024,
        types: ['image/jpeg', 'image/png', 'image/webp'],

        choose(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (! file) { return; }
            if (! this.types.includes(file.type)) { this.cropError = 'Upload a JPEG, PNG or WebP photo.'; return; }
            if (file.size > this.maxBytes) { this.cropError = 'The photo must be 10 MB or smaller.'; return; }
            this.cropError = '';
            if (this.src) { URL.revokeObjectURL(this.src); }
            this.src = URL.createObjectURL(file);
            const img = new Image();
            img.onload = () => {
                this.img = img;
                this.cropOpen = true;
                this.$nextTick(() => requestAnimationFrame(() => this.reset()));
            };
            img.onerror = () => { this.cropError = 'This photo could not be opened. Try another one.'; };
            img.src = this.src;
        },
        reset() {
            if (! this.img) { return; }
            this.stage = this.$refs.stage?.clientWidth || 280;
            this.zoom = 1;
            const s = this.scale();
            this.x = (this.stage - this.img.naturalWidth * s) / 2;
            this.y = (this.stage - this.img.naturalHeight * s) / 2;
        },
        base() {
            return Math.max(this.stage / this.img.naturalWidth, this.stage / this.img.naturalHeight);
        },
        scale() {
            return this.base() * this.zoom;
        },
        clamp() {
            const s = this.scale();
            this.x = Math.min(0, Math.max(this.stage - this.img.naturalWidth * s, this.x));
            this.y = Math.min(0, Math.max(this.stage - this.img.naturalHeight * s, this.y));
        },
        setZoom(next, cx = this.stage / 2, cy = this.stage / 2) {
            if (! this.img) { return; }
            const before = this.scale();
            this.zoom = Math.min(4, Math.max(1, next));
            const ratio = this.scale() / before;
            this.x = cx - (cx - this.x) * ratio;
            this.y = cy - (cy - this.y) * ratio;
            this.clamp();
        },
        imageStyle() {
            if (! this.img || ! this.stage) { return 'opacity:0'; }
            const s = this.scale();
            return `width:${this.img.naturalWidth * s}px;height:${this.img.naturalHeight * s}px;transform:translate3d(${this.x}px,${this.y}px,0)`;
        },
        down(event) {
            this.$refs.stage.setPointerCapture(event.pointerId);
            this.pointers[event.pointerId] = { x: event.clientX, y: event.clientY };
            const points = Object.values(this.pointers);
            if (points.length === 2) {
                this.pinchFrom = { dist: Math.hypot(points[0].x - points[1].x, points[0].y - points[1].y), zoom: this.zoom };
                this.drag = null;
            } else {
                this.drag = { x: event.clientX - this.x, y: event.clientY - this.y };
            }
        },
        move(event) {
            if (! this.pointers[event.pointerId]) { return; }
            this.pointers[event.pointerId] = { x: event.clientX, y: event.clientY };
            const points = Object.values(this.pointers);
            if (points.length === 2 && this.pinchFrom) {
                const rect = this.$refs.stage.getBoundingClientRect();
                const dist = Math.hypot(points[0].x - points[1].x, points[0].y - points[1].y);
                this.setZoom(this.pinchFrom.zoom * (dist / this.pinchFrom.dist), (points[0].x + points[1].x) / 2 - rect.left, (points[0].y + points[1].y) / 2 - rect.top);
                return;
            }
            if (this.drag) {
                this.x = event.clientX - this.drag.x;
                this.y = event.clientY - this.drag.y;
                this.clamp();
            }
        },
        up(event) {
            delete this.pointers[event.pointerId];
            this.pinchFrom = null;
            const left = Object.values(this.pointers)[0];
            this.drag = left ? { x: left.x - this.x, y: left.y - this.y } : null;
        },
        wheel(event) {
            const rect = this.$refs.stage.getBoundingClientRect();
            this.setZoom(this.zoom * (event.deltaY < 0 ? 1.08 : 1 / 1.08), event.clientX - rect.left, event.clientY - rect.top);
        },
        key(event) {
            const moves = { ArrowLeft: [12, 0], ArrowRight: [-12, 0], ArrowUp: [0, 12], ArrowDown: [0, -12] };
            if (moves[event.key]) {
                event.preventDefault();
                this.x += moves[event.key][0];
                this.y += moves[event.key][1];
                this.clamp();
            } else if (event.key === '+' || event.key === '=') {
                event.preventDefault();
                this.setZoom(this.zoom + 0.1);
            } else if (event.key === '-') {
                event.preventDefault();
                this.setZoom(this.zoom - 0.1);
            }
        },
        resized() {
            if (! this.cropOpen || ! this.img || ! this.stage) { return; }
            const next = this.$refs.stage?.clientWidth || this.stage;
            const ratio = next / this.stage;
            this.stage = next;
            this.x *= ratio;
            this.y *= ratio;
            this.clamp();
        },
        cancelCrop() {
            if (this.uploading) { return; }
            this.cropOpen = false;
            if (this.src) { URL.revokeObjectURL(this.src); }
            this.src = null;
            this.img = null;
            this.pointers = {};
            this.drag = null;
        },
        saveCrop() {
            if (! this.img || this.uploading) { return; }
            const out = 1024;
            const s = this.scale();
            const canvas = document.createElement('canvas');
            canvas.width = out;
            canvas.height = out;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, out, out);
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(this.img, -this.x / s, -this.y / s, this.stage / s, this.stage / s, 0, 0, out, out);
            canvas.toBlob((blob) => {
                if (! blob) { this.cropError = 'This photo could not be prepared. Try another one.'; return; }
                const file = new File([blob], 'profile-photo.jpg', { type: 'image/jpeg' });
                this.cropError = '';
                this.uploading = true;
                this.progress = 0;
                $wire.upload(
                    'photo',
                    file,
                    () => { this.uploading = false; this.cancelCrop(); },
                    () => { this.uploading = false; this.cropError = 'The upload failed. Check your connection and try again.'; },
                    (event) => { this.progress = event.detail.progress; },
                );
            }, 'image/jpeg', 0.92);
        },
        announce(detail) {
            // Panel avatars (header, sidebar, user menu) all show the provider URL: swap every copy of the old one.
            // The shell escapes the URL twice, so its src holds a literal entity; compare unescaped. (\x26 is '&':
            // this code sits in an HTML attribute, where a typed entity would be decoded before it runs.)
            const norm = (u) => { const raw = String(u).replaceAll('\x26amp;', '\x26'); try { return new URL(raw, location.href).href; } catch (e) { return raw; } };
            const same = (a, b) => norm(a) === norm(b);
            document.querySelectorAll('img').forEach((el) => {
                if (detail.previousAvatar && same(el.getAttribute('src') || '', detail.previousAvatar)) {
                    el.classList.add('pph-swap');
                    el.setAttribute('src', detail.avatar);
                    el.addEventListener('load', () => el.classList.remove('pph-swap'), { once: true });
                }
            });
            this.largeSrc = detail.bookingPhoto;
            if (! detail.bookingPhoto) { this.viewOpen = false; }
            // An open booking page in another tab of this browser updates its header photo too.
            try {
                const channel = new BroadcastChannel('theralink-therapist-photo');
                channel.postMessage({ therapistId: detail.therapistId, photo: detail.bookingPhoto, initials: detail.initials });
                channel.close();
            } catch (e) {}
        },
        confirmRemove() {
            if (this.removeBusy) { return; }
            this.removeBusy = true;
            $wire.removePhoto().finally(() => {
                this.removeBusy = false;
                this.removeOpen = false;
            });
        },
    }"
    x-on:resize.window.debounce.100ms="resized()"
    x-on:therapist-photo-changed.window="announce($event.detail)"
>
    <span class="pph__title">
        <span class="tm-settings-form-section__label">Photo</span>
        <x-ui.info-tip label="About your photo">Shown on your booking page and as your avatar. After you pick a photo you can move and zoom it to fit the circle.</x-ui.info-tip>
    </span>

    <div class="pph__row">
        @if ($photoUrl)
            {{-- With a photo, the avatar opens a large view; Change photo is the button next to it. --}}
            <button
                type="button"
                class="pph__avatar-btn"
                x-bind:class="{ 'is-busy': uploading }"
                wire:loading.class="is-busy"
                wire:target="photo"
                x-on:click="viewOpen = true"
                aria-haspopup="dialog"
            >
                <img class="pph__avatar" src="{{ $photoUrl }}" alt="" width="80" height="80" wire:key="pph-img-{{ md5($photoUrl) }}">
                <span class="pph__overlay" aria-hidden="true">
                    <x-heroicon-o-magnifying-glass-plus class="pph__overlay-icon" />
                </span>
                <span class="pph__spinner" aria-hidden="true">
                    <svg viewBox="0 0 36 36" class="pph__ring">
                        <circle cx="18" cy="18" r="16" class="pph__ring-track" />
                        <circle cx="18" cy="18" r="16" class="pph__ring-bar" pathLength="100" />
                    </svg>
                </span>
                <span class="pph__sr">View your photo larger</span>
            </button>
        @else
            {{-- Without a photo there is nothing to view, so the avatar picks a file. --}}
            <label
                for="pph-input"
                class="pph__avatar-btn"
                x-bind:class="{ 'is-busy': uploading }"
                wire:loading.class="is-busy"
                wire:target="photo"
            >
                <span class="pph__avatar pph__avatar--initials" aria-hidden="true" wire:key="pph-initials">{{ $initials }}</span>
                <span class="pph__overlay" aria-hidden="true">
                    <x-heroicon-o-camera class="pph__overlay-icon" />
                </span>
                <span class="pph__spinner" aria-hidden="true">
                    <svg viewBox="0 0 36 36" class="pph__ring">
                        <circle cx="18" cy="18" r="16" class="pph__ring-track" />
                        <circle cx="18" cy="18" r="16" class="pph__ring-bar" pathLength="100" />
                    </svg>
                </span>
                <span class="pph__sr">Upload photo</span>
            </label>
        @endif

        <div class="pph__body">
            <div class="pph__buttons">
                <label class="tm-btn tm-btn--secondary pph__upload">
                    <x-heroicon-o-arrow-up-tray class="pph__btn-icon" aria-hidden="true" />
                    <span wire:loading.remove wire:target="photo">{{ $photoUrl ? 'Change photo' : 'Upload photo' }}</span>
                    <span wire:loading wire:target="photo">Saving…</span>
                    <input id="pph-input" type="file" class="pph__input" accept="image/jpeg,image/png,image/webp" x-on:change="choose($event)">
                </label>
                @if ($photoUrl)
                    <button type="button" class="tm-btn pph__remove" x-on:click="removeOpen = true" wire:loading.attr="disabled" wire:target="photo">
                        <x-heroicon-o-trash class="pph__btn-icon" aria-hidden="true" />
                        <span>Remove</span>
                    </button>
                @endif
            </div>
            <span class="tm-hint">JPEG, PNG or WebP, up to 10 MB. Saved automatically.</span>
            <span class="tm-error" role="alert" x-show="cropError !== '' && ! cropOpen" x-text="cropError" x-cloak></span>
            @error('photo')<span class="tm-error" role="alert">{{ $message }}</span>@enderror
        </div>
    </div>

    {{-- Large view. Teleported to <body> so no settings container can clip it; the image comes from Alpine
         state (largeSrc), so a new photo shows here at once without a Livewire re-render of this part. --}}
    <template x-teleport="body">
        <div
            class="pph-view"
            x-show="viewOpen && largeSrc"
            x-transition:enter="pph-view-enter"
            x-transition:enter-start="pph-view-from"
            x-transition:leave="pph-view-leave"
            x-transition:leave-end="pph-view-from"
            x-trap.noscroll="viewOpen && largeSrc"
            x-on:keydown.escape.window="viewOpen = false"
            x-on:click.self="viewOpen = false"
            role="dialog"
            aria-modal="true"
            aria-label="Your profile photo"
            x-cloak
        >
            <button type="button" class="pph-view__close" x-on:click="viewOpen = false" aria-label="Close">
                <x-heroicon-o-x-mark class="pph-view__close-icon" aria-hidden="true" />
            </button>
            <figure class="pph-view__figure">
                <img class="pph-view__img" x-bind:src="largeSrc" alt="Your profile photo" width="512" height="512">
                <figcaption class="pph-view__actions">
                    <label for="pph-input" class="pph-view__btn" x-on:click="viewOpen = false">
                        <x-heroicon-o-arrow-up-tray class="pph__btn-icon" aria-hidden="true" />
                        <span>Change photo</span>
                    </label>
                </figcaption>
            </figure>
        </div>
    </template>

    {{-- Crop step --}}
    <x-form-modal
        title="Adjust your photo"
        subtitle="Drag to move it. Zoom so your face fits the circle."
        alpine-show="cropOpen"
        alpine-close-method="cancelCrop()"
        lock-when="uploading"
        dialog-id="pph-crop"
        modal-class="pph-crop"
    >
        <div class="pph-crop__body">
            <div
                class="pph-crop__stage"
                x-ref="stage"
                tabindex="0"
                role="img"
                aria-label="Photo preview. Drag or use the arrow keys to move it, plus and minus to zoom."
                x-on:pointerdown.prevent="down($event)"
                x-on:pointermove="move($event)"
                x-on:pointerup="up($event)"
                x-on:pointercancel="up($event)"
                x-on:wheel.prevent="wheel($event)"
                x-on:keydown="key($event)"
                x-bind:class="{ 'is-dragging': drag !== null }"
            >
                <img class="pph-crop__img" x-bind:src="src" x-bind:style="imageStyle()" alt="" draggable="false">
                <span class="pph-crop__mask" aria-hidden="true"></span>
            </div>

            <div class="pph-crop__zoom">
                <button type="button" class="pph-crop__zoom-btn" x-on:click="setZoom(zoom - 0.2)" x-bind:disabled="zoom <= 1" aria-label="Zoom out">
                    <x-heroicon-o-minus class="pph-crop__zoom-icon" aria-hidden="true" />
                </button>
                <input
                    type="range"
                    class="pph-crop__slider"
                    min="1"
                    max="4"
                    step="0.01"
                    x-bind:value="zoom"
                    x-on:input="setZoom(Number($event.target.value))"
                    x-bind:style="'--fill:' + ((zoom - 1) / 3 * 100) + '%'"
                    aria-label="Zoom"
                >
                <button type="button" class="pph-crop__zoom-btn" x-on:click="setZoom(zoom + 0.2)" x-bind:disabled="zoom >= 4" aria-label="Zoom in">
                    <x-heroicon-o-plus class="pph-crop__zoom-icon" aria-hidden="true" />
                </button>
            </div>

            <p class="tm-error pph-crop__error" role="alert" x-show="cropError !== ''" x-text="cropError" x-cloak></p>

            <div class="pph-crop__progress" x-show="uploading" x-cloak role="status">
                <span class="pph-crop__bar"><span class="pph-crop__bar-fill" x-bind:style="'width:' + progress + '%'"></span></span>
                <span class="pph-crop__progress-text">Saving your photo…</span>
            </div>

            <div class="pph-crop__actions">
                <button type="button" class="tm-btn tm-btn--cancel pph-crop__reset" x-on:click="reset()" x-bind:disabled="uploading">
                    <x-heroicon-o-arrow-path class="pph__btn-icon" aria-hidden="true" />
                    <span>Reset</span>
                </button>
                <span class="pph-crop__spacer"></span>
                <button type="button" class="tm-btn tm-btn--cancel" x-on:click="cancelCrop()" x-bind:disabled="uploading">Cancel</button>
                <button type="button" class="tm-btn tm-btn--primary" x-on:click="saveCrop()" x-bind:disabled="uploading">
                    <span x-show="! uploading">Save photo</span>
                    <span x-show="uploading" x-cloak>Saving…</span>
                </button>
            </div>
        </div>
    </x-form-modal>

    @if ($photoUrl)
        <x-confirm-modal
            title="Remove your photo?"
            subtitle="Your initials show instead, here and on your booking page."
            alpine-show="removeOpen"
            lock-when="removeBusy"
            dialog-id="pph-remove-confirm"
        >
            <p class="tm-confirm-text">You can upload a new photo at any time.</p>
            <x-slot name="footer">
                <button type="button" class="tm-btn tm-btn--cancel" x-bind:disabled="removeBusy" x-on:click="removeOpen = false">Keep photo</button>
                <button type="button" class="tm-btn tm-btn--danger" x-bind:disabled="removeBusy" x-on:click="confirmRemove()">
                    <span x-show="! removeBusy">Remove photo</span>
                    <span x-show="removeBusy" x-cloak>Removing…</span>
                </button>
            </x-slot>
        </x-confirm-modal>
    @endif
</div>
