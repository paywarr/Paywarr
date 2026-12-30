{{-- Three levels: Jade's sign for something that runs. Beside words that say the same. --}}
@props(['tone' => 'inactive'])
<span {{ $attributes->class('jd-mark') }} data-tone="{{ $tone }}" aria-hidden="true"><i></i><i></i><i></i></span>
