{{--
    Public "Play animation" page of one exercise from a patient's program PDF.
    Shows the exercise only: no patient name, dose, note or anything else that identifies the patient.
    Props: $page (SharedExercisePage), $token.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#EBF5EE">
    <title>{{ $page->name }} · {{ config('app.name', 'TheraLink') }}</title>
    @include('partials.favicon')
    @vite(['resources/css/public-exercise-share.css'])
</head>
<body class="min-h-screen bg-tl-page font-sans text-tl-text antialiased">
    <main class="mx-auto flex min-h-screen w-full max-w-xl flex-col px-4 pb-10 pt-5 sm:px-6 sm:pt-8">
        <header class="mb-5 sm:mb-7">
            {{-- Same crop as the public nav: the logo file carries wide margins. --}}
            <span class="flex h-[2.45rem] w-[10.75rem] items-center overflow-hidden" dir="ltr">
                <img src="{{ asset('Images/Logo-dashboards.webp') }}" alt="{{ config('app.name', 'TheraLink') }}" class="block h-[2.3rem] w-auto max-w-none origin-left scale-[2.1]" decoding="async">
            </span>
        </header>

        <article class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-black/5">
            <h1 dir="auto" class="px-5 pt-5 text-2xl font-bold leading-tight sm:px-7 sm:pt-7 sm:text-3xl">{{ $page->name }}</h1>

            @if ($page->hasMedia)
                <div class="mt-4 bg-white px-3 sm:px-7">
                    <img
                        src="{{ route('exercise-share.media', ['token' => $token]) }}"
                        alt="Animation of {{ $page->name }}"
                        class="mx-auto block aspect-square w-full max-w-md object-contain"
                        decoding="async"
                    >
                </div>

                <div class="px-5 pt-4 sm:px-7">
                    <a
                        href="{{ route('exercise-share.download', ['token' => $token]) }}"
                        download
                        class="flex w-full items-center justify-center rounded-xl bg-tl-blue px-5 py-3.5 text-base font-semibold text-white shadow-sm transition hover:bg-tl-blue-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-tl-blue sm:w-auto"
                    >Save to phone</a>
                </div>
            @endif

            <div class="px-5 pb-6 pt-6 sm:px-7 sm:pb-8">
                @if ($page->steps !== [])
                    <h2 class="text-xs font-semibold uppercase tracking-wider text-tl-muted">How to do it</h2>
                    <ol class="mt-3 space-y-3">
                        @foreach ($page->steps as $step)
                            <li class="flex gap-3 text-base leading-relaxed">
                                <span class="w-6 shrink-0 font-bold text-tl-blue-dark">{{ $loop->iteration }}.</span>
                                <span dir="auto" class="min-w-0 flex-1">{{ $step }}</span>
                            </li>
                        @endforeach
                    </ol>
                @elseif (! $page->hasMedia)
                    <p class="text-base text-tl-muted">Your therapist will show you how to do this one.</p>
                @endif
            </div>
        </article>

        <p class="mt-6 text-center text-sm text-tl-muted">If pain gets worse, stop and call your therapist.</p>
    </main>
</body>
</html>
