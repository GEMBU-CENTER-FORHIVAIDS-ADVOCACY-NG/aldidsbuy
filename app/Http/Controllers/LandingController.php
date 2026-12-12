<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    /** Public marketing landing page (login is a CTA from here, not the landing page itself). */
    public function __invoke(): Response
    {
        return Inertia::render('landing/index');
    }
}
