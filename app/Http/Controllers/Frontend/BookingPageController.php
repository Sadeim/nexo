<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;

/**
 * /book — the booking page that replaces the modal.
 *
 * A placeholder for one commit: the header, footer and homepage already link
 * here, and the page itself is the next step.
 */
class BookingPageController extends Controller
{
    public function show()
    {
        return view('frontend.book');
    }
}
