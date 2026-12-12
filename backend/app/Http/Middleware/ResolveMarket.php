<?php

namespace App\Http\Middleware;

use App\Models\Market;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For /api/markets/{market}/...: the market decides prices, currency and
 * stock, and text is returned in each of its languages. A market that is off
 * does not exist.
 */
class ResolveMarket
{
    public function handle(Request $request, Closure $next): Response
    {
        $market = Market::query()
            ->where('code', $request->route('market'))
            ->where('is_active', true)
            ->firstOrFail();

        $request->attributes->set('market', $market);
        $request->attributes->set('translations', $market->enabled_locales);
        $request->route()->forgetParameter('market');

        return $next($request);
    }
}
