<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\Services\LifeformQueueService;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;

/**
 * Plain functional lifeform page of the current planet: species, lifeform buildings, research slots, XP.
 */
class LifeformController extends OGameController
{
    public function __construct(private LifeformService $lifeformService, private LifeformQueueService $queueService)
    {
    }

    /**
     * Shows the lifeform page of the current planet.
     *
     * @param PlayerService $player
     * @return View
     */
    public function index(PlayerService $player): View
    {
        if (!$this->lifeformService->isEnabled()) {
            abort(404);
        }

        $this->setBodyId('lifeformpage');

        $planet = $player->planets->current();
        $species = $this->lifeformService->getSpecies($planet);
        $now = (int)Date::now()->timestamp;

        // Queues: object id => queued target levels, plus a flat list for display.
        $queues = [];
        $queuedObjectIds = [];
        foreach ([LifeformQueueKind::Building, LifeformQueueKind::Research] as $kind) {
            $queues[$kind->value] = [];
            if (!$this->lifeformService->canHaveLifeform($planet)) {
                continue;
            }
            foreach ($this->queueService->retrieveQueueItems($planet, $kind) as $item) {
                $queuedObjectIds[$item->object_id] = max($queuedObjectIds[$item->object_id] ?? 0, $item->object_level_target);
                $queues[$kind->value][] = [
                    'id' => $item->id,
                    'title' => ObjectService::getLifeformObjectById($item->object_id)->title,
                    'level' => $item->object_level_target,
                    'in_progress' => $item->building === 1,
                    'remaining' => $item->building === 1 ? max(0, $item->time_end - $now) : null,
                ];
            }
        }

        $buildings = [];
        $slots = [];
        if ($species !== LifeformSpecies::None) {
            for ($index = 1; $index <= LifeformSpecies::BUILDING_COUNT; $index++) {
                $object = ObjectService::getLifeformBuildingObjectById($species->buildingId($index));
                $level = $planet->getLifeformLevel($object->id);
                $next = max($level, $queuedObjectIds[$object->id] ?? 0) + 1;
                $buildings[] = [
                    'object' => $object,
                    'level' => $level,
                    'next_level' => $next,
                    'price' => $this->lifeformService->getPrice($planet, $object->id, $next),
                    'duration' => $this->lifeformService->getBuildingConstructionTime($planet, $object->id, $next),
                    'energy' => $object->getEnergyConsumption($level),
                ];
            }

            foreach ($this->lifeformService->getSlotPicks($planet, $species) as $slot => $objectId) {
                $object = ObjectService::getLifeformResearchObjectById($objectId);
                $level = $planet->getLifeformLevel($objectId);
                $next = max($level, $queuedObjectIds[$objectId] ?? 0) + 1;
                $options = [];
                foreach (LifeformSpecies::playable() as $optionSpecies) {
                    $option = ObjectService::getLifeformResearchObjectById($optionSpecies->researchId($slot));
                    $options[] = ['object' => $option, 'level' => $planet->getLifeformLevel($option->id)];
                }
                $slots[] = [
                    'slot' => $slot,
                    'tier' => LifeformSpecies::tierOfSlot($slot),
                    'object' => $object,
                    'level' => $level,
                    'next_level' => $next,
                    'price' => $this->lifeformService->getPrice($planet, $objectId, $next),
                    'duration' => $this->lifeformService->getResearchTime($planet, $objectId, $next),
                    'options' => $options,
                ];
            }
        }

        $xp = [];
        foreach (LifeformSpecies::playable() as $xpSpecies) {
            $xp[] = ['species' => $xpSpecies, 'level' => $this->lifeformService->getXpLevel($player, $xpSpecies)];
        }

        return view('ingame.lifeform.index', [
            'planet' => $planet,
            'canHaveLifeform' => $this->lifeformService->canHaveLifeform($planet),
            'species' => $species,
            'allSpecies' => LifeformSpecies::playable(),
            'buildings' => $buildings,
            'slots' => $slots,
            'buildingQueue' => $queues[LifeformQueueKind::Building->value],
            'researchQueue' => $queues[LifeformQueueKind::Research->value],
            'xp' => $xp,
            'xpMax' => LifeformService::XP_MAX_LEVEL,
            'isAdmin' => $player->isAdmin(),
        ]);
    }

    /**
     * Choose or change the species of the current planet.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return RedirectResponse
     */
    public function switchSpecies(Request $request, PlayerService $player): RedirectResponse
    {
        $request->validate(['species' => 'required|integer|in:1,2,3,4']);

        return $this->run(fn () => $this->lifeformService->switchSpecies($player->planets->current(), LifeformSpecies::from((int)$request->input('species'))));
    }

    /**
     * Queue the next level of a lifeform building or research on the current planet.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return RedirectResponse
     */
    public function addBuildRequest(Request $request, PlayerService $player): RedirectResponse
    {
        $request->validate(['object_id' => 'required|integer|between:11101,14218']);

        return $this->run(fn () => $this->queueService->add($player->planets->current(), (int)$request->input('object_id')));
    }

    /**
     * Cancel a lifeform queue item of the current planet (refunded if in progress).
     *
     * @param Request $request
     * @param PlayerService $player
     * @return RedirectResponse
     */
    public function cancelBuildRequest(Request $request, PlayerService $player): RedirectResponse
    {
        $request->validate(['queue_id' => 'required|integer']);

        return $this->run(fn () => $this->queueService->cancel($player->planets->current(), (int)$request->input('queue_id')));
    }

    /**
     * Put a research into a research slot of the current planet.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return RedirectResponse
     */
    public function pickResearch(Request $request, PlayerService $player): RedirectResponse
    {
        $request->validate([
            'slot' => 'required|integer|between:1,18',
            'object_id' => 'required|integer|between:11201,14218',
        ]);

        return $this->run(fn () => $this->lifeformService->pickResearch($player->planets->current(), (int)$request->input('slot'), (int)$request->input('object_id')));
    }

    /**
     * Set the current player's lifeform XP for a species (admins only).
     *
     * @param Request $request
     * @param PlayerService $player
     * @return RedirectResponse
     */
    public function setXp(Request $request, PlayerService $player): RedirectResponse
    {
        if (!$player->isAdmin()) {
            abort(403);
        }

        $request->validate([
            'species' => 'required|integer|in:1,2,3,4',
            'level' => 'required|integer|min:0|max:' . LifeformService::XP_MAX_LEVEL,
        ]);

        return $this->run(fn () => $this->lifeformService->setXpLevel($player, LifeformSpecies::from((int)$request->input('species')), (int)$request->input('level')));
    }

    /**
     * Run an action and redirect back to the lifeform page with its error message, if any.
     *
     * @param callable $action
     * @return RedirectResponse
     */
    private function run(callable $action): RedirectResponse
    {
        if (!$this->lifeformService->isEnabled()) {
            abort(404);
        }

        try {
            $action();
        } catch (Exception $e) {
            return redirect()->route('lifeform.index')->with('error', $e->getMessage());
        }

        return redirect()->route('lifeform.index');
    }
}
