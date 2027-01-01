<?php

namespace Paymenter\Extensions\Servers\BloxentHosting;

use App\Models\Service;
use Closure;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Paymenter\Extensions\Servers\BloxentHosting\Jobs\Step;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;

/** Makes, closes and deletes accounts. Whatever breaks in between, the next look goes on from there and never makes a second one. */
class Keeper
{
    /** Domains that belong to everybody. Nobody may take their mail away from the others on the same server. */
    private const string EVERYBODY = '/(^|\.)(gmail|googlemail|google|outlook|hotmail|live|msn|yahoo|ymail|icloud|me|mac|aol|gmx|web|t-online|proton|protonmail|pm|mail|yandex|qq|163|126|zoho|posteo|mailbox|freenet|orange|libero|paypal|amazon|apple|microsoft|facebook|example)\.(com|net|org|de|fr|at|ch|me|ru|it|es|co\.uk|eu)$/';

    /** Only for tests: the TXT records of a name. @var ?Closure(string): list<string> */
    public static ?Closure $names = null;

    /** A domain as it is stored: small letters, without scheme and end. Null when it is none. */
    public static function domain(?string $is): ?string
    {
        $is = strtolower(rtrim(trim((string) preg_replace('~^https?://|/.*$~i', '', trim((string) $is))), '.'));
        $is = $is !== '' && preg_match('/[^\x20-\x7e]/', $is) ? (string) idn_to_ascii($is, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46) : $is;

        return strlen($is) <= 190 && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/', $is) ? $is : null;
    }

    public static function everybodys(string $domain): bool
    {
        return (bool) preg_match(self::EVERYBODY, $domain);
    }

    /** Has somebody else this domain already? */
    public static function taken(string $domain, ?int $server, ?int $but = null): bool
    {
        return Account::where('domain', $domain)->where('server_id', $server)->whereNot('state', Account::GONE)->when($but, fn ($q) => $q->whereNot('id', $but))->exists();
    }

    public static function order(Service $service, array $settings, array $properties): Account
    {
        if ((int) $service->quantity > 1) {
            throw new Exception('One service is one account. Turn off "allow quantity" for this product.');
        }
        $has = Account::of($service);
        if ($has?->state === Account::ENDING) {
            return self::spare($has);
        }
        if ($has && $has->state !== Account::GONE) {
            self::later($has, 0);

            return $has;
        }
        $server = $service->product->server;
        $host = Host::of($server);
        $kind = array_search($host::class, Host::KINDS, true);
        $domain = null;
        if ($host::DOMAIN) {
            $domain = self::domain($properties['domain'] ?? null) ?? throw new Exception('This service has no domain. Enter one under "domain" in its properties.');
            if (self::everybodys($domain)) {
                throw new Exception("$domain belongs to everybody and is not sold.");
            }
        }
        // Two calls at once must not make two accounts.
        $one = DB::transaction(function () use ($service, $server, $host, $kind, $domain, $settings, $properties, $has): Account {
            Service::whereKey($service->id)->lockForUpdate()->first();
            $now = Account::of($service);
            if ($now && $now->id !== $has?->id) {
                return $now;
            }
            if ($domain && self::taken($domain, $server->id)) {
                throw new Exception("$domain is in use by another service.");
            }
            $one = Account::create(['service_id' => $service->id, 'server_id' => $server->id, 'kind' => $kind, 'state' => Account::MAKING, 'domain' => $domain, 'what' => self::what($host, $settings, $properties), 'word' => Host::secret(), 'memo' => []]);
            $ask = $domain && $one->setting('proof', $host::PROOF);
            $one->update(['login' => $host->login($one), 'state' => $ask ? Account::PROOF : Account::MAKING, 'memo' => $ask ? ['proof' => Str::lower(Str::random(24))] : []]);

            return $one;
        });
        $one->state === Account::PROOF ? $one->update(['next_at' => now()->addMinutes(5)]) : self::later($one, 0);

        return $one;
    }

