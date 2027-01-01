<?php

namespace Paymenter\Extensions\Servers\BloxentHosting;

use App\Models\Service;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
use Symfony\Component\HttpFoundation\Response;

/** The file with which a device gets in. It is a key, so nobody keeps a copy of it on the way. */
class Get
{
    public function __invoke(Service $service, string $id): Response
    {
        Gate::authorize('view', $service);
        $one = Account::of($service) ?? abort(404);
        try {
            abort_unless($one->open() && in_array('files', $one->host()::CAN, true), 404);
            abort_unless(RateLimiter::attempt("bxhosting:file:$service->id", 30, fn (): bool => true), 429);
            [$name, $is] = $one->host()->file($one, $id);
        } catch (Refused|Unsure $e) {
            report($e);
            abort($e instanceof Refused && $e->reason === 'lost' ? 404 : 503);
        }

        return response($is, 200, ['Content-Type' => 'application/octet-stream', 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }
}
