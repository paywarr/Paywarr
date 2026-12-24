@php
    use Paymenter\Extensions\Others\PaywarrSeasons\Admin\Pages\SeasonsCalendar;
    use Paymenter\Extensions\Others\PaywarrSeasons\Admin\Pages\SeasonsRewards;
    use Paymenter\Extensions\Others\PaywarrSeasons\Admin\Pages\SeasonsStudio as Studio;
    use Paymenter\Extensions\Others\PaywarrSeasons\Admin\Pages\SeasonsWinners;
    use Paymenter\Extensions\Others\PaywarrSeasons\Calendar;
    use Paymenter\Extensions\Others\PaywarrSeasons\Draw;
    use Paymenter\Extensions\Others\PaywarrSeasons\NorthernLights;
    use Paymenter\Extensions\Others\PaywarrSeasons\PaywarrSeasons;
    $t = fn (string $text, array $with = []) => PaywarrSeasons::t($text, $with);
    $n = fn ($number, int $digits = 0) => number_format((float) $number, fmod(round((float) $number, $digits), 1) == 0 ? 0 : $digits, $t('.'), $t(','));
    $kind = ['days' => 'Free days', 'requests' => 'Free requests', 'discount' => 'Off the next invoice', 'code' => 'Code for the customer', 'friend' => 'Code for a friend', 'note' => 'Greeting only', 'surprise' => 'Surprise', 'random' => 'Random'];
    $say = function (string $key) use ($t) {
        [$type, $amount] = explode(':', $key) + [1 => 0];
        return match ($type) {
            'days' => $t($amount == 1 ? 'One free day' : ':n free days', ['n' => $amount]), 'requests' => $t($amount == 1 ? 'One free request' : ':n free requests', ['n' => $amount]),
            'discount' => $t(':n% off the next invoice', ['n' => $amount]), 'code' => $t('Code, :n% off', ['n' => $amount]), 'friend' => $t('Friend code, :n% off', ['n' => $amount]), 'surprise' => $t('Surprise'), 'random' => $t('Random'), default => $t('Greeting only'),
        };
    };
    $rarity = fn (array $door) => in_array($door['type'], ['surprise', 'random'], true) ? 'draw' : Calendar::rarity($door);
    $frozen = fn (int $d) => !in_array($d, $changeable, true);
    // Every gift some door can give, for the limits.
    $possible = [];
    foreach ($doors as $d) { foreach (Calendar::withPool($d, $rules['pool'])['choices'] ?? [$d] as $c) { if ($c['type'] !== 'note' && !in_array($c['type'], $rules['off'], true)) { $possible[Draw::key($c)] = Draw::key($c); } } }
    ksort($possible, SORT_NATURAL);
    $limited = array_values(array_unique([...array_keys($this->stock), ...array_keys($this->each)]));
    $steps = Studio::STEPS;
    $art = fn (string $name) => route('seasons.lights.file', ['version' => NorthernLights::version(), 'file' => $name . '.webp'], false);
    $live = $on && $own && $now->format('Y-n') === $year . '-12';
