<x-frame kind="account">
    <section class="pw-set pw-set-wide">
        <header><h2>{{ __('What we tell you about') }}</h2><p>{{ __('Choose where each message goes.') }}</p></header>
        <div>
            <div class="pw-set-row pw-set-switches" aria-hidden="true"><span></span><span>{{ __('Mail') }}</span><span>{{ __('In the shop') }}</span></div>
            @foreach($this->notifications as $notification)
            <div class="pw-set-row pw-set-switches">
                <b>{{ $notification->name }}</b>
                @foreach(['mail' => __('Mail'), 'in_app' => __('In the shop')] as $way => $word)
                <span><i aria-hidden="true">{{ $word }}</i>
                    @if($notification->{$way . '_controllable'})
                    <x-form.toggle :aria-label="$word . ': ' . $notification->name" wire:model.defer="preferences.{{ $notification->key }}.{{ $way }}_enabled" />
                    @else
                    <small>{{ ($preferences[$notification->key][$way . '_enabled'] ?? false) ? __('Always') : __('Never') }}</small>
                    @endif
                </span>
                @endforeach
            </div>
            @endforeach
            <div class="pw-set-act"><x-button.primary class="!w-fit" wire:click="savePreferences" wire:loading.attr="disabled" wire:target="savePreferences">{{ __('general.save') }}</x-button.primary></div>
        </div>
    </section>
    @if($this->supportsPush())
    <section class="pw-set" x-data="pushNotifications">
        <header><h2>{{ __('account.push_notifications') }}</h2><p>{{ __('account.push_notifications_description') }}</p></header>
        <div>
            <p class="pw-set-none" x-cloak x-show="subscriptionStatus === 'not_supported'">{{ __('account.push_status.not_supported') }}</p>
            <p class="pw-set-wrong" x-cloak x-show="subscriptionStatus === 'denied'">{{ __('account.push_status.denied') }}</p>
            <p class="pw-set-state" data-on x-cloak x-show="subscriptionStatus === 'subscribed'">{{ __('account.push_status.subscribed') }}</p>
            <x-button.secondary type="button" class="!w-fit" @click="subscribe" x-cloak x-show="subscriptionStatus === 'not_subscribed'">{{ __('account.enable_push_notifications') }}</x-button.secondary>
        </div>
    </section>
    {{-- Paymenter's own script (its client/account/notifications). --}}
    @script
    <script>
        Alpine.data('pushNotifications', () => ({
                subscriptionStatus: 'unknown',

                init() {
                    console.log(this.subscriptionStatus)
                    if ('serviceWorker' in navigator && 'PushManager' in window) {
                        navigator.serviceWorker.ready.then((registration) => {
                            registration.pushManager.getSubscription().then((subscription) => {
                                if (subscription) {
                                    this.subscriptionStatus = 'subscribed';
                                } else {
                                    this.subscriptionStatus = Notification.permission === 'denied' ? 'denied' : 'not_subscribed';
                                }
                            });
                        });
                    } else {
                        this.subscriptionStatus = 'not_subscribed';
                    }
                },

                subscribe() {
                    if ('serviceWorker' in navigator && 'PushManager' in window) {
                        navigator.serviceWorker.ready.then((registration) => {
                            registration.pushManager.getSubscription().then((subscription) => {
                                if (subscription) {
                                    @this.call('storePushSubscription', JSON.stringify(subscription));
                                    this.subscriptionStatus = 'subscribed';
                                    return;
                                }

                                // Subscribe the user
                                registration.pushManager.subscribe({
                                    userVisibleOnly: true,
                                    applicationServerKey: urlBase64ToUint8Array('{{ config('settings.vapid_public_key') }}')
                                }).then((newSubscription) => {
                                    @this.call('storePushSubscription', JSON.stringify(newSubscription));
                                    this.subscriptionStatus = 'subscribed';
                                }).catch((e) => {
                                    if (Notification.permission === 'denied') {
                                        this.subscriptionStatus = 'denied';
                                    } else {
                                        console.error('Failed to subscribe the user: ', e);
                                        this.subscriptionStatus = 'not_subscribed';
                                    }
                                });
                            });
                        });
                    } else {
                        this.subscriptionStatus = 'not_supported';
                    }
                }
            }));
            function urlBase64ToUint8Array(base64String) {
                const padding = '='.repeat((4 - base64String.length % 4) % 4);
                const base64 = (base64String + padding)
                    .replace(/\-/g, '+')
                    .replace(/_/g, '/');

                const rawData = window.atob(base64);
                const outputArray = new Uint8Array(rawData.length);

                for (let i = 0; i < rawData.length; ++i) {
                    outputArray[i] = rawData.charCodeAt(i);
                }
                return outputArray;
            }

    </script>
    @endscript
    @endif
</x-frame>
