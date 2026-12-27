<?php

return [
    /*
    | Keys of the outside services the Entertainment module reads: IGDB (game
    | database, a Twitch application) and IsThereAnyDeal (prices).
    */
    'igdb_client_id' => env('IGDB_CLIENT_ID'),
    'igdb_client_secret' => env('IGDB_CLIENT_SECRET'),
    'itad_api_key' => env('ITAD_API_KEY'),

    /* Recipient of the daily deal report e-mail (several: comma separated). Empty turns the report off. */
    'mail_to' => env('DASHBOARD_MAIL_TO'),

    /* Game covers and artwork, kept outside the public folder and served to signed-in users. */
    'images_dir' => env('DASHBOARD_IMAGES_DIR', storage_path('app/dashboard/images')),
];
