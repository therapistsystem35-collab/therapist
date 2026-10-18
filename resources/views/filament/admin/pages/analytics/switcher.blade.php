{{-- Buttons on wide cards, a select on phones. Both are wired by the page script via data-aa-switch. --}}
<div class="admin-analytics__switch" data-aa-switch="{{ $name }}">
    <div class="admin-analytics__switch-buttons" role="group" aria-label="{{ $label }}">
        @foreach ($options as $key => $text)
            <button type="button" class="admin-analytics__switch-button {{ $loop->first ? 'is-active' : '' }}" data-key="{{ $key }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $text }}</button>
        @endforeach
    </div>
    <select class="admin-analytics__switch-select" aria-label="{{ $label }}">
        @foreach ($options as $key => $text)
            <option value="{{ $key }}">{{ $text }}</option>
        @endforeach
    </select>
</div>
