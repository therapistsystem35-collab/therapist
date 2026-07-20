{{--
  BlatUI comparison-table (owned copy).
  Source: php artisan blatui:add comparison-table
  Namespace: x-blatui.* so TheraLink x-ui.* is not overwritten.
  Icons: Heroicons (Filament) instead of blade-lucide-icons.
--}}
@props([
    'tiers' => [], // column headers, e.g. ['Hobby', 'Pro', 'Enterprise']
    'rows' => [], // [['feature' => 'Projects', 'values' => ['3', 'Unlimited', 'Unlimited']], ...]
    'highlight' => null, // tier name or 0-based index to emphasise
    'featureLabel' => 'Feature',
])

@php
    $tiers = array_values($tiers);
    $hl = is_int($highlight) ? $highlight : array_search($highlight, $tiers, true);
    if ($hl === false) {
        $hl = null;
    }

    $classes = \TailwindMerge\Laravel\Facades\TailwindMerge::merge(
        'w-full overflow-x-auto rounded-xl border border-border bg-background',
        $attributes->get('class'),
    );
@endphp

<div data-slot="comparison-table" {{ $attributes->except('class')->merge(['class' => $classes]) }}>
    <table class="w-full text-sm">
        <caption class="sr-only">{{ $featureLabel }} comparison across {{ implode(', ', $tiers) }}</caption>
        <thead>
            <tr class="border-b border-border bg-muted/40">
                <th scope="col" class="px-4 py-3 text-left font-medium text-muted-foreground">{{ $featureLabel }}</th>
                @foreach ($tiers as $i => $tier)
                    <th
                        scope="col"
                        @class([
                            'px-4 py-3 text-center font-semibold',
                            'text-primary' => $i === $hl,
                        ])
                    >{{ $tier }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr class="border-b border-border last:border-0">
                    <th scope="row" class="px-4 py-3 text-left font-medium text-foreground">{{ $row['feature'] ?? '' }}</th>
                    @foreach (array_values($row['values'] ?? []) as $i => $val)
                        <td
                            @class([
                                'px-4 py-3 text-center text-foreground',
                                'bg-muted/30' => $i === $hl,
                            ])
                        >
                            @if ($val === true)
                                <x-heroicon-o-check class="mx-auto size-4 text-primary" aria-label="Included" />
                            @elseif ($val === false || $val === null)
                                <x-heroicon-o-minus class="mx-auto size-4 text-muted-foreground/40" aria-label="Not included" />
                            @else
                                <span class="tabular-nums">{{ $val }}</span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
