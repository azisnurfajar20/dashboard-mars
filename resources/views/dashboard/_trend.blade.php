@php($max = max([1, ...array_column($trend, 'value')]))

<figure class="card mb-0" aria-labelledby="dashboard-trend">
    <div class="card-body">
        <figcaption class="mb-3">
            <h2 class="h5 mb-1" id="dashboard-trend">Tren lead · 7 hari terakhir</h2>
            <p class="text-body-secondary mb-0">Jumlah lead yang dibuat per hari, termasuk hari ini (WIB), sesuai filter dasbor.</p>
        </figcaption>
        <ol class="mars-dashboard__trend mb-0" role="list">
            @foreach ($trend as $day)
                <li class="mars-dashboard__trend-day">
                    <span>{{ $day['label'] }}</span>
                    <span class="mars-dashboard__bar" aria-hidden="true">
                        <span style="--mars-dashboard-share: {{ number_format($day['value'] / $max * 100, 6, '.', '') }}%"></span>
                    </span>
                    <strong class="mars-dashboard__count">{{ number_format($day['value'], 0, ',', '.') }}</strong>
                </li>
            @endforeach
        </ol>
    </div>
</figure>
