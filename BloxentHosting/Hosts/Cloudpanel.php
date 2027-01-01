<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Hosts;

use Closure;
use Paymenter\Extensions\Servers\BloxentHosting\Host;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
use Paymenter\Extensions\Servers\BloxentHosting\Refused;
use Paymenter\Extensions\Servers\BloxentHosting\Unsure;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use Throwable;

/** CloudPanel has no web interface for others, only a command line. So the shop signs in over SSH, like its owner would. */
class Cloudpanel extends Host
{
    public const string NAME = 'CloudPanel';

    public const string HELP = 'The shop signs in over SSH as root and uses the command clpctl. Make a key of its own for the shop, and allow it only from the address of the shop.';

    public const string AT = '';

    public const array FIELDS = [
        'ssh' => ['Server', 'text', 'Name or address, with the port if it is not 22: host.example.com:22'],
        'key' => ['Private key', 'textarea', 'The private key that may sign in as root, without a password.'],
        'mark' => ['Fingerprint of the server', 'text', 'Optional. Press Test Connection, and the shop tells you what belongs here. With it the shop talks to no other server.'],
    ];

    public const array SELLS = ['php' => ['PHP version', 'For new websites, for example 8.4. Leave it empty for a website without PHP.', '8.4'], 'form' => ['Vhost template', 'As clpctl vhost-templates:list shows it.', 'Generic']];

    public const bool DOMAIN = true;

    public const array CAN = ['word'];

    /** Only for tests. @var ?Closure(string, ?string): array{0: int, 1: string} */
    public static ?Closure $far = null;

    private ?SSH2 $to = null;

    private function in(): SSH2
    {
        if ($this->to) {
            return $this->to;
        }
        if (! preg_match('/^([\w.-]+|\[[\da-f:]+\])(?::(\d{1,5}))?$/i', $this->is('ssh'), $m)) {
            throw new Refused('Enter the server as host.example.com or host.example.com:22.');
        }
        try {
            $key = PublicKeyLoader::load($this->is('key'));
        } catch (Throwable) {
            throw new Refused('This is not a private key that can be read. It must have no password.');
        }
        try {
            $to = new SSH2(trim($m[1], '[]'), (int) ($m[2] ?? 22), 10);
            $to->setTimeout(170);
            $mark = 'SHA256:'.rtrim(base64_encode(hash('sha256', base64_decode(explode(' ', (string) $to->getServerPublicHostKey())[1] ?? ''), true)), '=');
        } catch (Throwable $e) {
            throw new Unsure('CloudPanel does not answer: '.self::short($e->getMessage()));
        }
        if ($this->is('mark') !== '' && ! hash_equals($this->is('mark'), $mark)) {
            throw new Refused("Another server answers there. Its fingerprint is $mark.");
        }
        try {
            $in = $to->login('root', $key);
        } catch (Throwable $e) {
            throw new Unsure('CloudPanel does not answer: '.self::short($e->getMessage()));
        }
        if (! $in) {
            throw new Refused("The server does not let this key in as root. Its fingerprint is $mark.");
        }

        return $this->to = $to;
    }

    /** @param array<string, string> $with */
    private function clp(string $do, array $with = [], bool $force = false): string
    {
        $line = "clpctl $do";
        foreach ($with as $name => $value) {
            $line .= " --$name=".self::safe($value);
        }

        return $this->run($line.($force ? ' --force' : ''));
    }

    private static function safe(string $is): string
    {
        return "'".str_replace("'", "'\\''", $is)."'";
    }

    private function run(string $line, bool $may = false): string
    {
        if (self::$far) {
            [$code, $said] = (self::$far)($line, null);
        } else {
            $to = $this->in();
            try {
                $said = (string) $to->exec($line.' 2>&1');
            } catch (Throwable $e) {
                throw new Unsure('CloudPanel does not answer: '.self::short($e->getMessage()));
            }
            $code = $to->getExitStatus();
            if ($to->isTimeout() || $code === false) {
                throw new Unsure('CloudPanel took too long.');
            }
        }
        if ($code !== 0 && ! $may) {
            // What was sent has the password in it, what came back must not.
            throw new Refused('CloudPanel said: '.(self::short((string) preg_replace('/(assword[^\s=]*=)\S+/', '$1…', $said)) ?: "code $code"));
        }

        return $code === 0 ? trim($said) : '';
    }

