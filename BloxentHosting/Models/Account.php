<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Models;

use App\Helpers\ExtensionHelper;
use App\Models\Server;
use App\Models\Service;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Paymenter\Extensions\Servers\BloxentHosting\Host;

/** What a customer has at one of the hosts, and the service it belongs to. */
class Account extends Model
{
    /** Waits until the customer has shown that the domain is theirs. */
    public const string PROOF = 'proof';

    public const string MAKING = 'making';

    public const string READY = 'ready';

    /** Refused too often. Somebody has to look at it. */
    public const string STUCK = 'stuck';

    /** Over: closed now, deleted when its days are over. */
    public const string ENDING = 'ending';

    public const string GONE = 'gone';

    protected $table = 'ext_bxhosting_accounts';

    protected $guarded = ['id'];

    protected $attributes = ['tries' => 0, 'held' => false];

    protected $casts = ['what' => 'array', 'memo' => 'encrypted:array', 'seen' => 'array', 'held' => 'boolean', 'word' => 'encrypted', 'next_at' => 'datetime', 'seen_at' => 'datetime', 'made_at' => 'datetime', 'ends_at' => 'datetime'];

    protected $hidden = ['word', 'memo'];

    public static function of(Service $service): ?self
    {
        return self::where('service_id', $service->id)->latest('id')->first();
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function host(): Host
    {
        return Host::of($this->server);
    }

    public function setting(string $key, mixed $else = null): mixed
    {
        $is = $this->server ? ExtensionHelper::settingsToArray($this->server->settings)[$key] ?? null : null;

        return $is === null || $is === '' ? $else : $is;
    }

    /** What was sold: from the product and the options of the customer. */
    public function want(string $key, mixed $else = null): mixed
    {
        $is = $this->what[$key] ?? null;

        return $is === null || $is === '' ? $else : $is;
    }

    public function memo(string $key, mixed $else = null): mixed
    {
        return $this->memo[$key] ?? $else;
    }

    /** Written down at once, so that it is known whatever happens next. */
    public function note(array $more): void
    {
        $this->update(['memo' => array_filter($more + ($this->memo ?? []), fn (mixed $one): bool => $one !== null)]);
    }

    /** May the customer do something with it now? */
    public function open(): bool
    {
        return $this->state === self::READY && ! $this->held && $this->service?->status === Service::STATUS_ACTIVE;
    }
}
