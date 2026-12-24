<?php

namespace Modules\MultiUniverse\Http\Controllers;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\MultiUniverse\Models\LobbyPlayer;
use Modules\MultiUniverse\Models\LobbyUniverse;
use Modules\MultiUniverse\Services\UniverseContext;
use OGame\Http\Controllers\OGameController;

/**
 * Admin page: the install's universes, and adding a new one.
 */
class UniversesAdminController extends OGameController
{
    public function index(UniverseContext $context): View
    {
        $counts = $context->isReady()
            ? LobbyPlayer::query()->selectRaw('universe_id, count(*) as players')->groupBy('universe_id')->pluck('players', 'universe_id')->all()
            : [];

        return view('multiuniverse::admin.universes', [
            'ready' => $context->isReady(),
            'lobbyDatabase' => $context->lobbyDatabase(),
            'current' => $context->current(),
            'universes' => $context->universes()->map(static fn (LobbyUniverse $universe): array => [
                'model' => $universe,
                'name' => $context->displayName($universe),
                'players' => (int)($counts[$universe->id] ?? 0),
            ])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:20', 'regex:/^[a-z0-9-]+$/'],
            'name' => ['required', 'string', 'max:20'],
            'host' => $this->hostRules(),
        ], $this->hostMessages());

        set_time_limit(1800);
        $arguments = ['slug' => $data['slug'], 'name' => $data['name']];
        if (!empty($data['host'])) {
            $arguments['--host'] = $data['host'];
        }
        $code = Artisan::call('ogamex:universe:create', $arguments);
        $output = trim(Artisan::output());
        $lastLine = (string)last(explode("\n", $output));

        return redirect()->route('multiuniverse.admin.index')
            ->with($code === 0 ? 'success' : 'error', $code === 0 ? __('multiuniverse::t_multiuniverse.created', ['name' => $data['name']]) : $lastLine);
    }

    public function update(Request $request, int $universe, UniverseContext $context): RedirectResponse
    {
        $model = LobbyUniverse::query()->findOrFail($universe);
        $data = $request->validate([
            'host' => $this->hostRules($model->id),
            'sort' => ['nullable', 'integer'],
        ], $this->hostMessages());
        $model->host = !empty($data['host']) ? strtolower((string)$data['host']) : null;
        $model->is_open = $request->boolean('is_open');
        $model->sort = (int)($data['sort'] ?? $model->sort);
        $model->save();
        $context->refresh();

        return redirect()->route('multiuniverse.admin.index')->with('success', __('multiuniverse::t_multiuniverse.saved'));
    }

    /**
     * @param int|null $universeId The universe that keeps its own address.
     * @return array<int, mixed>
     */
    private function hostRules(int|null $universeId = null): array
    {
        return [
            'nullable',
            'string',
            'max:255',
            static function (string $attribute, mixed $value, Closure $fail): void {
                if (!LobbyUniverse::isAddress((string)$value)) {
                    $fail(__('multiuniverse::t_multiuniverse.host_invalid'));
                }
            },
            Rule::unique(LobbyUniverse::class, 'host')->ignore($universeId),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function hostMessages(): array
    {
        return ['host.unique' => __('multiuniverse::t_multiuniverse.host_taken')];
    }
}
