{{-- Top of every step after the first: Back link, "Step 2 of 6", a thin progress bar and the title.
     Needs: $progress (['step' => int, 'total' => int, 'back' => url]), $title. Optional: $lead. --}}
<div class="mb-6">
    <div class="mb-3 flex items-center justify-between gap-3">
        <a class="tlb-link inline-flex min-h-8 items-center gap-1 font-semibold no-underline" href="{{ $progress['back'] }}">
            <x-heroicon-o-chevron-left class="size-4 rtl:rotate-180" aria-hidden="true" />{{ __('booking.back') }}
        </a>
        <p class="m-0 text-sm font-semibold text-tl-muted">{{ __('booking.step_of', ['current' => $progress['step'], 'total' => $progress['total']]) }}</p>
    </div>
    <progress class="tlb-progress" max="{{ $progress['total'] }}" value="{{ $progress['step'] }}" aria-label="{{ __('booking.step_of', ['current' => $progress['step'], 'total' => $progress['total']]) }}"></progress>
    <h1 class="mt-5 mb-0 text-2xl leading-tight font-bold sm:text-[1.75rem]">{{ $title }}</h1>
    @isset($lead)
        <p class="mt-2 mb-0 text-tl-muted">{{ $lead }}</p>
    @endisset
</div>
