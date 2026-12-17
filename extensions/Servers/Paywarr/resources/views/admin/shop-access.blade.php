<x-filament-panels::page>
    <style>
    .pw-access-admin{--pa-line:var(--studio-line,var(--gray-200,GrayText));--pa-panel:var(--studio-panel,var(--gray-50,Canvas));--pa-soft:var(--studio-bg,var(--gray-100,ButtonFace));--pa-mute:var(--studio-muted,var(--gray-600,GrayText));--pa-accent:var(--studio-accent,var(--primary-700,LinkText));--pa-alert:var(--danger-600,currentColor);display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);align-items:start;gap:1.2rem;font-size:.92rem;line-height:1.5}
    .dark .pw-access-admin{--pa-line:var(--studio-line,var(--gray-700,GrayText));--pa-panel:var(--studio-panel,var(--gray-900,Canvas));--pa-soft:var(--studio-bg,var(--gray-950,ButtonFace));--pa-mute:var(--studio-muted,var(--gray-300,GrayText));--pa-accent:var(--studio-accent,var(--primary-400,LinkText));--pa-alert:var(--danger-400,currentColor)}
    .pw-access-admin section,.pw-access-admin form,.pw-access-admin .pa-stack{display:flex;flex-direction:column;gap:.8rem;min-width:0}
    .pw-access-admin section{border:1px solid var(--pa-line);background:var(--pa-panel);padding:clamp(.95rem,2vw,1.45rem);border-radius:1rem;overflow-wrap:anywhere}
    .pw-access-admin h2{font-size:1.07rem;font-weight:650}
    .pw-access-admin .pa-row{display:flex;align-items:center;gap:.7rem;flex-wrap:wrap}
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
    .pw-access-admin .pa-seat{display:flex;justify-content:space-between;align-items:center;gap:.45rem;flex-wrap:wrap;padding:.55rem .9rem;border:1px solid var(--pa-line);border-radius:.55rem;min-width:0}
    .pw-access-admin .pa-record[aria-pressed=true]{border-color:var(--pa-accent)}
    .pw-access-admin .pa-state{font-size:.8rem;color:var(--pa-accent);border-radius:20px;padding:3px 9px;background:color-mix(in srgb,var(--pa-accent) 10%,transparent)}
    .pw-access-admin .pa-state[data-state=revoked],.pw-access-admin .pa-state[data-state=declined]{color:var(--pa-alert)}
    .pw-access-admin dd{white-space:pre-wrap;margin:.15rem 0 .7rem}
    .pw-access-admin dt{font-weight:600}
    @media(max-width:1050px){.pw-access-admin{grid-template-columns:minmax(0,1fr)}}
    </style>
    <div class="pw-access-admin" data-admission-admin>
        <div class="pa-stack">
            <section>
                <div class="pa-row"><h2>Applications and invitations</h2><span class="pa-state">Live · {{ $modes[$activeMode] }}</span><span class="pa-state" data-pending-count="{{ $pending }}">{{ $pending }} pending</span></div>
                <form wire:submit="searchAddress">
                    <div class="pa-row">
                        <input type="email" placeholder="Find by exact email" aria-label="Find by exact email" wire:model="lookup" required>
                        <button type="submit">Find</button>
                    </div>
                    @error('lookup') <p role="alert">{{ $message }}</p> @enderror
                </form>
                @if($detail)
                    <section wire:key="decision-{{ $detail['version'] }}-{{ hash('sha256', $detail['email']) }}">
                        <div class="pa-row"><strong>{{ $detail['email'] }}</strong><span class="pa-state" data-state="{{ $detail['state'] }}">{{ ucfirst($detail['state']) }}</span></div>
                        <p>Updated {{ date('M j, Y H:i', $detail['updated_at']) }}
                            @if($detail['user_id']) · Account #{{ $detail['user_id'] }} @endif
                        </p>
                        @if($detail['state'] === 'approved' && $seatStatus === 'expired')
                            <p role="alert" data-seat-status="expired">Access ended: the place expired or was released.</p>
                        @elseif($liveSeat && $liveSeat->expires_at)
                            <p data-seat-expires>Access until {{ gmdate('M j, Y H:i', $liveSeat->expires_at) }} UTC</p>
                        @endif
                        @if($detail['expires_at'])
                            <p>{{ $detail['expires_at'] <= time() ? 'Expired' : 'Expires' }} {{ gmdate('M j, H:i', $detail['expires_at']) }} UTC</p>
                        @endif
                        @if($detail['answers'])
                            <dl>
                                @foreach($detail['answers'] as $question => $answer)
                                    <dt>{{ $question }}</dt><dd>{{ $answer }}</dd>
                                @endforeach
                            </dl>
                        @endif
                        @if($detail['version'] !== $selectedVersion)
                            <p role="alert">This record changed. Select it again to review the latest version.</p>
                        @else
                            <div class="pa-row">
                                @if($detail['state'] === 'pending')
                                    @if($issue)<button type="button" class="pa-primary" wire:click="reviewDecision('approve')" wire:confirm="Approve this application and email an invitation code?">Approve and invite</button>@endif
                                    @if($update)<button type="button" class="pa-danger" wire:click="reviewDecision('decline')" wire:confirm="Decline this application and notify the applicant?">Decline</button>@endif
                                @endif
                                @if($issue && $detail['state'] === 'invited')
                                    <button type="button" class="pa-primary" wire:click="reviewDecision('resend')" wire:confirm="Replace the previous code and send a new one?">Issue new code</button>
                                @endif
                                @if($update && in_array($detail['state'], ['invited', 'approved'], true))
                                    <button type="button" class="pa-danger" wire:click="reviewDecision('revoke')" wire:confirm="Withdraw shop access or the unused code? Existing services and invoices will be kept.">Revoke</button>
                                @endif
                                @if($configure && $detail['user_id'] === null && in_array($detail['state'], ['declined', 'revoked'], true))
                                    <button type="button" wire:click="maintainRecord('reopen')" wire:confirm="Return this record to review? No invitation or access will be granted.">Reopen for review</button>
                                @endif
                                @if($configure && $detail['state'] === 'revoked' && $detail['user_id'])
                                    <button type="button" class="pa-primary" wire:click="maintainRecord('restore')" wire:confirm="Restore shop access immediately for verified account #{{ $detail['user_id'] }}?">Restore shop access</button>
                                @endif
                                @if($configure && $detail['state'] === 'approved' && $liveSeat)
                                    <button type="button" wire:click="maintainRecord('release')" wire:confirm="End this customer's place now? Shop access stops; services, invoices and support stay. You can renew it later.">Release place</button>
                                @endif
                                @if($configure && $detail['state'] === 'approved' && $seatStatus === 'expired' && !$liveSeat)
                                    <button type="button" class="pa-primary" wire:click="maintainRecord('renew')" wire:confirm="Give this customer a new ordinary place with the current validity?">Renew access</button>
                                @endif
                                @if($configure && $detail['answers'] && $detail['state'] !== 'pending')
                                    <button type="button" class="pa-danger" wire:click="maintainRecord('erase')" wire:confirm="Permanently delete the saved questions and answers? The decision and shop access will stay unchanged.">Delete answers</button>
                                @endif
                            </div>
                        @endif
                    </section>
                @endif
                <div class="pa-list">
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
            @if($configure && $pools)
                <section data-seat-list>
                    <h2>Places</h2>
                    <p>Newest first; payments that need a decision on top. Releasing a place stops shop access only.</p>
                    <div class="pa-list">
                        @forelse($seatList as $seat)
                            <div class="pa-seat" data-seat="{{ $seat->state }}" data-pool="{{ $seat->pool }}">
                                <span>{{ $seat->user_id ? ($seatEmails[$seat->user_id] ?? 'Account #' . $seat->user_id) : 'Unused invitation' }}<br>
                                    <small>{{ ucfirst($seat->pool) }} · {{ ucfirst($seat->source) }}
                                        @if($seat->invoice_id) · <a href="{{ url('admin/invoices/' . $seat->invoice_id . '/edit') }}">Invoice #{{ $seat->invoice_id }}</a>@endif
                                        @if($seat->state === 'active') · {{ $seat->expires_at ? 'until ' . gmdate('M j, Y', $seat->expires_at) . ' UTC' : 'until revoked' }}@endif
                                        @if($seat->state === 'reserved' && $seat->reserved_until) · held until {{ gmdate('M j, H:i', $seat->reserved_until) }} UTC @endif
                                        @if($seat->release_reason) · {{ ucfirst($seat->release_reason) }}@endif
                                    </small></span>
                                <span class="pa-row">
                                    <span class="pa-state" data-state="{{ $seat->state === 'review' ? 'declined' : $seat->state }}">{{ ucfirst($seat->state) }}</span>
                                    @if($seat->live_identity && !($seat->invoice_id && $seat->state === 'reserved'))
                                        <button type="button" wire:click="releaseSeat({{ $seat->id }})" wire:confirm="Release this place? Shop access stops; services, invoices and support stay.">Release</button>
                                    @endif
                                    @if($seat->state === 'active' && $seat->invoice_id)
                                        <button type="button" class="pa-danger" wire:click="resolvePayment({{ $seat->id }}, 'refund')" wire:confirm="Record a refund made in the payment gateway and end this paid access?">Refunded</button>
                                    @endif
                                    @if($seat->state === 'review')
                                        <button type="button" class="pa-primary" wire:click="resolvePayment({{ $seat->id }}, 'grant')" wire:confirm="Grant access for this payment? It needs a free place and a fully paid invoice.">Grant</button>
                                        <button type="button" wire:click="resolvePayment({{ $seat->id }}, 'refunded')" wire:confirm="Mark this payment as refunded in the gateway and close it?">Refunded</button>
                                    @endif
                                </span>
                            </div>
                        @empty
                            <p>No places in use yet.</p>
                        @endforelse
                    </div>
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
            @if($configure)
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
                @if($pools)
                <section data-capacity>
                    <h2>Places</h2>
                    <div class="pa-row">
                        @foreach($pools as $name => $pool)
                            <span class="pa-state" data-pool-count="{{ $name }}" data-active="{{ $pool['active'] }}" data-reserved="{{ $pool['reserved'] }}" data-available="{{ $pool['available'] ?? 'unlimited' }}">
                                {{ ucfirst($name) }}: {{ $pool['active'] }} in use · {{ $pool['reserved'] }} held · {{ $pool['available'] === null ? 'unlimited' : $pool['available'] . ' free' }}
                            </span>
                        @endforeach
                        <span class="pa-state" data-pending-indicator>{{ $pending }} pending applications (not counted)</span>
                    </div>
                    <form wire:submit="saveOrdinary">
                        <label>Ordinary places (invitations and approvals)<input type="number" min="0" wire:model="ordinaryCapacity" placeholder="Unlimited"></label>
                        @error('ordinaryCapacity') <p role="alert">{{ $message }}</p> @enderror
                        <label>Ordinary access lasts (days)<input type="number" min="1" wire:model="ordinaryDays" placeholder="Until revoked"></label>
                        @error('ordinaryDays') <p role="alert">{{ $message }}</p> @enderror
                        <p>Empty means unlimited or until revoked; 0 places stops new ones. A full pool hides the application form; existing customers keep access.</p>
                        <button class="pa-primary" type="submit" wire:loading.attr="disabled">Save ordinary places</button>
                    </form>
                </section>
                <section data-paid-access>
                    <h2>Paid access</h2>
                    <p>A one-time fee for shop access, paid on a native invoice. It buys no product, and ending access keeps services, invoices and support.</p>
                    <form wire:submit="saveSales">
                        <label>Paid access<select wire:model.live="sales.mode">
                            @foreach($salesModes as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select></label>
                        <label>Fee<input type="text" inputmode="decimal" wire:model="sales.fee"></label>
                        <label>Currency<select wire:model="sales.currency"><option value="">Choose</option>
                            @foreach($currencies as $code)<option value="{{ $code }}">{{ $code }}</option>@endforeach
                        </select></label>
                        <label>Tax<select wire:model="sales.tax">
                            @foreach($taxModes as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select></label>
                        @if(($sales['mode'] ?? 'off') === 'limited')
                            <label>Premium places<input type="number" min="0" wire:model="premiumCapacity" required></label>
                        @endif
                        @error('premiumCapacity') <p role="alert">{{ $message }}</p> @enderror
                        <label>Paid access lasts (days)<input type="number" min="1" wire:model="premiumDays" placeholder="Until revoked"></label>
                        <label>Place held for an unpaid invoice (minutes)<input type="number" min="5" max="1440" wire:model="sales.hold_minutes"></label>
                        <label>Wait for pending payments at most (hours)<input type="number" min="1" max="720" wire:model="sales.settle_hours"></label>
                        <fieldset class="pa-stack"><legend>Accepted gateways (others and account credit go to review)</legend>
                            @foreach($gateways as $id => $name)
                                <label class="pa-row"><input type="checkbox" value="{{ $id }}" wire:model="sales.gateways"> {{ $name }}</label>
                            @endforeach
                        </fieldset>
                        <label>Terms shown before payment<textarea rows="4" maxlength="4000" wire:model="sales.terms"></textarea></label>
                        @error('sales') <p role="alert">{{ $message }}</p> @enderror
                        <p>Turning paid access off keeps current grants and open payments.</p>
                        <button class="pa-primary" type="submit" wire:loading.attr="disabled">Save paid access</button>
                    </form>
                </section>
                @endif
                <section data-portal-copy>
                    <h2>Portal texts and appearance</h2>
                    <p>Customize the public access page. It uses your active theme. Text is plain text, not HTML.</p>
                    <form wire:submit="saveCopy">
                        @foreach($copyGroups as $group => $fields)
                            <details wire:key="portal-copy-{{ $loop->index }}" @if($loop->first) open @endif>
                                <summary class="font-semibold cursor-pointer">{{ $group }}</summary>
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
                            </details>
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
