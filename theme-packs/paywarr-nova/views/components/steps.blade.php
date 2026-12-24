{{-- What happens after the choice, on one line from left to right. --}}
<ol class="nv-way">@foreach(__('paywarr-theme::overview.steps') as $step)<li>{{ $step }}</li>@endforeach</ol>
