<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Hosts;

use Paymenter\Extensions\Servers\BloxentHosting\Host;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
use Paymenter\Extensions\Servers\BloxentHosting\Refused;

/** mailcow: a domain of the customer, with mailboxes and forwardings that they manage in the shop. */
class Mailcow extends Host
{
    public const string NAME = 'mailcow';

    public const string HELP = 'In mailcow under System, Configuration, Access, API: make a key that may read and write, and allow the address of your shop.';

    public const string AT = 'https://mail.example.com';

    public const array FIELDS = ['key' => ['API key', 'password', 'The one that may read and write.']];

    public const array SELLS = ['storage' => ['Storage in GB', 'For all mailboxes together.', 10], 'mailboxes' => ['Mailboxes', 'How many a customer may make.', 5], 'aliases' => ['Forwardings', 'How many a customer may make.', 20]];

    public const bool DOMAIN = true;

    public const bool PROOF = true;

    public const array LISTS = ['mailboxes' => ['name' => 'text', 'size' => 'number'], 'aliases' => ['name' => 'text', 'to' => 'text']];

    private function ask(string $do, ?array $with = null): mixed
    {
        $said = $this->send(fn ($w) => $with === null ? $w->withHeaders(['X-API-Key' => $this->is('key')])->get($this->at()."/api/v1/$do") : $w->withHeaders(['X-API-Key' => $this->is('key')])->post($this->at()."/api/v1/$do", $with));
        $is = $said->json();
        if (! $said->successful() || ($is === null && trim($said->body()) !== 'null') || (is_array($is) && ($is['type'] ?? '') === 'error')) {
            throw $this->no($said, is_array($is) ? self::msg($is['msg'] ?? '') : null);
        }
        if ($with !== null) {
            // A list of messages, and one that says "danger" means no, although the page says 200.
            foreach (is_array($is) && array_is_list($is) ? $is : [$is] as $one) {
                if (is_array($one) && in_array($one['type'] ?? '', ['danger', 'error'], true)) {
                    throw new Refused('mailcow said: '.self::msg($one['msg'] ?? ''), match (true) {
                        str_contains(self::msg($one['msg'] ?? ''), 'exists') => 'taken',
                        (bool) preg_match('/quota|max_mailbox|max_alias|left/', self::msg($one['msg'] ?? '')) => 'full',
                        default => '',
                    });
                }
            }
        }

        return $is;
    }

    private static function msg(mixed $is): string
    {
        return self::short(is_array($is) ? implode(' ', array_filter(array_map(fn (mixed $one): string => is_scalar($one) ? (string) $one : '', $is))) : (string) $is);
    }

    public function hello(): string
    {
        return 'mailcow '.($this->ask('get/status/version')['version'] ?? '');
    }

    private function dom(Account $one): ?array
    {
        $is = $this->ask('get/domain/'.$one->domain);

        return is_array($is) && ($is['domain_name'] ?? null) === $one->domain ? $is : null;
    }

    public function there(Account $one): bool
    {
        return $this->dom($one) !== null;
    }

    /** @return array<string, int> */
    private static function size(Account $one): array
    {
        $all = max(1, (int) $one->want('storage', 10)) * 1024;

        return ['aliases' => max(0, (int) $one->want('aliases', 20)), 'mailboxes' => max(1, (int) $one->want('mailboxes', 5)), 'defquota' => min($all, 1024), 'maxquota' => $all, 'quota' => $all];
    }

    public function make(Account $one): void
    {
        $this->ask('add/domain', ['domain' => $one->domain, 'description' => $one->login, 'active' => 1, 'backupmx' => 0, 'relay_all_recipients' => 0, 'restart_sogo' => 1] + self::size($one));
        $one->note(['size' => self::size($one)]);
    }

    public function shape(Account $one): void
    {
        if ($one->memo('size') != self::size($one)) {
            $this->ask('edit/domain', ['items' => [$one->domain], 'attr' => self::size($one)]);
            $one->note(['size' => self::size($one)]);
        }
        if (! $this->key($one)) {
            $this->ask('add/dkim', ['domains' => $one->domain, 'dkim_selector' => 'dkim', 'key_size' => 2048]);
        }
    }

    /** @return ?array{0: string, 1: string} the name and the value of the record that signs the mail */
    private function key(Account $one): ?array
    {
        $is = $this->ask('get/dkim/'.$one->domain);

        return is_array($is) && ! empty($is['dkim_txt']) ? [($is['dkim_selector'] ?? 'dkim').'._domainkey', (string) $is['dkim_txt']] : null;
    }

    public function hold(Account $one): void
    {
        $this->ask('edit/domain', ['items' => [$one->domain], 'attr' => ['active' => 0]]);
    }

    public function free(Account $one): void
    {
        $this->ask('edit/domain', ['items' => [$one->domain], 'attr' => ['active' => 1]]);
    }

    public function wipe(Account $one): bool
    {
        if (! $this->there($one)) {
            return true;
        }
        // A domain goes only when nothing is in it any more.
        $ids = array_values(array_filter(array_map(fn (array $a): ?string => ($a['address'] ?? '') !== ($a['goto'] ?? null) ? (string) $a['id'] : null, $this->rows('get/alias/all/'.$one->domain, $one))));
        $ids && $this->ask('delete/alias', $ids);
        $all = array_column($this->rows('get/mailbox/all/'.$one->domain, $one), 'username');
        $all && $this->ask('delete/mailbox', $all);
        $this->ask('delete/domain', [$one->domain]);

        return true;
    }

