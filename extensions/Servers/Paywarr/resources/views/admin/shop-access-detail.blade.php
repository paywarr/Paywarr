{{-- The selected customer: record, place and the actions staff may take. Included by the Shop access page. --}}
@if($detail)
    <section data-access-detail wire:key="decision-{{ $detail['version'] }}-{{ hash('sha256', $detail['email']) }}">
        <div class="pa-row"><strong>{{ $detail['email'] }}</strong><span class="pa-state" data-state="{{ $detail['state'] }}">{{ __(ucfirst($detail['state'])) }}</span></div>
        <p>{{ __('Updated') }} {{ date('M j, Y H:i', $detail['updated_at']) }}
            @if($detail['user_id']) {{ __('· Account #') }}{{ $detail['user_id'] }} @endif
        </p>
        @if($detail['state'] === 'approved' && $seatStatus === 'expired')
            <p role="alert" data-seat-status="expired">{{ __('Access ended: the place expired or was released.') }}</p>
        @elseif($liveSeat)
            <p data-live-seat="{{ $liveSeat->state }}">{{ __(ucfirst($liveSeat->pool)) }} {{ __('place ·') }} {{ $liveSeat->state === 'reserved' ? __('held') : __('in use') }}
                · {{ $liveSeat->state === 'active' ? ($liveSeat->expires_at ? __('until ') . gmdate('M j, Y H:i', $liveSeat->expires_at) . ' UTC' : __('until revoked')) : __('until ') . gmdate('M j, H:i', (int) $liveSeat->reserved_until) . ' UTC' }}
                @if($liveSeat->invoice_id) · <a href="{{ url('admin/invoices/' . $liveSeat->invoice_id . '/edit') }}">{{ __('Invoice #') }}{{ $liveSeat->invoice_id }}</a>@endif
            </p>
        @endif
        @if($detail['expires_at'])
            <p>{{ $detail['expires_at'] <= time() ? __('Expired') : __('Expires') }} {{ gmdate('M j, H:i', $detail['expires_at']) }} {{ __('UTC') }}</p>
        @endif
        @if($detail['answers'])
            <dl>
                @foreach($detail['answers'] as $question => $answer)
                    <dt>{{ $question }}</dt><dd>{{ $answer }}</dd>
                @endforeach
            </dl>
        @endif
        @if($detail['version'] !== $selectedVersion)
            <p role="alert">{{ __('This record changed. Select it again to review the latest version.') }}</p>
        @else
            <div class="pa-row">
                @if($detail['state'] === 'pending')
                    @if($issue)<button type="button" class="pa-primary" wire:click="reviewDecision('approve')" wire:confirm="{{ __('Approve this application and email an invitation code?') }}">{{ __('Approve and invite') }}</button>@endif
                    @if($update)<button type="button" class="pa-danger" wire:click="reviewDecision('decline')" wire:confirm="{{ __('Decline this application and notify the applicant?') }}">{{ __('Decline') }}</button>@endif
                @endif
                @if($issue && $detail['state'] === 'invited')
                    <button type="button" class="pa-primary" wire:click="reviewDecision('resend')" wire:confirm="{{ __('Replace the previous code and send a new one?') }}">{{ __('Issue new code') }}</button>
                @endif
                @if($update && in_array($detail['state'], ['invited', 'approved'], true))
                    <button type="button" class="pa-danger" wire:click="reviewDecision('revoke')" wire:confirm="{{ __('Withdraw shop access or the unused code? Existing services and invoices will be kept.') }}">{{ __('Revoke') }}</button>
                @endif
                @if($configure && $detail['user_id'] === null && in_array($detail['state'], ['declined', 'revoked'], true))
                    <button type="button" wire:click="maintainRecord('reopen')" wire:confirm="{{ __('Return this record to review? No invitation or access will be granted.') }}">{{ __('Reopen for review') }}</button>
                @endif
                @if($configure && $detail['state'] === 'revoked' && $detail['user_id'])
                    <button type="button" class="pa-primary" wire:click="maintainRecord('restore')" wire:confirm="Restore shop access immediately for verified account #{{ $detail['user_id'] }}?">{{ __('Restore shop access') }}</button>
                @endif
                @if($configure && $detail['state'] === 'approved' && $liveSeat && $liveSeat->state === 'active')
                    <button type="button" wire:click="maintainRecord('release')" wire:confirm="{{ __('End this customer\'s place now? Shop access stops; services, invoices and support stay. You can renew it later.') }}">{{ __('Release place') }}</button>
                @endif
                @if($configure && $detail['state'] === 'approved' && $seatStatus === 'expired' && !$liveSeat)
                    <button type="button" class="pa-primary" wire:click="maintainRecord('renew')" wire:confirm="{{ __('Give this customer a new place in the pool they last held, with its current validity?') }}">{{ __('Renew access') }}</button>
                @endif
                @if($configure && $detail['answers'] && $detail['state'] !== 'pending')
                    <button type="button" class="pa-danger" wire:click="maintainRecord('erase')" wire:confirm="{{ __('Permanently delete the saved questions and answers? The decision and shop access will stay unchanged.') }}">{{ __('Delete answers') }}</button>
                @endif
            </div>
        @endif
    </section>
@endif
