<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Livewire;

use App\Livewire\Component;
use App\Models\Service;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\BloxentHosting\Host;
use Paymenter\Extensions\Servers\BloxentHosting\Keeper;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
use Paymenter\Extensions\Servers\BloxentHosting\Refused;
use Paymenter\Extensions\Servers\BloxentHosting\Unsure;

/** The account on the page of its service. The same page for every system; the browser only talks to the shop. */
class Panel extends Component
{
    #[Locked]
    public int $id;

    #[Locked]
    public string $part = 'account';

    /** Shown because somebody pressed on it. */
    #[Locked]
    public ?string $word = null;

    #[Locked]
    public ?string $code = null;

    /** @var array<string, string> what is shown once */
    #[Locked]
    public array $once = [];

    /** @var array<string, string> */
    public array $new = [];

    private ?Account $account = null;

    public function mount(Service $service, string $part = 'account'): void
    {
        $this->id = $service->id;
        $this->part = in_array($part, self::parts($this->row()), true) ? $part : 'account';
    }

    /** @return list<string> the pages beside the first one */
    public static function parts(Account $one): array
    {
        return $one->state === Account::READY ? array_keys((Host::KINDS[$one->kind] ?? Host::class)::LISTS) : [];
    }

    private function row(): Account
    {
        if ($this->account) {
            return $this->account;
        }
        $service = Service::findOrFail($this->id);
        $this->authorize('view', $service);

        return $this->account = Account::of($service) ?? abort(404);
    }

    private function open(): Account
    {
        $row = $this->row();
        abort_unless($row->open(), 403);

        return $row;
    }

    private function can(string $what): bool
    {
        return in_array($what, $this->row()->host()::CAN, true);
    }

    /** One change at a time, and none too often. */
    private function does(Closure $do, ?string $said = null): bool
    {
        $row = $this->open();
        if (! RateLimiter::attempt("bxhosting:do:$row->id", 20, fn (): bool => true)) {
            $this->notify(__('bxhosting::t.often'), 'error');

            return false;
        }
        $lock = Cache::lock("bxhosting:do:$row->id", 120);
        if (! $lock->get()) {
            $this->notify(__('bxhosting::t.wait'), 'error');

            return false;
        }
        try {
            $do($row, $row->host());
            $said && $this->notify(__("bxhosting::t.$said"));

            return true;
        } catch (Refused|Unsure $e) {
            $why = $e instanceof Refused ? $e->reason : '';
            $why === '' && report($e);
            $this->notify(__('bxhosting::t.'.($why ?: 'failed')), 'error');

            return false;
        } finally {
            $lock->release();
            unset($this->rows);
        }
    }

    /** After the page is there: ask for the numbers if they are old. So nobody waits for a slow server. */
    public function fresh(bool $now = false): void
    {
        $row = $this->row();
        if ($row->open() && ($now || ! $row->seen_at || $row->seen_at->lt(now()->subSeconds(60)))) {
            Cache::add("bxhosting:look:$row->id", 1, 10) && Keeper::see($row);
        }
    }

    public function prove(): void
    {
        $row = $this->row();
        if ($row->state !== Account::PROOF || ! RateLimiter::attempt("bxhosting:prove:$row->id", 10, fn (): bool => true)) {
            return;
        }
        Keeper::prove($row) || $this->notify(__('bxhosting::t.proof_no'), 'error');
    }

    public function reveal(): void
    {
        $row = $this->open();
        $this->word = $this->word === null ? (string) ($row->host()->ways($row)['secret'] ?? $row->word) : null;
    }

    public function renew(): void
    {
        $this->can('word') && $this->does(function (Account $row, Host $host): void {
            $new = Host::secret();
            $host->word($row, $new);
            $row->update(['word' => $new]);
            $this->word = $new;
        }, 'renewed');
    }

    public function door(): mixed
    {
        $to = null;
        $this->can('door') && $this->does(function (Account $row, Host $host) use (&$to): void {
            $to = $host->door($row);
            preg_match('~^https?://~', $to) || throw new Refused('This is no address: '.mb_substr($to, 0, 60));
        });

        return $to ? $this->redirect($to) : null;
    }

    public function press(string $what): void
    {
        in_array($what, ['start', 'stop', 'restart'], true) && $this->can('power') && $this->does(function (Account $row, Host $host) use ($what): void {
            $host->power($row, $what);
            Keeper::see($row);
        });
    }

    /** @return ?list<array<string, mixed>> null when nobody answers */
    #[Computed]
    public function rows(): ?array
    {
        $row = $this->row();
        if ($this->part === 'account' || ! $row->open()) {
            return [];
        }
        try {
            return $row->host()->list($row, $this->part);
        } catch (Refused|Unsure $e) {
            report($e);

            return null;
        }
    }

    public function put(): void
    {
        $fields = $this->row()->host()::LISTS[$this->part] ?? abort(404);
        $with = array_map(fn (mixed $one): string => is_scalar($one) ? mb_substr(trim((string) $one), 0, 500) : '', array_intersect_key($this->new, $fields));
        $good = $this->does(function (Account $row, Host $host) use ($with): void {
            $most = $host->most($row, $this->part);
            if ($most !== null && count($host->list($row, $this->part)) >= $most) {
                throw new Refused('There are as many as were sold.', 'full');
            }
            $this->once = $host->add($row, $this->part, $with);
        });
        if ($good) {
            $this->new = array_map(fn (): string => '', $fields);
        }
    }

    public function drop(string $id): void
    {
        $this->shut();
        $this->does(fn (Account $row, Host $host) => $host->drop($row, $this->part, $id), 'dropped');
    }

    /** A new password for one row. */
    public function change(string $id): void
    {
        $this->does(function (Account $row, Host $host) use ($id): void {
            method_exists($host, 'rowWord') || throw new Refused('Not possible here.');
            $this->once = ['login' => $id, 'word' => $host->rowWord($row, $this->part, $id)];
        });
    }

    /** The settings of a device as a picture that a phone reads. */
    public function picture(string $id): void
    {
        $this->can('files') && $this->does(function (Account $row, Host $host) use ($id): void {
            [, $is, $reads] = $host->file($row, $id);
            $reads || throw new Refused('No phone reads this.');
            $svg = (new Writer(new ImageRenderer(new RendererStyle(280, 2), new SvgImageBackEnd)))->writeString($is);
            $this->code = 'data:image/svg+xml;base64,'.base64_encode($svg);
        });
    }

    public function shut(): void
    {
        $this->once = [];
        $this->code = null;
    }

    public function render()
    {
        $row = $this->row();
        $host = null;
        try {
            $host = $row->host();
        } catch (Refused) {
            // The server was taken out of the shop.
        }

        return view('bxhosting::panel', ['row' => $row, 'host' => $host, 'open' => $row->open() && $host, 'ways' => $row->open() && $host ? $host->ways($row) : []]);
    }
}
