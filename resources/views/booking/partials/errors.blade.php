@if ($errors->any())
    <div class="tlb-alert tlb-alert--error" role="alert">
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
@if (session('booking_notice'))
    <div class="tlb-alert tlb-alert--warn" role="status">{{ session('booking_notice') }}</div>
@endif
