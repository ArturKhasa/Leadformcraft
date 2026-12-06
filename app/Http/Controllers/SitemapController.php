<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class SitemapController extends Controller
{
    /**
     * Sitemap of the landing domain. Page content lives in views, so a view's modification time
     * is the page's last change.
     *
     * The XML is built here rather than in a Blade view: with PHP's short_open_tag enabled,
     * Blade treats the "<?xml" declaration as the start of a PHP block.
     */
    public function __invoke(): Response
    {
        $pages = [
            route('landing') => Carbon::createFromTimestamp(filemtime(resource_path('views/landing.blade.php'))),
            route('landing.pricing') => Carbon::createFromTimestamp(max(filemtime(resource_path('views/pricing.blade.php')), filemtime(config_path('tariffs.php')))),
            route('landing.guides.index') => Carbon::createFromTimestamp(filemtime(resource_path('views/guides/index.blade.php'))),
        ];

        foreach (array_keys(GuideController::available()) as $slug) {
            $pages[route('landing.guides.show', $slug)] = GuideController::lastModified($slug);
        }

        $lines = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];

        foreach ($pages as $url => $lastModified) {
            $lines[] = '    <url>';
            $lines[] = '        <loc>'.e($url).'</loc>';
            $lines[] = '        <lastmod>'.$lastModified->toAtomString().'</lastmod>';
            $lines[] = '    </url>';
        }

        $lines[] = '</urlset>';

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
