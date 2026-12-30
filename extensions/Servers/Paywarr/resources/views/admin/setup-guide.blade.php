<ol class="list-decimal space-y-4 ps-5 text-sm">
    <li>
        <p><strong>{{ __('Verify the server.') }}</strong> {{ __('Use') }} <em>{{ __('Test connection') }}</em> {{ __('to check the server response, API credentials and libraries.') }}</p>
        <x-filament::link :href="$statusUrl">{{ __('Open Connection status') }}</x-filament::link>
    </li>
    @if ($productsUrl)
        <li>
            <p><strong>{{ __('Check the product.') }}</strong> {{ __('Select the included servers and libraries. In the Requests section, use') }} <em>{{ __('Preview Requests') }}</em> {{ __('to check destinations and package limits.') }}</p>
            <x-filament::link :href="$productsUrl">{{ __('Open Products') }}</x-filament::link>
        </li>
    @endif
    @if ($invitationsUrl)
        <li>
            <p><strong>{{ __('Send a test invitation.') }}</strong> {{ __('Start an active test subscription with an email you control. In Invitations, choose') }} <em>{{ __('New invitation') }}</em>{{ __(', select that subscription and leave email delivery enabled. Open the link as the test customer. If Requests are included, send one test request.') }}</p>
            <x-filament::link :href="$invitationsUrl">{{ __('Open Invitations') }}</x-filament::link>
        </li>
    @endif
</ol>
