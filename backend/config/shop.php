<?php

return [

    /*
    |--------------------------------------------------------------------------
    | On-site checkout
    |--------------------------------------------------------------------------
    |
    | Off since buyers are sent to Shopee: the order and payment-creation
    | routes answer 403. Webhooks, order lookup and order history stay open.
    | After changing CHECKOUT_ENABLED on the server, run `php artisan optimize`
    | (the config is cached).
    |
    */

    'checkout_enabled' => (bool) env('CHECKOUT_ENABLED', false),

];
