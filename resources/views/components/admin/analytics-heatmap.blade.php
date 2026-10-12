@props([
    'rows',
    'hours',
    'caption',
    'noun' => 'sessions',
    'singular' => 'session',
    'hasOther' => false,
])

{{-- HTML grid heatmap shared by the sessions and the app-usage charts. Scrolls inside its own card on narrow screens. --}}
@php($columns = count($hours) + ($hasOther ? 1 : 0))

<div class="admin-analytics__heat-scroll" tabindex="0" role="region" aria-label="{{ $caption }}, scrolls sideways on small screens">
    <div class="admin-analytics__heat" style="--aa-cols: {{ $columns }}" aria-hidden="true">
        <div class="admin-analytics__heat-row is-head">
            <span class="admin-analytics__heat-day"></span>
            @foreach ($hours as $hour)
                <span class="admin-analytics__heat-hour">{{ sprintf('%02d', $hour) }}</span>
            @endforeach
            @if ($hasOther)
                <span class="admin-analytics__heat-hour">Other</span>
            @endif
        </div>
        @foreach ($rows as $row)
            <div class="admin-analytics__heat-row">
                <span class="admin-analytics__heat-day">{{ substr($row['day'], 0, 3) }}</span>
                @foreach ($row['cells'] as $cell)
                    <span class="admin-analytics__heat-cell is-l{{ $cell['level'] }}" title="{{ $row['day'] }} {{ sprintf('%02d:00', $cell['hour']) }}, {{ number_format($cell['value']) }} {{ $cell['value'] === 1 ? $singular : $noun }}"></span>
                @endforeach
                @if ($hasOther)
                    <span class="admin-analytics__heat-cell is-l{{ $row['other']['level'] }}" title="{{ $row['day'] }} other hours, {{ number_format($row['other']['value']) }} {{ $noun }}"></span>
                @endif
            </div>
        @endforeach
    </div>
</div>

<table class="admin-analytics__sr-only">
    <caption>{{ $caption }}</caption>
    <thead>
        <tr>
            <th scope="col">Day</th>
            @foreach ($hours as $hour)
                <th scope="col">{{ sprintf('%02d:00', $hour) }}</th>
            @endforeach
            @if ($hasOther)
                <th scope="col">Other hours</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $row)
            <tr>
                <th scope="row">{{ $row['day'] }}</th>
                @foreach ($row['cells'] as $cell)
                    <td>{{ $cell['value'] }}</td>
                @endforeach
                @if ($hasOther)
                    <td>{{ $row['other']['value'] }}</td>
                @endif
            </tr>
        @endforeach
    </tbody>
</table>
