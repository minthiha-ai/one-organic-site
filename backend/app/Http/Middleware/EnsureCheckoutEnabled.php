<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Refuses new orders and payments while config('shop.checkout_enabled') is off. */
class EnsureCheckoutEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('shop.checkout_enabled'), 403, 'Online checkout is closed. Please buy from our Shopee shop.');

        return $next($request);
    }
}
