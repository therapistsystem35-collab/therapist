@if ($errors->any())
    <div class="my-3 rounded-xl border px-3.5 py-2.5 [&_ul]:m-0 [&_ul]:list-disc [&_ul]:ps-[18px] border-red-300 bg-red-50" role="alert">
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
@if (session('booking_notice'))
    <div class="my-3 rounded-xl border px-3.5 py-2.5 [&_ul]:m-0 [&_ul]:list-disc [&_ul]:ps-[18px] border-amber-300 bg-amber-50" role="status">{{ session('booking_notice') }}</div>
@endif
