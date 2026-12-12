<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\MarketResource;
use App\Models\Market;

class MarketController extends Controller
{
    /** The shops that are open, for the storefront's routes and switcher. */
    public function index()
    {
        return MarketResource::collection(Market::where('is_active', true)->orderBy('id')->get());
    }
}
