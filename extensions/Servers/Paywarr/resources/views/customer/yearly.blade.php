{{-- Subscriptions that can switch to yearly: $choices with service, name, renews, pending, and the prices as text. --}}
@extendsFirst(['customer.frame', 'wizarr::customer.frame'])
@section('customer')
@forelse ($choices as $c)
    <div class="bg-background-secondary" style="border-radius:1rem;padding:1.2rem 1.4rem;margin-bottom:1rem"><div style="font-weight:800;font-size:1.2rem">{{ $c['name'] }}</div>
        @if ($c['pending'])
            <p style="margin:.4rem 0 .8rem">{{ $t('Switches to yearly at your next renewal (:date): :price for a year.', ['date' => $c['renews'], 'price' => $c['price']]) }}</p>
            <form method="post">@csrf<input type="hidden" name="service" value="{{ $c['service'] }}"><input type="hidden" name="do" value="undo">
                <button type="submit" class="border border-neutral rounded-lg px-4 py-2">{{ $t('Keep paying monthly') }}</button></form>
        @else
            <div style="font-size:1.6rem;font-weight:800;margin:.5rem 0 .1rem">{{ $t('Save :percent%', ['percent' => $c['percent']]) }}</div>
            <p style="opacity:.85;margin-bottom:.9rem">{{ $t(':yearly for a year instead of :now (:price a period). You save :save.', ['yearly' => $c['yearly'], 'now' => $c['now'], 'price' => $c['price'], 'save' => $c['save']]) }}</p>
            <p style="opacity:.7;font-size:.9rem;margin-bottom:.9rem">{{ $t('Nothing changes now: from your next renewal (:date) you pay for a year at a time. You can change your mind until that invoice is paid.', ['date' => $c['renews']]) }}</p>
            <form method="post">@csrf<input type="hidden" name="service" value="{{ $c['service'] }}"><input type="hidden" name="do" value="switch">
                <button type="submit" class="bg-primary text-white font-semibold rounded-lg px-4 py-2">{{ $t('Switch to yearly') }}</button></form>
        @endif
    </div>
@empty
    {{ \Paymenter\Extensions\Servers\Paywarr\CustomerPage::blank($t('You have no subscription that can switch to yearly right now.')) }}
@endforelse
@endsection
