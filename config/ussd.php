<?php

return [

    /*
    |--------------------------------------------------------------------------
    | USSD Namespace
    |--------------------------------------------------------------------------
    |
    | This sets the root namespace for USSD component classes.
    |
    */

    'namespace' => env('USSD_NAMESPACE', 'App\Ussd'),


     /*
    |--------------------------------------------------------------------------
    | Record Store
    |--------------------------------------------------------------------------
    |
    | This sets the cache store to be used by USSD Record.
    |
    */

    'record_store' => env('USSD_STORE'),

    /*
    |--------------------------------------------------------------------------
    | Session Lifetime
    |--------------------------------------------------------------------------
    |
    | This sets how many seconds a session is kept after the last answer. It
    | covers the data the package keeps itself, not the values you save in a
    | Record. Set it to null to keep sessions until you clear the cache store.
    |
    */

    'session_ttl' => env('USSD_SESSION_TTL', 86400),
];
