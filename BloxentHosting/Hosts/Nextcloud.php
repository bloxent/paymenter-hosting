<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Hosts;

use Paymenter\Extensions\Servers\BloxentHosting\Host;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
use Paymenter\Extensions\Servers\BloxentHosting\Refused;

/** Nextcloud, over its interface for accounts. */
class Nextcloud extends Host
{
    public const string NAME = 'Nextcloud';

    public const string HELP = 'Sign in to Nextcloud as an administrator, open Settings, Security, and make an app password for the shop.';

    public const string AT = 'https://cloud.example.com';

    public const array FIELDS = ['user' => ['Administrator', 'text', 'The name you sign in with.'], 'key' => ['App password', 'password', 'Not your own password.'], 'group' => ['Group', 'text', 'Optional. Every customer comes into this group.']];

    public const array SELLS = ['storage' => ['Storage in GB', '', 50]];

    public const array CAN = ['word'];

    /** @param list<int> $fine */
    private function ask(string $how, string $do, array $with = [], array $fine = []): array
    {
        $said = $this->send(fn ($w) => $w->withBasicAuth($this->is('user'), $this->is('key'))->withHeaders(['OCS-APIRequest' => 'true'])->asForm()->send($how, $this->at()."/ocs/v1.php/cloud/$do?format=json", $with ? ['form_params' => $with] : []));
        $code = $said->json('ocs.meta.statuscode');
        if ($code === null) {
            throw $this->no($said, $said->status() === 401 ? 'the name or the app password is wrong' : null);
        }
        if ((int) $code !== 100 && (int) $code !== 200 && ! in_array((int) $code, $fine, true)) {
            throw new Refused("Nextcloud said $code: ".self::short((string) $said->json('ocs.meta.message')), '', (int) $code);
        }

        return ['code' => (int) $code] + (array) $said->json('ocs.data');
    }

    public function hello(): string
    {
        // Only an administrator may read this list.
        $this->ask('GET', 'groups');
        if ($this->is('group') !== '') {
            $this->group();
        }

        return 'Nextcloud';
    }

    private function group(): void
    {
        // 102: there already.
        $this->ask('POST', 'groups', ['groupid' => $this->is('group')], [102]);
    }

    private function who(Account $one): ?array
    {
        $is = $this->ask('GET', 'users/'.rawurlencode($one->login), [], [404, 998]);

        return in_array($is['code'], [404, 998], true) ? null : $is;
    }

    public function there(Account $one): bool
    {
        return $this->who($one) !== null;
    }

    public function make(Account $one): void
    {
        $user = $one->service->user;
        $this->is('group') !== '' && $this->group();
        $this->ask('POST', 'users', ['userid' => $one->login, 'password' => $one->word, 'displayName' => trim("$user->first_name $user->last_name") ?: $one->login, 'email' => $user->email, 'quota' => self::gb($one)] + ($this->is('group') !== '' ? ['groups' => [$this->is('group')]] : []));
        $one->note(['quota' => self::gb($one)]);
    }

    private static function gb(Account $one): string
    {
        return max(1, (int) $one->want('storage', 50)).' GB';
    }

    public function shape(Account $one): void
    {
        if ($one->memo('quota') !== self::gb($one)) {
            $this->ask('PUT', 'users/'.rawurlencode($one->login), ['key' => 'quota', 'value' => self::gb($one)]);
            $one->note(['quota' => self::gb($one)]);
        }
    }

    public function hold(Account $one): void
    {
        $this->ask('PUT', 'users/'.rawurlencode($one->login).'/disable');
    }

    public function free(Account $one): void
    {
        $this->ask('PUT', 'users/'.rawurlencode($one->login).'/enable');
    }

    public function wipe(Account $one): bool
    {
        $this->there($one) && $this->ask('DELETE', 'users/'.rawurlencode($one->login));

        return true;
    }

    public function look(Account $one): array
    {
        $is = $this->who($one) ?? throw new Refused("$one->login is not there any longer.");
        $of = $is['quota']['quota'] ?? null;

        return ['meters' => [['storage', (int) ($is['quota']['used'] ?? 0), is_numeric($of) && $of > 0 ? (int) $of : self::bytes($of), 'bytes']], 'on' => filter_var($is['enabled'] ?? true, FILTER_VALIDATE_BOOL)];
    }

    public function ways(Account $one): array
    {
        return parent::ways($one) + ['webdav' => $this->page().'/remote.php/dav/files/'.$one->login.'/'];
    }

    public function word(Account $one, string $new): void
    {
        $this->ask('PUT', 'users/'.rawurlencode($one->login), ['key' => 'password', 'value' => $new]);
    }
}
