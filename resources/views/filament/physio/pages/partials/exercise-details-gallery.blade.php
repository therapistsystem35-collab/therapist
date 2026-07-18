<section class="exercise-details-gallery" aria-labelledby="exercise-gallery-heading">
    <div class="exercise-details-gallery__toolbar">
        <div class="exercise-details-gallery__intro">
            <h2 id="exercise-gallery-heading" class="exercise-details-gallery__title">Images</h2>
            <p class="exercise-details-gallery__lead">Reference photos for this exercise.</p>
        </div>
        @if ($canEdit)
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                x-on:click="openUploadImageModalPatternA()"
            >
                <x-physio.icon name="upload" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                <span class="pcd-btn__label">Upload image</span>
            </button>
        @endif
    </div>

    <div
        class="exercise-details-gallery__body"
        x-data="{
            galleryIndex: 0,
            get galleryImages() {
                return Array.isArray($wire.images) ? $wire.images : [];
            },
            get galleryCount() {
                return this.galleryImages.length;
            },
            get currentSlide() {
                if (this.galleryCount === 0) return null;
                var i = this.galleryIndex;
                if (i < 0) i = 0;
                if (i >= this.galleryCount) i = this.galleryCount - 1;
                return this.galleryImages[i] || null;
            },
            goPrev() {
                if (this.galleryCount <= 1) return;
                this.galleryIndex = (this.galleryIndex - 1 + this.galleryCount) % this.galleryCount;
            },
            goNext() {
                if (this.galleryCount <= 1) return;
                this.galleryIndex = (this.galleryIndex + 1) % this.galleryCount;
            },
            goTo(i) {
                if (i < 0 || i >= this.galleryCount) return;
                this.galleryIndex = i;
            },
            snapToLatest() {
                this.galleryIndex = Math.max(0, this.galleryCount - 1);
            },
        }"
        x-on:exercise-images-updated.window="snapToLatest()"
    >
        <div class="exercise-details-gallery__frame" x-show="galleryCount > 0" x-cloak>
            <div class="exercise-details-gallery__stage">
                <template x-if="currentSlide">
                    <img
                        class="exercise-details-gallery__image"
                        x-bind:src="currentSlide.url"
                        x-bind:alt="'Exercise image ' + (galleryIndex + 1)"
                        loading="lazy"
                    />
                </template>
            </div>

            <div class="exercise-details-gallery__controls" x-show="galleryCount > 1" x-cloak>
                <button
                    type="button"
                    class="exercise-details-gallery__nav"
                    x-on:click="goPrev()"
                    aria-label="Previous image"
                >
                    <x-heroicon-o-chevron-left class="size-5" />
                </button>
                <p class="exercise-details-gallery__counter">
                    <span x-text="galleryIndex + 1"></span>
                    <span aria-hidden="true">/</span>
                    <span x-text="galleryCount"></span>
                </p>
                <button
                    type="button"
                    class="exercise-details-gallery__nav"
                    x-on:click="goNext()"
                    aria-label="Next image"
                >
                    <x-heroicon-o-chevron-right class="size-5" />
                </button>
            </div>

            <div class="exercise-details-gallery__dots" x-show="galleryCount > 1" x-cloak role="tablist" aria-label="Gallery slides">
                <template x-for="(slide, i) in galleryImages" :key="slide.id">
                    <button
                        type="button"
                        class="exercise-details-gallery__dot"
                        x-bind:class="{ 'is-active': galleryIndex === i }"
                        x-on:click="goTo(i)"
                        x-bind:aria-label="'Show image ' + (i + 1)"
                        x-bind:aria-current="galleryIndex === i ? 'true' : 'false'"
                    ></button>
                </template>
            </div>
        </div>

        <div class="exercise-details-gallery__empty" x-show="galleryCount === 0">
            <div class="exercise-details-gallery__empty-icon" aria-hidden="true">
                <x-heroicon-o-photo class="size-8" />
            </div>
            <h3 class="exercise-details-gallery__empty-title">No images yet</h3>
            <p class="exercise-details-gallery__empty-text">
                @if ($canEdit)
                    Upload a photo to help illustrate this exercise.
                @else
                    Images will appear here when available.
                @endif
            </p>
        </div>
    </div>
</section>
