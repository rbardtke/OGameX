<?php

namespace Modules\MobileLayout\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\MobileLayout\Services\MobileAssets;

class MobileAssetController extends Controller
{
    public function show(Request $request, string $area, string $type): Response
    {
        $etag = '"' . MobileAssets::version($area, $type) . '"';
        $headers = [
            'Content-Type' => $type === 'css' ? 'text/css; charset=utf-8' : 'application/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'ETag' => $etag,
        ];

        if ($request->header('If-None-Match') === $etag) {
            return response('', 304, $headers);
        }

        return response(MobileAssets::contents($area, $type), 200, $headers);
    }
}
