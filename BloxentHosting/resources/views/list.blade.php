@php
    $rows = $this->rows;
    $most = $host->most($row, $part);
    $fields = $host::LISTS[$part];
@endphp
@if ($once || $code)
    <section class="bx-box bx-stack" role="status" wire:key="once">
        @if ($code)
            <h2 class="bx-head">{{ $t('scan') }}</h2><p>{{ $t('scan_help') }}</p>
            <img src="{{ $code }}" alt="{{ $t('scan') }}" width="280" height="280" style="max-width: 100%; height: auto; background: #fff; border-radius: var(--bx-small)">
        @elseif (isset($once['data']))
            <h2 class="bx-head">{{ $t('once') }}</h2><p>{{ $t('file_help') }}</p>
            <div class="bx-fit"><a href="data:application/octet-stream;base64,{{ base64_encode($once['data']) }}" download="{{ $once['file'] }}"><x-button.primary type="button" tabindex="-1">{{ $t('file') }}</x-button.primary></a></div>
        @else
            <h2 class="bx-head">{{ $t('once') }}</h2><p>{{ $t(isset($once['token']) ? 'token_help' : 'once_help') }}</p>
            <dl class="bx-list">@foreach ($once as $name => $value)<div class="bx-row is-apart" wire:key="once-{{ $name }}"><div style="min-width: 0; flex: 1 1 12rem"><dt class="bx-quiet">{{ $t($name === 'login' ? 'way_login' : $name) }}</dt><dd style="overflow-wrap: anywhere"><strong><bdi dir="ltr">{{ $value }}</bdi></strong></dd></div>@include('bxhosting::copy', ['is' => $value])</div>@endforeach</dl>
        @endif
        <div class="bx-fit"><x-button.secondary wire:click="shut">{{ $t('close') }}</x-button.secondary></div>
    </section>
@endif
<section class="bx-box bx-stack" wire:key="rows">
    <div class="bx-row is-apart"><h2 class="bx-head">{{ $t($part) }}</h2>@if ($rows !== null && $most !== null)<bdi dir="ltr" class="bx-quiet">{{ count($rows) }} / {{ $most }}</bdi>@endif</div>
    @if ($rows === null)<p>{{ $t('silent') }}</p>
    @elseif (! $rows)<p class="bx-quiet">{{ $t("none_$part") }}</p>
    @else
        <ul class="bx-list">
            @foreach ($rows as $one)
                <li class="bx-row is-apart" wire:key="one-{{ md5($one['id']) }}">
                    <div style="min-width: 0; flex: 1 1 14rem">
                        <strong style="overflow-wrap: anywhere"><bdi dir="ltr">{{ $one['name'] }}</bdi></strong>
                        @if (! empty($one['more']))<p class="bx-quiet" style="overflow-wrap: anywhere"><bdi dir="ltr">{{ $one['more'] }}</bdi></p>@endif
                        @if ($part === 'devices' && isset($one['on']))<p class="bx-state {{ $one['on'] ? 'is-good' : '' }}">{{ $t($one['on'] ? 'linked' : 'unlinked') }}</p>@endif
                        @if (isset($one['used']))<p class="bx-quiet"><bdi dir="ltr">{{ $size($one['used']) }}{{ ! empty($one['of']) ? ' / '.$size($one['of']) : '' }}</bdi></p>@endif
                    </div>
                    <div class="bx-row">
                        @if (! empty($one['file']))<button type="button" class="bx-link" wire:click="picture('{{ $one['id'] }}')">{{ $t('scan_show') }}</button><a class="bx-link" href="{{ route('bxhosting.file', [$row->service_id, $one['id']]) }}">{{ $t('file') }}</a>@endif
                        @if ($part === 'tokens')@include('bxhosting::copy', ['is' => $one['id']])@endif
                        @if (! empty($one['word']))<button type="button" class="bx-link" wire:click="change(@js($one['id']))" wire:confirm="{{ $t('renew_ask') }}">{{ $t('renew') }}</button>@endif
                        <button type="button" class="bx-link" style="--bx-go: var(--color-error)" wire:click="drop(@js($one['id']))" wire:confirm="{{ $t("drop_$part") }}">{{ $t('drop') }}</button>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
@if ($rows !== null && ($most === null || count($rows) < $most))
<form class="bx-box bx-stack" wire:submit="put" wire:key="new">
    <h2 class="bx-head">{{ $t("add_$part") }}</h2>
    @if ($fields)
        <div class="bx-grid" style="--bx-min: 12rem; align-items: start">
            @foreach ($fields as $name => $kind)
                @php($label = $t($name === 'name' ? "name_$part" : $name))
                <x-form.input name="new.{{ $name }}" :label="$label" wire:model="new.{{ $name }}" :type="$kind === 'number' ? 'number' : 'text'" :required="$name !== 'size'" maxlength="500" step="any" min="0" :dir="$part === 'devices' ? null : 'ltr'" />
            @endforeach
        </div>
    @endif
    <p class="bx-quiet">{{ $t("help_$part", ['domain' => (string) $row->domain, 'login' => $row->login]) }}</p>
    <div class="bx-fit"><x-button.primary type="submit" wire:loading.attr="disabled">{{ $t('add') }}</x-button.primary></div>
</form>
@endif
