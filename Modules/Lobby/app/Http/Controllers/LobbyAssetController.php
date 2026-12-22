<?php

namespace Modules\Lobby\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\Lobby\Services\LobbyAssets;

class LobbyAssetController extends Controller
{
    public function show(Request $request, string $file): Response
    {
        $etag = '"' . LobbyAssets::version($file) . '"';
        $headers = [
            'Content-Type' => match (pathinfo($file, PATHINFO_EXTENSION)) {
                'css' => 'text/css; charset=utf-8',
                'webp' => 'image/webp',
                default => 'application/javascript; charset=utf-8',
            },
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'ETag' => $etag,
        ];

        if ($request->header('If-None-Match') === $etag) {
            return response('', 304, $headers);
        }

        return response((string)file_get_contents(LobbyAssets::path($file)), 200, $headers);
    }
}
