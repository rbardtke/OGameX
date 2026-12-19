<?php

namespace Modules\AdminPanel\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Models\DarkMatterTransaction;

/**
 * Every Dark Matter transaction of the server, newest first, filterable by type and player.
 */
class DarkMatterController extends Controller
{
    public function index(Request $request): View
    {
        $type = (string)$request->query('type', '');
        $player = trim((string)$request->query('player', ''));

        $query = DarkMatterTransaction::with('user:id,username')->orderByDesc('id');
        if ($type !== '') {
            $query->where('type', $type);
        }
        if ($player !== '') {
            $query->whereHas('user', fn ($q) => $q->where('username', 'like', '%' . $player . '%'));
        }

        return view('adminpanel::darkmatter', [
            'transactions' => $query->paginate((int)config('adminpanel.per_page', 50))->withQueryString(),
            'types' => array_map(fn (DarkMatterTransactionType $t): string => $t->value, DarkMatterTransactionType::cases()),
            'type' => $type,
            'player' => $player,
        ]);
    }
}
