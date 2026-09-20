{{-- Subscribe authenticated user to private inbox channel (Admin / Physio / Patient). --}}
@auth
    @php
        $inboxUserId = (int) auth()->id();
        $inboxChannel = 'App.Domains.Users.Models.User.'.$inboxUserId;
        $inboxDebug = (bool) config('app.debug');
    @endphp
    <div
        id="tl-inbox-echo-boot"
        hidden
        data-channel="{{ $inboxChannel }}"
        data-debug="{{ $inboxDebug ? '1' : '0' }}"
    ></div>
    @vite(['resources/js/filament/notification-inbox.js'])
@endauth
