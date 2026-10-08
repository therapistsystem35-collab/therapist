@props([
    'uploadingLabel' => 'Uploading…',
    'successMessage' => '✓ File ready to upload',
    'showSuccess' => true,
])

<div
    {{ $attributes->class(['tl-loading-upload']) }}
    x-data="{
        progress: 0,
        uploading: false,
    }"
    x-on:livewire-upload-start="uploading = true; progress = 0"
    x-on:livewire-upload-finish="uploading = false; progress = 100"
    x-on:livewire-upload-error="uploading = false; progress = 0"
    x-on:livewire-upload-progress="progress = $event.detail.progress"
    x-on:change="if ($event.target.type === 'file' && ! $event.target.files.length) { progress = 0 }"
    x-on:attachments-reset.window="uploading = false; progress = 0"
>
    {{ $slot }}

    <div class="tl-loading-upload-panel" x-show="uploading" x-cloak>
        <div class="tl-loading-upload__status">
            <p class="tl-loading-upload__label">{{ $uploadingLabel }}</p>
            <p class="tl-loading-upload__percent" x-text="progress + '%'"></p>
        </div>
        <div class="tl-loading-upload__track">
            <div class="tl-loading-upload__fill" x-bind:style="'width:' + progress + '%'"></div>
        </div>
    </div>

    @if ($showSuccess)
        <div
            class="tl-loading-upload__success"
            x-show="!uploading && progress === 100"
            x-cloak
        >
            {{ $successMessage }}
        </div>
    @endif
</div>
