<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Hosts;

use Paymenter\Extensions\Servers\BloxentHosting\Host;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
use Paymenter\Extensions\Servers\BloxentHosting\Refused;

/** S3 storage on RustFS. One user for each account, who sees only buckets that begin with the own name. */
class Rustfs extends Host
{
    use Signed;

    public const string NAME = 'S3 storage (RustFS)';

    public const string HELP = 'Enter the address of S3, and the access key of an administrator of RustFS.';

    public const string AT = 'https://s3.example.com';

    public const array FIELDS = ['user' => ['Access key', 'text', 'Of an administrator.'], 'key' => ['Secret key', 'password', ''], 'region' => ['Region', 'text', 'Mostly us-east-1.']];

    public const array SELLS = ['storage' => ['Storage in GB', 'For all buckets together.', 100], 'buckets' => ['Buckets', 'How many a customer may make.', 5]];

    public const array LISTS = ['buckets' => ['name' => 'text', 'size' => 'number']];

    private function ask(string $how, string $path, array $query = [], mixed $body = null, array $fine = []): \Illuminate\Http\Client\Response
    {
        $said = $this->s3($this->at(), $this->is('user'), $this->is('key'), $this->region(), $how, $path, $query, $body === null ? '' : json_encode($body, JSON_UNESCAPED_SLASHES));
        if (! $said->successful() && ! in_array($said->status(), $fine, true)) {
            throw $this->no($said, preg_match('~<Message>(.*?)</Message>~s', $said->body(), $m) ? self::short($m[1]) : null);
        }

        return $said;
    }

    private function admin(string $how, string $do, array $query = [], mixed $body = null, array $fine = []): \Illuminate\Http\Client\Response
    {
        return $this->ask($how, "rustfs/admin/v3/$do", $query, $body, $fine);
    }

    private function region(): string
    {
        return $this->is('region') ?: 'us-east-1';
    }

    public function hello(): string
    {
        $this->users();

        return 'RustFS';
    }

    public function there(Account $one): bool
    {
        return array_key_exists($one->login, $this->users());
    }

    /** @return array<string, mixed> */
    private function users(): array
    {
        $said = $this->admin('GET', 'list-users');

        // Any page can say 200. A wrong one must not look like "nobody is there".
        return is_array($said->json()) ? $said->json() : throw $this->no($said, 'this is not the address of RustFS');
    }

    public function make(Account $one): void
    {
        $this->admin('PUT', 'add-user', ['accessKey' => $one->login], ['secretKey' => $one->word, 'status' => 'enabled']);
    }

    public function shape(Account $one): void
    {
        if ($one->memo('rule')) {
            return;
        }
        $own = "arn:aws:s3:::$one->login-*";
        // Buckets are made in the shop, where they get their size. So the user may use them, but not make new ones.
        $this->admin('PUT', 'add-canned-policy', ['name' => $one->login], ['Version' => '2012-10-17', 'Statement' => [
            ['Effect' => 'Allow', 'Action' => ['s3:ListBucket', 's3:GetBucketLocation', 's3:ListBucketMultipartUploads'], 'Resource' => [$own]],
            ['Effect' => 'Allow', 'Action' => ['s3:GetObject', 's3:PutObject', 's3:DeleteObject', 's3:AbortMultipartUpload', 's3:ListMultipartUploadParts'], 'Resource' => ["$own/*"]],
        ]]);
        $this->admin('PUT', 'set-user-or-group-policy', ['policyName' => $one->login, 'userOrGroup' => $one->login, 'isGroup' => 'false']);
        $one->note(['rule' => true]);
    }

    public function hold(Account $one): void
    {
        $this->admin('PUT', 'set-user-status', ['accessKey' => $one->login, 'status' => 'disabled']);
    }

    public function free(Account $one): void
    {
        $this->admin('PUT', 'set-user-status', ['accessKey' => $one->login, 'status' => 'enabled']);
    }

    /** @return list<string> */
    private function mine(Account $one): array
    {
        $xml = @simplexml_load_string((string) preg_replace('/ xmlns="[^"]*"/', '', $this->ask('GET', '')->body()), options: LIBXML_NONET);
        if ($xml === false) {
            throw new Refused('RustFS gave no list of buckets.');
        }

        return array_values(array_filter(array_map(strval(...), $xml->xpath('Buckets/Bucket/Name') ?: []), fn (string $name): bool => str_starts_with($name, $one->login.'-')));
    }

    public function wipe(Account $one): bool
    {
        foreach ($this->mine($one) as $name) {
            if (! $this->drain($this->at(), $this->is('user'), $this->is('key'), $this->region(), $name, true)) {
                return false;
            }
            $this->ask('DELETE', $name, fine: [404]);
        }
        $this->there($one) && $this->admin('DELETE', 'remove-user', ['accessKey' => $one->login]);
        $one->memo('rule') && $this->admin('DELETE', 'remove-canned-policy', ['name' => $one->login], fine: [404]);

        return true;
    }

    public function look(Account $one): array
    {
        $all = $this->list($one, 'buckets');

        return ['meters' => [['storage', array_sum(array_column($all, 'used')), (int) $one->want('storage', 100) * 1073741824, 'bytes'], ['buckets', count($all), $this->most($one, 'buckets'), 'count']], 'on' => ! $one->held];
    }

    public function ways(Account $one): array
    {
        return ['s3' => $this->page(), 'region' => $this->region(), 'key' => $one->login, 'secret' => (string) $one->word];
    }

    public function most(Account $one, string $list): ?int
    {
        return max(1, (int) $one->want('buckets', 5));
    }

    public function list(Account $one, string $list): array
    {
        return array_map(function (string $name): array {
            $is = $this->admin('GET', "quota-stats/$name", fine: [404])->json();

            return ['id' => $name, 'name' => $name, 'used' => (int) ($is['current_usage'] ?? 0), 'of' => ($is['quota_limit'] ?? null) !== null ? (int) $is['quota_limit'] : null];
        }, $this->mine($one));
    }

    public function add(Account $one, string $list, array $with): array
    {
        $name = self::bucket($one->login, $with['name'] ?? '');
        $has = $this->list($one, $list);
        if (in_array($name, array_column($has, 'name'), true)) {
            throw new Refused('There is a bucket of this name already.', 'taken');
        }
        $size = self::share((int) $one->want('storage', 100) * 1073741824, $has, $with['size'] ?? '');
        $this->ask('PUT', $name);
        $this->admin('PUT', "quota/$name", [], ['quota' => $size, 'quota_type' => 'HARD']);

        return [];
    }

    public function drop(Account $one, string $list, string $id): void
    {
        in_array($id, $this->mine($one), true) || throw new Refused('This is not there any longer.', 'lost');
        try {
            $this->ask('DELETE', $id);
        } catch (Refused $e) {
            throw $e->getCode() === 409 ? new Refused($e->getMessage(), 'not_empty') : $e;
        }
    }
}
