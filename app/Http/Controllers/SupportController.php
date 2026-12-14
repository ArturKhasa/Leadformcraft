<?php

namespace App\Http\Controllers;

use App\Models\SupportChannel;
use App\Support\SupportDesk\SupportDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupportController extends Controller
{
    /**
     * Куда написать в поддержку: боты сервиса, у которых уже есть чат операторов.
     */
    public function index(Request $request, SupportDesk $desk): JsonResponse
    {
        $channels = SupportChannel::query()->ready()->with('bot')->get()
            ->sortBy(fn (SupportChannel $channel): string => $channel->bot->platform->value.$channel->id)
            ->map(fn (SupportChannel $channel): array => [
                'platform' => $channel->bot->platform->value,
                'link' => $desk->link($channel, $request->user()),
            ])
            ->values();

        return response()->json(['channels' => $channels]);
    }
}
