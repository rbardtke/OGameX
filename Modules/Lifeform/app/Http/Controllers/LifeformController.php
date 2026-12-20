<?php

namespace Modules\Lifeform\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use Modules\Lifeform\Services\ArtefactShopService;
use Modules\Lifeform\Services\LifeformHalvingService;
use Modules\Lifeform\Services\LifeformPopulationService;
use Modules\Lifeform\Services\LifeformQueueService;
use Modules\Lifeform\Services\LifeformService;
use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\Models\Abstracts\LifeformObject;
use OGame\GameObjects\Models\LifeformBuildingObject;
use OGame\Http\Controllers\OGameController;
use OGame\Models\Resources;
use OGame\Models\UserLifeformXp;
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
        if (!$this->lifeformService->canHaveLifeform($planet)) {
            return $this->moonView();
        }
        $species = $this->lifeformService->getSpecies($planet);
        [$queues, $queuedObjectIds] = $this->getQueues($planet);

        $buildings = $this->buildingRows($planet, $species, $queues, $queuedObjectIds);

        $this->setBodyId('lfbuildings');

        return view('lifeform::buildings', [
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
        if (!$this->lifeformService->canHaveLifeform($planet)) {
            return $this->moonView();
        }
        $species = $this->lifeformService->getSpecies($planet);
        [$queues, $queuedObjectIds] = $this->getQueues($planet);

        $tierPopulations = resolve(LifeformPopulationService::class)->getTierPopulations($planet);
        $tiers = $this->researchTiers($player, $planet, $species, $queues, $queuedObjectIds);

        $this->setBodyId('lfresearch');

        return view('lifeform::research', [
            'planet' => $planet,
            'canHaveLifeform' => $this->lifeformService->canHaveLifeform($planet),
            'species' => $species,
            'tiers' => $tiers,
            'tierPopulations' => $tierPopulations,
            'populationRequired' => resolve(SettingsService::class)->lifeformPopulationRequired(),
            'researchQueue' => $queues[LifeformQueueKind::Research->value],
            'artefacts' => (int)$player->getUser()->artefacts,
            'artefactCap' => resolve(ArtefactShopService::class)->config()['cap'],
            'canRestore' => $species === LifeformSpecies::None ? [] : array_map(fn (int $t): bool => $this->lifeformService->canRestoreTier($planet, $t), [1 => 1, 2 => 2, 3 => 3]),
            'freeResetIn' => $species === LifeformSpecies::None ? [] : array_map(fn (int $t): int => max(0, $this->lifeformService->freeResetAt($planet, $t) - (int)Date::now()->timestamp), [1 => 1, 2 => 2, 3 => 3]),
            'resetPrice' => resolve(SettingsService::class)->lifeformResetDarkMatter(),
            'darkMatter' => (int)$player->getUser()->dark_matter,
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
        if (!$this->lifeformService->canHaveLifeform($planet)) {
            return $this->moonView();
        }

        $xpPoints = UserLifeformXp::query()->where('user_id', $player->getId())->pluck('xp', 'species');
        $rows = [];
        foreach (LifeformSpecies::playable() as $rowSpecies) {
            $level = $this->lifeformService->getXpLevel($player, $rowSpecies);
            $rows[] = [
                'species' => $rowSpecies,
                'key' => strtolower(str_replace("'", '', $rowSpecies->name)),
                'level' => $level,
                'xp' => (int)($xpPoints[$rowSpecies->value] ?? 0),
                // Level L to L+1 needs 900 × (L+1) XP.
                'xpNext' => $level >= LifeformService::XP_MAX_LEVEL ? 0 : 900 * ($level + 1),
                'bonus' => $this->lifeformService->xpFactor($player, $rowSpecies) * 100,
                'buildings' => array_values(array_filter(ObjectService::getLifeformBuildingObjects(), fn ($object) => $object->species === $rowSpecies)),
                'research' => array_values(array_filter(ObjectService::getLifeformResearchObjects(), fn ($object) => $object->species === $rowSpecies)),
            ];
        }

        $this->setBodyId('lfsettings');

        return view('lifeform::settings', [
            'planet' => $planet,
            'species' => $this->lifeformService->getSpecies($planet),
            'rows' => $rows,
            'xpMax' => LifeformService::XP_MAX_LEVEL,
            'isAdmin' => $player->isAdmin(),
        ]);
    }

    /**
     * What live shows on every lifeform page while a moon is selected: lifeforms only live on planets.
     *
     * @return View
     */
    private function moonView(): View
    {
        $this->setBodyId('lfsettings');

        return view('lifeform::moon');
    }

    /**
     * Tile rows of the planet's lifeform buildings (slot order).
     *
     * @param PlanetService $planet
     * @param LifeformSpecies $species
     * @param array<int, list<array<string, mixed>>> $queues
     * @param array<int, int> $queuedObjectIds
     * @return list<array<string, mixed>>
     */
    private function buildingRows(PlanetService $planet, LifeformSpecies $species, array $queues, array $queuedObjectIds): array
    {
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
                    'energy_next' => $object->getEnergyConsumption($next) - $object->getEnergyConsumption($level),
                    'multi' => $queues[LifeformQueueKind::Building->value] === [] && $planet->hasResources($price),
                ];
            }
        }

        return $buildings;
    }

    /**
     * Tile rows of the planet's lifeform research by tier (an empty slot has a row to choose its research).
     *
     * @param PlayerService $player
     * @param PlanetService $planet
     * @param LifeformSpecies $species
     * @param array<int, list<array<string, mixed>>> $queues
     * @param array<int, int> $queuedObjectIds
     * @return array<int, list<array<string, mixed>>>
     */
    private function researchTiers(PlayerService $player, PlanetService $planet, LifeformSpecies $species, array $queues, array $queuedObjectIds): array
    {
        $tiers = [1 => [], 2 => [], 3 => []];
        $populationService = resolve(LifeformPopulationService::class);
        $tierPopulations = $populationService->getTierPopulations($planet);
        if ($species !== LifeformSpecies::None) {
            $known = $this->lifeformService->discoveredSpecies($player);
            foreach ($this->lifeformService->getSlotPicks($planet, $species) as $slot => $objectId) {
                $tier = LifeformSpecies::tierOfSlot($slot);
                if ($objectId === 0) {
                    // An empty slot (its tier was reset): choose what goes in.
                    $choices = [];
                    foreach (LifeformSpecies::playable() as $optionSpecies) {
                        if ($optionSpecies !== $species && !in_array($optionSpecies->value, $known, true)) {
                            continue;
                        }
                        $option = ObjectService::getLifeformResearchObjectById($optionSpecies->researchId($slot));
                        $choices[] = [
                            'object' => $option,
                            'level' => $planet->getLifeformLevel($option->id),
                            'artefacts' => $optionSpecies === $species ? 0 : LifeformService::ARTEFACT_PICK_PRICES[$tier],
                        ];
                    }
                    $tiers[$tier][] = ['slot' => $slot, 'tier' => $tier, 'empty' => true, 'choices' => $choices,
                        'population_required' => LifeformPopulationService::SLOT_POPULATION[$slot]];
                    continue;
                }
                $object = ObjectService::getLifeformResearchObjectById($objectId);
                $level = $planet->getLifeformLevel($objectId);
                $next = max($level, $queuedObjectIds[$objectId] ?? 0) + 1;
                $options = [];
                foreach (LifeformSpecies::playable() as $optionSpecies) {
                    $option = ObjectService::getLifeformResearchObjectById($optionSpecies->researchId($slot));
                    $options[] = ['object' => $option, 'level' => $planet->getLifeformLevel($option->id)];
                }
                $tiers[$tier][] = [
                    'empty' => false,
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
                    // Lifeform research has "+5" only (buildings have "+10").
                    'multi_small' => $queues[LifeformQueueKind::Research->value] === [] && $planet->hasResources($price),
                ];
            }
        }

        return $tiers;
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
     * @return array{0: array<int, list<array{id: int, object_id: int, title: string, level: int, in_progress: bool, remaining: int|null, dm_halved: bool, price: int}>>, 1: array<int, int>}
     */
    private function getQueues(PlanetService $planet): array
    {
        $now = (int)Date::now()->timestamp;
        $user = $planet->getPlayer()?->getUser();
        $halving = resolve(LifeformHalvingService::class);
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
                    'object_id' => $item->object_id,
                    'title' => ObjectService::getLifeformObjectById($item->object_id)->title,
                    'level' => $item->object_level_target,
                    'in_progress' => $item->building === 1,
                    'remaining' => $item->building === 1 ? max(0, $item->time_end - $now) : null,
                    'dm_halved' => (bool)$item->dm_halved,
                    'price' => $item->building === 1 ? $halving->price($item, $user) : 0,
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
     * Deactivate the lifeform of the current planet.
     *
     * @param PlayerService $player
     * @return RedirectResponse
     */
    public function deactivateSpecies(PlayerService $player): RedirectResponse
    {
        return $this->run(fn () => $this->lifeformService->deactivateSpecies($player->planets->current()));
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

        // "+10" exists for lifeform buildings, "+5" for lifeform research.
        $levels = (int)$request->input('levels', 1);
        $kind = LifeformQueueService::kindOfObject((int)$request->input('object_id'));
        if (($levels === LifeformQueueService::MULTI_BUILD_LEVELS && $kind === LifeformQueueKind::Building) || ($levels === LifeformQueueService::SMALL_MULTI_LEVELS && $kind === LifeformQueueKind::Research)) {
            return $this->run(fn () => $this->queueService->addLevels($player->planets->current(), (int)$request->input('object_id'), $levels));
        }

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
     * Fill an empty research slot: a chosen research (own species free, others for artefacts) or a random one.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return RedirectResponse
     */
    public function pickResearch(Request $request, PlayerService $player): RedirectResponse
    {
        $request->validate([
            'slot' => 'required|integer|between:1,18',
            'object_id' => 'nullable|integer|between:11201,14218',
        ]);
        $objectId = $request->input('random') ? null : (int)$request->input('object_id');

        return $this->run(fn () => $this->lifeformService->pickResearch($player->planets->current(), (int)$request->input('slot'), $objectId));
    }

    /**
     * Reset a research tier of the current planet (live): its slots are emptied and picked again, levels are kept.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return RedirectResponse
     */
    public function resetTier(Request $request, PlayerService $player): RedirectResponse
    {
        $request->validate(['tier' => 'required|integer|between:1,3']);
        $tier = (int)$request->input('tier');
        $planet = $player->planets->current();

        return $this->run(fn () => $request->input('restore')
            ? $this->lifeformService->restoreTier($planet, $tier)
            : $this->lifeformService->resetTier($planet, $tier, (bool)$request->input('paid')));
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

    /**
     * Halve the lifeform building or research in progress with Dark Matter (once).
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformHalvingService $halvingService
     * @return JsonResponse
     */
    public function halve(Request $request, PlayerService $player, LifeformHalvingService $halvingService): JsonResponse
    {
        return $this->accelerate(fn () => $halvingService->halve($player->getUser(), (int)$request->input('queue_id'), $this->prepare($player)));
    }

    /**
     * Complete the halved lifeform building or research in progress with Dark Matter.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param LifeformHalvingService $halvingService
     * @return JsonResponse
     */
    public function complete(Request $request, PlayerService $player, LifeformHalvingService $halvingService): JsonResponse
    {
        return $this->accelerate(fn () => $halvingService->complete($player->getUser(), (int)$request->input('queue_id'), $this->prepare($player)));
    }

    /**
     * JSON answer of a Dark Matter acceleration, as the game script expects it (build-faster buttons).
     *
     * @param callable(): array{cost: int, new_balance: int} $action
     * @return JsonResponse
     */
    private function accelerate(callable $action): JsonResponse
    {
        try {
            $result = $action();
            session()->flash('success', __('You have successfully accelerated the order.'));

            return response()->json([
                'success' => true,
                'error' => false,
                'newAjaxToken' => csrf_token(),
                'cost' => $result['cost'],
                'new_balance' => $result['new_balance'],
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'error' => true,
                'message' => $e->getMessage(),
                'newAjaxToken' => csrf_token(),
            ]);
        }
    }

    /**
     * Details panel of a lifeform building or research for the game's TechnologyDetails script.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return JsonResponse
     */
    public function details(Request $request, PlayerService $player): JsonResponse
    {
        $planet = $this->prepare($player);
        $objectId = (int)$request->input('technology');
        $species = $this->lifeformService->getSpecies($planet);
        [$queues, $queuedObjectIds] = $this->getQueues($planet);
        try {
            $kind = LifeformQueueService::kindOfObject($objectId);
        } catch (Exception) {
            $kind = null;
        }

        $row = null;
        if ($species !== LifeformSpecies::None && $kind === LifeformQueueKind::Building) {
            foreach ($this->buildingRows($planet, $species, $queues, $queuedObjectIds) as $candidate) {
                if ($candidate['object']->id === $objectId) {
                    $row = $candidate;
                }
            }
        } elseif ($species !== LifeformSpecies::None && $kind === LifeformQueueKind::Research) {
            foreach ($this->researchTiers($player, $planet, $species, $queues, $queuedObjectIds) as $tierRows) {
                foreach ($tierRows as $candidate) {
                    if (!$candidate['empty'] && $candidate['object']->id === $objectId) {
                        $row = $candidate;
                    }
                }
            }
        }
        if ($row === null || $kind === null) {
            return response()->json(['status' => 'failure', 'errors' => ['errorMessage' => (string)__('t_lifeforms.error.unknown_object')]]);
        }

        // The order in progress of this object, cancelled from the picture.
        $active = null;
        foreach ($queues[$kind->value] as $item) {
            if ($item['in_progress'] && $item['object_id'] === $objectId) {
                $active = $item;
            }
        }

        $html = view('lifeform::partials.technologydetails', [
            'row' => $row,
            'kind' => $kind === LifeformQueueKind::Research ? 'research' : 'building',
            'planet' => $planet,
            'activeQueueId' => $active['id'] ?? null,
            'activeQueueLevel' => $active['level'] ?? null,
        ])->render();

        return response()->json([
            'target' => 'technologydetails',
            'content' => ['technologydetails' => $html],
            'files' => ['js' => [], 'css' => []],
            'newAjaxToken' => csrf_token(),
        ]);
    }

    /**
     * Queue the next level of a lifeform building or research from the details panel (the game's
     * buildListActionBuild(): technologyId, JSON answer).
     *
     * @param Request $request
     * @param PlayerService $player
     * @return JsonResponse
     */
    public function ajaxBuild(Request $request, PlayerService $player): JsonResponse
    {
        try {
            $this->queueService->add($this->prepare($player), (int)$request->input('technologyId'));

            return response()->json(['status' => 'success', 'newAjaxToken' => csrf_token()]);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'failure',
                'errors' => [['message' => $e->getMessage()]],
                'newAjaxToken' => csrf_token(),
            ]);
        }
    }

    /**
     * Tech tree overlay of a lifeform building (tab 1: the lifeform buildings it requires) and the technical
     * information of a lifeform building or research (tab 2), opened from the details panel.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return View
     */
    public function techtree(Request $request, PlayerService $player): View
    {
        $planet = $this->prepare($player);
        try {
            $object = ObjectService::getLifeformObjectById((int)$request->input('object_id'));
        } catch (Exception) {
            abort(404);
        }
        $isBuilding = $object instanceof LifeformBuildingObject;

        if ((int)$request->input('tab') === 1 && $object instanceof LifeformBuildingObject) {
            $requirements = [];
            foreach ($object->lifeformRequirements as $requiredId => $requiredLevel) {
                $requirements[] = [
                    'object' => ObjectService::getLifeformObjectById($requiredId),
                    'required' => $requiredLevel,
                    'current' => $planet->getLifeformLevel($requiredId),
                ];
            }

            return view('lifeform::techtree.tree', [
                'object' => $object,
                'level' => $planet->getLifeformLevel($object->id),
                'requirements' => $requirements,
            ]);
        }

        return view('lifeform::techtree.info', ['object' => $object, 'isBuilding' => $isBuilding]);
    }
}
