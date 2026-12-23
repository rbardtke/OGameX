<?php

namespace OGame\Http\Controllers;

use Illuminate\Routing\Controller;
use OGame\Services\BannerService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the banner pictures the admin uploaded. Their names come from their content, so browsers may keep them.
 */
class BannerImageController extends Controller
{
    public function show(string $file, BannerService $banners): BinaryFileResponse
    {
        return response()->file($banners->uploadedFile($file) ?? abort(404), [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