    /** What is sold: the product, and over it the options that the customer chose. */
    public static function what(Host $host, array $settings, array $properties): array
    {
        $keys = array_flip([...array_keys($host::SELLS), ...$host->keys()]);

        $full = fn (array $all): array => array_filter(array_intersect_key($all, $keys), fn (mixed $one): bool => $one !== null && $one !== '');

        return array_replace($full($settings), $full($properties));
    }

    public static function later(Account $one, int $seconds = 5): void
    {
        $one->update(['next_at' => now()->addSeconds($seconds)]);
        Step::dispatch($one->id)->delay($seconds)->afterCommit();
    }

    /** @return array{0: string, 1: string} name and value of the record that shows whose domain it is */
    public static function record(Account $one): array
    {
        return ['_bloxent.'.$one->domain, 'bloxent='.$one->memo('proof')];
    }

    /** Is the record there? Then the account is made. */
    public static function prove(Account $one): bool
    {
        if ($one->state !== Account::PROOF) {
            return true;
        }
        [$name, $value] = self::record($one);
        $all = self::$names ? (self::$names)($name) : array_map(fn (array $r): string => implode('', $r['entries'] ?? [$r['txt'] ?? '']), @dns_get_record($name, DNS_TXT) ?: []);
        if (! in_array($value, array_map(trim(...), $all), true)) {
            return false;
        }
        $one->update(['state' => Account::MAKING, 'tries' => 0]);
        self::later($one, 0);

        return true;
    }

    /** The next step of whatever is open. */
    public static function step(Account $one): void
    {
        $lock = Cache::lock("bxhosting:step:{$one->id}", 280);
        if (! $lock->get()) {
            return;
        }
        try {
            $one->refresh();
            match ($one->state) {
                Account::PROOF => self::prove($one) || $one->update(['next_at' => $one->created_at->gt(now()->subDays(30)) ? now()->addMinutes($one->created_at->gt(now()->subDay()) ? 5 : 60) : null]),
                Account::MAKING => self::make($one),
                Account::READY => self::tend($one),
                Account::ENDING => self::end($one),
                default => $one->update(['next_at' => null]),
            };
        } catch (Refused|Unsure $e) {
            self::wait($one, $e);
        } finally {
            $lock->release();
        }
    }

    private static function make(Account $one): void
    {
        $host = $one->host();
        if (! $one->memo('made')) {
            $there = $host->there($one);
            if ($there && ! $one->memo('sent')) {
                throw new Refused("There is an account called {$one->login} already, and it was not made for this service. Nothing was changed.");
            }
            if (! $there) {
                $one->note(['sent' => now()->timestamp]);
                $host->make($one);
            }
            $one->note(['made' => now()->timestamp]);
        }
        $host->shape($one);
        $one->update(['state' => Account::READY, 'made_at' => $one->made_at ?? now(), 'tries' => 0, 'said' => null, 'next_at' => null]);
        // Closed or over while it was being made.
        $one->held && self::owe($one, 'hold');
        self::see($one);
    }

    /** What is still owed to an account that is there, and a look at its numbers. */
    private static function tend(Account $one): void
    {
        $host = $one->host();
        if ($owes = $one->memo('owes')) {
            match ($owes) { 'hold' => $host->hold($one), 'free' => $host->free($one), default => $host->shape($one) };
            // Something newer may have come in between.
            $one->refresh();
            $one->memo('owes') === $owes && $one->note(['owes' => null]);
        }
        $one->update(['tries' => 0, 'said' => null, 'next_at' => $one->memo('owes') ? now() : null]);
        self::see($one);
    }

