<?php

return [
    /*
    | Keys of the outside services the films and series screens read: TMDB (titles,
    | posters, where to watch, recommendations; either the v3 API key or the v4 read
    | access token) and OMDb (IMDb, Rotten Tomatoes and Metacritic ratings; optional).
    */
    'tmdb_api_key' => env('TMDB_API_KEY'),
    'omdb_api_key' => env('OMDB_API_KEY'),

    /* The two people who watch and rate. They are not tied to logins. */
    'viewers' => [
        'me' => env('MOVIES_VIEWER_ME', 'Mariusz'),
        'partner' => env('MOVIES_VIEWER_PARTNER', 'Natalia'),
    ],

    /* Language of titles and descriptions and the country of the "where to watch" data. */
    'language' => 'pl-PL',
    'region' => 'PL',

    /*
    | Recipient of the "new in your subscriptions" e-mail (several: comma separated).
    | Empty: the address of the games deal report; both empty: no e-mail.
    */
    'mail_to' => env('MOVIES_MAIL_TO') ?: env('DASHBOARD_MAIL_TO'),

    /*
    | How many library titles one run of movies:refresh brings up to date: first the ones still
    | to be watched or checked, then the rest, each group starting with the title read longest ago.
    */
    'refresh_per_run' => 120,

    'recommendations' => [
        /* Own rating from which a watched title seeds the "may interest you" section. */
        'seed_rating' => 7,
        /* At most this many library titles are asked for similar ones (the newest first). */
        'max_seeds' => 30,
        /* A suggestion needs at least this TMDB rating and this many votes (upcoming titles excepted). */
        'min_rating' => 6.5,
        'min_votes' => 50,
        /* A series counts as new for this many months after its first episode. */
        'new_series_months' => 24,
        'per_section' => 60,
        /* The best this many titles of a section are checked for the services they are on. */
        'providers_per_section' => 40,

        /* Classics: released at least this many years ago, with at least this rating and this many votes. */
        'classics' => [
            'min_age_years' => 20,
            'min_rating' => 7.5,
            'min_votes_movie' => 3000,
            'min_votes_series' => 500,
            'pages_movie' => 3,
            'pages_series' => 2,
        ],
    ],
];
