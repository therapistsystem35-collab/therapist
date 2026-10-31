{{-- Top of every step after the first: Back link, "Step 2 of 6", a thin progress bar and the title.
     Needs: $progress (['step' => int, 'total' => int, 'back' => url]), $title. Optional: $lead. --}}
<div class="mb-5 sm:mb-6">
    <div class="mb-1 flex items-center justify-between gap-3">
        <a class="tlb-link tlb-tap -ms-2 gap-1 ps-2 pe-3 font-semibold no-underline" href="{{ $progress['back'] }}">
            <x-heroicon-o-chevron-left class="size-4 rtl:rotate-180" aria-hidden="true" />{{ __('booking.back') }}
        </a>
        <p class="m-0 text-sm font-semibold whitespace-nowrap text-tl-muted">{{ __('booking.step_of', ['current' => $progress['step'], 'total' => $progress['total']]) }}</p>
    </div>
    <progress class="tlb-progress" max="{{ $progress['total'] }}" value="{{ $progress['step'] }}" aria-label="{{ __('booking.step_of', ['current' => $progress['step'], 'total' => $progress['total']]) }}"></progress>
    <h1 class="mt-4 mb-0 text-[clamp(1.375rem,6vw,1.75rem)] text-balance leading-tight font-bold sm:mt-5">{{ $title }}</h1>
    @isset($lead)
        <p class="mt-2 mb-0 text-tl-muted">{{ $lead }}</p>
    @endisset
</div>
