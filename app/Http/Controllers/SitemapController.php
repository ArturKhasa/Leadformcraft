<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class SitemapController extends Controller
{
    /**
     * Sitemap of the landing domain. The landing is a single page whose content lives in its view,
     * so the view's modification time is the page's last change.
     *
     * The XML is built here rather than in a Blade view: with PHP's short_open_tag enabled,
     * Blade treats the "<?xml" declaration as the start of a PHP block.
     */
    public function __invoke(): Response
    {
        $lastModified = Carbon::createFromTimestamp(filemtime(resource_path('views/landing.blade.php')));

        $xml = implode("\n", [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
            '    <url>',
            '        <loc>'.e(route('landing')).'</loc>',
            '        <lastmod>'.$lastModified->toAtomString().'</lastmod>',
            '    </url>',
            '</urlset>',
        ])."\n";

        return response($xml)->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
