<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Hosts;

use Paymenter\Extensions\Servers\BloxentHosting\Host;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
use Paymenter\Extensions\Servers\BloxentHosting\Refused;

/** HestiaCP, over its REST API. The commands are those of its command line. */
class Hestia extends Host
{
    public const string NAME = 'HestiaCP';

    public const string HELP = "On the server as root: v-add-access-key 'admin' '*' shop json. Then allow the address of your shop in Hestia under Server, Configure, Security, System, API.";

    public const string AT = 'https://host.example.com:8083';

    public const array FIELDS = ['user' => ['Access key', 'text', 'The first of the two.'], 'key' => ['Secret key', 'password', 'The second one.']];

    public const bool DOMAIN = true;

    public const array CAN = ['word'];

    /** @param list<int> $fine codes that are as good as done */
    private function run(string $do, array $with = [], array $fine = []): mixed
    {
        $all = ['access_key' => $this->is('user'), 'secret_key' => $this->is('key'), 'cmd' => $do];
        foreach (array_values($with) as $i => $one) {
            $all['arg'.($i + 1)] = (string) $one;
        }
        $said = $this->send(fn ($w) => $w->asForm()->timeout(180)->post($this->at().'/api/', $all));
        $code = $said->header('Hestia-Exit-Code');
        if ($code === '') {
            throw $this->no($said, 'this is not the API of Hestia');
        }
        if ((int) $code !== 0 && ! in_array((int) $code, $fine, true)) {
            throw new Refused('HestiaCP said: '.self::short($said->body()), '', (int) $code);
        }

        return $said->json() ?? $said->body();
    }

    public function hello(): string
    {
        $this->run('v-list-user-packages', ['json']);

        return 'HestiaCP';
    }

    public function keys(): array
    {
        return ['plan'];
    }

    public function choices(): array
    {
        $all = array_keys((array) $this->run('v-list-user-packages', ['json']));

        return ['plan' => ['Package', array_combine($all, $all), 'As you made it in Hestia under Packages.']];
    }

    private function who(Account $one): ?array
    {
        try {
            return ((array) $this->run('v-list-user', [$one->login, 'json']))[$one->login] ?? null;
        } catch (Refused $e) {
            if ($e->getCode() === 3) {
                return null;
            }
            throw $e;
        }
    }

    public function there(Account $one): bool
    {
        return $this->who($one) !== null;
    }

    public function make(Account $one): void
    {
        $this->run('v-add-user', [$one->login, $one->word, $one->service->user->email, $one->want('plan', 'default'), $one->domain]);
    }

    public function shape(Account $one): void
    {
        $is = $this->who($one) ?? throw new Refused("$one->login is not there any longer.");
        if (! $one->memo('domain')) {
            // 4: there already, from a try before.
            $this->run('v-add-domain', [$one->login, $one->domain], [4]);
            $one->note(['domain' => true]);
        }
        if ($one->want('plan') && ($is['PACKAGE'] ?? null) !== $one->want('plan')) {
            $this->run('v-change-user-package', [$one->login, $one->want('plan'), 'yes']);
        }
    }

    public function hold(Account $one): void
    {
        $this->run('v-suspend-user', [$one->login, 'yes'], [5]);
    }

    public function free(Account $one): void
    {
        $this->run('v-unsuspend-user', [$one->login, 'yes'], [6]);
    }

    public function wipe(Account $one): bool
    {
        $this->run('v-delete-user', [$one->login, 'yes'], [3]);

        return true;
    }

    public function look(Account $one): array
    {
        $is = $this->who($one) ?? throw new Refused("$one->login is not there any longer.");
        $mb = 1048576;
        $meters = [['disk', self::bytes($is['U_DISK'] ?? 0, $mb) ?? 0, self::bytes($is['DISK_QUOTA'] ?? null, $mb), 'bytes'], ['flow', self::bytes($is['U_BANDWIDTH'] ?? 0, $mb) ?? 0, self::bytes($is['BANDWIDTH'] ?? null, $mb), 'bytes']];
        foreach (['sites' => 'WEB_DOMAINS', 'mailboxes' => 'MAIL_ACCOUNTS', 'databases' => 'DATABASES'] as $name => $key) {
            $meters[] = [$name, (int) ($is["U_$key"] ?? 0), self::many($is[$key] ?? null), 'count'];
        }

        return ['meters' => $meters, 'facts' => array_filter(['plan' => (string) ($is['PACKAGE'] ?? '')]), 'on' => ($is['SUSPENDED'] ?? 'no') !== 'yes'];
    }

    public function word(Account $one, string $new): void
    {
        $this->run('v-change-user-password', [$one->login, $new]);
    }
}
