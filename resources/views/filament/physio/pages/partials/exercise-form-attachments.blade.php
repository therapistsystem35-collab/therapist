{{--
    Attachments field of the physio exercise forms (create and library edit). A single .tm-field, rendered inside
    the form's one .tm-section by exercise-form-fields (a second section would add a second footer spacer).

    @param string      $wireProperty            Livewire property holding the new uploads ('createDocuments' | 'editDocuments').
    @param string      $idPrefix                DOM id prefix; the file input is {idPrefix}-attachments.
    @param array       $existing                Attachments already saved on the exercise (edit only), rows from mapExerciseDocuments().
    @param string|null $removeAction            Livewire method that removes one saved attachment by id (edit only).
    @param string|null $draftRestoredVar        Alpine flags for the create draft hint; omit elsewhere.
    @param string|null $draftHadAttachmentsVar
--}}
@php
    $existing = $existing ?? [];
    $removeAction = $removeAction ?? null;
    $draftRestoredVar = $draftRestoredVar ?? null;
    $draftHadAttachmentsVar = $draftHadAttachmentsVar ?? null;
@endphp
<div class="tm-field tm-field--full">
    @if ($existing !== [])
        <p class="tm-label">Current attachments</p>
        <ul class="exercise-attachment-list">
            @foreach ($existing as $document)
                <li
                    class="exercise-attachment-list__item"
                    wire:key="{{ $idPrefix }}-doc-{{ $document['id'] }}"
                    x-data="{ confirming: false }"
                >
                    <a href="{{ $document['url'] }}" target="_blank" rel="noopener noreferrer" class="exercise-attachment-list__name">{{ $document['file_name'] }}</a>
                    @if (filled($document['file_size']))
                        <span class="tm-hint">{{ $document['file_size'] }}</span>
                    @endif
                    @if ($removeAction !== null)
                        <div class="exercise-attachment-list__actions" x-show="!confirming">
                            <button type="button" class="tm-btn tm-btn--cancel tm-btn--compact" x-on:click="confirming = true">Remove</button>
                        </div>
                        <div class="exercise-attachment-list__actions" x-show="confirming" x-cloak>
                            <span class="tm-hint exercise-attachment-list__ask">Remove this file?</span>
                            <button type="button" class="tm-btn tm-btn--cancel tm-btn--compact" x-on:click="confirming = false">Keep</button>
                            <button
                                type="button"
                                class="tm-btn tm-btn--danger tm-btn--compact"
                                wire:click="{{ $removeAction }}({{ (int) $document['id'] }})"
                                wire:loading.attr="disabled"
                                wire:target="{{ $removeAction }}"
                            >
                                Remove
                            </button>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    <x-loading.upload-progress>
        <label for="{{ $idPrefix }}-attachments" class="tm-label">{{ $existing !== [] ? 'Add attachments' : 'Attachments' }}</label>
        <input
            id="{{ $idPrefix }}-attachments"
            type="file"
            multiple
            accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
            class="tm-input tm-input--file @error($wireProperty) is-invalid @enderror @error($wireProperty.'.*') is-invalid @enderror"
            wire:model="{{ $wireProperty }}"
        />
        @error($wireProperty) <span class="tm-error">{{ $message }}</span> @enderror
        @error($wireProperty.'.*') <span class="tm-error">{{ $message }}</span> @enderror
        <p class="tm-hint tm-hint--section">Optional · PDF, JPEG, PNG, or WebP — max {{ \App\Domains\Exercises\Support\ExerciseDocumentCap::MAX_FILES_PER_EXERCISE }} files per exercise, 20 MB each</p>
        @if ($draftRestoredVar !== null && $draftHadAttachmentsVar !== null)
            <p
                class="tm-hint tm-hint--section"
                x-show="typeof {{ $draftRestoredVar }} !== 'undefined' && {{ $draftRestoredVar }} && typeof {{ $draftHadAttachmentsVar }} !== 'undefined' && {{ $draftHadAttachmentsVar }}"
                x-cloak
            >
                Previous attachment selections could not be restored. Please re-attach them before saving.
            </p>
        @endif
    </x-loading.upload-progress>
</div>
