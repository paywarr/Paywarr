@props(['count'])
<div @class(['nv-plans', 'is-single' => $count === 1]) role="radiogroup" aria-label="{{ __('paywarr-theme::overview.plans_title') }}">{{ $slot }}</div>
