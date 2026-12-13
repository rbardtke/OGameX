<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\Models\Abstracts\LifeformObject;
use OGame\Models\Resources;
use OGame\Services\LifeformPopulationService;
use OGame\Services\LifeformQueueService;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

/**
 * Lifeform pages of the current planet, split as in live OGame: Lifeform Buildings (menu entry), Lifeform Research
 * (menu icon) and Lifeforms (species and experience).
 */
class LifeformController extends OGameController
{
    public function __construct(private LifeformService $lifeformService, private LifeformQueueService $queueService)
    {
    }

    /**
     * Lifeform Buildings page (menu entry "Lifeform"): the 12 buildings of the planet's species in slot order.
     *
     * @param PlayerService $player
     * @return View
     */
    public function index(PlayerService $player): View
    {
        $planet = $this->prepare($player);
        $species = $this->lifeformService->getSpecies($planet);
        [$queues, $queuedObjectIds] = $this->getQueues($planet);

        $buildings = [];
        if ($species !== LifeformSpecies::None) {
            for ($index = 1; $index <= LifeformSpecies::BUILDING_COUNT; $index++) {
                $object = ObjectService::getLifeformBuildingObjectById($species->buildingId($index));
                $level = $planet->getLifeformLevel($object->id);
                $next = max($level, $queuedObjectIds[$object->id] ?? 0) + 1;
                $buildings[] = [
                    'object' => $object,
                    'level' => $level,
                    'next_level' => $next,
                    'queued' => isset($queuedObjectIds[$object->id]),
                    'price' => $price = $this->lifeformService->getPrice($planet, $object->id, $next),
                    'refusal' => $this->getRefusal($planet, $object, $price),
                    'duration' => $this->lifeformService->getBuildingConstructionTime($planet, $object->id, $next),
                    'energy' => $object->getEnergyConsumption($level),
                ];
            }
        }

        $this->setBodyId('lfbuildings');

        return view('ingame.lifeform.buildings', [
            'planet' => $planet,
            'canHaveLifeform' => $this->lifeformService->canHaveLifeform($planet),
            'species' => $species,
            'buildings' => $buildings,
            'buildingQueue' => $queues[LifeformQueueKind::Building->value],
            'headerFilename' => $planet->getPlanetBiomeType(),
        ]);
    }

    /**
     * Lifeform Research page (the icon next to the menu entry): the 18 research slots in three tiers of six. A
     * research of another species is marked as such. Population and artefacts are not modelled: every slot is
     * open and a pick can be changed freely (sandbox).
     *
     * @param PlayerService $player
     * @return View
     */
    public function research(PlayerService $player): View
    {
        $planet = $this->prepare($player);
        $species = $this->lifeformService->getSpecies($planet);
        [$queues, $queuedObjectIds] = $this->getQueues($planet);

        $tiers = [1 => [], 2 => [], 3 => []];
        $populationService = resolve(LifeformPopulationService::class);
        $tierPopulations = $populationService->getTierPopulations($planet);
        if ($species !== LifeformSpecies::None) {
            foreach ($this->lifeformService->getSlotPicks($planet, $species) as $slot => $objectId) {
                $object = ObjectService::getLifeformResearchObjectById($objectId);
                $level = $planet->getLifeformLevel($objectId);
                $next = max($level, $queuedObjectIds[$objectId] ?? 0) + 1;
                $options = [];
                foreach (LifeformSpecies::playable() as $optionSpecies) {
                    $option = ObjectService::getLifeformResearchObjectById($optionSpecies->researchId($slot));
                    $options[] = ['object' => $option, 'level' => $planet->getLifeformLevel($option->id)];
                }
                $tier = LifeformSpecies::tierOfSlot($slot);
                $tiers[$tier][] = [
                    'slot' => $slot,
                    'tier' => $tier,
                    'object' => $object,
                    'level' => $level,
                    'next_level' => $next,
                    'queued' => isset($queuedObjectIds[$objectId]),

                    'other_species' => $object->species !== $species,
                    // Below the population its slot needs, the research is deactivated (its level is kept).
                    'inactive' => !$populationService->isSlotPopulated($tierPopulations, $slot),
                    'population_required' => LifeformPopulationService::SLOT_POPULATION[$slot],
                    'price' => $price = $this->lifeformService->getPrice($planet, $objectId, $next),
                    'refusal' => $this->getRefusal($planet, $object, $price),
                    'duration' => $this->lifeformService->getResearchTime($planet, $objectId, $next),
                    'options' => $options,
                ];
            }
        }

        $this->setBodyId('lfresearch');

        return view('ingame.lifeform.research', [
            'planet' => $planet,
            'canHaveLifeform' => $this->lifeformService->canHaveLifeform($planet),
            'species' => $species,
            'tiers' => $tiers,
            'tierPopulations' => $tierPopulations,
            'populationRequired' => resolve(SettingsService::class)->lifeformPopulationRequired(),
            'researchQueue' => $queues[LifeformQueueKind::Research->value],
        ]);
    }

