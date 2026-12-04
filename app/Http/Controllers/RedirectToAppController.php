<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RedirectToAppController extends Controller
{
    /**
     * Sends any non-landing address of the landing domain to the same address of the application,
     * so links to forms published before the application moved to its own domain keep working.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        return redirect()->away(rtrim(config('app.url'), '/').$request->getRequestUri());
    }
}
