<?php

namespace Modules\AdminPanel\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\AdminPanel\Support\ClassicPages;
use Nwidart\Modules\Facades\Module;
use Symfony\Component\HttpFoundation\Response;

/**
 * A form on a panel page posts to the classic admin route. When that route redirects to its classic page, send the
 * admin back to the panel page instead (the flash messages travel along in the session).
 */
class RedirectToPanel
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $page = $request->input(ClassicPages::FIELD);
        // The request may have switched the panel itself off: its pages are then gone.
        if (!$response instanceof RedirectResponse || !is_string($page) || !isset(ClassicPages::available()[$page]) || !Module::isEnabled('AdminPanel')) {
            return $response;
        }

        $target = parse_url($response->getTargetUrl(), PHP_URL_PATH) ?: '';
        if (str_starts_with($target, '/admin/') || $target === '/admin') {
            $response->setTargetUrl(route('adminpanel.page', ['page' => $page]));
        }

        return $response;
    }
}
