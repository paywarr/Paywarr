@props(['rows'])
{{-- Coming renewals on one line in time. The first weeks get the most room, and the pins never touch. --}}
@php($rows = collect($rows)->filter(fn ($row) => $row['renews'] && $row['days'] !== null)->sortBy('days')->take(5)->values())
@php($most = max(1, ($rows->last()['days'] ?? 1) * 1.04))
@php($last = -.2)
@php($at = $rows->map(function ($row) use (&$last, $most) { return $last = min(1, max(sqrt($row['days'] / $most), $last + .17)); }))
<ol class="cr-rail" style="--cr-to: {{ round($at[0] ?? 0, 3) }}">
    <li class="cr-fill" aria-hidden="true"></li>
    @foreach($rows as $row)<li @class(['cr-next' => $loop->first, 'cr-far' => $at[$loop->index] > .85]) style="--cr-at: {{ round($at[$loop->index], 3) }}"><b><a href="{{ $row['url'] }}" wire:navigate>{{ Str::limit($row['title'], 28) }}</a></b><span>{{ $row['renews'] }}</span><span>{{ $row['price'] }}</span></li>@endforeach
</ol>
