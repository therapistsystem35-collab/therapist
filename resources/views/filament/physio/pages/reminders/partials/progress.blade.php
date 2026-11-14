{{--
    The thin four-segment progress bar of one Past row: reached steps, then on Not delivered the
    step where delivery failed (red), or on No confirmation yet the step still waiting for a
    delivery report (amber), then the steps not reached. The full tracker opens below the row.
    @var int $progress  reached steps, 1..4
    @var \App\Domains\Appointments\Enums\TherapistReminderLabel $label
--}}
@php
    $flagSegment = match ($label) {
        \App\Domains\Appointments\Enums\TherapistReminderLabel::NotDelivered => 'problem',
        \App\Domains\Appointments\Enums\TherapistReminderLabel::NoConfirmation => 'waiting',
        default => null,
    };
@endphp
<span class="rm-bar" role="img" aria-label="Step {{ $progress }} of 4: {{ $label->label() }}">
    @foreach (range(0, 3) as $segment)
        <span class="rm-bar__seg" data-seg="{{ $segment < $progress ? 'reached' : ($flagSegment !== null && $segment === $progress ? $flagSegment : 'idle') }}"></span>
    @endforeach
</span>
