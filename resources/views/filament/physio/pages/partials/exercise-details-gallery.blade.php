<section class="exercise-details-gallery" aria-labelledby="exercise-gallery-heading">
    <div class="exercise-details-gallery__toolbar">
        <div class="exercise-details-gallery__intro">
            <h2 id="exercise-gallery-heading" class="exercise-details-gallery__title">Attachments</h2>
            <p class="exercise-details-gallery__lead">Images, PDFs, and supporting documents (up to 5).</p>
        </div>
        @if ($canEdit)
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                x-on:click="openUploadImageModalPatternA()"
            >
                <x-physio.icon name="upload" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                <span class="pcd-btn__label">Upload attachment</span>
            </button>
        @endif
    </div>

    <div class="exercise-details-gallery__body">
        @if ($documents !== [])
            <div class="grid gap-4 exercise-details-gallery__grid">
                @foreach ($documents as $document)
                    <article class="exercise-details-gallery__frame" wire:key="exercise-document-{{ $document['id'] }}">
                        @if ($document['is_image'])
                            <img class="exercise-details-gallery__image" src="{{ $document['url'] }}" alt="{{ $document['file_name'] }}" loading="lazy" />
                        @else
                            <div class="exercise-details-gallery__stage"><x-heroicon-o-document class="size-10" /></div>
                        @endif
                        <div class="p-4">
                            <a href="{{ $document['url'] }}" target="_blank" rel="noopener noreferrer" class="font-medium text-primary-600 hover:underline">{{ $document['file_name'] }}</a>
                            <p class="tm-hint">{{ strtoupper($document['category']) }} @if($document['file_size']) · {{ $document['file_size'] }} @endif</p>
                            @if ($canEdit)
                                <button type="button" class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red mt-3" wire:click="deleteExerciseDocument({{ $document['id'] }})" wire:confirm="Delete this attachment?">Delete</button>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @else
        <div class="exercise-details-gallery__empty">
            <div class="exercise-details-gallery__empty-icon" aria-hidden="true">
                <x-heroicon-o-photo class="size-8" />
            </div>
            <h3 class="exercise-details-gallery__empty-title">No attachments yet</h3>
            <p class="exercise-details-gallery__empty-text">
                @if ($canEdit)
                    Upload an image, PDF, or supporting document.
                @else
                    Attachments will appear here when available.
                @endif
            </p>
        </div>
        @endif
    </div>
</section>