    public function hello(): string
    {
        $this->clp('user:list');
        if ($this->is('mark') === '' && ! self::$far) {
            $key = explode(' ', (string) $this->in()->getServerPublicHostKey())[1] ?? '';
            throw new Refused('It works. One thing is left: enter this under Fingerprint of the server, so that the shop talks to no other one: SHA256:'.rtrim(base64_encode(hash('sha256', base64_decode($key), true)), '='));
        }

        return 'CloudPanel';
    }

    public function there(Account $one): bool
    {
        return $this->run('id -u '.self::safe($one->login).' >/dev/null 2>&1 && echo yes || echo no') === 'yes';
    }

    public function make(Account $one): void
    {
        $who = ['domainName' => $one->domain, 'siteUser' => $one->login, 'siteUserPassword' => $one->word];
        $one->want('php')
            ? $this->clp('site:add:php', $who + ['phpVersion' => $one->want('php'), 'vhostTemplate' => $one->want('form', 'Generic')])
            : $this->clp('site:add:static', $who);
    }

    public function shape(Account $one): void
    {
        if ($one->memo('user')) {
            return;
        }
        $user = $one->service->user;
        if (! preg_match('/(^|[\s|])'.preg_quote($one->login, '/').'([\s|]|$)/m', $this->clp('user:list'))) {
            $this->clp('user:add', ['userName' => $one->login, 'email' => $one->login.'@'.$one->domain, 'firstName' => $user->first_name ?: $one->login, 'lastName' => $user->last_name ?: $one->login, 'password' => $one->word, 'role' => 'user', 'sites' => $one->domain, 'timezone' => 'UTC', 'status' => '1']);
        }
        $one->note(['user' => true]);
    }

    /** It has no word for closing a website. So the page of the web server is put aside, the user cannot sign in, and all of it comes back unchanged. */
    public function hold(Account $one): void
    {
        $file = "/etc/nginx/sites-enabled/$one->domain.conf";
        $this->run('mkdir -p -m 700 /root/bloxent-held && if [ -e '.self::safe($file).' ]; then mv '.self::safe($file).' /root/bloxent-held/ && nginx -t && systemctl reload nginx; fi');
        $this->clp('user:reset:password', ['userName' => $one->login, 'password' => self::secret(30)]);
        $this->run('usermod -L -e 1 '.self::safe($one->login));
    }

    public function free(Account $one): void
    {
        $kept = "/root/bloxent-held/$one->domain.conf";
        $this->run('if [ -e '.self::safe($kept).' ]; then mv '.self::safe($kept).' /etc/nginx/sites-enabled/ && nginx -t && systemctl reload nginx; fi');
        $this->clp('user:reset:password', ['userName' => $one->login, 'password' => (string) $one->word]);
        $this->run('usermod -U -e "" '.self::safe($one->login));
    }

    public function wipe(Account $one): bool
    {
        $kept = "/root/bloxent-held/$one->domain.conf";
        // Its own command wants to find the file where it made it.
        $this->run('if [ -e '.self::safe($kept).' ]; then mv '.self::safe($kept).' /etc/nginx/sites-enabled/; fi');
        $this->there($one) && $this->clp('site:delete', ['domainName' => $one->domain], true);
        if (preg_match('/(^|[\s|])'.preg_quote($one->login, '/').'([\s|]|$)/m', $this->clp('user:list'))) {
            $this->clp('user:delete', ['userName' => $one->login]);
        }

        return true;
    }

    public function look(Account $one): array
    {
        if (! $this->there($one)) {
            throw new Refused("$one->login is not there any longer.");
        }
        $kb = $this->run('timeout 60 du -sk '.self::safe("/home/$one->login").' | cut -f1', true);

        return ['meters' => is_numeric($kb) ? [['disk', (int) $kb * 1024, null, 'bytes']] : [], 'on' => ! $one->held];
    }

    public function ways(Account $one): array
    {
        return parent::ways($one) + ['sftp' => explode(':', $this->is('ssh'))[0]];
    }

    public function page(): string
    {
        return $this->is('page') ?: 'https://'.explode(':', $this->is('ssh'))[0].':8443';
    }

    public function word(Account $one, string $new): void
    {
        $this->clp('user:reset:password', ['userName' => $one->login, 'password' => $new]);
        $this->run('echo '.self::safe("$one->login:$new").' | chpasswd');
    }
}
