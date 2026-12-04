<div class="mt-2">
    <span class="badge bg-{{ $item['color'] }}">{{ $item['at']->format('H:i') }} · {{ $item['kind'] }}</span>
    <a class="d-block text-break" href="{{ $item['url'] }}">{{ $item['title'] }}</a>
    <span class="small text-body-secondary">{{ config('mars_marketing.event_statuses.'.$item['status'], config('mars_marketing.content_statuses.'.$item['status'], $item['status'])) }}</span>
    @if ($item['reminder']) <span class="badge bg-warning text-dark">Segera mulai</span> @endif
</div>
