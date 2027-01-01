<?php

namespace Paymenter\Extensions\Servers\BloxentHosting;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Server;
use App\Helpers\ExtensionHelper;
use App\Models\Product;
use App\Models\Service;
use Exception;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Servers\BloxentHosting\Livewire\Panel;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;

#[ExtensionMeta(
    name: 'Hosting',
    description: 'Sell websites, mail, cloud storage, VPN, voice and media: thirteen systems from cPanel to Jellyfin, with one page for your customers.',
    version: '1.0.0',
    author: 'Bloxent by Zrzur',
    url: 'https://github.com/bloxent/paymenter-hosting',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxMjgiIGhlaWdodD0iMTI4IiB2aWV3Qm94PSIwIDAgMTI4IDEyOCI+PHJlY3QgeD0iMTAiIHk9IjE0IiB3aWR0aD0iMTA4IiBoZWlnaHQ9IjcwIiByeD0iMTIiIGZpbGw9IiM1NzUxOTkiLz48cGF0aCBkPSJNMTAgMjZhMTIgMTIgMCAwIDEgMTItMTJoODRhMTIgMTIgMCAwIDEgMTIgMTJ2OEgxMHoiIGZpbGw9IiM4RTg3RTAiLz48cmVjdCB4PSIyMCIgeT0iMjAiIHdpZHRoPSIyMCIgaGVpZ2h0PSI4IiByeD0iNCIgZmlsbD0iI0ZGRTNDMiIvPjxyZWN0IHg9IjIyIiB5PSI0NCIgd2lkdGg9IjQ0IiBoZWlnaHQ9IjI4IiByeD0iNiIgZmlsbD0iI0YyQUI2MiIvPjxyZWN0IHg9Ijc0IiB5PSI0NCIgd2lkdGg9IjMyIiBoZWlnaHQ9IjgiIHJ4PSI0IiBmaWxsPSIjRkZFM0MyIi8+PHJlY3QgeD0iNzQiIHk9IjYwIiB3aWR0aD0iMjIiIGhlaWdodD0iOCIgcng9IjQiIGZpbGw9IiM4RTg3RTAiLz48cmVjdCB4PSIxMCIgeT0iOTIiIHdpZHRoPSIxMDgiIGhlaWdodD0iMjQiIHJ4PSIxMCIgZmlsbD0iIzhFODdFMCIvPjxyZWN0IHg9IjIyIiB5PSIxMDAiIHdpZHRoPSI0MCIgaGVpZ2h0PSI4IiByeD0iNCIgZmlsbD0iIzU3NTE5OSIvPjxyZWN0IHg9Ijk0IiB5PSIxMDAiIHdpZHRoPSIxMiIgaGVpZ2h0PSI4IiByeD0iNCIgZmlsbD0iI0YyQUI2MiIvPjwvc3ZnPg==',
)]
class BloxentHosting extends Server
{
    private const string PATH = 'extensions/Servers/BloxentHosting/database/migrations';

    /**
     * The form shows what the chosen system needs. When Paymenter saves, it asks once more, and then with the values of the
     * first server of this extension, whatever that one runs. So everything but the form gets the fields of all systems:
     * a field that is not named here is thrown away without a word.
     */
    public function getConfig($values = []): array
    {
        if (in_array('getConfigAsInputs', array_column(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 8), 'function'), true)) {
            return $this->fields((string) ($values['kind'] ?? ''));
        }
        $all = [];
        foreach (array_keys(Host::KINDS) as $kind) {
            foreach ($this->fields($kind) as $one) {
                $one['encrypted'] = ($one['encrypted'] ?? false) || ($all[$one['name']]['encrypted'] ?? false);
                $all[$one['name']] = $one;
            }
        }

