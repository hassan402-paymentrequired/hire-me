<?php

namespace App\Http\Controllers\Provider\Business;

use App\Http\Controllers\Controller;
use App\Support\BookingPoster;
use Illuminate\Http\Request;
use Inertia\Response;

class BookingPosterController extends Controller
{
    /**
     * The business owner's printable "scan to book" poster.
     */
    public function __invoke(Request $request): Response
    {
        $profile = $request->user()->businessProfile;

        abort_unless($profile?->slug, 404);

        return BookingPoster::render($profile, route('business.dashboard'), 'Back to dashboard');
    }
}