@endphp
<div class="st" wire:key="studio">
    <link rel="stylesheet" href="{{ route('seasons.lights.file', ['version' => NorthernLights::version(), 'file' => 'studio.css'], false) }}">
    <svg width="0" height="0" class="st-defs" aria-hidden="true"><defs>@foreach (NorthernLights::CUTS as $name => $path)<symbol id="cut-{{ $name }}" viewBox="0 0 40 40"><path fill-rule="evenodd" d="{{ $path }}"/></symbol>@endforeach</defs></svg>

    <header class="st-head">
        <div><h1>{{ $t('Calendar Studio') }}</h1>
            <p>@if ($draft !== null){{ $t('You are working on a draft. Customers see it when you publish.') }}@elseif ($live){{ $t('The calendar is running. Changes start a draft.') }}@else{{ $t('No draft for :year yet.', ['year' => $year]) }}@endif</p></div>
        <label class="st-year"><span>{{ $t('Year') }}</span><select wire:model.live="year">@foreach ([(int) $now->format('Y'), (int) $now->format('Y') + 1] as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach</select></label>
    </header>

    <nav class="st-steps" aria-label="{{ $t('Steps') }}"><ol>@foreach ($steps as $key => $name)<li><button type="button" wire:click="go('{{ $key }}')" @if ($step === $key) aria-current="step" @endif>{{ $t($name) }}@if ($key === 'publish' && $changed)<b>{{ count($changed) }}</b>@endif</button></li>@endforeach</ol></nav>

    <div class="st-body" wire:loading.class="is-busy" wire:target="begin,drawAgain,runTest,publish,followLimits,useLimits,saveDoor,swap,saveWho">
    @if ($step === 'start')
        <section><h2>{{ $t('How generous should it be?') }}</h2>
            <p class="st-note">{{ $t('The Studio fills the 24 doors for you from your gifts. You can change every door afterwards.') }}</p>
            <div class="st-starts">@foreach (Studio::GENEROSITY as $key => [$name, $about, $set])
                <button type="button" wire:click="begin('{{ $key }}')" @if ($draft !== null) wire:confirm="{{ $t('This replaces the draft you have. Go on?') }}" @endif @disabled(!$mayEdit || !$changeable)>
                    <span class="st-lights" aria-hidden="true">@for ($i = 1; $i <= 24; $i++)<i @class(['on' => $i % ['modest' => 6, 'generous' => 3, 'lavish' => 2][$key] === 0])></i>@endfor</span>
                    <strong>{{ $t($name) }}</strong><span>{{ $t($about) }}</span><small>{{ $set['max_value'] ? $t('At most :n free days of value for one customer', ['n' => $set['max_value']]) : $t('No upper limit on the value') }}</small></button>@endforeach</div>
            <p class="st-or">{{ $t('Or start from') }}
                <button type="button" class="st-link" wire:click="begin('copy')" @if ($draft !== null) wire:confirm="{{ $t('This replaces the draft you have. Go on?') }}" @endif @disabled(!$mayEdit || !$changeable)>{{ $t('a copy of :year', ['year' => $year - 1]) }}</button>
                <button type="button" class="st-link" wire:click="begin('ready')" @if ($draft !== null) wire:confirm="{{ $t('This replaces the draft you have. Go on?') }}" @endif @disabled(!$mayEdit || !$changeable)>{{ $t('the ready calendar') }}</button></p>
            @if (count($changeable) < 24)<p class="st-tip">{{ $t(':n of 24 doors can still change this year. Opened doors and days that have come stay as they are.', ['n' => count($changeable)]) }}</p>@endif
        </section>
        <section class="st-form"><h2>{{ $t('Who opens the doors?') }}</h2>
            <p class="st-note">{{ $t('Paying customers always do.') }} @if ($rules['products']){{ $t('Only on the :n products you chose.', ['n' => count($rules['products'])]) }}@endif</p>
            @foreach (['trial' => 'People on a trial', 'free' => 'People with free access', 'everyone' => 'Everyone with an account'] as $key => $name)<label class="st-check"><input type="checkbox" wire:model="who" value="{{ $key }}"><span>{{ $t($name) }}</span></label>@endforeach
            <hr>
            <label class="st-check"><input type="checkbox" wire:model="catchUp"><span>{{ $t('Missed doors can be opened until December 31') }}</span></label>
            <label class="st-check"><input type="checkbox" wire:model="eveRare"><span>{{ $t('Door 24 draws only Rare or better') }}</span></label>
            <h3>{{ $t('Kinds of gifts to use') }}</h3>
            <div class="st-chips">@foreach (Studio::giftTypes() as $type)<label><input type="checkbox" wire:model="kinds" value="{{ $type }}"><span><svg aria-hidden="true"><use href="#cut-{{ NorthernLights::ART[$type] }}"/></svg>{{ $t($kind[$type]) }}</span></label>@endforeach</div>
            <div class="st-do"><button type="button" class="st-button" wire:click="saveWho" @if ($live) wire:confirm="{{ $t('The calendar is running. This counts for customers at once. Save?') }}" @endif @disabled(!$mayEdit)>{{ $t('Save who and which gifts') }}</button>
                <span class="st-note">{{ $t('This counts for every calendar at once, also without publishing.') }}</span></div>
        </section>

    @elseif ($step === 'gifts')
        <section class="st-wide"><h2>{{ $t('Your gifts') }}</h2>
            <p class="st-note">{{ $t('What the Studio draws from. The rarer a gift, the fewer doors get it.') }} <a class="st-link" href="{{ SeasonsRewards::getUrl() }}" wire:navigate>{{ $t('Make and change gifts') }}</a></p>
            @if ($library === [])<p class="st-tip">{{ $t('There are no gifts yet. The first draft adds the starter set for you.') }}</p>@endif
            <div class="st-shelves">@foreach (array_reverse(Calendar::RARITIES) as $key => $name)
                @php $shelf = array_filter($library, fn ($r) => ($r['rarity'] ?? '') === $key); @endphp
                @if ($shelf)<div data-rarity="{{ $key }}"><h3>{{ $t($name) }} <span>{{ count($shelf) }}</span></h3><ul>@foreach ($shelf as $gift)<li><svg aria-hidden="true"><use href="#cut-{{ NorthernLights::ART[$gift['type']] ?? 'gift' }}"/></svg><span>{{ $gift['name'] }}</span></li>@endforeach</ul></div>@endif
            @endforeach</div>
        </section>

    @elseif ($step === 'doors')
        <section class="st-doors" x-data="{ from: null }"><div class="st-top"><h2>{{ $t('The 24 doors') }}</h2>
                <p class="st-note">{{ $t('Worth about :n free days to a customer who opens them all.', ['n' => $n($worth, 1)]) }}</p>
                <button type="button" class="st-button" wire:click="drawAgain" wire:confirm="{{ $t('Draw new gifts for every door that is not locked?') }}" @disabled(!$mayEdit || !$changeable)>{{ $t('Draw all again') }}</button></div>
            <ol class="st-hall">@foreach ($doors as $d => $door)
                @php $r = $rarity($door); $shut = $frozen($d); $locked = in_array($d, $draft['locked'] ?? [], true); @endphp
                <li wire:key="door-{{ $d }}" data-rarity="{{ $r }}" @class(['is-shut' => $shut, 'is-on' => $day === $d, 'is-changed' => in_array($d, $changed, true)])
                    @if (!$shut && $mayEdit) draggable="true" x-on:dragstart="from = {{ $d }}" x-on:dragend="from = null" x-on:dragover.prevent="$el.classList.add('is-over')" x-on:dragleave="$el.classList.remove('is-over')" x-on:drop.prevent="$el.classList.remove('is-over'); if (from && from !== {{ $d }}) $wire.swap(from, {{ $d }})" @endif>
                    <button type="button" wire:click="pick({{ $d }})" aria-pressed="{{ $day === $d ? 'true' : 'false' }}">
                        <span class="st-art" aria-hidden="true"><img src="{{ $art('s-frame-' . $d) }}" alt="" width="360" height="450" loading="lazy"><img src="{{ $art('s-leaf-' . $d) }}" alt="" width="360" height="450" loading="lazy"><svg><use href="#cut-{{ NorthernLights::ART[$door['type']] ?? 'gift' }}"/></svg></span>
                        <b>{{ $d }}</b><span>{{ ($door['name'] ?? '') ?: $say(Draw::key($door)) }}</span>
                        <small>{{ $r === 'draw' ? $t('Drawn at the door') : $t(Calendar::RARITIES[$r]) }}{{ $locked ? ', ' . $t('locked') : '' }}{{ $shut ? ', ' . $t('fixed') : '' }}</small></button></li>
            @endforeach</ol>
            <p class="st-note">{{ $t('Drag a door onto another to swap them, or choose a door and use Swap.') }}</p>
        </section>
        <aside class="st-side" aria-live="polite">@if ($day === null)<h2>{{ $t('Choose a door') }}</h2><p class="st-note">{{ $t('Its gift, text and rarity show here.') }}</p>
            @else @php $shut = $frozen($day); $locked = in_array($day, $draft['locked'] ?? [], true); $type = $this->door['type'] ?? 'note'; @endphp
            <h2 wire:key="side-{{ $day }}" x-data x-init="if (innerWidth < 1152) $el.scrollIntoView({ block: 'center' })">{{ $t('Door :day', ['day' => $day]) }}</h2>
            @if ($shut)<p class="st-tip">{{ $t('This door is open or its day has come. It stays as it is.') }}</p>@endif
            <form wire:submit="saveDoor"><fieldset @disabled($shut || !$mayEdit)>
                <label><span>{{ $t('Gift') }}</span><select wire:model.live="door.type">@foreach ($kind as $key => $name)<option value="{{ $key }}">{{ $t($name) }}</option>@endforeach</select></label>
                @if (!in_array($type, Calendar::NOT_GIFTS, true))<label><span>{{ $t(in_array($type, Calendar::PERCENT, true) ? 'Percent off' : 'How many') }}</span><input type="number" min="1" max="{{ in_array($type, Calendar::PERCENT, true) ? 100 : 365 }}" wire:model="door.amount" required></label>
                    <label><span>{{ $t('Rarity') }}</span><select wire:model="door.rarity"><option value="">{{ $t('From its size') }}</option>@foreach (Calendar::RARITIES as $key => $name)<option value="{{ $key }}">{{ $t($name) }}</option>@endforeach</select></label>@endif
                @if ($type === 'random')<p class="st-tip">{{ $t('Every customer gets their own draw from the gift pool when they open the door.') }}</p>@endif
                @if ($type === 'surprise')<div class="st-choices"><p>{{ $t('One of these, drawn for each customer:') }}</p>@php $sum = max(1, array_sum(array_map(fn ($c) => (int) ($c['weight'] ?? 0), $this->door['choices'] ?? []))); @endphp
                    @foreach ($this->door['choices'] ?? [] as $i => $choice)<div wire:key="choice-{{ $i }}" role="group" aria-label="{{ $t('Gift') }} {{ $i + 1 }}"><select wire:model.live="door.choices.{{ $i }}.type" aria-label="{{ $t('Gift') }}">@foreach (array_diff_key($kind, ['surprise' => 1, 'random' => 1]) as $key => $name)<option value="{{ $key }}">{{ $t($name) }}</option>@endforeach</select>
                        <label><span>{{ $t(in_array($choice['type'] ?? '', Calendar::PERCENT, true) ? 'Percent off' : 'How many') }}</span><input type="number" min="0" max="365" wire:model="door.choices.{{ $i }}.amount"></label><label><span>{{ $t('Weight') }}</span><input type="number" min="1" max="100" wire:model.live.debounce.400ms="door.choices.{{ $i }}.weight"></label>
                        <output>{{ $n((int) ($choice['weight'] ?? 0) * 100 / $sum, 1) }}%</output><button type="button" wire:click="dropChoice({{ $i }})" aria-label="{{ $t('Remove') }}">×</button></div>@endforeach
                    <button type="button" class="st-link" wire:click="addChoice">{{ $t('Add a gift') }}</button></div>@endif
                <label><span>{{ $t('Text the customer sees') }}</span><textarea rows="3" maxlength="300" wire:model="door.text"></textarea></label>
                <div class="st-do"><button type="submit" class="st-button is-main">{{ $t('Save door') }}</button><button type="button" class="st-button" wire:click="drawAgain({{ $day }})">{{ $t('Draw again') }}</button>
                    <button type="button" class="st-button" wire:click="lock({{ $day }})" aria-pressed="{{ $locked ? 'true' : 'false' }}">{{ $t($locked ? 'Unlock' : 'Lock') }}</button></div>
                <label class="st-swap" x-data="{ to: '' }"><span>{{ $t('Swap with door') }}</span><select x-model="to" x-on:change="if (to) $wire.swap({{ $day }}, Number(to)); to = ''"><option value="">{{ $t('Choose') }}</option>@foreach ($changeable as $d)@if ($d !== $day)<option value="{{ $d }}">{{ $d }}</option>@endif @endforeach</select></label>
            </fieldset></form>
            <p class="st-note">{{ $t('Pictures and links are set in') }} <a class="st-link" href="{{ SeasonsCalendar::getUrl() }}" wire:navigate>{{ $t('the calendar table') }}</a>.</p>@endif</aside>

    @elseif ($step === 'look')
        <section class="st-wide st-look"><div class="st-top"><h2>{{ $t('What customers see') }}</h2>
                <label class="st-range"><span>{{ $t('December :day', ['day' => $lookDay]) }}</span><input type="range" min="1" max="24" wire:model.live.debounce.250ms="lookDay"></label>
                <div class="st-pick" role="group" aria-label="{{ $t('Screen') }}">@foreach (['desktop' => 'Computer', 'mobile' => 'Phone'] as $key => $name)<button type="button" wire:click="$set('device', '{{ $key }}')" aria-pressed="{{ $device === $key ? 'true' : 'false' }}">{{ $t($name) }}</button>@endforeach</div></div>
            <p class="st-note">{{ $t('The real page with your draft. Open the doors as often as you like: nothing is given.') }}</p>
            <div class="st-frame is-{{ $device }}"><iframe wire:key="look-{{ $year }}-{{ $lookDay }}-{{ $device }}" src="{{ route('seasons.calendar.preview', ['year' => $year, 'day' => max(1, min(24, $lookDay))], false) }}" title="{{ $t('What customers see') }}"></iframe></div>
        </section>

    @elseif ($step === 'test')
        <section class="st-form"><h2>{{ $t('Try a whole December') }}</h2><p class="st-note">{{ $t('Made-up customers open your doors by the calendar\'s own rules. No gifts, codes or invoices are made.') }}</p>
            <form wire:submit="runTest">
                <div class="st-row"><label><span>{{ $t('Customers') }}</span><input type="number" min="1" max="5000" wire:model="crowd.customers"></label><label><span>{{ $t('Open a door each day, %') }}</span><input type="number" min="1" max="100" wire:model="crowd.turnout"></label>
                    <label><span>{{ $t('With a subscription, %') }}</span><input type="number" min="0" max="100" wire:model="crowd.subscribers"></label><label><span>{{ $t('Draw number') }}</span><input type="number" min="1" max="999999" wire:model="seed"></label></div>
                <h3>{{ $t('Limits to try') }}</h3><p class="st-tip">{{ $t('Only the test follows these. To use them for real, go to Publish.') }}</p>
                @if ($limited)<table class="st-limits"><thead><tr><th scope="col">{{ $t('Gift') }}</th><th scope="col">{{ $t('In all') }}</th><th scope="col">{{ $t('Each') }}</th></tr></thead><tbody>@foreach ($limited as $key)<tr wire:key="limit-{{ $key }}"><th scope="row">{{ $say($key) }} <button type="button" class="st-link" wire:click="unlimit('{{ $key }}')" aria-label="{{ $t('Remove') }}: {{ $say($key) }}">{{ $t('Remove') }}</button></th><td><input type="number" min="0" placeholder="∞" wire:model="stock.{{ $key }}" aria-label="{{ $say($key) }}: {{ $t('In all') }}"></td><td><input type="number" min="0" placeholder="∞" wire:model="each.{{ $key }}" aria-label="{{ $say($key) }}: {{ $t('Each') }}"></td></tr>@endforeach</tbody></table>@endif
                @if (array_diff($possible, $limited))<label class="st-add"><span class="st-sr">{{ $t('Limit a gift') }}</span><select x-data x-on:change="if ($el.value) { $wire.limit($el.value); $el.value = '' }"><option value="">{{ $t('Limit a gift') }}</option>@foreach (array_diff($possible, $limited) as $key)<option value="{{ $key }}">{{ $say($key) }}</option>@endforeach</select></label>@endif
                <div class="st-row"><label><span>{{ $t('Budget in free days, for everyone together') }}</span><input type="number" min="0" step="1" placeholder="{{ $t('None') }}" wire:model="budget"></label>
                    <label><span>{{ $t('When a gift is gone, give') }}</span><select wire:model="instead"><option value="note">{{ $t('a greeting') }}</option><option value="pool">{{ $t('something else from the pool') }}</option></select></label>
                    <label><span>{{ $t('Promise everyone at least') }}</span><select wire:model="promise"><option value="">{{ $t('Nothing') }}</option>@foreach (['uncommon', 'rare', 'epic'] as $key)<option value="{{ $key }}">{{ $t(Calendar::RARITIES[$key]) }}</option>@endforeach</select></label>
                    <label><span>{{ $t('at door') }}</span><input type="number" min="1" max="24" wire:model="promiseDay"></label></div>
                <div class="st-do"><button type="submit" class="st-button is-main" @disabled(!$mayEdit)>{{ $t('Run the test') }}</button>@if ($result)<button type="button" class="st-button" wire:click="runTest(true)">{{ $t('Another December') }}</button>@endif</div>
            </form></section>
        <section class="st-result" aria-live="polite">@if ($result === null)<h2>{{ $t('The result shows here') }}</h2><p class="st-note">{{ $t('How often each gift is given, what runs out, and what it can cost.') }}</p>
            @else
            <h2>{{ $t(':n doors opened by :c customers', ['n' => $n($result['opened']), 'c' => $n($result['customers'])]) }}</h2>
            @foreach ($result['advice'] as $tip)<p class="st-advice" data-tone="{{ $tip['tone'] }}">{{ $t($tip['text'], isset($tip['with']['gift']) ? ['gift' => $say((string) $tip['with']['gift'])] + $tip['with'] : $tip['with']) }}</p>@endforeach
            @if (!$result['advice'])<p class="st-advice" data-tone="good">{{ $t('Nothing runs out, and every gift can be given.') }}</p>@endif
            @php $free = $asked = 0; foreach ($result['gifts'] as $key => $g) { [$gt, $ga] = explode(':', $key); $free += $gt === 'days' ? $ga * $g['given'] : 0; $asked += $gt === 'requests' ? $ga * $g['given'] : 0; } $month = $dayPrice ? $dayPrice['price'] * 30.44 : null; $money = fn ($x) => $dayPrice['code'] . ' ' . $n($x, 0); @endphp
            <dl class="st-facts"><div><dt>{{ $t('Free days given') }}</dt><dd>{{ $n($free) }}</dd>@if ($month)<dd>{{ $t('about :m less income', ['m' => $money($free * $dayPrice['price'])]) }}</dd>@endif</div>
                <div><dt>{{ $t('Off next invoices') }}</dt><dd>{{ $month ? $money($result['discounts'] / 100 * $month) : $n($result['discounts']) . '%' }}</dd><dd>{{ $t('at most: only the biggest per customer counts') }}</dd></div>
                <div><dt>{{ $t('If every code is used') }}</dt><dd>{{ $month ? $money($result['codes'] / 100 * $month) : $n($result['codes']) . '%' }}</dd><dd>{{ $t('usually far fewer are') }}</dd></div>
                <div><dt>{{ $t('Free requests') }}</dt><dd>{{ $n($asked) }}</dd></div></dl>
            <p class="st-note">{{ $month ? $t('Estimates, from the average price of your active subscriptions (:m a month). One test is one possible December, not a forecast.', ['m' => $dayPrice['code'] . ' ' . $n($month, 2)]) : $t('There is no active subscription with a price, so amounts are not shown in money.') }}</p>
            <h3>{{ $t('Gifts') }}</h3>@php $top = max(1, ...array_map(fn ($g) => max($g['given'], $g['expected']), array_values($result['gifts']))); @endphp
            <table class="st-bars"><thead><tr><th scope="col">{{ $t('Gift') }}</th><th scope="col">{{ $t('Given') }}</th><th scope="col">{{ $t('Expected') }}</th><td></td></tr></thead><tbody>@foreach ($result['gifts'] as $key => $g)<tr><th scope="row">{{ $say($key) }}@if ($g['out'])<small>{{ $t('gone on December :day', ['day' => $g['out']]) }}</small>@endif</th><td>{{ $n($g['given']) }}</td><td>{{ $n($g['expected'], 0) }}</td><td aria-hidden="true"><i style="--w:{{ round($g['given'] / $top * 100, 1) }}%;--e:{{ round($g['expected'] / $top * 100, 1) }}%"></i></td></tr>@endforeach</tbody></table>
            <p class="st-note">{{ $t('The mark on each bar is what the odds give without limits.') }}</p>
            <h3>{{ $t('Value given per day, in free days') }}</h3>@php $high = max(1, ...array_values($result['days'])); @endphp
            <ol class="st-days">@foreach ($result['days'] as $d => $v)<li style="--h:{{ round($v / $high * 100, 1) }}%" title="{{ $t('December :day', ['day' => $d]) }}: {{ $n($v, 1) }}"><i></i><span>{{ $d }}</span><span class="st-sr">{{ $n($v, 1) }}</span></li>@endforeach</ol>
            <p class="st-note">{{ $t('One customer gets :low to :high free days of value, typically :middle.', ['low' => $n($result['each']['low'], 1), 'high' => $n($result['each']['high'], 1), 'middle' => $n($result['each']['middle'], 1)]) }}</p>@endif</section>

    @else
        <section><h2>{{ $changed ? $t(':n doors change when you publish', ['n' => count($changed)]) : $t('Nothing to publish') }}</h2>
            @if ($changed)<ul class="st-diff">@foreach ($changed as $d)<li @class(['is-kept' => $frozen($d)])><b>{{ $d }}</b><span>@if ($own || $live){{ ($plan[$d]['name'] ?? '') ?: $say(Draw::key($plan[$d])) }}@else<em>{{ $say(Draw::key($doors[$d])) }}</em>@endif</span><span>{{ $frozen($d) ? $t('stays: the door is open or its day has come') : (($doors[$d]['name'] ?? '') ?: $say(Draw::key($doors[$d]))) }}</span></li>@endforeach</ul>@endif
            @if ($draft !== null)<div class="st-do"><button type="button" class="st-button is-main" wire:click="publish" wire:confirm="{{ $t('Publish the calendar for :year? Customers get these gifts from now on.', ['year' => $year]) }}" @disabled(!$mayEdit)>{{ $t('Publish :year', ['year' => $year]) }}</button>
                <button type="button" class="st-button" wire:click="discard" wire:confirm="{{ $t('Throw the draft away?') }}" @disabled(!$mayEdit)>{{ $t('Discard draft') }}</button></div>
            @else<p class="st-note">{{ $t('Start a draft, or change a door, and it shows here.') }}</p>@endif
            @if (!$on)<p class="st-tip">{{ $t('The calendar is turned off. Turn on "Christmas calendar" in the Paywarr Seasons extension when customers should see it.') }}</p>@endif
        </section>
        <section><h2>{{ $t('Stock and budget') }}</h2>
            @if (!$follows)<p class="st-note">{{ $t('Off. Every gift can be given any number of times.') }}</p>
                <p class="st-tip">{{ $t('Turned on, doors can follow the limits you tried under Test. Doors already opened are counted, and customers keep what they got.') }}@if ($live) {{ $t('The calendar is running. It is safest to wait until January.') }}@endif</p>
                <div class="st-do"><button type="button" class="st-button" wire:click="followLimits(true)" wire:confirm="{{ $t('Turn limits on for the calendar? Nothing is limited until you choose the limits.') }}" @disabled(!$mayEdit)>{{ $t('Turn limits on') }}</button></div>
            @else
                @php $rows = array_unique([...array_keys($real['stock']), ...array_keys($real['each'])]); $none = $real == Draw::limits(null); @endphp
                @if ($none)<p class="st-note">{{ $t('On, with no limits for :year.', ['year' => $year]) }}</p>
                @else<p class="st-note">{{ $t('The doors of :year follow these limits.', ['year' => $year]) }}</p>
                    @if ($rows || $real['budget'] > 0)<table class="st-limits"><thead><tr><th scope="col">{{ $t('Gift') }}</th><th scope="col">{{ $t('In all') }}</th><th scope="col">{{ $t('Left') }}</th><th scope="col">{{ $t('Each') }}</th></tr></thead><tbody>
                        @foreach ($rows as $key)<tr><th scope="row">{{ $say($key) }}</th><td>{{ isset($real['stock'][$key]) ? $n($real['stock'][$key]) : '∞' }}</td><td>{{ isset($left[$key]) ? $n($left[$key]) : '∞' }}</td><td>{{ isset($real['each'][$key]) ? $n($real['each'][$key]) : '∞' }}</td></tr>@endforeach
                        @if ($real['budget'] > 0)<tr><th scope="row">{{ $t('Budget, free days') }}</th><td>{{ $n($real['budget'], 1) }}</td><td>{{ $n($left['budget'] ?? 0, 1) }}</td><td>∞</td></tr>@endif</tbody></table>@endif
                    @if ($real['promise'] && !in_array($plan[$real['promise']['day']]['type'], ['surprise', 'random'], true))<p class="st-advice" data-tone="warn">{{ $t('The promise does nothing: door :day has one fixed gift.', ['day' => $real['promise']['day']]) }}</p>
                    @elseif ($real['promise'])<p class="st-note">{{ $t('Everyone gets at least :rarity by door :day.', ['rarity' => $t(Calendar::RARITIES[$real['promise']['rarity']]), 'day' => $real['promise']['day']]) }}</p>@endif
                @endif
                @if ($tried != $real)<p class="st-tip">{{ $t('The limits under Test are different.') }}</p>@endif
                <div class="st-do">@if ($tried != $real)<button type="button" class="st-button is-main" wire:click="useLimits" wire:confirm="{{ $t('Use the limits from Test for :year? They count from the next door that is opened.', ['year' => $year]) }}" @disabled(!$mayEdit)>{{ $t('Use the limits from Test') }}</button>@endif
                    <button type="button" class="st-button" wire:click="go('test')">{{ $t('Change the limits') }}</button>
                    <button type="button" class="st-button" wire:click="followLimits(false)" wire:confirm="{{ $t('Turn limits off? Every gift can be given any number of times again.') }}" @disabled(!$mayEdit)>{{ $t('Turn limits off') }}</button></div>
            @endif
        </section>
        <section><h2>{{ $t('How it goes') }}</h2>@if (!$counts['people'])<p class="st-note">{{ $t('Nobody has opened a door in :year yet.', ['year' => $year]) }}</p>
            @else @php $high = max(1, ...array_values($counts['doors'])); $sum = array_sum($counts['doors']); @endphp
            <dl class="st-facts"><div><dt>{{ $t('Customers taking part') }}</dt><dd>{{ $n($counts['people']) }}</dd></div><div><dt>{{ $t('Doors opened') }}</dt><dd>{{ $n($sum) }}</dd></div><div><dt>{{ $t('Doors per customer') }}</dt><dd>{{ $n($sum / $counts['people'], 1) }}</dd></div></dl>
            <ol class="st-days">@foreach ($counts['doors'] as $d => $v)<li style="--h:{{ round($v / $high * 100, 1) }}%" title="{{ $t('Door :day', ['day' => $d]) }}: {{ $v }}"><i></i><span>{{ $d }}</span><span class="st-sr">{{ $v }}</span></li>@endforeach</ol>
            <a class="st-link" href="{{ SeasonsWinners::getUrl() }}" wire:navigate>{{ $t('Who got what') }}</a>@endif
        </section>
    @endif
    </div>
</div>
