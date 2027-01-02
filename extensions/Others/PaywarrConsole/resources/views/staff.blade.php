<div class="c-page c-staff">
    <header class="c-head"><h1>{{ __('Staff') }}</h1>@if (\App\Admin\Resources\UserResource::canCreate())<a class="c-button is-main" href="{{ \App\Admin\Resources\UserResource::getUrl('create') }}" wire:navigate><x-filament::icon icon="ri-add-line" />{{ __('New account') }}</a>@endif</header>
    <section class="c-block"><p>{{ __('Everyone with a role can sign in here. Two-step sign-in is turned on by each person under their own account, in the shop.') }}</p>
        <ul class="c-rows">@foreach ($people as $user)
            @php([$edit, $twoStep] = [\App\Admin\Resources\UserResource::canEdit($user), filled($user->getRawOriginal('tfa_secret'))])
            <li><{{ $edit ? 'a' : 'div class=c-row' }} @if ($edit) href="{{ \App\Admin\Resources\UserResource::getUrl('edit', ['record' => $user]) }}" wire:navigate @endif>
                <strong>{{ $user->name }}</strong><small>{{ $user->role?->name }} · {{ $user->email }}<br>{{ $user->sessions_max_last_activity ? __('Last seen :when', ['when' => \Carbon\Carbon::parse($user->sessions_max_last_activity)->diffForHumans()]) : __('Last seen: unknown') }}</small>
                <b class="c-word" data-tone="{{ $twoStep ? 'good' : 'warn' }}">{{ $twoStep ? __('Two-step sign-in') : ($user->passkeys_exists ? __('Passkey, or password only') : __('Password only')) }}</b>
            </{{ $edit ? 'a' : 'div' }}></li>
        @endforeach</ul></section>
</div>