    /** @return list<array<string, mixed>> only what is in the domain of this account */
    private function rows(string $do, Account $one): array
    {
        $all = $this->ask($do);

        return array_values(array_filter(is_array($all) && array_is_list($all) ? $all : [], fn (mixed $r): bool => is_array($r) && ($r['domain'] ?? null) === $one->domain));
    }

    public function look(Account $one): array
    {
        $is = $this->dom($one) ?? throw new Refused("$one->domain is not there any longer.");
        $key = $this->key($one);

        return ['meters' => [['storage', (int) ($is['bytes_total'] ?? 0), (int) ($is['max_quota_for_domain'] ?? 0) ?: null, 'bytes'], ['mailboxes', (int) ($is['mboxes_in_domain'] ?? 0), self::many($is['max_num_mboxes_for_domain'] ?? null), 'count'], ['aliases', (int) ($is['aliases_in_domain'] ?? 0), self::many($is['max_num_aliases_for_domain'] ?? null), 'count']],
            'on' => (bool) (int) ($is['active'] ?? 1), 'records' => array_values(array_filter([['MX', '@', '10 '.$this->name().'.'], ['TXT', '@', 'v=spf1 mx ~all'], $key ? ['TXT', $key[0], $key[1]] : null, ['TXT', '_dmarc', 'v=DMARC1; p=quarantine'], ['CNAME', 'autodiscover', $this->name().'.'], ['CNAME', 'autoconfig', $this->name().'.']]))];
    }

    private function name(): string
    {
        return (string) parse_url($this->page(), PHP_URL_HOST);
    }

    public function ways(Account $one): array
    {
        return ['page' => $this->page(), 'imap' => $this->name().':993', 'smtp' => $this->name().':465'];
    }

    public function most(Account $one, string $list): ?int
    {
        return max(0, (int) $one->want($list, $list === 'mailboxes' ? 5 : 20));
    }

    public function list(Account $one, string $list): array
    {
        return $list === 'mailboxes'
            ? array_map(fn (array $m): array => ['id' => (string) $m['username'], 'name' => (string) $m['username'], 'used' => (int) ($m['quota_used'] ?? 0), 'of' => (int) ($m['quota'] ?? 0) ?: null, 'on' => (bool) (int) ($m['active'] ?? 1), 'word' => true], $this->rows('get/mailbox/all/'.$one->domain, $one))
            // Every mailbox has an entry for itself. That is none that somebody made.
            : array_values(array_map(fn (array $a): array => ['id' => (string) $a['id'], 'name' => (string) $a['address'], 'more' => str_replace(',', ', ', (string) $a['goto'])], array_filter($this->rows('get/alias/all/'.$one->domain, $one), fn (array $a): bool => ($a['address'] ?? '') !== ($a['goto'] ?? ''))));
    }

    /** What stands before the @. */
    private static function local(string $is): string
    {
        $is = strtolower(trim(explode('@', $is)[0]));

        return preg_match('/^[a-z0-9](?:[a-z0-9._+-]{0,62}[a-z0-9])?$/', $is) && ! str_contains($is, '..') ? $is : throw new Refused('This is not an address.', 'name_wrong');
    }

    public function add(Account $one, string $list, array $with): array
    {
        $name = self::local($with['name'] ?? '');
        if ($list === 'mailboxes') {
            $word = self::secret();
            $gb = (float) str_replace(',', '.', $with['size'] ?? '1');
            $this->ask('add/mailbox', ['local_part' => $name, 'domain' => $one->domain, 'name' => $name, 'password' => $word, 'password2' => $word, 'quota' => max(1, (int) round(($gb > 0 ? $gb : 1) * 1024)), 'active' => 1, 'force_pw_update' => 0, 'tls_enforce_in' => 1, 'tls_enforce_out' => 1]);

            return ['login' => "$name@$one->domain", 'word' => $word];
        }
        $to = array_values(array_unique(array_map(fn (string $t): string => filter_var($t, FILTER_VALIDATE_EMAIL) ? strtolower($t) : throw new Refused('This is not an address.', 'name_wrong'), preg_split('/[\s,;]+/', trim($with['to'] ?? ''), -1, PREG_SPLIT_NO_EMPTY))));
        if (! $to || count($to) > 20) {
            throw new Refused('This is not an address.', 'name_wrong');
        }
        $this->ask('add/alias', ['address' => "$name@$one->domain", 'goto' => implode(',', $to), 'active' => 1]);

        return [];
    }

    /** Only something of this account. The id comes from the browser. */
    private function mine(Account $one, string $list, string $id): string
    {
        return in_array($id, array_column($this->list($one, $list), 'id'), true) ? $id : throw new Refused('This is not there any longer.', 'lost');
    }

    public function drop(Account $one, string $list, string $id): void
    {
        $this->ask($list === 'mailboxes' ? 'delete/mailbox' : 'delete/alias', [$this->mine($one, $list, $id)]);
    }

    /** A new password for one mailbox. */
    public function rowWord(Account $one, string $list, string $id): string
    {
        $word = self::secret();
        $this->ask('edit/mailbox', ['items' => [$this->mine($one, 'mailboxes', $id)], 'attr' => ['password' => $word, 'password2' => $word]]);

        return $word;
    }
}
