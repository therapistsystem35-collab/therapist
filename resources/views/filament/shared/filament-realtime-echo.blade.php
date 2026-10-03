{{-- Inbox private channel + presence-online (Admin / Physio / Patient). --}}
@auth
    @php
        $inboxUserId = (int) auth()->id();
        $inboxChannel = 'App.Domains.Users.Models.User.'.$inboxUserId;
    @endphp
    <div
        id="tl-realtime-echo-boot"
        hidden
        data-channel="{{ $inboxChannel }}"
    ></div>
    @livewire(\App\Livewire\ExportAutoDownload::class, key('tl-export-auto-download'))
    {{-- Vite tags already receive the CSP nonce from AssignCspNonce. --}}
    @vite(['resources/js/filament/filament-realtime.js'])
@endauth
