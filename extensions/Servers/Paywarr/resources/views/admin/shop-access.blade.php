<x-filament-panels::page>
    <style>
    .pw-access-admin{--pa-line:var(--studio-line,var(--gray-200,GrayText));--pa-panel:var(--studio-panel,var(--gray-50,Canvas));--pa-soft:var(--studio-bg,var(--gray-100,ButtonFace));--pa-mute:var(--studio-muted,var(--gray-600,GrayText));--pa-accent:var(--studio-accent,var(--primary-700,LinkText));--pa-alert:var(--danger-600,currentColor);display:flex;flex-direction:column;gap:1rem;font-size:.92rem;line-height:1.5;min-width:0}
    .dark .pw-access-admin{--pa-line:var(--studio-line,var(--gray-700,GrayText));--pa-panel:var(--studio-panel,var(--gray-900,Canvas));--pa-soft:var(--studio-bg,var(--gray-950,ButtonFace));--pa-mute:var(--studio-muted,var(--gray-300,GrayText));--pa-accent:var(--studio-accent,var(--primary-400,LinkText));--pa-alert:var(--danger-400,currentColor)}
    .pw-access-admin section,.pw-access-admin form,.pw-access-admin .pa-stack{display:flex;flex-direction:column;gap:.8rem;min-width:0}
    .pw-access-admin section{border:1px solid var(--pa-line);background:var(--pa-panel);padding:clamp(.95rem,2vw,1.45rem);border-radius:1rem;overflow-wrap:anywhere}
    .pw-access-admin h2{font-size:1.07rem;font-weight:650}
    .pw-access-admin .pa-row{display:flex;flex-direction:row;align-items:center;gap:.7rem;flex-wrap:wrap}
    .pw-access-admin .pa-row>*{min-width:0}
    .pw-access-admin input:not([type=checkbox]),.pw-access-admin textarea,.pw-access-admin select{color:inherit;background:var(--pa-soft);width:100%;border:1px solid var(--pa-line);border-radius:.5rem;padding:.65rem;min-width:0;font:inherit}
    .pw-access-admin select{color-scheme:light dark}
    .pw-access-admin label{display:grid;gap:.35rem;font-weight:500}
    .pw-access-admin .pa-row input:not([type=checkbox]){flex:1 1 11rem}
    .pw-access-admin button{cursor:pointer;min-height:40px;padding:.55rem .9rem;border-radius:.55rem;font-weight:600;background:var(--pa-soft);border:1px solid var(--pa-line)}
    .pw-access-admin :focus-visible{outline:2px solid var(--pa-accent);outline-offset:3px}
    .pw-access-admin button.pa-primary{background:var(--pa-accent);color:var(--pa-panel);border-color:transparent}
    .pw-access-admin p,.pw-access-admin small{color:var(--pa-mute)}
    .pw-access-admin .pa-danger,.pw-access-admin [role=alert]{color:var(--pa-alert)}
    .pw-access-admin .pa-list{display:grid;gap:.45rem}
    .pw-access-admin button.pa-record{display:flex;text-align:start;justify-content:space-between;align-items:center;gap:.45rem;flex-wrap:wrap;font-weight:500;max-width:100%;min-width:0}
    .pw-access-admin button.pa-link{background:none;border:0;padding:0;min-height:0;color:var(--pa-accent);text-decoration:underline;text-underline-offset:3px}
    .pw-access-admin .pa-seat{display:flex;justify-content:space-between;align-items:center;gap:.45rem;flex-wrap:wrap;padding:.55rem .9rem;border:1px solid var(--pa-line);border-radius:.55rem;min-width:0}
    .pw-access-admin .pa-record[aria-pressed=true]{border-color:var(--pa-accent)}
    .pw-access-admin .pa-state{font-size:.8rem;color:var(--pa-accent);border-radius:20px;padding:3px 9px;background:color-mix(in srgb,var(--pa-accent) 10%,transparent)}
    .pw-access-admin .pa-state[data-state=revoked],.pw-access-admin .pa-state[data-state=declined]{color:var(--pa-alert)}
    .pw-access-admin dd{white-space:pre-wrap;margin:.15rem 0 .7rem}
    .pw-access-admin dt{font-weight:600}
    .pw-access-admin .pa-columns{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);align-items:start;gap:1.2rem}
    .pw-access-admin .pa-summary{padding-block:.75rem}
    .pw-access-admin .pa-summary dl{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,11rem),1fr));gap:.4rem 1.2rem;margin:0}
    .pw-access-admin .pa-summary dt{font-weight:500;color:var(--pa-mute);font-size:.8rem}
    .pw-access-admin .pa-summary dd{margin:0;white-space:normal;font-weight:650}
    .pw-access-admin .pa-tabs{display:flex;gap:.4rem;overflow-x:auto;scrollbar-width:thin;border-bottom:1px solid var(--pa-line);padding-bottom:.4rem}
    .pw-access-admin .pa-tabs button{flex:0 0 auto;white-space:nowrap}
    .pw-access-admin .pa-tabs button[aria-selected=true]{background:var(--pa-accent);color:var(--pa-panel);border-color:transparent}
    .pw-access-admin .pa-filters{display:flex;flex-wrap:wrap;align-items:end;gap:.6rem}
    .pw-access-admin .pa-filters>*{flex:1 1 8rem}
    .pw-access-admin .pa-filters>:first-child{flex:2 1 16rem}
    .pw-access-admin .pa-filters form{flex-wrap:nowrap}
    .pw-access-admin .pa-filters :is(input,select,button){height:2.75rem;padding-block:0}
    .pw-access-admin fieldset{border:1px solid var(--pa-line);border-radius:.75rem;padding:.8rem;display:flex;flex-direction:column;gap:.7rem;min-width:0}
    .pw-access-admin legend{font-weight:650;padding:0 .3rem}
    @media(max-width:1050px){.pw-access-admin .pa-columns{grid-template-columns:minmax(0,1fr)}}
    </style>
    <div class="pw-access-admin" data-admission-admin>
        <section class="pa-summary" data-access-summary aria-label="Shop access summary">
            <dl>
                <div><dt>Access mode</dt><dd data-summary-mode="{{ $activeMode }}">{{ $modes[$activeMode] }}</dd></div>
                <div><dt>Pending</dt><dd><span data-pending-count="{{ $pending }}">{{ $pending }}</span> applications</dd></div>
                @if($pools)
                    @foreach($pools as $name => $pool)
                        <div><dt>{{ \Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionSeats::LABELS[$name] }} places</dt>
                            <dd data-pool-count="{{ $name }}" data-active="{{ $pool['active'] }}" data-reserved="{{ $pool['reserved'] }}" data-available="{{ $pool['available'] ?? 'unlimited' }}" data-status="{{ $pool['status'] }}">
                                {{ $pool['active'] }} in use · {{ $pool['reserved'] }} held · {{ $pool['available'] === null ? '' : $pool['available'] . ' free · ' }}{{ ucfirst($pool['status']) }}
                            </dd></div>
                    @endforeach
                @else
                    <div><dt>Places</dt><dd role="alert">Unavailable: run the Paywarr migrations.</dd></div>
                @endif
            </dl>
        </section>
        <div class="pa-tabs" role="tablist" aria-label="Shop access">
            @foreach($tabs as $key => $label)
                <button type="button" role="tab" id="pa-tab-{{ $key }}" data-tab="{{ $key }}" aria-controls="pa-panel" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                    tabindex="{{ $tab === $key ? '0' : '-1' }}" wire:click="selectTab('{{ $key }}')"
                    x-on:keydown.arrow-right.prevent="$el.nextElementSibling?.focus()" x-on:keydown.arrow-left.prevent="$el.previousElementSibling?.focus()">{{ $label }}</button>
            @endforeach
        </div>
        <div id="pa-panel" role="tabpanel" aria-labelledby="pa-tab-{{ $tab }}" data-panel="{{ $tab }}" class="pa-stack" wire:key="panel-{{ $tab }}">
            @if($tab === 'applications')
                <div class="pa-columns">
                    <section>
                        <h2>Applications and invitations</h2>
                        <div class="pa-filters">
                            <form wire:submit="searchAddress" class="pa-row">
                                <input type="email" placeholder="Find by exact email" aria-label="Find by exact email" wire:model="lookup" required>
                                <button type="submit">Find</button>
                            </form>
                            <label>Status<select wire:model.live="recordState">
                                @foreach(['pending' => 'Pending', 'invited' => 'Invited', 'approved' => 'Approved', 'declined' => 'Declined', 'revoked' => 'Revoked', 'all' => 'All'] as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select></label>
                        </div>
                        @error('lookup') <p role="alert">{{ $message }}</p> @enderror
                        @include('wizarr::admin.shop-access-detail')
                <div class="pa-list" data-record-list>
                    @forelse($records['items'] as $item)
                        <button type="button" class="pa-record" wire:click="inspectAddress(@js($item['email']))" aria-pressed="{{ $selected === $item['email'] ? 'true' : 'false' }}">
                            <span>{{ $item['email'] }}<br><small>{{ date('M j, Y H:i', $item['created_at']) }}</small></span>
                            <span class="pa-state" data-state="{{ $item['state'] }}">{{ $item['expires_at'] && $item['expires_at'] <= time() ? 'Expired' : ucfirst($item['state']) }}</span>
                        </button>
                    @empty
                        <p>No applications or invitations on this page.</p>
                    @endforelse
                </div>
                <div class="pa-row">
                    @if($cursors)<button type="button" wire:click="changePage(false)">Newer</button>@endif
                    @if($records['next_cursor'])<button type="button" wire:click="changePage(true)">Older</button>@endif
                </div>
                    </section>
                    <div class="pa-stack">
        @if($issue)
            <section>
                <h2>Direct invitation</h2>
                <p>No application needed, even when the form is closed. An invitation grants permission to shop only.</p>
                <form wire:submit="inviteAddress">
                    <label>Recipient email<input type="email" wire:model="address" required maxlength="254"></label>
                    @error('address') <p role="alert">{{ $message }}</p> @enderror
                    <label>Code lifetime in days<input type="number" min="1" max="30" wire:model="days" required></label>
                    @error('days') <p role="alert">{{ $message }}</p> @enderror
                    @if($activeMode === 'public')<p>Codes can only be redeemed in a private shop.</p>@endif
                    <button class="pa-primary" type="submit" wire:loading.attr="disabled">Send invitation</button>
                </form>
            </section>
        @endif
                    </div>
                </div>
            @elseif($tab === 'members')
                <div class="pa-columns">
                    <section data-seat-list>
                        <h2>Members and places</h2>
                        <div class="pa-filters">
                            <label>Search by email<input type="search" wire:model.live.debounce.400ms="seatSearch" placeholder="name@example.com"></label>
                            <label>Pool<select wire:model.live="seatPool"><option value="all">All</option>@foreach(\Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionSeats::LABELS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
                            <label>Status<select wire:model.live="seatState">
                                @foreach(['current' => 'Current', 'active' => 'In use', 'reserved' => 'Held', 'attention' => 'Needs attention', 'review' => 'Payment review', 'released' => 'Ended', 'all' => 'All'] as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select></label>
                        </div>
                        @error('seat') <p role="alert">{{ $message }}</p> @enderror
                        <p data-seat-total="{{ $seatTotal }}">{{ $seatTotal }} {{ $seatTotal === 1 ? 'place' : 'places' }}; payments that need a decision first.</p>
                        <div class="pa-list">
                            @forelse($seatList as $seat)
                                <div class="pa-seat" data-seat="{{ $seat->state }}" data-pool="{{ $seat->pool }}" wire:key="seat-{{ $seat->id }}-{{ $seat->version }}">
                                    <span>
                                        <button type="button" class="pa-link" wire:click="inspectSeat({{ $seat->id }})">{{ $seat->user_id ? ($seatEmails[$seat->user_id] ?? 'Account #' . $seat->user_id) : 'Unused invitation' }}</button><br>
                                        <small>{{ \Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionSeats::LABELS[$seat->pool] ?? $seat->pool }}@if(str_starts_with((string) $seat->scope, 'service:')) · {{ $serviceNames[(int) substr($seat->scope, 8)] ?? 'Service' }}@endif · {{ ucfirst($seat->source) }}
                                            @if($seat->invoice_id) · <a href="{{ url('admin/invoices/' . $seat->invoice_id . '/edit') }}">Invoice #{{ $seat->invoice_id }}</a>@endif
                                            @if($seat->state === 'active') · {{ $seat->expires_at ? 'until ' . gmdate('M j, Y', $seat->expires_at) . ' UTC' : 'until revoked' }}@endif
                                            @if($seat->state === 'reserved' && $seat->reserved_until) · held until {{ gmdate('M j, H:i', $seat->reserved_until) }} UTC @endif
                                            @if($seat->release_reason) · {{ ucfirst($seat->release_reason) }}@endif
                                        </small>
                                    </span>
                                    <span class="pa-row">
                                        <span class="pa-state" data-state="{{ $seat->state === 'review' ? 'declined' : $seat->state }}">{{ ['active' => 'In use', 'reserved' => 'Held', 'review' => 'Payment review', 'released' => 'Ended'][$seat->state] ?? ucfirst($seat->state) }}</span>
                                        @if($configure && $seat->state === 'active' && $seat->live_identity)
                                            <button type="button" wire:click="releaseSeat({{ $seat->id }}, {{ $seat->version }})" wire:confirm="Release this place? Shop access stops; services, invoices and support stay.">Release</button>
                                        @endif
                                        @if($configure && $seat->state === 'active' && $seat->invoice_id)
                                            <button type="button" class="pa-danger" wire:click="resolvePayment({{ $seat->id }}, 'refund', {{ $seat->version }})" wire:confirm="Record a refund made in the payment gateway and end this paid access?">Refunded</button>
                                        @endif
                                        @if($configure && $seat->state === 'review')
                                            <button type="button" class="pa-primary" wire:click="resolvePayment({{ $seat->id }}, 'grant', {{ $seat->version }})" wire:confirm="Grant access for this payment? It needs a free place and a payment that checks out.">Grant</button>
                                            <button type="button" wire:click="resolvePayment({{ $seat->id }}, 'refunded', {{ $seat->version }})" wire:confirm="Mark this payment as refunded or written off and close it for good?">Close as refunded</button>
                                        @endif
                                    </span>
                                </div>
                            @empty
                                <p>No places match.</p>
                            @endforelse
                        </div>
                        @php($lastPage = max(1, (int) ceil($seatTotal / \Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrShopAccess::SEAT_PAGE)))
                        <nav class="pa-row" aria-label="Places pages">
                            @if($seatPage > 1)<button type="button" wire:click="seatPageTo({{ $seatPage - 1 }})">Previous</button>@endif
                            <span data-seat-page="{{ $seatPage }}">Page {{ $seatPage }} of {{ $lastPage }}</span>
                            @if($seatPage < $lastPage)<button type="button" wire:click="seatPageTo({{ $seatPage + 1 }})">Next</button>@endif
                        </nav>
                    </section>
                    <div class="pa-stack">
                        @if($seatDetail)
                            <section aria-label="Selected place" data-seat-detail="{{ $seatDetail->state }}" wire:key="seat-detail-{{ $seatDetail->id }}-{{ $seatDetail->version }}">
                                <h2>{{ $seatDetailEmail ?? 'Unused invitation' }}</h2>
                                <p>{{ \Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionSeats::LABELS[$seatDetail->pool] ?? $seatDetail->pool }} place · {{ ucfirst($seatDetail->source) }} · {{ ['active' => 'In use', 'reserved' => 'Held', 'review' => 'Payment review', 'released' => 'Ended'][$seatDetail->state] ?? $seatDetail->state }}</p>
                                <p>
                                    @if($seatDetail->granted_at) Granted {{ gmdate('M j, Y H:i', $seatDetail->granted_at) }} UTC · @endif
                                    @if($seatDetail->state === 'active') {{ $seatDetail->expires_at ? 'until ' . gmdate('M j, Y H:i', $seatDetail->expires_at) . ' UTC' : 'until revoked' }} @endif
                                    @if($seatDetail->state === 'reserved' && $seatDetail->reserved_until) held until {{ gmdate('M j, H:i', $seatDetail->reserved_until) }} UTC @endif
                                    @if($seatDetail->release_reason) {{ ucfirst($seatDetail->release_reason) }} @endif
                                </p>
                                @if($seatDetail->invoice_id)<p><a href="{{ url('admin/invoices/' . $seatDetail->invoice_id . '/edit') }}">Invoice #{{ $seatDetail->invoice_id }}</a></p>@endif
                            </section>
                        @endif
                        @if($detail)
                            <section aria-label="Selected customer">
                                @include('wizarr::admin.shop-access-detail')
                            </section>
                        @endif
        @if($configure)
            <section>
                <h2>Keep an existing customer</h2>
                <p>Preview a verified Paymenter account before closing the shop. You can revoke its access later.</p>
                <form wire:submit="previewAccount">
                    <div class="pa-row">
                        <input type="number" min="1" wire:model="account" placeholder="Paymenter user ID" aria-label="Paymenter user ID" required>
                        <button type="submit">Preview account</button>
                    </div>
                    @error('account') <p role="alert">{{ $message }}</p> @enderror
                </form>
                @if($preview)
                    <strong>#{{ $preview['id'] }} · {{ $preview['email'] }}</strong>
                    <button type="button" wire:click="retainAccount" wire:confirm="Give this verified account access to the shop?">Keep shop access</button>
                @endif
            </section>
        @endif
                    </div>
                </div>
            @elseif($tab === 'settings')
                <div class="pa-columns">
            <section>
                <h2>Storefront settings</h2>
                <form wire:submit="saveAccess">
                    <label>Access mode
                        <select wire:model.live="mode">
                            @foreach($modes as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    @if($mode === 'application')
                        <label class="pa-row"><input type="checkbox" wire:model="accepting"> Accept applications</label>
                        <label>Questions, one per line<textarea wire:model="questions" rows="4" placeholder="Why would you like to join?"></textarea></label>
                        <p>Up to five questions. Each answer is required.</p>
                    @endif
                    @error('questions') <p role="alert">{{ $message }}</p> @enderror
                    @if($mode !== $activeMode)
                        <p role="alert">{{ $mode === 'public' ? 'Anyone will be able to browse and buy under normal checkout rules.' : 'Only approved customers and authorized staff can shop. Existing customers are not automatically approved. Invoices and support remain available.' }}</p>
                        <label>Type {{ $mode }} to confirm<input type="text" autocomplete="off" wire:model="confirmation" required></label>
                    @endif
                    @error('confirmation') <p role="alert">{{ $message }}</p> @enderror
                    <button class="pa-primary" type="submit" wire:loading.attr="disabled">Save shop access</button>
                </form>
            </section>
                    <div class="pa-stack">
                        @if($pools)
                            <section data-capacity>
                                <h2>Ordinary places</h2>
                                <form wire:submit="saveOrdinary">
                                    <label>Ordinary places (invitations and approvals)<input type="number" min="0" wire:model="ordinaryCapacity" placeholder="Unlimited"></label>
                                    @error('ordinaryCapacity') <p role="alert">{{ $message }}</p> @enderror
                                    <label>Ordinary access lasts (days)<input type="number" min="1" wire:model="ordinaryDays" placeholder="Until revoked"></label>
                                    @error('ordinaryDays') <p role="alert">{{ $message }}</p> @enderror
                                    <p>Empty means unlimited or until revoked; 0 places stops new ones. A full pool hides the application form. Lowering the limit never removes anyone; a new validity applies to new grants only.</p>
                                    <button class="pa-primary" type="submit" wire:loading.attr="disabled">Save ordinary places</button>
                                </form>
                            </section>
                        @endif
                    </div>
                </div>
            @elseif($tab === 'premium')
                <div class="pa-columns">
                    <section data-paid-access>
                        <h2>Premium Access</h2>
                        <p>Sell shop access for a one-time fee, with a product, or both. Plans, prices and billing periods of products are edited in Paymenter. Customers need a verified email and confirmed payment for shop access.</p>
                        <form wire:submit="saveSales">
                            <label>Premium Access<select wire:model.live="paidAccess">
                                @foreach(\Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrShopAccess::PAID_ACCESS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                            </select></label>
                            @error('paidAccess') <p role="alert">{{ $message }}</p> @enderror
                            @if(in_array($paidAccess, ['onetime', 'both'], true))
                                <fieldset data-one-time><legend>One-time Access</legend>
                                    <label>One-time fee<input type="text" inputmode="decimal" wire:model="oneTime.fee" placeholder="25.00"></label>
                                    <label>Fee currency<select wire:model="oneTime.currency"><option value="">Choose</option>
                                        @foreach($currencies as $code)<option value="{{ $code }}">{{ $code }}</option>@endforeach
                                    </select></label>
                                    <label>One-time places<input type="number" min="0" wire:model="oneTimeCapacity" placeholder="Unlimited"></label>
                                    @error('oneTimeCapacity') <p role="alert">{{ $message }}</p> @enderror
                                    <label>One-time access lasts (days)<input type="number" min="1" wire:model="oneTimeDays" placeholder="Until revoked"></label>
                                    @error('oneTimeDays') <p role="alert">{{ $message }}</p> @enderror
                                    <label>Terms of one-time access<textarea rows="4" maxlength="4000" wire:model="oneTime.terms"></textarea></label>
                                    <small>These places are counted apart from ordinary and premium places. The fee is paid once and buys no product; tax follows Paymenter's settings. When access ends, services, invoices and support stay.</small>
                                </fieldset>
                            @endif
                            @if(in_array($paidAccess, ['product', 'both'], true))
                                <fieldset data-premium-products><legend>Services and products</legend>
                                    @forelse($productOptions as $serverId => $service)
                                        <div class="pa-stack" role="group" aria-label="{{ $service['name'] }}" data-premium-service="{{ $serverId }}"><strong>{{ $service['name'] }}</strong>
                                            @foreach($service['products'] as $id => $name)
                                                <label class="pa-row"><input type="checkbox" value="{{ $id }}" wire:model.live="sales.products"> {{ $name }}</label>
                                            @endforeach
                                        </div>
                                    @empty
                                        <p>No product belongs to a service yet. Create products with a server in Paymenter first.</p>
                                    @endforelse
                                    <small>Services are your Paymenter servers, named as there (for example Plex, Emby, Jellyfin or Silo).</small>
                                </fieldset>
                                <fieldset data-premium-capacity><legend>Capacity and purchase limits</legend>
                                    <label>Capacity<select wire:model.live="sales.capacity">
                                        @foreach(\Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionPayments::CAPACITY as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                    </select></label>
                                    @if(($sales['capacity'] ?? 'shared') === 'shared')
                                        <label>Premium places for all services<input type="number" min="0" wire:model="premiumCapacity" placeholder="Unlimited"></label>
                                        @error('premiumCapacity') <p role="alert">{{ $message }}</p> @enderror
                                    @else
                                        @foreach($productOptions as $serverId => $service)
                                            @if(array_intersect(array_map('strval', array_keys($service['products'])), (array) ($sales['products'] ?? [])))
                                                <label>Places for {{ $service['name'] }}<input type="number" min="0" wire:model="premiumLimits.{{ $serverId }}" placeholder="Unlimited"></label>
                                            @endif
                                        @endforeach
                                    @endif
                                    <label class="pa-row"><input type="checkbox" wire:model="sales.multiple"> Customers may buy more than one service</label>
                                    <small>Empty means unlimited. Lowering a limit never removes anyone; it only stops new purchases.</small>
                                </fieldset>
                                <fieldset><legend>Purchase terms</legend><label>Terms the customer accepts when choosing<textarea rows="4" maxlength="4000" wire:model="sales.terms"></textarea></label></fieldset>
                            @endif
                            @if($paidAccess !== 'off')
                                <fieldset><legend>Payment and reservation times</legend>
                                    <label>Place held for an unpaid invoice (minutes)<input type="number" min="5" max="1440" wire:model="sales.hold_minutes"></label>
                                    <label>Wait for pending payments at most (hours)<input type="number" min="1" max="720" wire:model="sales.settle_hours"></label>
                                    <div class="pa-stack" role="group" aria-label="Accepted gateways"><strong>Accepted gateways</strong>
                                        @foreach($gateways as $id => $name)
                                            <label class="pa-row"><input type="checkbox" value="{{ $id }}" wire:model="sales.gateways"> {{ $name }}</label>
                                        @endforeach
                                        <small>Customers can only choose these for the first invoice; account credit is never accepted. Money that still arrives another way goes to payment review. Renewals are ordinary invoices.</small>
                                    </div>
                                </fieldset>
                            @endif
                            @error('sales') <p role="alert">{{ $message }}</p> @enderror
                            <p>{{ $salesMode === 'off' ? 'Premium Access is off: no buy entry is shown.' : 'Changes apply to new purchases. Current places and open payments keep the terms the customer accepted; turning Premium Access off keeps them too.' }}</p>
                            <button class="pa-primary" type="submit" wire:loading.attr="disabled">Save Premium Access</button>
                        </form>
                    </section>
                    <section data-premium-services>
                        <h2>Places per service</h2>
                        @forelse($services as $id => $service)
                            <p data-premium-count="{{ $id }}" data-active="{{ $service['active'] }}" data-reserved="{{ $service['reserved'] }}" data-available="{{ $service['free'] ?? 'unlimited' }}" data-status="{{ $service['status'] }}">
                                <strong>{{ $service['name'] }}</strong>: {{ $service['active'] }} in use · {{ $service['reserved'] }} held · {{ $service['free'] === null ? '' : $service['free'] . ' free · ' }}{{ ucfirst($service['status']) }}
                            </p>
                        @empty
                            <p>No service is on offer.</p>
                        @endforelse
                        <p>Payments that need a decision are in Members &amp; places, filter Payment review.</p>
                    </section>
                </div>
            @else
                <section data-portal-copy>
                    <h2>Portal texts and appearance</h2>
                    <p>Customize the public access page. It uses your active theme. Text is plain text, not HTML.</p>
                    <form wire:submit="saveCopy">
                        @foreach($copyGroups as $group => $fields)
                            <fieldset wire:key="portal-copy-{{ $loop->index }}" data-copy-group="{{ $group }}">
                                <legend>{{ $group }}</legend>
                                <div class="pa-stack pt-3">
                                    @foreach($fields as $key => $field)
                                        <label>{{ $field[0] }}
                                            @if($field[2])
                                                <textarea rows="3" maxlength="4000" wire:model.blur="copy.{{ $key }}"></textarea>
                                            @else
                                                <input type="text" maxlength="800" required wire:model.blur="copy.{{ $key }}">
                                            @endif
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach
                        <section aria-label="Portal preview">
                            <h2>{{ $copy[$mode === 'invite' ? 'title_invite' : 'title_application'] ?? '' }}</h2>
                            <p style="white-space:pre-wrap">{{ $copy[$mode === 'invite' ? 'intro_invite' : ($accepting ? 'intro_open' : 'intro_closed')] ?? '' }}</p>
                            <p style="white-space:pre-wrap">{{ $copy['intro_signin'] ?? '' }}</p>
                            <div class="pa-row"><span class="pa-primary">{{ $copy['sign_in'] ?? '' }}</span><span>{{ $copy['register_heading'] ?? '' }}</span></div>
                        </section>
                        @error('copy') <p role="alert">{{ $message }}</p> @enderror
                        <div class="pa-row">
                            <button class="pa-primary" type="submit" wire:loading.attr="disabled">Save portal texts</button>
                            <button type="button" wire:click="defaultCopy" wire:confirm="Load default texts into the draft? Save to publish them.">Restore defaults</button>
                        </div>
                    </form>
                </section>
            @endif
        </div>
    </div>
</x-filament-panels::page>
