<?php

namespace Paymenter\Extensions\Servers\BloxentHosting;

use App\Helpers\ExtensionHelper;
use App\Models\Extension;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;

/**
 * One system in which accounts are made. Every call says clearly how it ended: it went well, Refused (it did not happen) or Unsure (nobody knows).
 * The keeper asks there() before make(), so nothing here has to fear a second try.
 */
abstract class Host
{
    /** @var array<string, class-string<self>> */
    public const array KINDS = [
        'cpanel' => Hosts\Cpanel::class, 'hestia' => Hosts\Hestia::class, 'cloudpanel' => Hosts\Cloudpanel::class, 'cyberpanel' => Hosts\Cyberpanel::class, 'froxlor' => Hosts\Froxlor::class,
        'mailcow' => Hosts\Mailcow::class,
        'nextcloud' => Hosts\Nextcloud::class, 'garage' => Hosts\Garage::class, 'rustfs' => Hosts\Rustfs::class,
        'wgeasy' => Hosts\Wgeasy::class, 'openvpn' => Hosts\Openvpn::class,
        'teamspeak' => Hosts\Teamspeak::class, 'jellyfin' => Hosts\Jellyfin::class,
    ];

    public const string NAME = '';

    /** What the owner has to know before. */
    public const string HELP = '';

    /** Example of the address. */
    public const string AT = 'https://host.example.com';

    /** @var array<string, array{0: string, 1: string, 2: string}> the settings beside the address: name => [label, text|password|textarea|checkbox, help] */
    public const array FIELDS = [];

    /** @var array<string, array{0: string, 1: string, 2: mixed}> numbers of a product: name => [label, help, default] */
    public const array SELLS = [];

    /** Does an account need a domain? */
    public const bool DOMAIN = false;

    /** Other customers are hurt when somebody takes a domain that is not theirs. */
    public const bool PROOF = false;

    /** @var array<string, array<string, string>> lists that customers manage themselves: name => [field => text|word|number] */
    public const array LISTS = [];

    /** What customers can do here: word (a new password), door (sign in with one press), power, files. */
    public const array CAN = [];

    /** Only for tests. */
    public static ?Closure $pretend = null;

    /** @param array<string, mixed> $set */
    final public function __construct(protected readonly array $set, public readonly int $server = 0) {}

    /** @param ?array<string, mixed> $set settings that are not saved yet */
    public static function of(?Extension $server, ?array $set = null): self
    {
        $set ??= ExtensionHelper::settingsToArray($server?->settings);
        $class = self::KINDS[$set['kind'] ?? ''] ?? throw new Refused('Choose the system first.');

        return new $class($set, (int) $server?->id);
    }

    protected function is(string $key): string
    {
        return trim((string) ($this->set[$key] ?? ''));
    }

    protected function at(): string
    {
        return rtrim($this->is('url'), '/') ?: throw new Refused('Enter the address of your server first.');
    }

    /** Throws when nobody lets us in. Gives a word about what answered. */
    abstract public function hello(): string;

    /** @return array<string, array{0: string, 1: array<string, string>, 2?: string}> choices of a product that come from there: name => [label, options, help] */
    public function choices(): array
    {
        return [];
    }

    /** @return list<string> the names of the choices, without asking anybody */
    public function keys(): array
    {
        return [];
    }

    /** Is there an account of this name already? */
    abstract public function there(Account $one): bool;

    abstract public function make(Account $one): void;

    /** What has to be right after making and after a change of the product. May run again and again. */
    public function shape(Account $one): void {}

    abstract public function hold(Account $one): void;

    abstract public function free(Account $one): void;

    /** The next step of deleting. True when all is gone. */
    abstract public function wipe(Account $one): bool;

    /** @return array{meters?: list<array{0: string, 1: int|float, 2: int|float|null, 3?: string}>, facts?: array<string, string>, on?: ?bool} meters: word, used, at most, bytes|count */
    abstract public function look(Account $one): array;

    /** @return array<string, string> how to reach it: word => value, to be copied */
    public function ways(Account $one): array
    {
        return array_filter(['page' => $this->page(), 'login' => $one->login]);
    }

    /** Where customers sign in. */
    public function page(): string
    {
        return $this->is('page') ?: $this->at();
    }

    public function word(Account $one, string $new): void
    {
        throw new Refused('Not possible here.');
    }

    /** An address that signs the customer in, good for a short while. */
    public function door(Account $one): string
    {
        throw new Refused('Not possible here.');
    }

    public function power(Account $one, string $what): void
    {
        throw new Refused('Not possible here.');
    }

    /** @return list<array{id: string, name: string, more?: string, used?: int, of?: ?int, on?: ?bool, file?: bool}> */
    public function list(Account $one, string $list): array
    {
        return [];
    }

    /** How many of a list the customer may have. Null: as many as they like. */
    public function most(Account $one, string $list): ?int
    {
        return null;
    }

