<?php

namespace Modules\Empire\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\Models\Abstracts\GameObject;
use OGame\Models\Enums\PlanetType;
use OGame\Models\ItemActivation;
use OGame\Services\ItemActivationService;
use OGame\Services\ItemService;
use OGame\Services\LifeformPopulationService;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

/**
 * Live OGame's Empire View: one column per planet (or moon), grouped rows for resources, storage, buildings,
 * facilities, Control Centre, defence, research, fleet and each lifeform's buildings and research, with a total
 * (or average for levels) per row.
 */
class EmpireController extends Controller
{
    public function index(Request $request, PlayerService $player, SettingsService $settings): View
    {
        if (config('empire.requires_commander', true) && !$player->hasCommander()) {
            return view('empire::locked');
        }

        $moons = $request->query('view') === 'moons';
        $bodies = array_values($moons ? $player->planets->allMoons() : $player->planets->allPlanets());
        foreach ($bodies as $body) {
            $body->update();
        }
        $lifeforms = !$moons && $settings->lifeformsEnabled();

        return view('empire::index', [
            'moons' => $moons,
            'hasMoons' => $player->planets->allMoons() !== [],
            'columns' => array_map(fn (PlanetService $body): array => $this->column($body), $bodies),
            'sections' => $this->sections($player, $bodies, $moons, $lifeforms),
        ]);
    }

    /**
     * @return array{id: int, name: string, coordinates: string, image: string, fields: string, temperature: string, energy: int}
     */
    private function column(PlanetService $body): array
    {
        $coordinates = $body->getPlanetCoordinates();

        return [
            'id' => $body->getPlanetId(),
            'name' => $body->getPlanetName(),
            'coordinates' => '[' . $coordinates->galaxy . ':' . $coordinates->system . ':' . $coordinates->position . ']',
            'image' => $body->isMoon()
                ? '/img/moons/small/' . $body->getPlanetImageType() . '.gif'
                : '/img/planets/medium/' . $body->getPlanetBiomeType() . '_' . $body->getPlanetImageType() . '.png',
            'fields' => $body->getBuildingCount() . '/' . $body->getPlanetFieldMax(),
            'temperature' => $body->getPlanetTempMin() . '°C ' . __('empire::t_empire.to') . ' ' . $body->getPlanetTempMax() . '°C',
            'energy' => (int)($body->energyProduction()->get() - $body->energyConsumption()->get()),
        ];
    }

