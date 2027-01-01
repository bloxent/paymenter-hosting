<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Hosts;

use Paymenter\Extensions\Servers\BloxentHosting\Host;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
use Paymenter\Extensions\Servers\BloxentHosting\Refused;

/** S3 storage on Garage 2, over its admin API. One key for each account, and buckets with a size of their own. */
class Garage extends Host
{
    use Signed;

    public const string NAME = 'S3 storage (Garage)';

    public const string HELP = 'In the settings of Garage under admin: set an address and an admin token, or make a token with garage admin-token create. Version 2 or newer.';

    public const string AT = 'https://admin.storage.example.com';

    public const array FIELDS = ['key' => ['Admin token', 'password', ''], 's3' => ['Address of S3', 'text', 'What customers enter into their programs: https://s3.example.com'], 'region' => ['Region', 'text', 'As in the settings of Garage, mostly garage.']];

    public const array SELLS = ['storage' => ['Storage in GB', 'For all buckets together.', 100], 'buckets' => ['Buckets', 'How many a customer may make.', 5]];

    public const array LISTS = ['buckets' => ['name' => 'text', 'size' => 'number']];

    private function ask(string $how, string $do, array $with = []): array
    {
        $said = $this->send(fn ($w) => $how === 'GET' ? $w->withToken($this->is('key'))->get($this->at()."/v2/$do", $with) : $w->withToken($this->is('key'))->post($this->at()."/v2/$do", $with ?: (object) []));
        if (! $said->successful()) {
            throw $this->no($said, self::short((string) $said->json('message')));
        }

        // Any page can say 200. Only Garage says it in its own words.
        if ($said->json() === null && trim($said->body()) !== 'null' && trim($said->body()) !== '') {
            throw $this->no($said, 'this is not the admin address of Garage');
        }

        return (array) $said->json();
    }

    public function hello(): string
    {
        $this->ask('GET', 'ListKeys');

        return 'Garage';
    }

    private function key(Account $one): ?string
    {
        if ($id = $one->memo('id')) {
            return $id;
        }
        foreach ($this->ask('GET', 'ListKeys') as $key) {
            if (($key['name'] ?? null) === $one->login) {
                return (string) $key['id'];
            }
        }

        return null;
    }

    public function there(Account $one): bool
    {
        return $this->key($one) !== null;
    }

    public function make(Account $one): void
    {
        $is = $this->ask('POST', 'CreateKey', ['name' => $one->login, 'neverExpires' => true]);
        $one->note(['id' => $is['accessKeyId'], 'secret' => $is['secretAccessKey']]);
    }

    public function shape(Account $one): void
    {
        if (! $one->memo('secret')) {
            // The answer got lost on the way, the key did not.
            $is = $this->ask('GET', 'GetKeyInfo', ['id' => $this->key($one) ?? throw new Refused("$one->login is not there any longer."), 'showSecretKey' => 'true']);
            $one->note(['id' => $is['accessKeyId'], 'secret' => $is['secretAccessKey'] ?? throw new Refused('Garage does not show the secret of the key.')]);
        }
    }

    /** @return list<array<string, mixed>> */
    private function mine(Account $one): array
    {
        $all = [];
        foreach ($this->ask('GET', 'GetKeyInfo', ['id' => (string) $one->memo('id')])['buckets'] ?? [] as $has) {
            $is = $this->ask('GET', 'GetBucketInfo', ['id' => $has['id']]);
            // Only what this shop has made for this account.
            if (str_starts_with($is['globalAliases'][0] ?? '', $one->login.'-')) {
                $all[] = $is;
            }
        }

        return $all;
    }

    private function may(Account $one, string $bucket, bool $yes): void
    {
        $this->ask('POST', $yes ? 'AllowBucketKey' : 'DenyBucketKey', ['bucketId' => $bucket, 'accessKeyId' => $one->memo('id'), 'permissions' => ['read' => true, 'write' => true, 'owner' => false]]);
    }

    /** The key cannot be switched off as such, but it can be over. */
    public function hold(Account $one): void
    {
        $this->ask('POST', 'UpdateKey?id='.rawurlencode((string) $one->memo('id')), ['expiration' => now()->subMinute()->toRfc3339String()]);
    }

    public function free(Account $one): void
    {
        $this->ask('POST', 'UpdateKey?id='.rawurlencode((string) $one->memo('id')), ['neverExpires' => true]);
    }

    public function wipe(Account $one): bool
    {
        if (! ($id = $this->key($one))) {
            return true;
        }
        $this->shape($one);
        $all = $this->mine($one);
        // To empty the buckets the key has to work once more.
        $all && $this->free($one);
        foreach ($all as $is) {
            if (! $this->drain($this->is('s3'), $id, (string) $one->memo('secret'), $this->is('region') ?: 'garage', $is['globalAliases'][0], false)) {
                return false;
            }
            $this->ask('POST', 'DeleteBucket?id='.rawurlencode($is['id']));
        }
        $this->ask('POST', 'DeleteKey?id='.rawurlencode($id));

        return true;
    }

    public function look(Account $one): array
    {
        $all = $this->mine($one);

        return ['meters' => [['storage', array_sum(array_column($all, 'bytes')), (int) $one->want('storage', 100) * 1073741824, 'bytes'], ['buckets', count($all), $this->most($one, 'buckets'), 'count']], 'on' => ! $one->held];
    }

    public function ways(Account $one): array
    {
        return ['s3' => $this->is('s3'), 'region' => $this->is('region') ?: 'garage', 'key' => (string) $one->memo('id'), 'secret' => (string) $one->memo('secret')];
    }

    public function most(Account $one, string $list): ?int
    {
        return max(1, (int) $one->want('buckets', 5));
    }

    public function list(Account $one, string $list): array
    {
        return array_map(fn (array $is): array => ['id' => (string) $is['id'], 'name' => (string) $is['globalAliases'][0], 'used' => (int) ($is['bytes'] ?? 0), 'of' => ($is['quotas']['maxSize'] ?? null) !== null ? (int) $is['quotas']['maxSize'] : null], $this->mine($one));
    }

    public function add(Account $one, string $list, array $with): array
    {
        $name = self::bucket($one->login, $with['name'] ?? '');
        $size = self::share((int) $one->want('storage', 100) * 1073741824, $this->list($one, $list), $with['size'] ?? '');
        try {
            $id = (string) $this->ask('POST', 'CreateBucket', ['globalAlias' => $name])['id'];
        } catch (Refused $e) {
            throw $e->getCode() === 409 ? new Refused($e->getMessage(), 'taken') : $e;
        }
        $this->ask('POST', 'UpdateBucket?id='.rawurlencode($id), ['quotas' => ['maxSize' => $size, 'maxObjects' => null]]);
        $this->may($one, $id, true);

        return [];
    }

    public function drop(Account $one, string $list, string $id): void
    {
        in_array($id, array_column($this->list($one, $list), 'id'), true) || throw new Refused('This is not there any longer.', 'lost');
        try {
            $this->ask('POST', 'DeleteBucket?id='.rawurlencode($id));
        } catch (Refused $e) {
            throw in_array($e->getCode(), [400, 409], true) ? new Refused($e->getMessage(), 'not_empty') : $e;
        }
    }
}