    /** @param array<string, string> $with @return array<string, string> what is shown once */
    public function add(Account $one, string $list, array $with): array
    {
        throw new Refused('Not possible here.');
    }

    public function drop(Account $one, string $list, string $id): void
    {
        throw new Refused('Not possible here.');
    }

    /** @return array{0: string, 1: string, 2: bool} the name of the file, what is in it, and whether a phone reads it as a picture */
    public function file(Account $one, string $id): array
    {
        throw new Refused('Not possible here.');
    }

    /** Names that nobody else has: letters of the customer and the number of the account. */
    public function login(Account $one): string
    {
        $from = $one->domain ? explode('.', $one->domain)[0] : (string) $one->service?->user?->first_name;
        $from = substr((string) preg_replace('/[^a-z]/', '', strtolower(\Illuminate\Support\Str::ascii($from))), 0, 6);

        return (strlen($from) < 2 ? 'bx' : $from).$one->id;
    }

    /** A password that every system here takes. */
    public static function secret(int $long = 20): string
    {
        $all = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $word = '';
            for ($i = 0; $i < $long - 2; $i++) {
                $word .= $all[random_int(0, strlen($all) - 1)];
            }
        } while (! preg_match('/[a-z]/', $word) || ! preg_match('/[A-Z]/', $word) || ! preg_match('/[2-9]/', $word));

        return $word.'-'.random_int(2, 9);
    }

    protected function web(): PendingRequest
    {
        $web = Http::acceptJson()->connectTimeout(8)->timeout(45)->withoutRedirecting();
        if ($pin = $this->is('pin')) {
            // A certificate that nobody signed is fine when it is exactly this one.
            $web->withOptions(['verify' => false, 'curl' => [CURLOPT_PINNEDPUBLICKEY => $pin]]);
        }

        return $web;
    }

    /** @param Closure(PendingRequest): Response $ask */
    protected function send(Closure $ask, ?PendingRequest $web = null): Response
    {
        try {
            $said = $ask($web ?? $this->web());
        } catch (ConnectionException $e) {
            $why = $e->getMessage();
            if (preg_match('/cURL error (60|51|90)\b/', $why)) {
                $seen = self::finger($this->at());
                throw new Refused(static::NAME.' shows a certificate that nobody has signed'.($this->is('pin') ? ', and not the one you entered.' : '.').($seen ? " If the server is yours, enter this under Certificate: $seen" : ''));
            }
            throw new Unsure(static::NAME.' does not answer: '.preg_replace('/ \(see https.*$/s', '', $why));
        }
        if ($said->status() === 429 || $said->serverError()) {
            throw new Unsure(static::NAME.' said '.$said->status().': '.self::short($said->body()));
        }
        // A wrong address, or a sign-in page in front of it, says 200 too. That must never count as "done".
        if ($said->successful() && preg_match('/^\s*(<!doctype html|<html)/i', substr($said->body(), 0, 200))) {
            throw new Refused(static::NAME.' is not at this address: a web page answers there.');
        }

        return $said;
    }

    protected function no(Response $said, ?string $why = null): Refused
    {
        $why = trim((string) $why) !== '' ? $why : (is_string($said->json('message')) ? $said->json('message') : self::short($said->body()));

        return new Refused(static::NAME." said {$said->status()}: ".($why ?: 'nothing more'), '', $said->status());
    }

    protected static function short(string $text): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags(mb_scrub($text)))), 0, 240);
    }

    /** The key of the certificate that a server shows, written as curl wants it. */
    public static function finger(string $url): ?string
    {
        $is = parse_url($url);
        if (($is['scheme'] ?? '') !== 'https' || empty($is['host'])) {
            return null;
        }
        $to = @stream_socket_client('ssl://'.$is['host'].':'.($is['port'] ?? 443), $no, $why, 6, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'peer_name' => $is['host']]]));
        $cert = $to ? stream_context_get_params($to)['options']['ssl']['peer_certificate'] ?? null : null;
        $key = $cert ? openssl_pkey_get_details(openssl_pkey_get_public($cert))['key'] ?? null : null;

        return $key ? 'sha256//'.base64_encode(hash('sha256', base64_decode((string) preg_replace('/-----[^-]+-----|\s/', '', $key)), true)) : null;
    }

    /** "14M", "2.5 GB" or "unlimited" as bytes. */
    public static function bytes(mixed $is, int $plain = 1): ?int
    {
        if (is_int($is) || is_float($is) || (is_string($is) && is_numeric($is))) {
            return (float) $is < 0 ? null : (int) ((float) $is * $plain);
        }
        if (! is_string($is) || ! preg_match('/^\s*([\d.]+)\s*([KMGT])/i', $is, $m)) {
            return null;
        }

        return (int) ((float) $m[1] * 1024 ** (strpos('KMGT', strtoupper($m[2])) + 1));
    }

    /** A number, or null for "as many as you like". */
    protected static function many(mixed $is): ?int
    {
        return is_numeric($is) && (int) $is >= 0 ? (int) $is : null;
    }
}
