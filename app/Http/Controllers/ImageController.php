<?php

namespace App\Http\Controllers;

use App\Models\Image;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImageController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:'.config('leadforms.images.max_kilobytes')],
        ]);

        $file = $request->file('file');
        $path = $file->store("images/{$request->user()->id}", config('leadforms.images.disk'));

        $image = $request->user()->images()->create([
            'path' => $path,
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
        ]);

        return response()->json(['id' => $image->id, 'url' => route('images.show', $image)], 201);
    }

    public function show(Image $image): StreamedResponse
    {
        return Storage::disk(config('leadforms.images.disk'))->response($image->path, headers: [
            'Content-Type' => $image->mime_type,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
