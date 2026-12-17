<?php

namespace OGame\Console\Commands\Dev;

use Exception;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Highscore;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\CharacterClassService;
use OGame\Services\ExpeditionFindService;
use OGame\Services\FleetMissionService;
use OGame\Services\ItemActivationService;
use OGame\Services\LifeformService;
use OGame\Services\LithiumConversionService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Throwable;

/**
 * Development helper: simulate an account's expeditions over a number of hours and report what they bring.
 *
 * Time is moved from event to event; every expedition is processed by the real expedition mission (outcome,
 * finds, fights, delays). Every expedition slot sends a fleet as soon as it is free, from the body with the
 * most valuable fleet: 1 Reaper (top of the ship-find ladder), 1 Pathfinder (doubles finds), 1 Espionage
 * Probe and Large Cargos up to the expedition points cap and the cargo for the largest find of the chosen
 * size. Expeditions sent before the end are played to their return. Production and queues are paused while
 * it runs. Everything happens in one transaction that is always rolled back: the account is not changed.
 */
#[Signature('ogamex:dev:expo-run {username}
                            {--hours=16 : Hours during which expeditions are sent}
                            {--holding=1 : Hours each expedition holds at position 16}
                            {--find=rare : Carry the largest find of this size: normal, rare or exceptional}
                            {--escort= : Extra ships per expedition, e.g. destroyer:1,bomber:2}
                            {--extra-slots=0 : Extra expedition slots, as from items (for the simulation only)}
                            {--find-bonus=0 : Bonus on resource finds, as from items: 0.4 for +40% (for the simulation only)}')]
#[Description('Simulate expeditions for some hours with the real expedition mission and report the income (always rolled back).')]
class ExpoRun extends Command
{
    private const int MISSION_EXPEDITION = 15;

    /**
     * Fleet speed: 100% (the dispatch's 1 to 10 steps).
     */
    private const int SPEED = 10;

    private int $userId;

    /** @var array<int, true> Expeditions of the run (outbound). */
    private array $sent = [];

    /** @var array<string, int> */
    private array $sentShips = [];

    /** @var array<string, int> */
    private array $returnedShips = [];

    private Resources $cargo;
    private int $fuel = 0;
    private int $returns = 0;

    public function handle(): int
    {
        $user = User::where('username', (string)$this->argument('username'))->first();
        if ($user === null) {
            $this->error('User not found.');
            return self::FAILURE;
        }
        $this->userId = $user->id;
        $this->cargo = new Resources(0, 0, 0, 0);
        $hours = max(1, (int)$this->option('hours'));
        $holding = max(1, (int)$this->option('holding'));
        $size = (string)$this->option('find');
        if (!isset(ExpeditionFindService::FIND_SIZES[$size])) {
            $this->error('--find must be one of ' . implode(', ', array_keys(ExpeditionFindService::FIND_SIZES)) . '.');
            return self::FAILURE;
        }

        resolve(LithiumConversionService::class)->settleAllPlanets($this->player());
        LithiumConversionService::suspendSettling(true);
        $start = (int)Date::now()->timestamp;
        $end = $start + $hours * 3600;
        DB::beginTransaction();
        try {
            // Item effects, through the universe settings, inside the transaction (rolled back with it).
            $settings = resolve(SettingsService::class);
            if ((int)$this->option('extra-slots') !== 0) {
                $settings->set('bonus_expedition_slots', $settings->bonusExpeditionSlots() + (int)$this->option('extra-slots'));
            }
            if ((float)$this->option('find-bonus') !== 0.0) {
                $settings->set('expedition_reward_multiplier_resources', (string)($settings->expeditionRewardMultiplierResources() * (1 + (float)$this->option('find-bonus'))));
            }
            // Activated items count in the missions themselves; options on top would count them twice.
            $items = resolve(ItemActivationService::class);
            $itemBooster = $items->accountValue($this->userId, 'expedition_resource_booster');
            $itemSlots = $items->accountValue($this->userId, 'expedition_slots');
            if ($itemBooster > 0 || $itemSlots > 0) {
                $this->warn(sprintf('Active items already add +%d%% expedition resources and +%d expedition slots; --find-bonus and --extra-slots come on top.', $itemBooster, $itemSlots));
            }
            $darkMatterBefore = (int)User::where('id', $this->userId)->value('dark_matter');
            $maxMessageId = (int)DB::table('messages')->max('id');
            $home = $this->mainFleetBody();
            $fleet = $this->expeditionFleet($home, $size);
            $this->printSetup($home, $fleet, $size);

            Date::setTestNow(Date::createFromTimestamp($start));
            $this->play($home->getPlanetId(), $fleet, $holding, $end);
            $simEnd = (int)Date::now()->timestamp;

            $darkMatter = (int)User::where('id', $this->userId)->value('dark_matter') - $darkMatterBefore;
            $outcomes = DB::table('messages')->where('user_id', $this->userId)->where('id', '>', $maxMessageId)
                ->where('key', 'like', 'expedition%')->selectRaw('`key`, count(*) as n')->groupBy('key')->pluck('n', 'key')->all();
            $this->report($hours, $simEnd - $start, $darkMatter, $outcomes);
        } catch (Throwable $e) {
            DB::rollBack();
            Date::setTestNow();
            LithiumConversionService::suspendSettling(false);
            throw $e;
        }
        DB::rollBack();
        Date::setTestNow();
        LithiumConversionService::suspendSettling(false);
        $this->info('Simulation only: rolled back.');

        return self::SUCCESS;
    }

