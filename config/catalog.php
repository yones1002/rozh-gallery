<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Public list cache lifetime
    |--------------------------------------------------------------------------
    |
    | Seconds to keep a public catalog GET response. Change this value in one place.
    | The lists are product categories, blog categories, and tags.
    |
    */

    'list_cache_ttl' => 300,

    /*
    |--------------------------------------------------------------------------
    | Public list page size
    |--------------------------------------------------------------------------
    |
    | Fixed page size for the public catalog lists. Clients do not choose it,
    | so every caller shares one cache entry per page.
    |
    */

    'list_per_page' => 15,

];
