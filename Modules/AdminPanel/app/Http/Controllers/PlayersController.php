<?php

namespace Modules\AdminPanel\Http\Controllers;

use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Enums\Officer;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\DarkMatterTransaction;
use OGame\Models\Highscore;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\DarkMatterService;

/**
 * Player search and the player page: account, officers, planets, Dark Matter, and admin actions.
 */
class PlayersController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string)$request->query('q', ''));
        $query = User::query()->orderBy('id');
        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('username', 'like', '%' . $search . '%')->orWhere('email', 'like', '%' . $search . '%');
                if (ctype_digit($search)) {
                    $q->orWhere('id', (int)$search);
                }
            });
        }
        $players = $query->paginate((int)config('adminpanel.per_page', 50))->withQueryString();

        $ids = $players->getCollection()->pluck('id')->all();
        $highscores = Highscore::whereIn('player_id', $ids)->get()->keyBy('player_id');
        $planetCounts = Planet::whereIn('user_id', $ids)->where('planet_type', 1)->where('destroyed', 0)
            ->selectRaw('user_id, count(*) as amount')->groupBy('user_id')->pluck('amount', 'user_id');

        return view('adminpanel::players.index', [
            'players' => $players,
            'search' => $search,
            'highscores' => $highscores,
            'planetCounts' => $planetCounts,
        ]);
    }

    public function show(int $user, PlayerServiceFactory $factory): View
    {
        $account = User::findOrFail($user);
        $player = $factory->make($account->id, true);

        $officers = [];
        foreach (Officer::cases() as $officer) {
            $officers[$officer->value] = $player->hasOfficer($officer) ? $player->getOfficerExpiry($officer) : null;
        }

        return view('adminpanel::players.show', [
            'account' => $account,
            'officers' => $officers,
            'highscore' => Highscore::where('player_id', $account->id)->first(),
            'planets' => Planet::where('user_id', $account->id)->where('destroyed', 0)
                ->orderBy('galaxy')->orderBy('system')->orderBy('planet')->orderBy('planet_type')->get(),
            'transactions' => DarkMatterTransaction::where('user_id', $account->id)->orderByDesc('id')->limit(15)->get(),
            'ban' => $account->currentBan(),
        ]);
    }

    /**
     * Adds (positive) or removes (negative) Dark Matter, recorded as an admin adjustment.
     */
    public function darkMatter(int $user, Request $request, DarkMatterService $darkMatter): RedirectResponse
    {
        $account = User::findOrFail($user);
        $data = $request->validate([
            'amount' => 'required|integer|not_in:0|min:-1000000000|max:1000000000',
            'reason' => 'nullable|string|max:200',
        ]);
        $amount = (int)$data['amount'];
        $description = 'Admin panel: ' . ($data['reason'] ?? '') . ' (by ' . ($request->user()->username ?? '?') . ')';

        try {
            if ($amount > 0) {
                $darkMatter->credit($account, $amount, DarkMatterTransactionType::ADMIN_ADJUSTMENT->value, $description);
            } else {
                $darkMatter->debit($account, -$amount, DarkMatterTransactionType::ADMIN_ADJUSTMENT->value, $description);
            }
        } catch (Exception $e) {
            return redirect()->route('adminpanel.players.show', $account->id)->with('error', $e->getMessage());
        }

        return redirect()->route('adminpanel.players.show', $account->id)->with('status', __('adminpanel::t_adminpanel.dark_matter_done'));
    }

    /**
     * Hires officers for a number of days from now (0 dismisses them).
     */
    public function officers(int $user, Request $request, PlayerServiceFactory $factory): RedirectResponse
    {
        $account = User::findOrFail($user);
        $data = $request->validate([
            'officer' => 'required|string',
            'days' => 'required|integer|min:0|max:3650',
        ]);
        $officers = $data['officer'] === 'all' ? Officer::cases() : array_filter([Officer::tryFrom($data['officer'])]);
        if ($officers === []) {
            return redirect()->route('adminpanel.players.show', $account->id)->with('error', __('adminpanel::t_adminpanel.unknown_officer'));
        }

        $player = $factory->make($account->id, true);
        foreach ($player->planets->all() as $planet) {
            $planet->update();
        }
        $until = (int)$data['days'] > 0 ? Date::now()->addDays((int)$data['days']) : null;
        foreach ($officers as $officer) {
            $player->setOfficerUntil($officer, $until);
        }
        // Officers change production and energy, which are cached on the planets.
        foreach ($player->planets->all() as $planet) {
            $planet->updateResourceProductionStats();
        }

        return redirect()->route('adminpanel.players.show', $account->id)->with('status', __('adminpanel::t_adminpanel.officers_done'));
    }
}
