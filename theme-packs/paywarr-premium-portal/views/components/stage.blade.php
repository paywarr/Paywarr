@props(['films' => []])
{{-- The house: a screen behind velvet. Without films the curtain is closed. Decoration only. --}}
<div {{ $attributes->merge(['class' => 'pp-house' . ($films ? '' : ' is-closed')]) }} aria-hidden="true">
    @if($films)<div class="pp-house-screen pw-show">@foreach($films as $nr)<x-film :nr="$nr" />@endforeach</div>@endif
    <i class="pp-curtain"></i><i class="pp-curtain is-right"></i><i class="pp-valance"></i>
</div>
