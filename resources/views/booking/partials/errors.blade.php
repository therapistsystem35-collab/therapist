{{-- Every error at the top, each one a link to its field when the field is on the page. The field also
     shows its own error under it (partials/field-error). --}}
@if ($errors->any())
    @php($fields = ['full_name', 'phone', 'file_number', 'code', 'consent'])
    <div class="tlb-alert tlb-alert--error" role="alert" data-error-summary>
        <ul>
            @foreach ($errors->getMessages() as $key => $messages)
                @foreach ($messages as $message)
                    <li>
                        @if (in_array($key, $fields, true))
                            <a class="tlb-link font-semibold text-tl-text" href="#{{ $key }}" data-error-link="{{ $key }}">{{ $message }}</a>
                        @else
                            {{ $message }}
                        @endif
                    </li>
                @endforeach
            @endforeach
        </ul>
    </div>
@endif
@if (session('booking_notice'))
    <div class="tlb-alert tlb-alert--warn" role="status">{{ session('booking_notice') }}</div>
@endif
