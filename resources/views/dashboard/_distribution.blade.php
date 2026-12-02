@php($total = array_sum(array_column($items, 'value')))

<section class="card" aria-labelledby="{{ $headingId }}">
    <div class="card-body">
        <h2 class="h5 mb-3" id="{{ $headingId }}">{{ $heading }}</h2>
        @if ($total === 0)
            <p class="text-body-secondary {{ $items === [] ? 'mb-0' : 'mb-3' }}">Tidak ada lead yang cocok dengan filter.</p>
        @endif
        @if ($items !== [])
            <dl class="mars-dashboard__distribution mb-0">
                @foreach ($items as $item)
                    <div>
                        <dt>{{ $item['label'] }}</dt>
                        <dd class="mars-dashboard__count mb-0">
                            <strong>{{ number_format($item['value'], 0, ',', '.') }}</strong>
                        </dd>
                        <div class="mars-dashboard__bar" aria-hidden="true">
                            <span style="--mars-dashboard-share: {{ $total > 0 ? number_format($item['value'] / $total * 100, 6, '.', '') : '0' }}%"></span>
                        </div>
                    </div>
                @endforeach
            </dl>
        @endif
    </div>
</section>
