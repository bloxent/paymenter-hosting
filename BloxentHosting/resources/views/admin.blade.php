@php
    use App\Admin\Resources\{ServerResource, ServiceResource};
    use App\Helpers\ExtensionHelper;
    use Paymenter\Extensions\Servers\BloxentHosting\Admin\Pages\Hosting;
    use Paymenter\Extensions\Servers\BloxentHosting\Host;
    use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
    $size = fn (array $m): string => ($m[3] ?? '') === 'bytes' ? \Illuminate\Support\Number::fileSize($m[1], maxPrecision: 1).($m[2] ? ' of '.\Illuminate\Support\Number::fileSize($m[2], maxPrecision: 1) : '') : $m[1].($m[2] !== null ? ' of '.$m[2] : '').' '.$m[0];
@endphp
<x-filament-panels::page>
@include('bxhosting::look')
<div class="bxy">
    <div class="bxy-set" role="tablist">@foreach (Hosting::TABS as $key => $name)<button type="button" role="tab" class="bxy-key" wire:key="tab-{{ $key }}" aria-selected="{{ $on === $key ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')">{{ $name }}{{ $key === 'servers' && $servers->isNotEmpty() ? ' ('.$servers->count().')' : '' }}</button>@endforeach</div>

    @if ($on === 'accounts')
    <div class="bxy-fields" wire:key="find"><label style="flex: 1 1 16rem">Search<input type="search" wire:model.live.debounce.400ms="search" placeholder="Domain, user name, mail address or number of the service" maxlength="120"></label>
        <label>State<select wire:model.live="state"><option value="">All but deleted</option>@foreach (Hosting::STATES as $key => [$name])<option value="{{ $key }}">{{ $name }}</option>@endforeach</select></label>
        @if ($servers->count() > 1)<label>Server<select wire:model.live="server"><option value="">All</option>@foreach ($servers as $one)<option value="{{ $one->id }}">{{ $one->name }}</option>@endforeach</select></label>@endif</div>
    <section class="bxy-box" wire:key="accounts">@if ($list->isEmpty())<p class="bxy-soft">{{ $search !== '' || $state !== '' || $server !== '' ? 'Nothing fits.' : 'No account yet. The first one appears as soon as a customer has paid for a product that is on one of your servers.' }}</p>@else
        <div class="bxy-wide bxh-list"><table><thead><tr><th>Account</th><th>Customer</th><th>Server</th><th>State</th><th>In use</th><th></th></tr></thead><tbody>
        @foreach ($list as $one)<tr wire:key="acc-{{ $one->id }}">
            <td><b style="overflow-wrap: anywhere">{{ $one->domain ?: $one->login }}</b>@if ($one->domain)<br><span class="bxy-soft">{{ $one->login }}</span>@endif</td>
            <td>@if ($one->service)<a href="{{ ServiceResource::getUrl('edit', ['record' => $one->service_id]) }}" style="text-decoration: underline">{{ $one->service->user?->email }}</a><br><span class="bxy-soft">{{ $one->service->product?->name }}</span>@else <span class="bxy-soft">The service is gone</span>@endif</td>
            <td>{{ $one->server?->name ?? 'Taken out' }}<br><span class="bxy-soft">{{ isset(Host::KINDS[$one->kind]) ? Host::KINDS[$one->kind]::NAME : $one->kind }}</span></td>
            <td><span class="bxy-state {{ Hosting::STATES[$one->state][1] ?? 'is-off' }}">{{ $one->held && $one->state === Account::READY ? 'Suspended' : Hosting::STATES[$one->state][0] ?? $one->state }}</span>@if ($one->said)<br><span class="bxy-soft" style="overflow-wrap: anywhere">{{ $one->said }}</span>@elseif ($one->state === Account::ENDING && $one->ends_at)<br><span class="bxy-soft">On {{ $one->ends_at->format('j M Y') }}</span>@elseif ($one->memo('owes'))<br><span class="bxy-soft">A change is still to be sent</span>@endif</td>
            <td>@foreach (array_slice($one->seen['meters'] ?? [], 0, 2) as $m)<span class="bxy-soft" style="white-space: nowrap">{{ $size($m) }}</span>@if (! $loop->last)<br>@endif @endforeach</td>
            <td class="is-sum">@if ($may && $one->state !== Account::GONE){{ ($this->againAction)(['id' => $one->id, 'ready' => in_array($one->state, [Account::READY, Account::PROOF], true) && ! $one->said]) }}@endif</td></tr>@endforeach
        </tbody></table></div>@if ($rest)<div><button type="button" class="bxy-key" wire:click="$set('more', {{ $more + 1 }})">Show more</button></div>@endif @endif</section>

    @elseif ($on === 'servers')
    <div class="bxy-two" wire:key="servers" style="align-items: stretch">
    @forelse ($servers as $one)
    @php($set = ExtensionHelper::settingsToArray($one->settings)) @php($kind = Host::KINDS[$set['kind'] ?? ''] ?? null) @php($has = $counts->get($one->id, collect())->pluck('many', 'state'))
    <section class="bxy-box" wire:key="server-{{ $one->id }}">
        <div class="bxy-row"><h2>{{ $one->name }}</h2><span class="bxy-state {{ $has->get(Account::STUCK) ? 'is-bad' : ($kind && $one->enabled ? 'is-on' : 'is-off') }}">{{ $has->get(Account::STUCK) ? $has->get(Account::STUCK).' to look at' : (! $kind ? 'Not set up yet' : ($one->enabled ? 'In use' : 'Turned off')) }}</span></div>
        <dl class="bxy-facts"><dt>System</dt><dd>{{ $kind ? $kind::NAME : 'Not chosen yet' }}</dd><dt>Address</dt><dd>{{ $set['url'] ?? $set['ssh'] ?? '' }}</dd><dt>Accounts</dt><dd>{{ (int) $has->sum() }}</dd><dt>Products</dt><dd>{{ $products->get($one->id, collect())->pluck('name')->implode(', ') ?: 'None yet' }}</dd></dl>
        @if ($may)<div class="bxy-set" style="gap: .5rem">{{ ($this->testAction)(['id' => $one->id]) }}@if (ServerResource::canEdit($one))<a class="bxy-key" href="{{ ServerResource::getUrl('edit', ['record' => $one]) }}">Change</a>@endif</div>@endif
    </section>
    @empty
    <section class="bxy-box" wire:key="none"><h2>No server yet</h2><p class="bxy-soft">Add one for each of your machines: choose the system, enter the address and the key, and test it. Then choose this server in a product.</p></section>
    @endforelse
    </div>
    @if ($new)<div wire:key="new"><a class="bxy-key" href="{{ $new }}">Add a server</a></div>@endif

    @else
    <p class="bxy-soft" wire:key="about">These systems can be sold. The page of the customer is the same for all of them, in seven languages.@if ($new) Add your server with the extension Hosting and choose the system there.@endif</p>
    @foreach (Hosting::GROUPS as $group => $kinds)
    <section class="bxy-box" wire:key="group-{{ $loop->index }}"><h2>{{ $group }}</h2><div class="bxy-list">@foreach ($kinds as $key)<div wire:key="kind-{{ $key }}"><b>{{ Host::KINDS[$key]::NAME }}</b><br><span class="bxy-soft">{{ Hosting::ABOUT[$key] }}.</span></div>@endforeach</div></section>
    @endforeach
    @if ($new)<div wire:key="new"><a class="bxy-key" href="{{ $new }}">Add a server</a></div>@endif
    @endif
    <p class="bxy-soft" wire:key="by">Bloxent by <a href="https://zrzur.com" target="_blank" rel="noopener" style="text-decoration: underline">zrzur.com</a></p>
</div>
<style>.bxh-list td { vertical-align: top; overflow-wrap: break-word; } a.bxy-key { text-decoration: none; } @media (max-width: 40rem) { .bxh-list table { min-width: 0; } .bxh-list :is(table, tbody) { display: block; } .bxh-list thead { display: none; } .bxh-list tr { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .35rem .75rem; padding-block: .75rem; } .bxh-list tr td { padding: 0; border: 0; overflow-wrap: anywhere; } .bxh-list td:nth-child(1) { order: 1; } .bxh-list td:nth-child(6) { order: 2; } .bxh-list td:nth-child(2) { order: 3; grid-column: 1 / -1; } .bxh-list td:nth-child(4) { order: 4; } .bxh-list td:nth-child(5) { order: 5; text-align: end; } .bxh-list td:nth-child(3) { order: 6; grid-column: 1 / -1; } .bxh-list tr + tr { border-top: 1px solid rgb(128 128 128 / .25); } }</style>
</x-filament-panels::page>
