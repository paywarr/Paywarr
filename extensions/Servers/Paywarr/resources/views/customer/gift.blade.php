{{-- Send a gift card to a friend: its $code, what is $planned (email, date), and the $last day it can be sent on. --}}
<div class="container mt-14" style="max-width:40rem"><h1 style="font-size:1.8rem;font-weight:800;margin-bottom:.4rem">{{ $title }}</h1>
    <p style="opacity:.75;margin-bottom:1.4rem">{{ $t('Your friend gets the code :code by email, with how to use it.', ['code' => $code]) }}</p>
    @if ($notice !== '')
        <p style="padding:.8rem 1rem;border-radius:.7rem;background:rgba(34,197,94,.12);margin-bottom:1rem">{{ $notice }}</p>
    @endif
    @if ($error !== '')
        <p style="padding:.8rem 1rem;border-radius:.7rem;background:rgba(239,68,68,.12);margin-bottom:1rem">{{ $error }}</p>
    @endif
    @if ($planned)
        <form method="post" class="bg-background-secondary" style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;padding:.9rem 1.1rem;border-radius:.9rem;margin-bottom:1.2rem">@csrf
            <div><div style="font-weight:700">🎁 {{ $t('Planned') }}</div><div style="opacity:.8">{{ $t(':email on :date', $planned) }} · 8:00</div></div>
            <button type="submit" name="cancel_plan" value="1" class="border border-neutral rounded-lg px-3 py-1">{{ $t('Cancel') }}</button></form>
    @endif
    <form method="post" style="display:grid;gap:.9rem">@csrf
        <label style="display:grid;gap:.3rem"><span style="font-weight:600">{{ $t('Their email') }}</span><input type="email" name="email" required maxlength="190" class="bg-background-secondary border border-neutral rounded-lg px-3 py-2"></label>
        <label style="display:grid;gap:.3rem"><span style="font-weight:600">{{ $t('Their name (optional)') }}</span><input type="text" name="name" maxlength="80" class="bg-background-secondary border border-neutral rounded-lg px-3 py-2"></label>
        <label style="display:grid;gap:.3rem"><span style="font-weight:600">{{ $t('A message from you (optional)') }}</span><textarea name="message" rows="4" maxlength="500" class="bg-background-secondary border border-neutral rounded-lg px-3 py-2"></textarea></label>
        <label style="display:grid;gap:.3rem"><span style="font-weight:600">{{ $t('Send it on (optional)') }}</span><input type="date" name="send_on" min="{{ date('Y-m-d') }}" max="{{ $last }}" class="bg-background-secondary border border-neutral rounded-lg px-3 py-2" style="max-width:14rem"><span style="opacity:.7;font-size:.85rem">{{ $t('Empty: it goes now. A day ahead: we send it at 8:00 that day, for a birthday or Christmas.') }}</span></label>
        <button type="submit" class="bg-primary text-white font-semibold rounded-lg px-4 py-2" style="justify-self:start">{{ $t('Send the gift') }}</button></form></div>
