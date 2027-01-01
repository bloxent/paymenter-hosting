<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Admin\Pages;

use App\Admin\Resources\ServerResource;
use App\Models\Product;
use App\Models\Server;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Servers\BloxentHosting\Host;
use Paymenter\Extensions\Servers\BloxentHosting\Keeper;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
use Paymenter\Extensions\Servers\BloxentHosting\Refused;
use Paymenter\Extensions\Servers\BloxentHosting\Unsure;

/** All accounts of all systems in one place, the servers they are on, and what can be sold. */
class Hosting extends Page
{
    public const array TABS = ['accounts' => 'Accounts', 'servers' => 'Your servers', 'systems' => 'Systems'];

    public const array STATES = [Account::PROOF => ['Waits for the domain', 'is-wait'], Account::MAKING => ['Being made', 'is-wait'], Account::READY => ['Ready', 'is-on'], Account::STUCK => ['Look at it', 'is-bad'], Account::ENDING => ['Closed, deleted later', 'is-off'], Account::GONE => ['Deleted', 'is-off']];

    public const array GROUPS = ['Websites' => ['cpanel', 'hestia', 'cloudpanel', 'cyberpanel', 'froxlor'], 'Mail' => ['mailcow'], 'Files and storage' => ['nextcloud', 'garage', 'rustfs'], 'VPN' => ['wgeasy', 'openvpn'], 'Voice and media' => ['teamspeak', 'jellyfin']];

    public const array ABOUT = [
        'cpanel' => 'Accounts with the packages of WHM, one press to sign in, disk and traffic',
        'hestia' => 'Users with the packages of Hestia, the domain is set up at once',
        'cloudpanel' => 'A website with a user of its own, over the command line of CloudPanel',
        'cyberpanel' => 'Websites with the packages of CyberPanel',
        'froxlor' => 'Customers with your hosting plans, one press to sign in',
        'mailcow' => 'Mail for a domain: customers make mailboxes and forwardings in the shop, with the records for their domain',
        'nextcloud' => 'A cloud of a chosen size for files, calendars and contacts',
        'garage' => 'S3 storage: customers make buckets in the shop, all together within what they bought',
        'rustfs' => 'S3 storage: customers make buckets in the shop, all together within what they bought',
        'wgeasy' => 'Customers add their devices in the shop, with a file and a code for the phone',
        'openvpn' => 'Customers add their devices in the shop, each with a file of its own',
        'teamspeak' => 'A voice server with slots: start, stop and privilege keys in the shop',
        'jellyfin' => 'An account for your media with a number of screens',
    ];

    protected string $view = 'bxhosting::admin';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-window-line';

    protected static ?string $title = 'Hosting';

    protected static ?string $slug = 'bloxent-hosting';

    #[Url]
    public string $tab = '';

    #[Url]
    public string $search = '';

    #[Url]
    public string $state = '';

    #[Url]
    public string $server = '';

    public int $more = 1;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxhosting.view');
    }

    public static function getNavigationBadge(): ?string
    {
        return self::canAccess() && ($n = Account::where('state', Account::STUCK)->count()) ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    private static function may(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxhosting.update');
    }

    public function againAction(): Action
    {
        return Action::make('again')->label(fn (array $arguments): string => ($arguments['ready'] ?? false) ? 'Look now' : 'Try again')->size('sm')->color('gray')->authorize(fn (): bool => self::may())->action(function (array $arguments): void {
            $one = Account::findOrFail($arguments['id'] ?? 0);
            Keeper::again($one);
            $one->refresh();
            $one->said
                ? Notification::make()->title("$one->login does not work yet")->body($one->said)->danger()->persistent()->send()
                : Notification::make()->title("$one->login: ".self::STATES[$one->state][0])->success()->send();
        });
    }

    public function testAction(): Action
    {
        return Action::make('test')->label('Test')->size('sm')->color('gray')->authorize(fn (): bool => self::may())->action(function (array $arguments): void {
            $server = Server::where('extension', 'BloxentHosting')->findOrFail($arguments['id'] ?? 0);
            try {
                Notification::make()->title("$server->name works")->body(Host::of($server)->hello().' lets the shop in.')->success()->send();
            } catch (Refused|Unsure $e) {
                Notification::make()->title("$server->name does not work")->body($e->getMessage())->danger()->persistent()->send();
            }
        });
    }

    protected function getViewData(): array
    {
        $servers = Server::where('extension', 'BloxentHosting')->with('settings')->orderBy('name')->get();
        $on = isset(self::TABS[$this->tab]) ? $this->tab : ($servers->isEmpty() ? 'systems' : 'accounts');
        $size = 30 * max(1, min($this->more, 20));
        $find = trim($this->search);
        $like = '%'.addcslashes($find, '%_\\').'%';
        $list = $on !== 'accounts' ? collect() : Account::with('service.user', 'service.product', 'server')
            ->when(isset(self::STATES[$this->state]), fn ($q) => $q->where('state', $this->state), fn ($q) => $q->whereNot('state', Account::GONE))
            ->when(ctype_digit($this->server), fn ($q) => $q->where('server_id', (int) $this->server))
            ->when($find !== '', fn ($q) => $q->where(fn ($q) => $q->where('login', $find)->orWhere('service_id', ctype_digit($find) ? (int) $find : 0)->orWhere('domain', 'like', $like)->orWhereHas('service.user', fn ($q) => $q->where('email', 'like', $like))))
            ->orderByRaw('state = ? desc', [Account::STUCK])->latest('id')->limit($size + 1)->get();

        return ['on' => $on, 'servers' => $servers, 'counts' => Account::whereNotIn('state', [Account::GONE])->selectRaw('server_id, state, count(*) as many')->groupBy('server_id', 'state')->get()->groupBy('server_id'),
            'products' => Product::whereIn('server_id', $servers->pluck('id'))->orderBy('name')->get(['name', 'server_id'])->groupBy('server_id'), 'list' => $list->take($size), 'rest' => $list->count() > $size, 'may' => self::may(), 'new' => ServerResource::canCreate() ? ServerResource::getUrl('create') : null];
    }
}
