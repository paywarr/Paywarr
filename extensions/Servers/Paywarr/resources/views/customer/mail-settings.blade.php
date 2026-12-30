{{-- One kind of mail turned on or off: $on, $label, and $form, the signed address that turns it back. --}}
@extendsFirst(['customer.frame', 'wizarr::customer.frame'])
@section('customer')
<p style="margin-bottom:1rem">{{ $on ? $t('Done: you get :kind by mail again.', ['kind' => $label]) : $t('Done: no more :kind by mail. Mails about your access and subscription still come.', ['kind' => $label]) }}</p>
<form method="post" action="{{ $form }}">@csrf<input type="hidden" name="on" value="{{ $on ? '0' : '1' }}">
    <button type="submit" class="border border-neutral rounded-lg px-4 py-2">{{ $on ? $t('Unsubscribe again') : $t('Oops, turn it back on') }}</button></form>
@endsection