    /**
     * Lifeforms page: the planet's species (switch) and the player's lifeform experience per species.
     *
     * @param PlayerService $player
     * @return View
     */
    public function settings(PlayerService $player): View
    {
        $planet = $this->prepare($player);

        $xp = [];
        foreach (LifeformSpecies::playable() as $xpSpecies) {
            $xp[] = ['species' => $xpSpecies, 'level' => $this->lifeformService->getXpLevel($player, $xpSpecies)];
        }

        $this->setBodyId('lfsettings');

        return view('ingame.lifeform.settings', [
            'planet' => $planet,
            'canHaveLifeform' => $this->lifeformService->canHaveLifeform($planet),
            'species' => $this->lifeformService->getSpecies($planet),
            'allSpecies' => LifeformSpecies::playable(),
            'xp' => $xp,
            'xpMax' => LifeformService::XP_MAX_LEVEL,
            'isAdmin' => $player->isAdmin(),
        ]);
    }

    /**
     * Why the next level of a lifeform object cannot be queued now (another species' building, research not in a
     * slot or without its population, not enough resources), or null if it can.
     *
     * @param PlanetService $planet
     * @param LifeformObject $object
     * @param Resources $price
     * @return string|null
     */
    private function getRefusal(PlanetService $planet, LifeformObject $object, Resources $price): string|null
    {
        $error = $this->lifeformService->getQueueError($planet, $object);
        if ($error !== null) {
            return $error;
        }

        return $planet->hasResources($price) ? null : (string)__('t_lifeforms.error.not_enough_resources');
    }

    /**
     * The current planet, after checking that lifeforms are on.
     *
     * @param PlayerService $player
     * @return PlanetService
     */
    private function prepare(PlayerService $player): PlanetService
    {
        if (!$this->lifeformService->isEnabled()) {
            abort(404);
        }

        return $player->planets->current();
    }

    /**
     * The planet's lifeform queues for display, and the highest queued target level per object.
     *
     * @param PlanetService $planet
     * @return array{0: array<int, list<array{id: int, title: string, level: int, in_progress: bool, remaining: int|null}>>, 1: array<int, int>}
     */
    private function getQueues(PlanetService $planet): array
    {
        $now = (int)Date::now()->timestamp;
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

        return [$queues, $queuedObjectIds];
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
     * Reset a research tier of the current planet: its six slots go back to the planet species' own research (the
     * levels are kept). Live charges artefacts for picks of other species; OGameX has no artefacts, so this is free.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return RedirectResponse
     */
    public function resetTier(Request $request, PlayerService $player): RedirectResponse
    {
        $request->validate(['tier' => 'required|integer|between:1,3']);

        return $this->run(function () use ($request, $player) {
            $planet = $player->planets->current();
            $species = $this->lifeformService->getSpecies($planet);
            if ($species === LifeformSpecies::None) {
                return;
            }

            $tier = (int)$request->input('tier');
            for ($slot = ($tier - 1) * 6 + 1; $slot <= $tier * 6; $slot++) {
                if ($this->lifeformService->getSlotPick($planet, $species, $slot) !== $species->researchId($slot)) {
                    $this->lifeformService->pickResearch($planet, $slot, $species->researchId($slot));
                }
            }
        });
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

        // Back to the page the form was sent from (buildings by default).
        $route = match (request()->input('return')) {
            'research' => 'lifeform.research',
            'settings' => 'lifeform.settings',
            default => 'lifeform.index',
        };

        try {
            $action();
        } catch (Exception $e) {
            return redirect()->route($route)->with('error', $e->getMessage());
        }

        return redirect()->route($route);
    }
}