    /**
     * Send expeditions while slots are free until the end, and play every one to its return. A mission is due
     * at its arrival plus its holding time (an expedition is processed when its hold ends).
     */
    private function play(int $homeId, UnitCollection $fleet, int $holding, int $end): void
    {
        for ($tick = 0; $tick < 100000; $tick++) {
            $this->forgetCaches();
            $this->processDue();
            if ((int)Date::now()->timestamp < $end) {
                $this->sendWhileFree($homeId, $fleet, $holding);
            }

            $ids = array_keys($this->sent);
            $next = $ids === [] ? null : FleetMission::where(function ($query) use ($ids) {
                $query->whereIn('id', $ids)->orWhereIn('parent_id', $ids);
            })->where('processed', 0)->min(DB::raw('time_arrival + COALESCE(time_holding, 0)'));
            if ($next === null) {
                return;
            }
            Date::setTestNow(Date::createFromTimestamp(max((int)Date::now()->timestamp + 1, (int)$next)));
        }

        throw new Exception('The run did not end.');
    }

    private function sendWhileFree(int $homeId, UnitCollection $fleet, int $holding): void
    {
        for ($i = 0; $i < 50; $i++) {
            $player = $this->player();
            if ($player->getExpeditionSlotsInUse() >= $player->getExpeditionSlotsMax() || $player->getFleetSlotsInUse() >= $player->getFleetSlotsMax()) {
                return;
            }
            $home = $this->planet($homeId);
            foreach ($fleet->units as $entry) {
                if ($home->getObjectAmount($entry->unitObject->machine_name) < $entry->amount) {
                    $this->warn('Not enough ' . $entry->unitObject->title . ' at home for another expedition.');
                    return;
                }
            }
            $coordinate = $home->getPlanetCoordinates();
            $mission = resolve(FleetMissionService::class, ['player' => $player])->createNewFromPlanet(
                $home,
                new Coordinate($coordinate->galaxy, $coordinate->system, 16),
                PlanetType::Planet,
                self::MISSION_EXPEDITION,
                clone $fleet,
                new Resources(0, 0, 0, 0),
                self::SPEED,
                $holding
            );
            $this->sent[$mission->id] = true;
            $this->fuel += (int)$mission->deuterium_consumption;
            foreach ($fleet->units as $entry) {
                $this->sentShips[$entry->unitObject->machine_name] = ($this->sentShips[$entry->unitObject->machine_name] ?? 0) + $entry->amount;
            }
            $this->forgetCaches();
        }
    }

