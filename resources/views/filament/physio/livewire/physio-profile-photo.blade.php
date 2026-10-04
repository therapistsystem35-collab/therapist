<div class="tm-settings-form-section pph">
    <p class="tm-settings-form-section__label">Photo</p>
    <div class="pph__row">
        @if ($photoUrl)
            <img class="pph__avatar" src="{{ $photoUrl }}" alt="Your profile photo" width="64" height="64">
        @else
            <span class="pph__avatar pph__avatar--initials" aria-hidden="true">{{ $initials }}</span>
        @endif

        <div class="pph__body">
            <div class="pph__buttons">
                <label class="tm-btn tm-btn--secondary pph__upload">
                    <span wire:loading.remove wire:target="photo">{{ $photoUrl ? 'Change photo' : 'Upload photo' }}</span>
                    <span wire:loading wire:target="photo">Uploading…</span>
                    <input type="file" class="pph__input" accept="image/jpeg,image/png,image/webp" wire:model="photo">
                </label>
                @if ($photoUrl)
                    <button type="button" class="tm-btn pph__remove" wire:click="removePhoto" wire:confirm="Remove your photo? Your initials show instead.">Remove</button>
                @endif
            </div>
            <span class="tm-hint">Optional. Shown on your booking page and as your avatar. JPEG, PNG or WebP, up to 10 MB. It is cropped to a square.</span>
            @error('photo')<span class="tm-error" role="alert">{{ $message }}</span>@enderror
        </div>
    </div>
</div>