    private static function end(Account $one): void
    {
        if ($one->ends_at?->isFuture()) {
            if ($one->memo('owes') === 'hold') {
                $one->host()->hold($one);
                $one->note(['owes' => null]);
            }
            $one->update(['next_at' => $one->ends_at, 'tries' => 0, 'said' => null]);

            return;
        }
        $host = $one->host();
        if ($one->memo('sent') && ($one->memo('made') || $host->there($one)) && ! $host->wipe($one)) {
            $one->update(['next_at' => now()->addSeconds(30)]);

            return;
        }
        $one->update(['state' => Account::GONE, 'word' => null, 'memo' => [], 'seen' => null, 'next_at' => null, 'said' => null, 'tries' => 0]);
    }

    private static function wait(Account $one, Refused|Unsure $e): void
    {
        $no = $e instanceof Refused;
        $tries = $one->tries + 1;
        $over = $no ? $tries >= 4 : $tries >= 60;
        $one->update(['tries' => $tries, 'said' => mb_substr($e->getMessage(), 0, 500), 'next_at' => $over ? null : now()->addSeconds([60, 120, 300, 900][$tries - 1] ?? 3600)] + ($over && $one->state === Account::MAKING ? ['state' => Account::STUCK] : []));
        ($tries === 1 || $over) && report($e);
    }

    /** Writes the numbers down, for the page of the customer and for the owner. */
    public static function see(Account $one): bool
    {
        try {
            $one->update(['seen' => $one->host()->look($one), 'seen_at' => now()]);

            return true;
        } catch (Refused|Unsure $e) {
            report($e);
            $one->update(['seen_at' => now()]);

            return false;
        }
    }

    /** Written down first, then done at once if somebody answers, else a little later. */
    private static function owe(Account $one, string $what): void
    {
        $one->note(['owes' => $what]);
        $one->update(['next_at' => now(), 'tries' => 0]);
    }

    public static function hold(Account $one): void
    {
        $one->update(['held' => true]);
        if ($one->state === Account::READY) {
            self::owe($one, 'hold');
            self::step($one);
        }
    }

    public static function free(Account $one): void
    {
        $one->update(['held' => false]);
        if ($one->state === Account::READY) {
            self::owe($one, 'free');
            self::step($one);
        }
    }

    public static function change(Account $one, array $what): void
    {
        $one->update(['what' => $what]);
        if ($one->state === Account::READY) {
            self::owe($one, 'shape');
            self::step($one);
        }
    }

    /** The service is over. Closed now, deleted when its days are over. */
    public static function finish(Account $one): void
    {
        if (in_array($one->state, [Account::ENDING, Account::GONE], true)) {
            return;
        }
        $days = $one->made_at ? max(0, min(60, (int) $one->setting('days', 7))) : 0;
        $one->update(['state' => Account::ENDING, 'held' => true, 'ends_at' => now()->addDays($days), 'tries' => 0, 'said' => null]);
        $one->made_at && $days && $one->note(['owes' => 'hold']);
        self::later($one, 0);
    }

    /** Back before it was deleted. */
    public static function spare(Account $one): Account
    {
        if ($one->state !== Account::ENDING) {
            return $one;
        }
        $one->update(['state' => $one->made_at ? Account::READY : Account::MAKING, 'held' => false, 'ends_at' => null, 'tries' => 0]);
        if ($one->made_at) {
            self::owe($one, 'free');
        }
        self::later($one, 0);

        return $one;
    }

    /** The owner says: once more. */
    public static function again(Account $one): void
    {
        $one->state === Account::STUCK && $one->update(['state' => Account::MAKING]);
        $one->update(['tries' => 0, 'said' => null]);
        self::step($one);
    }

    /** Every minute. */
    public static function sweep(): void
    {
        $stop = microtime(true) + 50;
        $due = Account::whereNotNull('next_at')->where('next_at', '<=', now())->oldest('next_at')->limit(40)->get();
        $old = Account::where('state', Account::READY)->where('held', false)->whereNull('next_at')->where(fn ($q) => $q->whereNull('seen_at')->orWhere('seen_at', '<', now()->subHours(6)))->oldest('seen_at')->limit(20)->get();
        foreach ($due->concat($old) as $one) {
            if (microtime(true) > $stop) {
                return;
            }
            self::step($one);
        }
    }
}