        return array_values($all);
    }

    private function fields(string $kind): array
    {
        $kind = Host::KINDS[$kind] ?? null;
        $all = [['name' => 'kind', 'type' => 'select', 'label' => 'System', 'options' => array_map(fn (string $one): string => $one::NAME, Host::KINDS), 'required' => true, 'live' => true, 'description' => $kind ? $kind::HELP : 'What runs on your server? The fields for it come up when you choose. Add one server here for each of yours.']];
        if (! $kind) {
            return $all;
        }
        if ($kind::AT !== '') {
            $all[] = ['name' => 'url', 'type' => 'text', 'label' => 'Address', 'required' => true, 'placeholder' => $kind::AT, 'validation' => 'url:https,http', 'description' => 'As the shop reaches it.'];
        }
        foreach ($kind::FIELDS as $name => [$label, $type, $help]) {
            $all[] = ['name' => $name, 'type' => $type, 'label' => $label, 'required' => ! str_starts_with($help, 'Optional') && $type !== 'checkbox', 'encrypted' => $type === 'password' || $name === 'key', 'description' => $help];
        }
        $all[] = ['name' => 'page', 'type' => 'text', 'label' => 'Address for customers', 'required' => false, 'validation' => 'nullable|url:https,http', 'description' => 'Optional. Where customers sign in, if it is another one.'];
        if ($kind::AT !== '') {
            $all[] = ['name' => 'pin', 'type' => 'text', 'label' => 'Certificate', 'required' => false, 'placeholder' => 'sha256//', 'validation' => ['nullable', 'regex:~^sha256//[A-Za-z0-9+/]{43}=$~'], 'description' => 'Optional. Only for a certificate that nobody has signed: press Test Connection, and the shop tells you what belongs here. Then exactly this certificate is accepted.'];
        }
        if ($kind::DOMAIN) {
            $all[] = ['name' => 'proof', 'type' => 'select', 'label' => 'Customers show that the domain is theirs', 'options' => [['value' => '1', 'label' => 'Yes'.($kind::PROOF ? ' (please, with mail)' : '')], ['value' => '0', 'label' => 'No']], 'required' => true, 'description' => 'They set one record, the shop finds it by itself and goes on. Without it somebody could order a domain of somebody else and catch the mail that your other customers send there.'];
        }
        $all[] = ['name' => 'days', 'type' => 'number', 'label' => 'Days before an account is deleted', 'default' => 7, 'min_value' => 0, 'max_value' => 60, 'required' => false, 'description' => 'When a service ends, the account is closed at once and deleted after these days. Until then it can come back. Empty means 7.'];

        return $all;
    }

    private function host(): Host
    {
        return new (Host::KINDS[$this->config('kind') ?? ''] ?? throw new Refused('Choose the system first.'))($this->config, (int) ($this->config['id'] ?? 0));
    }

    public function testConfig(): bool|string
    {
        try {
            $this->host()->hello();

            return true;
        } catch (Refused|Unsure $e) {
            return $e->getMessage();
        }
    }

    public function boot(): void
    {
        Lang::addNamespace('bxhosting', __DIR__.'/lang');
        View::addNamespace('bxhosting', __DIR__.'/resources/views');
        Livewire::component('bxhosting.panel', Panel::class);
        Event::listen('permissions', fn (): array => ['admin.bxhosting.view' => 'See the accounts of Hosting', 'admin.bxhosting.update' => 'Try accounts of Hosting again']);
        Event::listen('bxguard.data', fn ($user) => ['hosting' => Account::whereHas('service', fn ($q) => $q->where('user_id', $user->id))->get(['id', 'service_id', 'kind', 'state', 'login', 'domain', 'made_at', 'ends_at'])->toArray()]);
        Route::middleware(['web', 'auth'])->get('/services/{service}/hosting/{id}', Get::class)->where('id', '[\w-]{1,60}')->name('bxhosting.file');
        if (app()->runningInConsole()) {
            Schedule::call(fn () => Keeper::sweep())->name('bxhosting-keeper')->everyMinute()->withoutOverlapping(10)->onOneServer();
        }
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function enabled(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function upgraded($old = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function getProductConfig($values = []): array
    {
        try {
            $host = $this->host();
            $all = [];
            foreach ($host->choices() as $name => $one) {
                $all[] = ['name' => $name, 'type' => 'select', 'label' => $one[0], 'options' => $one[1], 'required' => ($one[3] ?? true), 'description' => $one[2] ?? ''];
            }
            foreach ($host::SELLS as $name => [$label, $help, $else]) {
                $all[] = is_bool($else)
                    ? ['name' => $name, 'type' => 'checkbox', 'label' => $label, 'default' => $else, 'required' => false, 'description' => $help]
                    : ['name' => $name, 'type' => is_int($else) || $else === null ? 'number' : 'text', 'label' => $label, 'default' => $else, 'required' => false, 'description' => $help] + (is_string($else) ? [] : ['min_value' => 0]);
            }

            return $all;
        } catch (Refused|Unsure $e) {
            throw new Exception($e->getMessage(), previous: $e);
        }
    }

    public function getCheckoutConfig(Product $product, $values = [], $settings = []): array
    {
        $host = $this->host();
        if (! $host::DOMAIN) {
            return [];
        }
        $server = $product->server_id;

        return [['name' => 'domain', 'type' => 'text', 'label' => __('bxhosting::t.domain'), 'required' => true, 'placeholder' => 'example.com', 'validation' => ['required', function (string $field, mixed $value, callable $fail) use ($server): void {
            $is = Keeper::domain(is_string($value) ? $value : null);
            if (! $is || Keeper::everybodys($is)) {
                $fail(__('bxhosting::t.domain_wrong'));
            } elseif (Keeper::taken($is, $server)) {
                $fail(__('bxhosting::t.domain_taken'));
            }
        }]]];
    }

    public function createServer(Service $service, $settings, $properties): array
    {
        Keeper::order($service, $settings, $properties);

        return [];
    }

    private function one(Service $service): Account
    {
        return Account::of($service) ?? throw new Exception('This service has no account yet.');
    }

    public function suspendServer(Service $service, $settings, $properties): bool
    {
        Keeper::hold($this->one($service));

        return true;
    }

    public function unsuspendServer(Service $service, $settings, $properties): bool
    {
        Keeper::free($this->one($service));

        return true;
    }

    public function terminateServer(Service $service, $settings, $properties): bool
    {
        ($one = Account::of($service)) && Keeper::finish($one);

        return true;
    }

    public function upgradeServer(Service $service, $settings, $properties): bool
    {
        $one = $this->one($service);
        Keeper::change($one, Keeper::what($one->host(), $settings, $properties));

        return true;
    }

    public function getActions(Service $service, $settings = [], $properties = []): array
    {
        $one = Account::of($service);

        return $one ? array_map(fn (string $part): array => ['type' => 'view', 'name' => $part, 'label' => __("bxhosting::t.$part")], ['account', ...Panel::parts($one)]) : [];
    }

    public function getView(Service $service, $settings, $properties, $view)
    {
        return view('bxhosting::view', ['service' => $service, 'part' => (string) $view]);
    }
}
