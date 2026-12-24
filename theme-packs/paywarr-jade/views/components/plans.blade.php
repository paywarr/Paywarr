@props(['count'])
{{-- Blades in one rack: the chosen one slides out. As many beside each other as the shop has set, three when it has not. --}}
<div class="jd-blades" data-jd-row="{{ min($count, (int) theme('plan_columns', 'design') ?: 3) }}" @if($count === 1) data-jd-single @endif role="radiogroup" aria-label="{{ __('paywarr-theme::overview.plans_title') }}">{{ $slot }}</div>
