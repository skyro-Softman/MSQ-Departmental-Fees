@php
    $total = array_sum(array_column($daily, 'kobo'));
    $best = collect($daily)->sortByDesc('kobo')->first();
    $step = $days <= 14 ? 1 : 2;
@endphp
<div class="card">
    <div class="toolbar" style="margin-bottom: .5rem">
        <strong style="flex: 1 1 auto">Collected per day</strong>
        <span class="muted" style="flex: 0 0 auto">
            @foreach ($ranges as $r)
                @if ($r === $days)<strong>{{ $r }} days</strong>@else<a href="{{ route('admin.dashboard', ['days' => $r]) }}">{{ $r }} days</a>@endif
                @unless ($loop->last) · @endunless
            @endforeach
        </span>
    </div>

    @if ($chart['empty'])
        <p class="muted">No payments in the last {{ $days }} days for this session.</p>
    @else
        <p class="muted" style="margin-top: 0">
            {{ \App\Support\Money::naira($total) }} in {{ $days }} days. Best day: {{ $best['date']->format('j M') }}, {{ \App\Support\Money::naira($best['kobo']) }}.
        </p>
        <div class="table-wrap">
            <svg viewBox="0 0 {{ $chart['width'] }} {{ $chart['height'] }}" style="min-width: 520px; width: 100%; height: auto"
                 role="img" aria-labelledby="chart-title chart-desc" xmlns="http://www.w3.org/2000/svg">
                <title id="chart-title">Collected per day, last {{ $days }} days</title>
                <desc id="chart-desc">Bar chart. {{ \App\Support\Money::naira($total) }} collected in total. The figures are listed in the table below the chart.</desc>

                @foreach ($chart['ticks'] as $tick)
                    <line class="chart-grid" x1="{{ $chart['padL'] }}" x2="{{ $chart['padL'] + $chart['plotW'] }}" y1="{{ $tick['y'] }}" y2="{{ $tick['y'] }}"/>
                    <text class="chart-text" x="{{ $chart['padL'] - 6 }}" y="{{ $tick['y'] + 4 }}" text-anchor="end">{{ \App\Support\Money::nairaShort($tick['value']) }}</text>
                @endforeach

                @foreach ($chart['bars'] as $i => $bar)
                    @if ($bar['h'] > 0)
                        <rect class="chart-bar" x="{{ $bar['x'] }}" y="{{ $bar['y'] }}" width="{{ $bar['w'] }}" height="{{ $bar['h'] }}" rx="2">
                            <title>{{ $daily[$i]['date']->format('j M') }}: {{ \App\Support\Money::naira($bar['value']) }} ({{ $daily[$i]['count'] }} {{ $daily[$i]['count'] === 1 ? 'payment' : 'payments' }})</title>
                        </rect>
                    @endif

                    @if ($i % $step === 0)
                        <text class="chart-text" x="{{ $bar['cx'] }}" y="{{ $chart['baseY'] + 15 }}" text-anchor="middle">{{ $daily[$i]['date']->format('j') }}</text>
                    @endif
                    @if ($i === 0 || $daily[$i]['date']->day === 1)
                        <text class="chart-text" x="{{ $bar['cx'] }}" y="{{ $chart['baseY'] + 29 }}" text-anchor="middle">{{ $daily[$i]['date']->format('M') }}</text>
                    @endif
                @endforeach
            </svg>
        </div>
    @endif

    <details style="margin-top: .5rem">
        <summary class="muted">Show the figures</summary>
        <div class="table-wrap">
        <table>
            <thead><tr><th>Day</th><th>Payments</th><th>Collected</th></tr></thead>
            <tbody>
            @foreach (array_reverse($daily) as $d)
                <tr data-day="{{ $d['date']->format('Y-m-d') }}">
                    <td>{{ $d['date']->format('D j M') }}</td>
                    <td>{{ $d['count'] }}</td>
                    <td>{{ \App\Support\Money::naira($d['kobo']) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    </details>
</div>
