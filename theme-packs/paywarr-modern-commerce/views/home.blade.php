@php(extract((require base_path('themes/paywarr/data/storefront.php'))($categories)))
@php($h = 'paywarr-theme::home.')
<div class="mc-page mc-home">
    <header class="mc-intro">
        <h1 data-pw-headline>{!! $titleHtml !!}</h1>
        <div>
            <div class="mc-prose">{!! $text !!}</div>
            @if($shopLocked)
            <a class="mc-button" href="{{ $user ? route('extensions.wizarr.discord') : route('login') }}" wire:navigate>{{ __($h . ($user ? 'locked_connect' : 'locked_login')) }}</a>
            @else
            <a class="mc-link" href="{{ $plansUrl }}">{{ $button }}</a>
            @endif
        </div>
        <x-rack :shelves="$shelves" :posters="$posters" />
    </header>
    @foreach($blocks as $block)
    @if($block === 'plans')
    @if($shelves)
    <div data-pw-block="plans" id="subscriptions">
        @foreach($shelves as $shelf)
        <section class="mc-shelf">
            @if(count($shelves) > 1 || $shelf['description'])<header><h2>{{ $shelf['name'] }}</h2><div class="mc-prose">{!! $shelf['description'] !!}</div></header>@endif
            <x-compare :products="$shelf['products']" :caption="$shelf['name']" data-pw-product />
            @if($shelf['groups'])<ul class="mc-groups">@foreach($shelf['groups'] as $group)<li><a href="{{ $group['url'] }}" wire:navigate><strong>{{ $group['name'] }}</strong> {{ strip_tags($group['description']) }}</a></li>@endforeach</ul>@endif
        </section>
        @endforeach
    </div>
    @endif
    @elseif($block === 'guide')
    <div data-pw-block="guide" class="mc-facts">
        @if($steps)<section><h2>{{ __($h . 'steps_title') }}</h2><ol>@foreach($steps as $step)<li>{{ $step }}</li>@endforeach</ol></section>@endif
        <section><h2>{{ __($h . 'apps_title') }}</h2><p>{{ $badge }}. {{ __($h . 'apps_text') }}</p>@if($types)<table><tbody>@foreach($types as $type)<tr><th scope="row">{{ ucfirst($type) }}</th><td>{{ __($h . 'devices')[$type] }}</td></tr>@endforeach</tbody></table>@endif</section>
        <section><h2>{{ $user ? __($h . 'welcome_back', ['name' => $user->first_name ?: $user->name]) : __($h . 'member_title') }}</h2>
            @if($user)
            <p>@foreach($watch as $link)<a class="mc-link" href="{{ $link['url'] }}" target="_blank" rel="noopener">{{ $link['label'] }}</a><br>@endforeach<a class="mc-link" href="{{ route('dashboard') }}" wire:navigate>{{ __($h . 'to_dashboard') }}</a></p>
            @else
            <p>{{ __($h . 'member_text') }}</p><p><a class="mc-link" href="{{ route('login') }}" wire:navigate>{{ __($h . 'sign_in') }}</a>@if($mayRegister)<br><a class="mc-link" href="{{ route('register') }}" wire:navigate>{{ __($h . 'create_account') }}</a>@endif</p>
            @endif
        </section>
    </div>
    @else
    <section data-pw-block="faq" class="mc-questions"><h2>{{ __($h . 'faq_title') }}</h2>
        <div>@foreach($faq as $item)<details @if($loop->first) open @endif><summary>{{ $item['question'] }}</summary><p>{{ $item['answer'] }}</p></details>@endforeach</div>
    </section>
    @endif
    @if($loop->first){!! hook('pages.home.top') !!}@endif
    @endforeach
    {!! hook('pages.home') !!}
</div>
