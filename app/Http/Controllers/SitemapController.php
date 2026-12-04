<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class SitemapController extends Controller
{
    /**
     * Sitemap of the landing domain. The landing is a single page whose content lives in its view,
     * so the view's modification time is the page's last change.
     */
    public function __invoke(): Response
    {
        $lastModified = Carbon::createFromTimestamp(filemtime(resource_path('views/landing.blade.php')));

        return response()
            ->view('landing-sitemap', ['lastModified' => $lastModified->toAtomString()])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
