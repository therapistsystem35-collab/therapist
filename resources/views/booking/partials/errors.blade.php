@if ($errors->any())
    <div class="bk-alert bk-alert--error" role="alert">
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
@if (session('booking_notice'))
    <div class="bk-alert bk-alert--warn" role="status">{{ session('booking_notice') }}</div>
@endif
