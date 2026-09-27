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
        'w-full overflow-x-auto rounded-xl border border-gray-200 dark:border-white/10 bg-white dark:bg-gray-900 shadow-sm',
        $attributes->get('class'),
    );
@endphp

<div data-slot="comparison-table" {{ $attributes->except('class')->merge(['class' => $classes]) }}>
    <table class="w-full text-sm">
        <caption class="sr-only">{{ $featureLabel }} comparison across {{ implode(', ', $tiers) }}</caption>
        <thead>
            <tr class="border-b border-gray-200 dark:border-white/10 bg-gray-50/75 dark:bg-white/5">
                <th scope="col" class="px-4 py-3 text-left font-medium text-gray-500 dark:text-gray-400">{{ $featureLabel }}</th>
                @foreach ($tiers as $i => $tier)
                    <th
                        scope="col"
                        @class([
                            'px-4 py-3 text-center font-semibold text-gray-900 dark:text-white',
                            'text-primary-600 dark:text-primary-400 font-bold' => $i === $hl,
                        ])
                    >{{ $tier }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
            @foreach ($rows as $row)
                <tr class="transition-colors hover:bg-gray-50/50 dark:hover:bg-white/[0.02]">
                    <th scope="row" class="px-4 py-3 text-left font-medium text-gray-900 dark:text-white">{{ $row['feature'] ?? '' }}</th>
                    @foreach (array_values($row['values'] ?? []) as $i => $val)
                        <td
                            @class([
                                'px-4 py-3 text-center text-gray-700 dark:text-gray-200',
                                'bg-primary-50/30 dark:bg-primary-500/5' => $i === $hl,
                            ])
                        >
                            @if ($val === true)
                                <x-heroicon-o-check class="mx-auto size-4 text-emerald-600 dark:text-emerald-400" aria-label="Included" />
                            @elseif ($val === false || $val === null)
                                <x-heroicon-o-minus class="mx-auto size-4 text-gray-300 dark:text-gray-600" aria-label="Not included" />
                            @else
                                <span class="tabular-nums font-medium">{{ $val }}</span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