    /**
     * Process the run's due missions (arrivals and returns), soonest first; count what the returns bring.
     */
    private function processDue(): void
    {
        $now = (int)Date::now()->timestamp;
        for ($round = 0; $round < 5; $round++) {
            $ids = array_keys($this->sent);
            if ($ids === []) {
                return;
            }
            $due = FleetMission::where(function ($query) use ($ids) {
                $query->whereIn('id', $ids)->orWhereIn('parent_id', $ids);
            })->where('processed', 0)->whereRaw('time_arrival + COALESCE(time_holding, 0) <= ?', [$now])->orderBy('time_arrival')->get();
            if ($due->isEmpty()) {
                return;
            }
            $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->player()]);
            foreach ($due as $mission) {
                $fleetMissionService->updateMission($mission);
                $mission->refresh();
                if ($mission->processed && $mission->parent_id !== null && isset($this->sent[$mission->parent_id])) {
                    $this->returns++;
                    $this->cargo->add(new Resources((float)$mission->metal, (float)$mission->crystal, (float)$mission->deuterium, 0));
                    foreach ($fleetMissionService->getFleetUnits($mission)->units as $entry) {
                        $this->returnedShips[$entry->unitObject->machine_name] = ($this->returnedShips[$entry->unitObject->machine_name] ?? 0) + $entry->amount;
                    }
                }
            }
            $this->forgetCaches();
        }
    }

    /**
     * 1 Reaper, 1 Pathfinder, 1 Espionage Probe, the escort, and Large Cargos up to the points cap and the cargo
     * for the largest find of the size.
     */
    private function expeditionFleet(PlanetService $home, string $size): UnitCollection
    {
        $player = $this->player();
        $fleet = new UnitCollection();
        foreach (['reaper' => 1, 'pathfinder' => 1, 'espionage_probe' => 1] + $this->escort() as $machineName => $amount) {
            $fleet->addUnit(ObjectService::getShipObjectByMachineName($machineName), $amount);
        }

        $cap = ExpeditionFindService::expeditionPointsCap($this->topScore());
        $settings = resolve(SettingsService::class);
        $factor = app(CharacterClassService::class)->getExpeditionResourceMultiplier($player->getUser(), $settings->economySpeed(), resolve(LifeformService::class)->getClassEnhancement($player))
            * (1 + resolve(LifeformService::class)->sumResearchEffect($player, LifeformEffectType::ExpeditionResources))
            * ExpeditionFindService::PATHFINDER_FIND_MULTIPLIER
            * resolve(ItemActivationService::class)->expeditionResourceFactor($this->userId)
            * $settings->expeditionRewardMultiplierResources();
        $largest = ExpeditionFindService::resourceFindMetalValue(ExpeditionFindService::FIND_SIZES[$size]['f_max'], $cap, $cap, $factor);

        $largeCargo = ObjectService::getShipObjectByMachineName('large_cargo');
        $one = new UnitCollection();
        $one->addUnit($largeCargo, 1);
        $perCargo = max(1, (int)$one->getTotalCargoCapacity($player));
        $forCargo = (int)ceil(max(0, $largest - $fleet->getTotalCargoCapacity($player)) / $perCargo);
        $forPoints = (int)ceil(max(0, $cap - ExpeditionFindService::fleetExpeditionPoints($fleet)) / ExpeditionFindService::shipExpeditionPoints($largeCargo));
        $fleet->addUnit($largeCargo, max($forCargo, $forPoints, 1));

        return $fleet;
    }

    /**
     * @return array<string, int>
     */
    private function escort(): array
    {
        $escort = [];
        foreach (array_filter(explode(',', (string)$this->option('escort'))) as $part) {
            [$machineName, $amount] = array_pad(explode(':', trim($part)), 2, '1');
            ObjectService::getShipObjectByMachineName($machineName);
            $escort[$machineName] = max(1, (int)$amount);
        }

        return $escort;
    }

    private function topScore(): int
    {
        return (int)(Highscore::max('general') ?? 0);
    }

    private function printSetup(PlanetService $home, UnitCollection $fleet, string $size): void
    {
        $player = $this->player();
        $parts = array_map(fn ($entry): string => number_format($entry->amount) . ' ' . $entry->unitObject->title, $fleet->units);
        $this->line(sprintf(
            'Class: %s. From %s [%s]. Expedition slots %d, fleet slots %d. Resource finds × %s. Points cap %s (top score %s); fleet %s points, cargo %s (for the largest %s find).',
            app(CharacterClassService::class)->getCharacterClass($player->getUser())?->getName() ?? 'none',
            $home->getPlanetName(),
            $home->getPlanetCoordinates()->asString(),
            $player->getExpeditionSlotsMax(),
            $player->getFleetSlotsMax(),
            resolve(SettingsService::class)->expeditionRewardMultiplierResources(),
            number_format(ExpeditionFindService::expeditionPointsCap($this->topScore())),
            number_format($this->topScore()),
            number_format(ExpeditionFindService::fleetExpeditionPoints($fleet)),
            number_format($fleet->getTotalCargoCapacity($player)),
            $size
        ));
        $this->line('Each expedition: ' . implode(', ', $parts) . '.');
    }

    /**
     * @param array<string, int> $outcomes Expedition message keys and how often they came.
     */
    private function report(int $hours, int $elapsed, int $darkMatter, array $outcomes): void
    {
        $this->newLine();
        $this->info('Expedition simulation report');
        $this->line(sprintf('Expeditions: %d sent in %d hours, %d back (all played to their return, %s in all).', count($this->sent), $hours, $this->returns, self::duration($elapsed)));
        if ($outcomes !== []) {
            arsort($outcomes);
            $this->table(['Outcome (message)', 'Count'], array_map(fn (string $key, int $count): array => [$key, $count], array_keys($outcomes), array_values($outcomes)));
        }

        $resources = self::msu($this->cargo);
        $found = [];
        $lost = [];
        $shipsNet = 0.0;
        foreach (array_unique(array_merge(array_keys($this->sentShips), array_keys($this->returnedShips))) as $machineName) {
            $delta = ($this->returnedShips[$machineName] ?? 0) - ($this->sentShips[$machineName] ?? 0);
            if ($delta === 0) {
                continue;
            }
            $object = ObjectService::getShipObjectByMachineName($machineName);
            $shipsNet += $delta * self::msu($object->price->resources);
            if ($delta > 0) {
                $found[] = $object->title . ' ' . number_format($delta);
            } else {
                $lost[] = $object->title . ' ' . number_format(-$delta);
            }
        }
        $fuelMsu = $this->fuel * 3;
        $net = $resources + $shipsNet - $fuelMsu;
        $perDay = 24 / $hours;

        $this->line(sprintf(
            'Resources brought home: metal %s, crystal %s, deuterium %s (%s MSU).',
            number_format($this->cargo->metal->get()),
            number_format($this->cargo->crystal->get()),
            number_format($this->cargo->deuterium->get()),
            number_format($resources)
        ));
        $this->line('Ships found: ' . ($found === [] ? 'none' : implode(', ', $found)) . '.');
        $this->line('Ships lost: ' . ($lost === [] ? 'none' : implode(', ', $lost)) . sprintf(' (net ships %s MSU at shipyard cost).', number_format($shipsNet)));
        $this->line(sprintf('Dark Matter found: %s. Fuel: %s deuterium (%s MSU).', number_format($darkMatter), number_format($this->fuel), number_format($fuelMsu)));
        $this->line(sprintf(
            'Net %s MSU in %d hours: %s MSU per day (resources %s, ships %s, fuel −%s); Dark Matter %s per day.',
            number_format($net),
            $hours,
            number_format($net * $perDay),
            number_format($resources * $perDay),
            number_format($shipsNet * $perDay),
            number_format($fuelMsu * $perDay),
            number_format($darkMatter * $perDay)
        ));
    }

    /**
     * The body with the most valuable fleet.
     */
    private function mainFleetBody(): PlanetService
    {
        $best = null;
        $bestValue = -1.0;
        foreach ($this->player()->planets->all() as $planet) {
            $value = 0.0;
            foreach ($planet->getShipUnits()->units as $entry) {
                $value += $entry->amount * self::msu($entry->unitObject->price->resources);
            }
            if ($value > $bestValue) {
                $best = $planet;
                $bestValue = $value;
            }
        }
        if ($best === null) {
            throw new Exception('The account has no planet.');
        }

        return $best;
    }

    private function player(): PlayerService
    {
        return resolve(PlayerServiceFactory::class)->make($this->userId, false);
    }

    private function planet(int $id): PlanetService
    {
        $planet = resolve(PlanetServiceFactory::class)->make($id, false);
        if ($planet === null) {
            throw new Exception('Planet ' . $id . ' not found.');
        }

        return $planet;
    }

    /**
     * Drop cached players and planets, so the next read sees what the missions wrote.
     */
    private function forgetCaches(): void
    {
        app()->forgetInstance(PlayerServiceFactory::class);
        app()->forgetInstance(PlanetServiceFactory::class);
    }

    /**
     * Metal standard units at 3:2:1 (crystal 1.5, deuterium 3).
     */
    private static function msu(Resources $resources): float
    {
        return $resources->metal->get() + 1.5 * $resources->crystal->get() + 3 * $resources->deuterium->get();
    }

    private static function duration(int $seconds): string
    {
        return sprintf('%dh %02dm', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }
}
