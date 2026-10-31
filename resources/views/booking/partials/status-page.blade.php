{{-- Closed, inactive, limit and error pages: one icon, a title, a line and the clinic phone as a button.
     Needs: $icon (heroicon name suffix), $title, $lead. Optional: $clinicPhone, $backUrl, $backLabel. --}}
<div class="mx-auto w-full py-4 text-center">
    <span class="mx-auto flex size-16 items-center justify-center rounded-full bg-tl-tint text-tl-blue" aria-hidden="true">
        @switch($icon)
            @case('lock')<x-heroicon-o-lock-closed class="size-8" />@break
            @case('link')<x-heroicon-o-link-slash class="size-8" />@break
            @case('clock')<x-heroicon-o-clock class="size-8" />@break
            @case('calendar')<x-heroicon-o-calendar-days class="size-8" />@break
            @default<x-heroicon-o-exclamation-circle class="size-8" />
        @endswitch
    </span>
    <h1 class="mt-5 mb-2 text-[clamp(1.375rem,6vw,1.75rem)] text-balance leading-tight font-bold">{{ $title }}</h1>
    <p class="mx-auto mb-6 max-w-md text-tl-muted">{{ $lead }}</p>
    @include('booking.partials.phone-button', ['clinicPhone' => $clinicPhone ?? ''])
    @if (! empty($backUrl))
        <p class="mt-4 mb-0"><a class="tlb-link tlb-tap font-semibold" href="{{ $backUrl }}">{{ $backLabel }}</a></p>
    @endif
</div>
