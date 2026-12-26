{{-- What the shop says about its servers. Empty without media servers. --}}
@foreach(array_slice($media['notices'], 0, 2) as $notice)
<p class="pd-note" data-tone="warning"><x-ri-error-warning-line aria-hidden="true" /><span><b>{{ $notice['title'] }}</b> {{ Str::limit($notice['text'], 200) }}</span></p>
@endforeach
@foreach(array_slice($media['planned'], 0, 1) as $notice)
<p class="pd-note"><x-ri-calendar-line aria-hidden="true" /><span><b>{{ $notice['title'] }}</b> {{ now()->setTimestamp($notice['starts'])->isoFormat('D MMMM, HH:mm') }}</span></p>
@endforeach
