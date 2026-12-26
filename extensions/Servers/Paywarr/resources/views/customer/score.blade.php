{{-- After a score from a mail: $score, and a comment while there is no $notice. --}}
@extendsFirst(['customer.frame', 'wizarr::customer.frame'])
@section('customer')
<p style="margin-bottom:1rem">{{ $t('Thank you, you gave us :score.', ['score' => $score]) }}</p>
@if ($notice === '')
    <form method="post" style="display:grid;gap:.8rem">@csrf
        <label style="display:grid;gap:.3rem"><span style="font-weight:600">{{ $score >= 9 ? $t('What do you like most?') : $t('What could we do better?') }}</span><textarea name="comment" rows="4" maxlength="1000" class="bg-background-secondary border border-neutral rounded-lg px-3 py-2"></textarea></label>
        <button type="submit" class="bg-primary text-white font-semibold rounded-lg px-4 py-2" style="justify-self:start">{{ $t('Send') }}</button></form>
@endif
@endsection
