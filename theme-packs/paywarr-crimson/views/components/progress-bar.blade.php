@props(['percent'])
<span class="cr-scrub" style="--cr-p: {{ round(max(0, min(100, $percent)) / 100, 3) }}" aria-hidden="true"><i></i><b></b></span>
