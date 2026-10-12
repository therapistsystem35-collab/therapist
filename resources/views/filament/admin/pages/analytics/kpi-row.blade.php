@php
    /** @var string $section  @var array|null $data  @var bool $compact */
    $ready = $data !== null;
    $compact ??= false;
@endphp

<section @class(['admin-analytics__kpis', 'is-compact' => $compact]) aria-label="{{ $label }}" wire:key="aa-{{ $section }}-{{ $fingerprint }}">
    @if (! $ready)
        @for ($i = 0; $i < 6; $i++)
            <div class="admin-analytics__panel admin-analytics__skeleton admin-analytics__kpi-skeleton" aria-busy="true"></div>
        @endfor
    @else
        @foreach ($data['cards'] as $card)
            <article class="admin-analytics__panel admin-analytics__kpi" data-card="{{ $card['key'] }}">
                <span class="admin-analytics__label">{{ $card['label'] }}</span>
                <strong class="admin-analytics__value">{{ number_format((float) $card['value'], is_float($card['value']) && floor($card['value']) != $card['value'] ? 1 : 0) }}{{ $card['suffix'] }}</strong>

                <div class="admin-analytics__kpi-meta">
                    @if ($card['change'])
                        <span class="admin-analytics__change is-{{ $card['change']['direction'] }}">
                            @if ($card['change']['direction'] === 'up') <span aria-hidden="true">&uarr;</span> @elseif ($card['change']['direction'] === 'down') <span aria-hidden="true">&darr;</span> @endif
                            {{ $card['change']['label'] }}
                        </span>
                        <span class="admin-analytics__vs">vs {{ number_format((float) $card['previous']) }}</span>
                    @elseif ($card['trend_from'])
                        {{-- State metrics compare against nightly snapshots, which only exist from the first capture. --}}
                        <span class="admin-analytics__vs" title="Daily history is recorded each night; comparisons start {{ $card['trend_from'] }}.">No history yet</span>
                    @endif
                    @if ($card['note'])
                        <span class="admin-analytics__vs">{{ $card['note'] }}</span>
                    @endif
                    @if ($card['secondary'])
                        <span class="admin-analytics__secondary is-{{ $card['secondary']['tone'] }}">{{ $card['secondary']['text'] }}</span>
                    @endif
                </div>

                @unless ($compact)
                    @if ($card['spark'])
                        <div class="admin-analytics__spark" wire:ignore>
                            <canvas data-aa-spark data-section="{{ $section }}" data-card="{{ $card['key'] }}" role="img" aria-label="{{ $card['label'] }} trend"></canvas>
                        </div>
                    @else
                        <div class="admin-analytics__spark" aria-hidden="true"></div>
                    @endif
                @endunless
            </article>
        @endforeach
    @endif
</section>
