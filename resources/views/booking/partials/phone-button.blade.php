{{-- The clinic phone as a Call button and a WhatsApp button. $clinicPhone is already in international
     format. Both open the patient's own apps: nothing is sent by TheraLink. Calling is the main action on
     a closed or limit page; pass $quiet = true where something else is (done, manage): both are outlined. --}}
@php($quiet ??= false)
@php($callUrl = \App\Domains\Booking\Support\BookingContactLinks::tel($clinicPhone ?? ''))
@php($whatsAppUrl = \App\Domains\Booking\Support\BookingContactLinks::whatsApp($clinicPhone ?? ''))
@if ($callUrl !== null)
    <div class="flex flex-col gap-3 sm:flex-row @if ($quiet) [&>a]:sm:flex-1 @else sm:justify-center @endif" data-clinic-buttons>
        {{-- The label and the number are two pieces that may sit on two lines; the number itself never breaks,
             and reads left to right on an Arabic page too. --}}
        <a class="tlb-btn {{ $quiet ? 'tlb-btn--secondary' : 'tlb-btn--primary' }} w-full sm:w-auto" href="{{ $callUrl }}" data-call-clinic>
            <x-heroicon-o-phone class="size-5 flex-none" aria-hidden="true" />
            <span class="flex flex-wrap items-center justify-center gap-x-1.5">
                <span>{{ __('booking.call_clinic') }}</span>
                <span class="whitespace-nowrap tabular-nums [overflow-wrap:normal]" dir="ltr" data-clinic-number>{{ $clinicPhone }}</span>
            </span>
        </a>
        <a class="tlb-btn tlb-btn--secondary w-full sm:w-auto" href="{{ $whatsAppUrl }}" target="_blank" rel="noopener noreferrer">
            <x-heroicon-o-chat-bubble-left-ellipsis class="size-5 flex-none" aria-hidden="true" /><span>{{ __('booking.whatsapp_clinic') }}</span>
        </a>
    </div>
@endif
