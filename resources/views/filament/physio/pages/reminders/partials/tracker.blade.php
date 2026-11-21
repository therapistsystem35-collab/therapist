{{--
    The four-step reminder tracker of one Past row, shown when the row is expanded. The note on
    read receipts sits once under the table.
    @var list<\App\Domains\Appointments\DTO\TherapistReminderStepData> $steps
--}}
<ol class="rm-tracker" aria-label="Reminder progress">
    @foreach ($steps as $step)
        <li
            @class(['rm-step', 'rm-step--reached' => $step->reached, 'rm-step--problem' => $step->problem, 'rm-step--waiting' => $step->waiting])
            data-step="{{ $step->key }}"
            data-reached="{{ $step->reached ? 'true' : 'false' }}"
        >
            <span class="rm-step__dot" aria-hidden="true"></span>
            <span class="rm-step__label">{{ $step->label }}</span>
            @if ($step->time !== null)
                <span class="rm-step__time">{{ $step->time }}</span>
            @endif
            <span class="rm-sr-only">{{ $step->problem ? 'problem' : ($step->waiting ? 'waiting for confirmation' : ($step->reached ? 'done' : 'not yet')) }}</span>
        </li>
    @endforeach
</ol>
