<?php

namespace Modules\AdminPanel\Http\Controllers;

use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Modules\AdminPanel\Support\ClassicPages;

/**
 * Shows a classic admin page in the panel: runs the classic controller's index() for its data and renders the
 * panel's own view of the page with it.
 */
class ClassicPageController extends Controller
{
    public function show(string $page): View
    {
        $definition = ClassicPages::available()[$page] ?? abort(404);

        /** @var ViewContract $classic */
        $classic = app()->call([app($definition['controller']), 'index']);

        return view('adminpanel::pages.' . $page, array_merge($classic->getData(), [
            'panelPage' => $page,
            'panelField' => ClassicPages::FIELD,
        ]));
    }
}
