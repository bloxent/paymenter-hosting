@php
    use Illuminate\Support\Number;
    use Paymenter\Extensions\Servers\BloxentHosting\Keeper;
    use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
    $t = fn (string $key, array $with = []): string => __("bxhosting::t.$key", $with);
    $size = fn (int|float $is): string => Number::fileSize($is, maxPrecision: 1);
    $can = $host ? $host::CAN : [];
    $moves = in_array($row->state, [Account::MAKING, Account::STUCK], true);
    $on = $row->seen['on'] ?? null;
    [$tone, $says] = match (true) {
        $row->state === Account::PROOF => ['is-wait', 'proof'],
        $moves => ['is-wait', 'making'],
        $row->state === Account::ENDING => ['', 'ending'],
        $row->state === Account::GONE => ['', 'ended'],
        ! $open => ['', 'held'],
        $on === false => ['', in_array('power', $can, true) ? 'off' : 'closed'],
        default => ['is-good', in_array('power', $can, true) ? 'on' : 'ready'],
    };
@endphp
<div class="bx" @if ($moves || $row->state === Account::PROOF) wire:poll.10s.visible @elseif ($open && $part === 'account') wire:init="fresh" wire:poll.60s.visible="fresh" @endif>
    @include('bxhosting::kit')
    @if ($part === 'account' || ! $open)
    <section class="bx-box bx-stack">
        <div class="bx-row is-apart">
            <div style="min-width: 0">
                <h2 class="bx-head" style="overflow-wrap: anywhere"><bdi>{{ $row->domain ?: ($host ? $host::NAME : $row->login) }}</bdi></h2>
                <p role="status" class="bx-state {{ $tone }}">{{ $t($says) }}</p>
            </div>
            @if ($open)
                <div class="bx-row">
                    @if (in_array('door', $can, true))<div><x-button.primary wire:click="door" wire:loading.attr="disabled">{{ $t('door') }}</x-button.primary></div>
                    @elseif (isset($ways['page']))<div><a href="{{ $ways['page'] }}" target="_blank" rel="noopener noreferrer"><x-button.primary type="button" tabindex="-1">{{ $t('visit') }}</x-button.primary></a></div>@endif
                    @if (in_array('power', $can, true))
                        @if ($on === false)<div><x-button.primary wire:click="press('start')" wire:loading.attr="disabled">{{ $t('start') }}</x-button.primary></div>
                        @else<div><x-button.secondary wire:click="press('restart')" wire:loading.attr="disabled">{{ $t('restart') }}</x-button.secondary></div><div><x-button.secondary wire:click="press('stop')" wire:confirm="{{ $t('stop_ask') }}" wire:loading.attr="disabled">{{ $t('stop') }}</x-button.secondary></div>@endif
                    @endif
                </div>
            @endif
        </div>
        @if ($moves)<p>{{ $t($row->state === Account::STUCK ? 'stuck' : 'making_help') }}</p>
        @elseif ($row->state === Account::ENDING && $row->ends_at)<p>{{ $t('ending_help', ['day' => $row->ends_at->isoFormat('LL')]) }}</p>@endif
        @if ($open && ($row->seen['meters'] ?? []))
            <div class="bx-grid" style="--bx-min: 14rem">
                @foreach ($row->seen['meters'] as [$name, $used, $of, $unit])
                    <div class="bx-stack is-close" wire:key="meter-{{ $name }}"><div class="bx-row is-apart"><span class="bx-quiet">{{ $t($name) }}</span><bdi dir="ltr">{{ $unit === 'bytes' ? $size($used) : Number::format($used) }}{{ $of !== null ? ' / '.($unit === 'bytes' ? $size($of) : Number::format($of)) : '' }}</bdi></div>@if ($of)<div class="bx-bar"><i style="--part: {{ min(100, round($used / $of * 100, 1)) }}%"></i></div>@endif</div>
                @endforeach
            </div>
        @endif
        @if ($open && ($facts = array_filter($row->seen['facts'] ?? [])))
            <dl class="bx-facts">@foreach ($facts as $name => $value)<div><dt>{{ $t("fact_$name") }}</dt><dd><bdi>{{ $name === 'since' ? \Illuminate\Support\Carbon::createFromTimestamp((int) $value)->diffForHumans() : $value }}</bdi></dd></div>@endforeach</dl>
        @endif
    </section>

    @if ($row->state === Account::PROOF)
        @php([$name, $value] = Keeper::record($row))
        <section class="bx-box bx-stack">
            <h2 class="bx-head">{{ $t('proof_head') }}</h2>
            <p>{{ $t('proof_help', ['domain' => $row->domain]) }}</p>
            <dl class="bx-stack is-close">
                @foreach (['proof_type' => 'TXT', 'proof_name' => $name, 'proof_value' => $value] as $what => $is)<div class="bx-row is-apart" wire:key="{{ $what }}"><div style="min-width: 0"><dt class="bx-quiet">{{ $t($what) }}</dt><dd style="overflow-wrap: anywhere"><strong><bdi dir="ltr">{{ $is }}</bdi></strong></dd></div>@include('bxhosting::copy', ['is' => $is])</div>@endforeach
            </dl>
            <div class="bx-fit"><x-button.primary wire:click="prove" wire:loading.attr="disabled">{{ $t('proof_look') }}</x-button.primary></div>
        </section>
    @endif

    @if ($open && $ways)
        <section class="bx-box bx-stack">
            <h2 class="bx-head">{{ $t('access') }}</h2>
            <dl class="bx-list">
                @foreach ($ways as $name => $value)
                    @continue($name === 'secret' || $value === '')
                    <div class="bx-row is-apart" wire:key="way-{{ $name }}"><div style="min-width: 0; flex: 1 1 12rem"><dt class="bx-quiet">{{ $t("way_$name") }}</dt><dd style="overflow-wrap: anywhere"><strong><bdi dir="ltr">{{ $value }}</bdi></strong></dd></div>@include('bxhosting::copy', ['is' => $value])</div>
                @endforeach
                @if (isset($ways['secret']) || in_array('word', $can, true))
                    <div class="bx-row is-apart" wire:key="way-word">
                        <div style="min-width: 0; flex: 1 1 12rem"><dt class="bx-quiet">{{ $t(isset($ways['secret']) ? 'way_secret' : 'word') }}</dt><dd style="overflow-wrap: anywhere"><strong><bdi dir="ltr">{{ $word ?? '••••••••••••' }}</bdi></strong></dd></div>
                        <div class="bx-row">
                            <button type="button" class="bx-link" wire:click="reveal">{{ $t($word === null ? 'show' : 'hide') }}</button>
                            @if ($word !== null)@include('bxhosting::copy', ['is' => $word])@endif
                            @if (in_array('word', $can, true))<button type="button" class="bx-link" wire:click="renew" wire:confirm="{{ $t('renew_ask') }}">{{ $t('renew') }}</button>@endif
                        </div>
                    </div>
                @endif
            </dl>
            @if (in_array('word', $can, true))<p class="bx-quiet">{{ $t('word_help') }}</p>@endif
        </section>
    @endif

    @if ($open && ($row->seen['records'] ?? []))
        <section class="bx-box bx-stack">
            <h2 class="bx-head">{{ $t('records') }}</h2>
            <p>{{ $t('records_help', ['domain' => $row->domain]) }}</p>
            <ul class="bx-list">
                @foreach ($row->seen['records'] as [$type, $name, $value])<li class="bx-row is-apart" wire:key="record-{{ $loop->index }}"><div style="min-width: 0; flex: 1 1 12rem"><strong><bdi dir="ltr">{{ $type }} {{ $name }}</bdi></strong><p class="bx-quiet" style="overflow-wrap: anywhere"><bdi dir="ltr">{{ $value }}</bdi></p></div>@include('bxhosting::copy', ['is' => $value])</li>@endforeach
            </ul>
        </section>
    @endif
    @else
        @include('bxhosting::list')
    @endif
</div>
