<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Hosts;

use Paymenter\Extensions\Servers\BloxentHosting\Host;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
use Paymenter\Extensions\Servers\BloxentHosting\Refused;

/** WireGuard with wg-easy 15. An account is a number of devices whose names begin with the login. */
class Wgeasy extends Host
{
    public const string NAME = 'WireGuard (wg-easy)';

    public const string HELP = 'wg-easy 15 or newer. Make an administrator for the shop there, without two-factor sign-in. The makers of wg-easy say that this interface may still change.';

    public const string AT = 'https://vpn.example.com';

    public const array FIELDS = ['user' => ['Administrator', 'text', 'The name you sign in with.'], 'key' => ['Password', 'password', '']];

    public const array SELLS = ['devices' => ['Devices', 'How many a customer may add.', 5]];

    public const array CAN = ['files'];

    public const array LISTS = ['devices' => ['name' => 'text']];

    private function ask(string $how, string $do, array $with = []): \Illuminate\Http\Client\Response
    {
        // It wants to know where a change comes from, once a proxy stands before it.
        $is = parse_url($this->at());
        $from = ($is['scheme'] ?? 'https').'://'.($is['host'] ?? '').(isset($is['port']) ? ":{$is['port']}" : '');
        $said = $this->send(function ($w) use ($how, $do, $with, $from) {
            $w = $w->withBasicAuth($this->is('user'), $this->is('key'))->withHeaders(['Origin' => $from]);

            return $how === 'GET' ? $w->get($this->at()."/api/$do", $with) : $w->send($how, $this->at()."/api/$do", $with ? ['json' => $with] : []);
        });
        if (! $said->successful()) {
            throw $this->no($said, $said->status() === 401 ? 'the name or the password is wrong' : null);
        }

        return $said;
    }

    public function hello(): string
    {
        $is = $this->ask('GET', 'client')->json();
        is_array($is) || throw new Refused('This is not wg-easy 15.');

        return 'wg-easy';
    }

    /** @return list<array<string, mixed>> */
    private function mine(Account $one): array
    {
        $all = [];
        for ($page = 1; $page <= 20; $page++) {
            $is = $this->ask('GET', 'client', ['filter' => $one->login, 'page' => $page, 'pageSize' => 100])->json();
            is_array($is) || throw new Refused('This is not wg-easy 15.');
            // Before: a plain list of all. Now: pages.
            $now = array_is_list($is) ? $is : (array) ($is['clients'] ?? []);
            $all = [...$all, ...$now];
            if (array_is_list($is) || count($now) < 100) {
                break;
            }
        }

        return array_values(array_filter($all, fn (array $c): bool => str_starts_with((string) ($c['name'] ?? ''), $one->login.' ')));
    }

    public function there(Account $one): bool
    {
        // Nothing is made before the first device.
        return false;
    }

    public function make(Account $one): void
    {
        $this->hello();
    }

    public function hold(Account $one): void
    {
        foreach ($this->mine($one) as $c) {
            ($c['enabled'] ?? true) && $this->ask('POST', 'client/'.(int) $c['id'].'/disable');
        }
    }

    public function free(Account $one): void
    {
        foreach ($this->mine($one) as $c) {
            ($c['enabled'] ?? false) || $this->ask('POST', 'client/'.(int) $c['id'].'/enable');
        }
    }

    public function wipe(Account $one): bool
    {
        foreach ($this->mine($one) as $c) {
            $this->ask('DELETE', 'client/'.(int) $c['id']);
        }

        return true;
    }

    public function look(Account $one): array
    {
        $all = $this->mine($one);

        return ['meters' => [['devices', count($all), $this->most($one, 'devices'), 'count'], ['flow', (int) array_sum(array_map(fn (array $c): int => (int) ($c['transferRx'] ?? 0) + (int) ($c['transferTx'] ?? 0), $all)), null, 'bytes']], 'on' => ! $one->held];
    }

    public function ways(Account $one): array
    {
        return [];
    }

    public function most(Account $one, string $list): ?int
    {
        return max(1, (int) $one->want('devices', 5));
    }

    public function list(Account $one, string $list): array
    {
        return array_map(function (array $c) use ($one): array {
            $seen = strtotime((string) ($c['latestHandshakeAt'] ?? '')) ?: null;

            return ['id' => (string) $c['id'], 'name' => substr((string) $c['name'], strlen($one->login) + 1), 'used' => (int) ($c['transferRx'] ?? 0) + (int) ($c['transferTx'] ?? 0), 'on' => $seen ? $seen > time() - 180 : false, 'file' => true];
        }, $this->mine($one));
    }

    public function add(Account $one, string $list, array $with): array
    {
        $name = trim((string) preg_replace('/[^\p{L}\p{N} ._-]/u', '', mb_substr($with['name'] ?? '', 0, 40)));
        if ($name === '') {
            throw new Refused('This name does not work.', 'name_wrong');
        }
        if (in_array(mb_strtolower($name), array_map(mb_strtolower(...), array_column($this->list($one, $list), 'name')), true)) {
            throw new Refused('There is a device of this name already.', 'taken');
        }
        $this->ask('POST', 'client', ['name' => "$one->login $name", 'expiresAt' => null]);

        return [];
    }

    private function id(Account $one, string $id): int
    {
        return in_array($id, array_map(fn (array $c): string => (string) $c['id'], $this->mine($one)), true) ? (int) $id : throw new Refused('This is not there any longer.', 'lost');
    }

    public function drop(Account $one, string $list, string $id): void
    {
        $this->ask('DELETE', 'client/'.$this->id($one, $id));
    }

    public function file(Account $one, string $id): array
    {
        $is = $this->ask('GET', 'client/'.$this->id($one, $id).'/configuration')->body();
        str_contains($is, '[Interface]') || throw new Refused('wg-easy gave no settings for this device.');

        // Programs for WireGuard take the name of the file as the name of the connection, and only 15 signs of it.
        return [$one->login.'-'.$id.'.conf', $is, true];
    }
}