    /**
     * @param array<PlanetService> $bodies
     * @return array<int, array{key: string, title: string, collapsed: bool, rows: array<int, array<string, mixed>>}>
     */
    private function sections(PlayerService $player, array $bodies, bool $moons, bool $lifeforms): array
    {
        $per = fn (callable $value): array => array_map($value, $bodies);
        $t = fn (string $key): string => (string)__('empire::t_empire.' . $key);
        $sections = [];

        $sections[] = ['key' => 'items', 'title' => $t('items'), 'collapsed' => false, 'rows' => [
            ['label' => $t('active_effects'), 'type' => 'items', 'values' => $per(fn (PlanetService $b): array => $this->items($player, $b)), 'total' => null],
        ]];

        $population = resolve(LifeformPopulationService::class);
        $resources = [
            $this->row($t('metal'), $per(fn (PlanetService $b): float => $b->metal()->get()), 'sum'),
            $this->row($t('crystal'), $per(fn (PlanetService $b): float => $b->crystal()->get()), 'sum'),
            $this->row($t('deuterium'), $per(fn (PlanetService $b): float => $b->deuterium()->get()), 'sum'),
            $this->row($t('energy'), $per(fn (PlanetService $b): float => $b->energyProduction()->get() - $b->energyConsumption()->get()), 'sum'),
        ];
        if ($lifeforms) {
            $resources[] = $this->row($t('food'), $per(fn (PlanetService $b): float => $population->getFood($b)), 'sum');
            $resources[] = $this->row($t('population'), $per(fn (PlanetService $b): float => $population->getPopulation($b)), 'sum');
        }
        $sections[] = ['key' => 'resources', 'title' => $t('resources'), 'collapsed' => false, 'rows' => $resources];

        $storage = [
            $this->row($t('metal_storage'), $per(fn (PlanetService $b): float => $b->metalStorage()->get()), 'sum'),
            $this->row($t('crystal_storage'), $per(fn (PlanetService $b): float => $b->crystalStorage()->get()), 'sum'),
            $this->row($t('deuterium_tank'), $per(fn (PlanetService $b): float => $b->deuteriumStorage()->get()), 'sum'),
        ];
        if ($lifeforms) {
            $storage[] = $this->row($t('food_silo'), $per(fn (PlanetService $b): float => $population->getFoodStorage($b)), 'sum');
            $storage[] = $this->row($t('living_space'), $per(fn (PlanetService $b): float => $population->getLivingSpace($b)), 'sum');
        }
        $sections[] = ['key' => 'storage', 'title' => $t('storage_space'), 'collapsed' => false, 'rows' => $storage];

        $levels = fn (array $objects, string $kind = 'avg'): array => array_map(
            fn (GameObject $object): array => $this->row($object->title, $per(fn (PlanetService $b): float => $b->getObjectLevel($object->machine_name)), $kind),
            $objects
        );
        $amounts = fn (array $objects): array => array_map(
            fn (GameObject $object): array => $this->row($object->title, $per(fn (PlanetService $b): float => $b->getObjectAmount($object->machine_name)), 'sum'),
            $objects
        );
        $onBody = fn (array $objects): array => array_values(array_filter(
            $objects,
            fn (GameObject $object): bool => $object->valid_planet_types === [] || in_array($moons ? PlanetType::Moon : PlanetType::Planet, $object->valid_planet_types, true)
        ));

        $stations = $onBody(ObjectService::getStationObjects());
        $controlCentre = array_values(array_filter($stations, fn (GameObject $o): bool => ObjectService::isControlCentreObject($o->machine_name)));
        $facilities = array_values(array_filter($stations, fn (GameObject $o): bool => !ObjectService::isControlCentreObject($o->machine_name)));

        $sections[] = ['key' => 'buildings', 'title' => $t('resources'), 'collapsed' => false, 'rows' => $levels($onBody(ObjectService::getBuildingObjects()))];
        $sections[] = ['key' => 'facilities', 'title' => $t('facilities'), 'collapsed' => false, 'rows' => $levels($facilities)];
        if ($controlCentre !== []) {
            $sections[] = ['key' => 'controlcentre', 'title' => $t('control_centre'), 'collapsed' => false, 'rows' => $levels($controlCentre, 'sum')];
        }
        $sections[] = ['key' => 'defence', 'title' => $t('defence'), 'collapsed' => false, 'rows' => $amounts(ObjectService::getDefenseObjects())];
        if (!$moons) {
            $sections[] = ['key' => 'research', 'title' => $t('research'), 'collapsed' => false, 'rows' => array_map(
                fn (GameObject $object): array => $this->row($object->title, $per(fn (PlanetService $b): float => $player->getResearchLevel($object->machine_name)), 'same'),
                ObjectService::getResearchObjects()
            )];
        }
        $sections[] = ['key' => 'fleet', 'title' => $t('fleet'), 'collapsed' => true, 'rows' => $amounts(ObjectService::getShipObjects())];

        if ($lifeforms) {
            $lifeform = resolve(LifeformService::class);
            foreach ([LifeformSpecies::Humans, LifeformSpecies::Rocktal, LifeformSpecies::Mechas, LifeformSpecies::Kaelesh] as $species) {
                $mine = fn (GameObject $o): bool => LifeformSpecies::fromObjectId($o->id) === $species;
                $sections[] = ['key' => 'lfb' . $species->value, 'title' => $t('lifeform_buildings') . ' – ' . $species->getName(), 'collapsed' => true, 'rows' => array_map(
                    fn (GameObject $object): array => $this->row($object->title, $per(fn (PlanetService $b): float => $lifeform->getBuildingLevel($b, $object->id, false)), 'avg'),
                    array_values(array_filter(ObjectService::getLifeformBuildingObjects(), $mine))
                )];
                $sections[] = ['key' => 'lfr' . $species->value, 'title' => $t('lifeform_research') . ' – ' . $species->getName(), 'collapsed' => false, 'rows' => array_map(
                    fn (GameObject $object): array => $this->row($object->title, $per(fn (PlanetService $b): float => $lifeform->getResearchLevel($b, $object->id, false)), 'sum'),
                    array_values(array_filter(ObjectService::getLifeformResearchObjects(), $mine))
                )];
            }
        }

        return $sections;
    }

    /**
     * A row of numbers: the total is their sum, their average (levels) or the shared value (research).
     *
     * @param array<int, float> $values
     * @return array{label: string, type: string, values: array<int, float>, total: float|null, total_kind: string}
     */
    private function row(string $label, array $values, string $kind): array
    {
        $total = match ($kind) {
            'sum' => array_sum($values),
            'avg' => $values === [] ? 0.0 : array_sum($values) / count($values),
            'same' => $values === [] ? 0.0 : max($values),
            default => null,
        };

        return ['label' => $label, 'type' => 'number', 'values' => $values, 'total' => $total, 'total_kind' => $kind];
    }

    /**
     * Running items for a planet: its own plus the account-wide ones.
     *
     * @return array<int, array{image: string, title: string}>
     */
    private function items(PlayerService $player, PlanetService $body): array
    {
        $items = resolve(ItemService::class);
        $rows = [];
        foreach (resolve(ItemActivationService::class)->running($player->getId()) as $activation) {
            /** @var ItemActivation $activation */
            if (($activation->planet_id === null || $activation->planet_id === $body->getPlanetId()) && $items->exists($activation->item_ref)) {
                $rows[] = ['image' => $items->pictures($activation->item_ref)[0], 'title' => $items->get($activation->item_ref)['title']];
            }
        }

        return $rows;
    }
}
