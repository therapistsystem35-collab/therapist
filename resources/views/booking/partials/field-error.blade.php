{{-- The error for one field, right under it. The field points here with aria-describedby="{name}-error".
     Needs: $name. --}}
@error($name)
    <p class="mt-2 mb-0 flex items-start gap-1.5 text-sm font-semibold text-tl-danger" id="{{ $name }}-error" data-field-error>
        <x-heroicon-o-exclamation-circle class="mt-0.5 size-4 flex-none" aria-hidden="true" /><span>{{ $message }}</span>
    </p>
@enderror
