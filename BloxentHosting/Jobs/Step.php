<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Paymenter\Extensions\Servers\BloxentHosting\Keeper;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;

class Step implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 280;

    public function __construct(public int $id) {}

    public function handle(): void
    {
        if ($one = Account::find($this->id)) {
            Keeper::step($one);
        }
    }
}
