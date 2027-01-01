<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Hosts;

use Paymenter\Extensions\Servers\BloxentHosting\Host;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
use Paymenter\Extensions\Servers\BloxentHosting\Refused;

/** cPanel & WHM, over the WHM API 1. */
class Cpanel extends Host
{
    public const string NAME = 'cPanel';

    public const string HELP = 'In WHM under Development, Manage API Tokens: make a token that may list, create, suspend, change and terminate accounts, set passwords and create user sessions.';

    public const string AT = 'https://host.example.com:2087';

    public const array FIELDS = ['user' => ['User of WHM', 'text', 'root, or the name of your reseller.'], 'key' => ['API token', 'password', 'It can make and delete accounts: give it to nobody.']];

    public const bool DOMAIN = true;

    public const array CAN = ['word', 'door'];

    private function whm(string $do, array $with = [], bool $read = false): array
    {
        $web = $this->web()->withHeaders(['Authorization' => 'whm '.$this->is('user').':'.$this->is('key')])->timeout($read ? 30 : 180);
        // Everything goes in the body, so that no password ends in the log of a server.
        $said = $this->send(fn ($w) => $w->asForm()->post($this->at()."/json-api/$do", ['api.version' => 1] + $with), $web);
        if (! $said->ok() || $said->json('metadata.result') === null) {
            throw $this->no($said, in_array($said->status(), [401, 403], true) ? 'the user or the token is wrong' : $said->json('cpanelresult.error'));
        }
        if ((int) $said->json('metadata.result') !== 1) {
            throw new Refused('cPanel said: '.self::short((string) $said->json('metadata.reason')));
        }

        return (array) $said->json('data');
    }

    public function hello(): string
    {
        $this->whm('listpkgs', read: true);

        return 'cPanel '.($this->whm('version', read: true)['version'] ?? '');
    }

    public function keys(): array
    {
        return ['plan'];
    }

    public function choices(): array
    {
        $all = array_column($this->whm('listpkgs', read: true)['pkg'] ?? [], 'name');

        return ['plan' => ['Package', array_combine($all, $all), 'As you made it in WHM under Packages.']];
    }

    private function sum(Account $one): ?array
    {
        try {
            return $this->whm('accountsummary', ['user' => $one->login], true)['acct'][0] ?? null;
        } catch (Refused $e) {
            if (preg_match('/does not exist|no such|not found|invalid user/i', $e->getMessage())) {
                return null;
            }
            throw $e;
        }
    }

    public function there(Account $one): bool
    {
        return $this->sum($one) !== null;
    }

    public function make(Account $one): void
    {
        $this->whm('createacct', ['username' => $one->login, 'domain' => $one->domain, 'plan' => $one->want('plan'), 'password' => $one->word, 'contactemail' => $one->service->user->email]);
    }

    public function shape(Account $one): void
    {
        $is = $this->sum($one) ?? throw new Refused("$one->login is not there any longer.");
        if ($one->want('plan') && ($is['plan'] ?? null) !== $one->want('plan')) {
            $this->whm('changepackage', ['user' => $one->login, 'pkg' => $one->want('plan')]);
        }
    }

    public function hold(Account $one): void
    {
        $this->whm('suspendacct', ['user' => $one->login, 'reason' => 'Suspended by the shop']);
    }

    public function free(Account $one): void
    {
        $this->whm('unsuspendacct', ['user' => $one->login]);
    }

    public function wipe(Account $one): bool
    {
        $this->there($one) && $this->whm('removeacct', ['username' => $one->login]);

        return true;
    }

    public function look(Account $one): array
    {
        $is = $this->sum($one) ?? throw new Refused("$one->login is not there any longer.");
        $flow = $this->whm('showbw', ['searchtype' => 'user', 'search' => '^'.$one->login.'$'], true)['acct'][0] ?? [];

        return ['meters' => array_values(array_filter([
            ['disk', self::bytes($is['diskused'] ?? 0) ?? 0, self::bytes($is['disklimit'] ?? null), 'bytes'],
            $flow ? ['flow', (int) ($flow['totalbytes'] ?? 0), ($limit = self::bytes($flow['limit'] ?? 0)) ? $limit : null, 'bytes'] : null,
        ])), 'facts' => array_filter(['plan' => (string) ($is['plan'] ?? ''), 'ip' => (string) ($is['ip'] ?? '')]), 'on' => ! ($is['suspended'] ?? false)];
    }

    public function page(): string
    {
        return $this->is('page') ?: str_replace([':2087', ':2086'], [':2083', ':2082'], $this->at());
    }

    public function word(Account $one, string $new): void
    {
        $this->whm('passwd', ['user' => $one->login, 'password' => $new, 'db_pass_update' => 1]);
    }

    public function door(Account $one): string
    {
        return (string) ($this->whm('create_user_session', ['user' => $one->login, 'service' => 'cpaneld'])['url'] ?? throw new Refused('cPanel gave no address to sign in.'));
    }
}
