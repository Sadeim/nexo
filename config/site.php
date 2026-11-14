<?php

/*
|--------------------------------------------------------------------------
| The public website
|--------------------------------------------------------------------------
| Facts about the shop that the website shows and the database does not
| hold yet. Each one says where it is meant to come from eventually.
*/

return [

    /*
     * Where the Google rating badge links: the shop's listing, reviews and
     * all.
     *
     * The rating and the review count themselves are NOT here. They are
     * settings (`google_rating`, `google_review_count`) on the dashboard's
     * Settings page, beside the phone and the address, because Ahmed updates
     * them when Google's numbers move and must not need a deploy to do it.
     */
    'google' => [
        'place_id' => env('GOOGLE_PLACE_ID', 'ChIJiaQjffO7D4gRegZBolwe58o'),
        'maps_url' => env(
            'GOOGLE_MAPS_URL',
            'https://www.google.com/maps/place/?q=place_id:ChIJiaQjffO7D4gRegZBolwe58o'
        ),
    ],

    /*
     * Which of the Claude Design project's files goes in which slot.
     *
     * Ids are App\Support\Media's ("photos/p04"), built from
     * resources/media/design by `php artisan media:build`. Each slot is
     * exactly where the design draws that file (Home, Gallery, Contact and
     * Services .dc.html).
     *
     * THE DESIGN IS THE DEFAULT. A slot shows the shop's own upload instead
     * only when there is a real one (App\Support\SiteImage::pick) — the CMS
     * field each slot reads is named beside it.
     *
     * Every id here must be in the manifest; MediaManifestTest walks this
     * whole array.
     */
    'design' => [
        // CMS: the first slider row's image.
        'hero' => 'photos/p04',

        // "Inside the shop". CMS: the about block's image1, image2; the third
        // has no CMS field.
        'shop' => ['photos/p18', 'photos/p08', 'photos/p17'],

        // "Look sharp. Book now." No CMS field.
        'closing' => 'photos/p03',

        // Contact. CMS: the contact page section's image for the first.
        'contact' => ['photos/p17', 'photos/p09', 'photos/p08'],

        // The homepage's strip and the gallery page. The shop's own works
        // (uploads) take the first places; the design's fill the rest.
        'gallery_home' => ['photos/p11', 'photos/p14s', 'photos/p02', 'photos/p15', 'photos/p12', 'photos/p16', 'photos/p10', 'photos/p05'],
        'gallery_page' => ['photos/p11', 'photos/p14s', 'photos/p02', 'photos/p15', 'photos/p05', 'photos/p12', 'photos/p16', 'photos/p18', 'photos/p10', 'photos/p06', 'photos/p08', 'photos/p03'],

        // The four featured service cards. Matched to a service by its name,
        // first match wins, each photo used once; a service matching none
        // takes the next unused one from `spare`. CMS: the service's image.
        'services' => [
            'match' => [
                'fade' => 'photos/p11',
                'beard' => 'photos/p14s',
                'shave|towel|razor' => 'posters/v4',
                'haircut|cut' => 'photos/p02',
            ],
            'spare' => ['photos/p10', 'photos/p12', 'photos/p15', 'photos/p16'],
        ],

        // "Watch the work" (home and gallery). Not CMS: nothing in the
        // dashboard manages video. Each clip has the design's own poster.
        'videos' => [
            ['video' => 'video/v1', 'poster' => 'posters/v1'],
            ['video' => 'video/v2', 'poster' => 'posters/v2'],
            ['video' => 'video/v3', 'poster' => 'posters/v3'],
            ['video' => 'video/v4', 'poster' => 'posters/v4'],
        ],

        // The background music: starts on the visitor's first tap, off when
        // they turn it off (frontend_assets/js/music.js).
        'music' => 'audio/shop-loop',
    ],

];
