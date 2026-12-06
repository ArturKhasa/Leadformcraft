<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RobotsController extends Controller
{
    /**
     * Serves robots.txt per host: only the landing domain has a sitemap to advertise.
     */
    public function __invoke(Request $request): Response
    {
        $lines = ['User-agent: *', 'Disallow:'];

        if ($request->getHost() === config('app.landing_domain')) {
            // Crawlers of AI assistants are already covered by the rule above; naming them states the intent.
            foreach (['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'PerplexityBot', 'Google-Extended', 'YandexAdditional'] as $bot) {
                array_push($lines, '', 'User-agent: '.$bot, 'Allow: /');
            }

            $lines[] = '';
            $lines[] = 'Sitemap: '.route('landing.sitemap');
        }

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
