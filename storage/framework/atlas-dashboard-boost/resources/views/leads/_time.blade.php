@if ($date instanceof \DateTimeInterface)
    <time datetime="{{ $date->format(DATE_ATOM) }}">{{ $date->format('d/m/Y, H:i T') }}</time>
@elseif (filled($date))
    {{ $date }}
@else
    Tidak tercatat
@endif
