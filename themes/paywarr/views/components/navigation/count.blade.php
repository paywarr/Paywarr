@props(['link'])
{{-- What waits behind a link of the menu, such as answers to tickets not opened yet. --}}
@if($link['count'] ?? 0)<b class="pw-count"><span aria-hidden="true">{{ min($link['count'], 99) }}</span><span class="sr-only">{{ $link['count_says'] ?? trans_choice('paywarr-theme::overview.new_replies', $link['count'], ['count' => $link['count']]) }}</span></b>@endif
