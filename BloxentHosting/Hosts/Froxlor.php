<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Hosts;

use Paymenter\Extensions\Servers\BloxentHosting\Host;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
use Paymenter\Extensions\Servers\BloxentHosting\Refused;

/** Froxlor 2, over its API. */
class Froxlor extends Host
{
    public const string NAME = 'Froxlor';

    public const string HELP = 'In Froxlor under Settings, System settings: allow the use of the API. Then under your name, API keys: make a key.';

    public const string AT = 'https://host.example.com/froxlor';

    public const array FIELDS = ['user' => ['API key', 'text', 'The first of the two.'], 'key' => ['API secret', 'password', 'The second one.']];

    public const bool DOMAIN = true;

    public const array CAN = ['word', 'door'];

    /** What a hosting plan of Froxlor says. */
    private const array PLAN = ['diskspace', 'traffic', 'subdomains', 'emails', 'email_accounts', 'email_forwarders', 'email_quota', 'ftps', 'mysqls'];

    private function ask(string $do, array $with = []): mixed
    {
        $said = $this->send(fn ($w) => $w->withBasicAuth($this->is('user'), $this->is('key'))->timeout(120)->post($this->at().'/api.php', ['command' => $do, 'params' => $with ?: (object) []]));
        if (! $said->successful() || ! is_array($said->json())) {
            throw $this->no($said, self::short((string) ($said->json('status_message') ?? $said->json('message'))));
        }

        return $said->json('data');
    }

    public function hello(): string
    {
        $this->ask('HostingPlans.listing');

        return 'Froxlor';
    }

    public function keys(): array
    {
        return ['plan'];
    }

    public function choices(): array
    {
        $all = [];
        foreach ($this->ask('HostingPlans.listing')['list'] ?? [] as $one) {
            $all[(string) $one['id']] = (string) $one['name'];
        }

        return ['plan' => ['Hosting plan', $all, 'As you made it in Froxlor under Resources, Hosting plans.']];
    }

    private function who(Account $one): ?array
    {
        try {
            return $this->ask('Customers.get', ['loginname' => $one->login]) ?: null;
        } catch (Refused $e) {
            if ($e->getCode() === 404) {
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
        $user = $one->service->user;
        $this->ask('Customers.add', ['email' => $user->email, 'name' => $user->last_name ?: $one->login, 'firstname' => $user->first_name ?: $one->login, 'new_loginname' => $one->login, 'new_customer_password' => $one->word, 'sendpassword' => 0, 'createstdsubdomain' => 0, 'hosting_plan_id' => (int) $one->want('plan')]);
        $one->note(['plan' => $one->want('plan')]);
    }

    public function shape(Account $one): void
    {
        $is = $this->who($one) ?? throw new Refused("$one->login is not there any longer.");
        if (! $one->memo('domain')) {
            try {
                $this->ask('Domains.add', ['domain' => $one->domain, 'customerid' => (int) $is['customerid'], 'isemaildomain' => 1]);
            } catch (Refused $e) {
                // From a try before? Then it is ours.
                $own = preg_match('/exist/i', $e->getMessage()) ? $this->ask('Domains.get', ['domainname' => $one->domain]) : null;
                if ((int) ($own['customerid'] ?? 0) !== (int) $is['customerid']) {
                    throw $e;
                }
            }
            $one->note(['domain' => true]);
        }
        if ($one->want('plan') && $one->memo('plan') !== $one->want('plan')) {
            $plan = $this->ask('HostingPlans.get', ['id' => (int) $one->want('plan')])['value'] ?? [];
            $plan = is_string($plan) ? (array) json_decode($plan, true) : (array) $plan;
            $new = array_intersect_key($plan, array_flip([...self::PLAN, ...array_map(fn (string $k): string => "{$k}_ul", self::PLAN), 'phpenabled', 'perlenabled', 'dnsenabled', 'logviewenabled', 'allowed_phpconfigs', 'email_imap', 'email_pop3']));
            $new && $this->ask('Customers.update', ['loginname' => $one->login] + $new);
            $one->note(['plan' => $one->want('plan')]);
        }
    }

    public function hold(Account $one): void
    {
        $this->ask('Customers.update', ['loginname' => $one->login, 'deactivated' => 1]);
    }

    public function free(Account $one): void
    {
        $this->ask('Customers.update', ['loginname' => $one->login, 'deactivated' => 0]);
    }

    public function wipe(Account $one): bool
    {
        $this->there($one) && $this->ask('Customers.delete', ['loginname' => $one->login, 'delete_userfiles' => 1]);

        return true;
    }

    public function look(Account $one): array
    {
        $is = $this->who($one) ?? throw new Refused("$one->login is not there any longer.");
        $meters = [['disk', self::bytes($is['diskspace_used'] ?? 0, 1024) ?? 0, self::bytes($is['diskspace'] ?? null, 1024), 'bytes'], ['flow', self::bytes($is['traffic_used'] ?? 0, 1024) ?? 0, self::bytes($is['traffic'] ?? null, 1024), 'bytes']];
        foreach (['mailboxes' => 'email_accounts', 'databases' => 'mysqls'] as $name => $key) {
            $meters[] = [$name, (int) ($is["{$key}_used"] ?? 0), self::many($is[$key] ?? null), 'count'];
        }

        return ['meters' => $meters, 'on' => ! (int) ($is['deactivated'] ?? 0)];
    }

    public function word(Account $one, string $new): void
    {
        $this->ask('Customers.update', ['loginname' => $one->login, 'new_customer_password' => $new]);
    }

    public function door(Account $one): string
    {
        $is = $this->ask('Froxlor.generateLoginLink', ['loginname' => $one->login, 'valid_time' => 60]);

        return ($is['base'] ?? throw new Refused('Froxlor gave no address to sign in.')).$is['uri'];
    }
}
