@if($media['community'])
<ul class="pd-gifts">
    @foreach($media['community'] as $row)
    <li class="pd-card">
        <h3>{{ $row['title'] }}</h3><p class="pd-soft">{{ $row['text'] }}@if($row['note'] ?? '') <b>{{ $row['note'] }}</b>@endif</p>
        @isset($row['percent'])<span class="pd-meter" aria-hidden="true"><i style="width: {{ $row['percent'] }}%"></i></span>@endisset
        @isset($row['code'])<p class="pd-code">{{ $row['code'] }}</p>@endisset
        <a class="pd-link" href="{{ $row['button'][1] }}">{{ $row['button'][0] }}</a>
    </li>
    @endforeach
</ul>
@endif
