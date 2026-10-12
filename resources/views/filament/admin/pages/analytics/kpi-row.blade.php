@php
    /** @var string $section  @var array|null $data */
    $ready = $data !== null;
@endphp

<section class="admin-analytics__kpis" aria-label="{{ $label }}" wire:key="aa-{{ $section }}-{{ $fingerprint }}">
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
                        <span
                            class="admin-analytics__change is-{{ $card['change']['direction'] }}"
                            title="Previous period: {{ number_format((float) $card['previous']) }}"
                        >
                            @if ($card['change']['direction'] === 'up') <span aria-hidden="true">&uarr;</span> @elseif ($card['change']['direction'] === 'down') <span aria-hidden="true">&darr;</span> @endif
                            {{ $card['change']['label'] }}
                        </span>
                    @elseif ($card['trend_from'])
                        <span class="admin-analytics__change is-trend">Trend from {{ $card['trend_from'] }}</span>
                    @endif
                    @if ($card['note'])
                        <span class="admin-analytics__note">{{ $card['note'] }}</span>
                    @endif
                    @if ($card['secondary'])
                        <span class="admin-analytics__secondary is-{{ $card['secondary']['tone'] }}">{{ $card['secondary']['text'] }}</span>
                    @endif
                </div>

                @if ($card['spark'])
                    <div class="admin-analytics__spark" wire:ignore>
                        <canvas data-aa-spark data-section="{{ $section }}" data-card="{{ $card['key'] }}" role="img" aria-label="{{ $card['label'] }} trend"></canvas>
                    </div>
                @else
                    <div class="admin-analytics__spark is-placeholder" aria-hidden="true"></div>
                @endif
            </article>
        @endforeach
    @endif
</section>
