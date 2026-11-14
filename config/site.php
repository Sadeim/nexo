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
     * The four portrait clips in "Watch the work".
     *
     * Files under public/, not CMS rows: nothing in the dashboard manages
     * video yet. A clip whose file is missing is left out, and the whole
     * section is left out when none are present — the page should never show
     * an empty black box where a video was meant to be.
     *
     * Each needs a poster: the section is below the fold and the videos load
     * only when it scrolls into view, so the poster is what most visitors see
     * first and what Lighthouse sees at all.
     */
    'videos' => [
        ['src' => 'frontend_assets/media/work-1.mp4', 'poster' => 'frontend_assets/media/work-1.jpg'],
        ['src' => 'frontend_assets/media/work-2.mp4', 'poster' => 'frontend_assets/media/work-2.jpg'],
        ['src' => 'frontend_assets/media/work-3.mp4', 'poster' => 'frontend_assets/media/work-3.jpg'],
        ['src' => 'frontend_assets/media/work-4.mp4', 'poster' => 'frontend_assets/media/work-4.jpg'],
    ],

];
