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
     * The Google Business Profile rating, shown as a badge on the homepage
     * and linked to the listing.
     *
     * Copied by hand for now — 5.0 from 243 reviews on 13 Nov 2026. A daily
     * Places sync is meant to replace both numbers (docs/TODO.md), at which
     * point they stop living in .env.
     *
     * The badge hides itself when either is missing, so a blank .env shows
     * no rating rather than a wrong one.
     */
    'google' => [
        'rating' => env('GOOGLE_RATING'),
        'review_count' => env('GOOGLE_REVIEW_COUNT'),
        'place_id' => env('GOOGLE_PLACE_ID', 'ChIJiaQjffO7D4gRegZBolwe58o'),
        // Where the badge links: the listing itself, reviews and all.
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
