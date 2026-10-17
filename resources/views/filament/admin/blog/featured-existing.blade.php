@if ($url)
    <figure class="blog-featured">
        <img src="{{ $url }}" alt="Current featured image" width="800" height="450" loading="lazy" class="blog-featured__img">
        <figcaption class="blog-featured__actions">
            <x-filament::button type="button" size="sm" color="gray" icon="heroicon-o-arrow-path" wire:click="replaceFeaturedImage">Replace</x-filament::button>
            <x-filament::button type="button" size="sm" color="danger" outlined icon="heroicon-o-trash" wire:click="removeFeaturedImage" wire:confirm="Remove the featured image? The image files are deleted when you save the post.">Remove</x-filament::button>
        </figcaption>
    </figure>
@endif
