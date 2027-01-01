<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Hosts;

use Paymenter\Extensions\Servers\BloxentHosting\Host;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
use Paymenter\Extensions\Servers\BloxentHosting\Refused;

/** OpenVPN Access Server 3, over its web API. */
class Openvpn extends Host
{
    public const string NAME = 'OpenVPN Access Server';

    public const string HELP = 'Version 3 or newer. Make an administrator of its own for the shop, without a code from an app. Every connected customer uses up one connection of your licence.';

    public const string AT = 'https://vpn.example.com';

    public const array FIELDS = ['user' => ['Administrator', 'text', ''], 'key' => ['Password', 'password', ''], 'group' => ['Group', 'text', 'Optional. An existing group into which every customer comes.']];

    public const array SELLS = ['devices' => ['Devices', 'How many a customer may add. Each gets a file of its own.', 5], 'auto' => ['Connect without a password', 'The file alone is enough then. Whoever has it is in.', false]];

    public const array CAN = ['word'];

    public const array LISTS = ['devices' => ['name' => 'text']];

    private ?string $in = null;

    private function ask(string $do, ?array $with, string $how = 'POST'): mixed
    {
        $this->in ??= (function (): string {
            $said = $this->send(fn ($w) => $w->post($this->at().'/api/auth/login/userpassword', ['username' => $this->is('user'), 'password' => $this->is('key'), 'request_admin' => true]));

            return $said->ok() && is_string($said->json('auth_token')) ? $said->json('auth_token') : throw $this->no($said, 'the name or the password is wrong, or a code from an app is asked for');
        })();
        $said = $this->send(fn ($w) => $w->withHeaders(['X-OpenVPN-As-AuthToken' => $this->in])->send($how, $this->at()."/api/$do", $with === null ? [] : ['json' => $with ?: (object) []]));
        if (! $said->successful()) {
            throw $this->no($said, self::short(is_string($said->json('detail')) ? $said->json('detail') : json_encode($said->json('detail') ?? $said->json() ?? '')));
        }

        if (str_ends_with($do, '/list') && ! is_array($said->json('profiles'))) {
            throw $this->no($said, 'this is not the web API of OpenVPN Access Server 3');
        }

        return $said->json() ?? $said->body();
    }

    public function hello(): string
    {
        $this->ask('users/list', []);

        return 'OpenVPN Access Server';
    }

    private function who(Account $one): ?array
    {
        foreach ((array) ($this->ask('users/list', ['users' => [$one->login]])['profiles'] ?? []) as $is) {
            if (($is['name'] ?? null) === $one->login) {
                return $is;
            }
        }

        return null;
    }

    public function there(Account $one): bool
    {
        return $this->who($one) !== null;
    }

    public function make(Account $one): void
    {
        $this->ask('users/create', ['name' => $one->login, 'admin' => false, 'auth_method' => 'local'] + ($this->is('group') !== '' ? ['group' => $this->is('group')] : []));
    }

    public function shape(Account $one): void
    {
        if (! $one->memo('word')) {
            $this->word($one, (string) $one->word);
            $one->note(['word' => true]);
        }
        $this->ask('userprop/set', [['name' => $one->login, 'autologin' => (bool) $one->want('auto', false)]]);
    }

    public function hold(Account $one): void
    {
        $this->ask('userprop/set', [['name' => $one->login, 'deny' => true]]);
        $this->ask('vpn/client/disconnect', ['users' => [$one->login], 'reason' => 'Suspended by the shop', 'client_reason' => 'Suspended']);
    }

    public function free(Account $one): void
    {
        $this->ask('userprop/set', [['name' => $one->login, 'deny' => false]]);
    }

    public function wipe(Account $one): bool
    {
        // The files live longer than the user if nobody takes them away.
        foreach ($this->list($one, 'devices') as $is) {
            $this->ask('profiles/delete/'.rawurlencode($is['id']), null);
        }
        if ($this->there($one)) {
            $this->ask('users/delete', ['users' => [$one->login]]);
        }

        return true;
    }

    public function look(Account $one): array
    {
        $is = $this->who($one) ?? throw new Refused("$one->login is not there any longer.");

        // Each property says its value, and from where it has it.
        $deny = $is['deny'] ?? false;

        return ['on' => ! filter_var(is_array($deny) ? $deny['value'] ?? false : $deny, FILTER_VALIDATE_BOOL)];
    }

    public function word(Account $one, string $new): void
    {
        $this->ask('auth/password/change', ['username' => $one->login, 'new_password' => $new]);
    }

    public function most(Account $one, string $list): ?int
    {
        return max(1, (int) $one->want('devices', 5));
    }

    public function list(Account $one, string $list): array
    {
        $all = (array) ($this->ask('profiles/list', ['page_size' => 200, 'offset' => 0, 'filters' => ['username' => ['operation' => 'substring', 'value' => $one->login]]])['profiles'] ?? []);

        return array_values(array_map(fn (array $p): array => ['id' => (string) $p['serial'], 'name' => (string) (($p['comment'] ?? '') ?: $p['serial']), 'more' => (string) ($p['last_used'] ?? '')], array_filter($all, fn (mixed $p): bool => is_array($p) && ($p['username'] ?? null) === $one->login && isset($p['serial']))));
    }

    /** The file is given out this one time. Afterwards it can only be taken away, for example when a phone is lost. */
    public function add(Account $one, string $list, array $with): array
    {
        $name = trim((string) preg_replace('/[^\p{L}\p{N} ._-]/u', '', mb_substr($with['name'] ?? '', 0, 40)));
        if ($name === '') {
            throw new Refused('This name does not work.', 'name_wrong');
        }
        if (in_array(mb_strtolower($name), array_map(mb_strtolower(...), array_column($this->list($one, $list), 'name')), true)) {
            throw new Refused('There is a device of this name already.', 'taken');
        }
        $is = $this->ask('profiles/create', ['username' => $one->login, 'profile_type' => $one->want('auto') ? 'autologin' : 'userlogin', 'tls_crypt_v2' => true, 'comment' => $name]);
        is_string($is) && preg_match('/^\s*remote\s/m', $is) || throw new Refused('The server gave no file.');

        return ['file' => $one->login.'.ovpn', 'data' => $is];
    }

    public function drop(Account $one, string $list, string $id): void
    {
        in_array($id, array_column($this->list($one, $list), 'id'), true) || throw new Refused('This is not there any longer.', 'lost');
        $this->ask('profiles/delete/'.rawurlencode($id), null);
    }
}
