<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Hosts;

use Paymenter\Extensions\Servers\BloxentHosting\Host;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
use Paymenter\Extensions\Servers\BloxentHosting\Refused;

/** Voice servers on a TeamSpeak server, over its WebQuery. */
class Teamspeak extends Host
{
    public const string NAME = 'TeamSpeak';

    public const string HELP = 'Start the server with query_protocols=http,https and make a key: apikeyadd scope=manage lifetime=0. Your licence says how many voice servers and slots it may have. Whether you may sell them is for TeamSpeak to say.';

    public const string AT = 'http://10.0.0.5:10080';

    public const array FIELDS = ['key' => ['API key', 'password', ''], 'host' => ['Address of the voice servers', 'text', 'What customers enter into TeamSpeak, without the port: voice.example.com']];

    public const array SELLS = ['slots' => ['Slots', 'How many may talk at once.', 32]];

    public const array CAN = ['power'];

    public const array LISTS = ['tokens' => []];

    /** @param list<int> $fine */
    private function ask(string $do, array $with = [], ?int $sid = null, array $fine = []): array
    {
        // Between virtual servers and slots it has only words and numbers in the address, and the key in the head.
        $said = $this->send(fn ($w) => $w->withHeaders(['x-api-key' => $this->is('key')])->get($this->at().($sid ? "/$sid" : '')."/$do", $with));
        $code = $said->json('status.code');
        if ($code === null) {
            throw $this->no($said);
        }
        if ((int) $code !== 0 && ! in_array((int) $code, $fine, true)) {
            throw new Refused("TeamSpeak said $code: ".self::short((string) $said->json('status.message')), '', (int) $code);
        }

        return (array) $said->json('body');
    }

    public function hello(): string
    {
        $this->ask('serverlist', fine: [1281]);

        return 'TeamSpeak '.($this->ask('version')[0]['version'] ?? '');
    }

    /** Our name stands in the machine id of the voice server, that customers cannot change. */
    private function sid(Account $one): ?int
    {
        if ($id = $one->memo('id')) {
            return (int) $id;
        }
        // 1281: there is none at all.
        foreach ($this->ask('serverlist', ['-all' => ''], fine: [1281]) as $is) {
            if (($is['virtualserver_name'] ?? null) === self::name($one)) {
                return (int) $is['virtualserver_id'];
            }
        }

        return null;
    }

    private static function name(Account $one): string
    {
        return "TeamSpeak $one->login";
    }

    private function must(Account $one): int
    {
        return $this->sid($one) ?? throw new Refused("The voice server of $one->login is not there any longer.");
    }

    public function there(Account $one): bool
    {
        return $this->sid($one) !== null;
    }

    public function make(Account $one): void
    {
        $is = $this->ask('servercreate', ['virtualserver_name' => self::name($one), 'virtualserver_maxclients' => max(1, (int) $one->want('slots', 32))])[0] ?? [];
        $one->note(['id' => (int) ($is['sid'] ?? 0) ?: null, 'port' => (int) ($is['virtualserver_port'] ?? 0) ?: null, 'slots' => (int) $one->want('slots', 32)]);
    }

    public function shape(Account $one): void
    {
        $sid = $this->must($one);
        $one->memo('id') || $one->note(['id' => $sid]);
        if ($one->memo('slots') !== (int) $one->want('slots', 32) && ! $one->held) {
            $this->ask('serveredit', ['virtualserver_maxclients' => max(1, (int) $one->want('slots', 32))], $sid);
            $one->note(['slots' => (int) $one->want('slots', 32)]);
        }
    }

    public function hold(Account $one): void
    {
        // 1033: stopped already.
        $this->ask('serverstop', ['sid' => $this->must($one)], fine: [1033]);
    }

    public function free(Account $one): void
    {
        // 1027 and 1028: running already.
        $this->ask('serverstart', ['sid' => $this->must($one)], fine: [1027, 1028, 1035]);
        $this->shape($one);
    }

    public function power(Account $one, string $what): void
    {
        $what === 'start' || $this->ask('serverstop', ['sid' => $this->must($one)], fine: [1033]);
        $what === 'stop' || $this->free($one);
    }

    public function wipe(Account $one): bool
    {
        if ($sid = $this->sid($one)) {
            $this->ask('serverstop', ['sid' => $sid], fine: [1033, 1024]);
            $this->ask('serverdelete', ['sid' => $sid], fine: [1024]);
        }

        return true;
    }

    private function row(Account $one): array
    {
        $sid = $this->must($one);
        foreach ($this->ask('serverlist', ['-all' => ''], fine: [1281]) as $is) {
            if ((int) ($is['virtualserver_id'] ?? 0) === $sid) {
                return $is;
            }
        }
        throw new Refused("The voice server of $one->login is not there any longer.");
    }

    public function look(Account $one): array
    {
        $is = $this->row($one);
        $on = ($is['virtualserver_status'] ?? '') === 'online';
        if ($port = (int) ($is['virtualserver_port'] ?? 0)) {
            $one->memo('port') === $port || $one->note(['port' => $port]);
        }

        return ['meters' => [['slots', $on ? max(0, (int) ($is['virtualserver_clientsonline'] ?? 0) - (int) ($is['virtualserver_queryclientsonline'] ?? 0)) : 0, (int) $one->want('slots', 32), 'count']], 'facts' => $on ? ['since' => (string) (time() - (int) ($is['virtualserver_uptime'] ?? 0))] : [], 'on' => $on];
    }

    public function ways(Account $one): array
    {
        return ['voice' => $this->is('host').($one->memo('port') ? ':'.$one->memo('port') : '')];
    }

    public function most(Account $one, string $list): ?int
    {
        return 5;
    }

    public function list(Account $one, string $list): array
    {
        // 1281: none.
        return array_map(fn (array $t): array => ['id' => (string) $t['token'], 'name' => (string) $t['token'], 'more' => ($at = (int) ($t['token_created'] ?? 0)) ? date('Y-m-d H:i', $at) : ''], $this->ask('privilegekeylist', [], $this->must($one), [1281]));
    }

    /** A key with which somebody becomes the administrator of the voice server. */
    public function add(Account $one, string $list, array $with): array
    {
        $sid = $this->must($one);
        $group = null;
        foreach ($this->ask('servergrouplist', [], $sid) as $is) {
            // Type 1 is a normal group. The one with the highest right to change others is the administrator.
            if ((int) ($is['type'] ?? 0) === 1 && ($group === null || (int) ($is['n_modifyp'] ?? 0) > (int) ($group['n_modifyp'] ?? 0))) {
                $group = $is;
            }
        }
        $group ?? throw new Refused('This voice server has no group for administrators.');
        $is = $this->ask('privilegekeyadd', ['tokentype' => 0, 'tokenid1' => (int) $group['sgid'], 'tokenid2' => 0], $sid)[0] ?? [];

        return ['token' => (string) ($is['token'] ?? throw new Refused('TeamSpeak gave no key.'))];
    }

    public function drop(Account $one, string $list, string $id): void
    {
        in_array($id, array_column($this->list($one, $list), 'id'), true) || throw new Refused('This is not there any longer.', 'lost');
        $this->ask('privilegekeydelete', ['token' => $id], $this->must($one));
    }
}
