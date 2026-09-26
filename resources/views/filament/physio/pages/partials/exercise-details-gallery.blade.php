<section class="exercise-details-gallery" aria-labelledby="exercise-gallery-heading">
    <div class="exercise-details-section__head">
        <button
            type="button"
            class="exercise-details-section__toggle"
            x-on:click="galleryOpen = !galleryOpen"
            x-bind:aria-expanded="galleryOpen.toString()"
            aria-controls="exercise-gallery-body"
        >
            <div class="exercise-details-gallery__intro">
                <h2 id="exercise-gallery-heading" class="exercise-details-gallery__title">Attachments</h2>
                <p class="exercise-details-gallery__lead">Images, PDFs, and supporting documents (up to 5).</p>
            </div>
        </button>

        <div class="exercise-details-section__actions">
            @if ($canEdit)
                <button
                    type="button"
                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                    x-on:click="galleryOpen = true; openUploadImageModalPatternA()"
                >
                    <x-physio.icon name="upload" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                    <span class="pcd-btn__label">Upload attachment</span>
                </button>
            @endif
            <button
                type="button"
                class="exercise-details-section__chevron"
                x-bind:class="{ 'exercise-details-section__chevron--open': galleryOpen }"
                x-on:click="galleryOpen = !galleryOpen"
                x-bind:aria-expanded="galleryOpen.toString()"
                aria-controls="exercise-gallery-body"
                aria-label="Toggle attachments"
            >
                <x-physio.icon name="chevron-down" class="pcd-icon pcd-icon--sm" />
            </button>
        </div>
    </div>

    <div
        id="exercise-gallery-body"
        class="ed-section-collapse"
        x-bind:class="{ 'ed-section-collapse--open': galleryOpen }"
        x-bind:inert="!galleryOpen"
        role="region"
        aria-labelledby="exercise-gallery-heading"
    >
        <div class="ed-section-collapse__inner">
            <div class="exercise-details-section__body">
                <div class="exercise-details-gallery__body">
                    @if ($documents !== [])
                        <div class="exercise-details-gallery__grid">
                            @foreach ($documents as $document)
                                @php
                                    $fileName = (string) ($document['file_name'] ?? 'Attachment');
                                    $resolvedCategory = strtolower((string) ($document['category'] ?? 'document'));
                                    $category = strtoupper($resolvedCategory);
                                    $fileSize = trim((string) ($document['file_size'] ?? ''));
                                    $metaLine = $category;
                                    if ($fileSize !== '') {
                                        $metaLine .= ($metaLine !== '' ? ' · ' : '').$fileSize;
                                    }
                                    $isImage = $resolvedCategory === 'image';
                                    $isPdf = $resolvedCategory === 'pdf';
                                    $exerciseName = (string) ($this->exercise['name'] ?? 'Exercise');
                                    $displayName = $isImage ? $exerciseName : $fileName;
                                    $imageAlt = $exerciseName.' demonstration image';
                                @endphp
                                <article
                                    class="exercise-details-gallery__frame"
                                    @class([
                                        'exercise-details-gallery__frame--image' => $isImage,
                                        'exercise-details-gallery__frame--pdf' => $isPdf,
                                        'exercise-details-gallery__frame--document' => ! $isImage && ! $isPdf,
                                    ])
                                    wire:key="exercise-document-{{ $document['id'] }}"
                                >
                                    <div
                                        role="button"
                                        tabindex="0"
                                        class="exercise-details-gallery__hit"
                                        x-on:click="openAttachmentPreview({
                                            url: @js($document['url']),
                                            name: @js($displayName),
                                            meta: @js($metaLine),
                                            isImage: @js($isImage),
                                        })"
                                        x-on:keydown.enter.prevent="openAttachmentPreview({
                                            url: @js($document['url']),
                                            name: @js($displayName),
                                            meta: @js($metaLine),
                                            isImage: @js($isImage),
                                        })"
                                        x-on:keydown.space.prevent="openAttachmentPreview({
                                            url: @js($document['url']),
                                            name: @js($displayName),
                                            meta: @js($metaLine),
                                            isImage: @js($isImage),
                                        })"
                                        aria-label="Preview {{ $displayName }}"
                                    >
                                        <div
                                            class="exercise-details-gallery__stage"
                                            @class([
                                                'exercise-details-gallery__stage--file' => ! $isImage,
                                                'exercise-details-gallery__stage--pdf' => $isPdf,
                                                'exercise-details-gallery__stage--document' => ! $isImage && ! $isPdf,
                                            ])
                                        >
                                            @if ($isImage)
                                                <x-ui.animated-cover
                                                    class="exercise-details-gallery__image-wrap"
                                                    :src="$document['url']"
                                                    :alt-expr="\Illuminate\Support\Js::from($imageAlt)"
                                                />
                                            @else
                                                <div class="exercise-details-gallery__file-panel" aria-hidden="true">
                                                    <span class="exercise-details-gallery__file-badge">{{ $isPdf ? 'PDF' : 'DOC' }}</span>
                                                    <div class="exercise-details-gallery__file-icon">
                                                        @if ($isPdf)
                                                            <x-heroicon-o-document-text class="size-8" />
                                                        @else
                                                            <x-heroicon-o-document class="size-8" />
                                                        @endif
                                                    </div>
                                                    <span class="exercise-details-gallery__file-kind">
                                                        {{ $isPdf ? 'PDF file' : 'Document' }}
                                                    </span>
                                                </div>
                                            @endif
                                        </div>
                                        <div class="exercise-details-gallery__overlay">
                                            <span class="exercise-details-gallery__filename" title="{{ $displayName }}">{{ $displayName }}</span>
                                            @if ($metaLine !== '')
                                                <span class="exercise-details-gallery__meta-line">{{ $metaLine }}</span>
                                            @endif
                                        </div>
                                    </div>
                                    @if ($canEdit)
                                        <button
                                            type="button"
                                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red exercise-details-gallery__delete"
                                            x-on:click.stop="openDeleteAttachmentModal({{ (int) $document['id'] }}, @js($fileName))"
                                            aria-label="Delete {{ $fileName }}"
                                            title="Delete"
                                        >
                                            <x-physio.icon name="trash" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                        </button>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    @else
                    <x-ui.empty-state
                        title="No attachments yet"
                        :description="$canEdit
                            ? 'Upload an image, PDF, or supporting document.'
                            : 'Attachments will appear here when available.'"
                        icon="photo"
                        size="compact"
                    />
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>
