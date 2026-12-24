<?php

namespace Modules\Orion\Console\Commands;

use Exception;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Orion\GameConstants\OrionBoosterConstants;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\AnomalyOffer;
use Modules\Orion\Models\AnomalyWave;
use Modules\Orion\Services\AnomalyBattleService;
use Modules\Orion\Services\AnomalyOfferGenerator;
use Modules\Orion\Services\AnomalyRewardService;
use Modules\Orion\Services\AnomalyScannerService;
use Modules\Orion\Services\AnomalyService;
use Modules\Orion\Services\AnomalyWaveFleetGenerator;
use Modules\Orion\Services\AnomalyWaveService;
use Modules\Orion\Services\LithiumConversionService;
use Modules\Orion\Services\LithiumService;
use Modules\Orion\Services\OrionBoosterService;
use OGame\Factories\GameMissionFactory;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\DebrisField;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\FleetMissionService;
use OGame\Services\NPCPlayerService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Throwable;

/**
 * Plays Orion fast-forward for one account until its Lithium stock is spent, with the real services and battle
 * engine and the clock moved from event to event (Carbon test time) instead of waiting.
 *
 * - Scans at the highest level (10-system range) from the body best able to fly (cargo capacity and warships, with
 *   enough deuterium), paying the scan costs; that body sends the fleet and receives the rewards.
 * - Picks offers by expected value per Lithium of claim cost (Control Centre and class bonus included, fuel and
 *   expected losses taken off), steering towards the requested PvP share; rescans when a PvP offer is needed.
 * - Sends a fleet on mission 14: cargo ships with the convoy's capacity for deliveries; for combat the smallest
 *   share of the body's warships fast enough to arrive before the first wave that wins every wave in a
 *   pre-simulation with the real engine.
 * - Settles the waves, claims every paid wave on its own and lets mission 20 deliver it; removes finished
 *   anomalies to free their slot.
 * - Spends only the current Lithium stock: Lithium settling (a full planet update, which would also credit
 *   production and finish queues at the moved clock) is switched off during the run.
 *
 * The whole run is one transaction. At the end the rows it wrote are shifted back so that it seems to have
 * happened over the time just past, the stock invariants are checked, and only then is it committed, and only with
 * --commit. The account's rows stay locked until the run ends, so a production server needs --force.
 */
#[Description('Fast-forward Orion for an account until its Lithium stock is spent and report it; saved only with --commit (dev tool).')]
#[Signature('ogamex:dev:orion-run
                            {username : The account to play}
                            {--pvp-share=0.9 : Share of the started missions that should be PvP}
                            {--range=10 : Scan range in systems (10, 50 or 150)}
                            {--max-rescans=25 : Most scans in a row to find a PvP offer}
                            {--max-empty-scans=5 : Stop after this many scans in a row without any offer the account can do}
                            {--max-missions=0 : Stop after this many missions (0: until the Lithium is spent)}
                            {--min-deuterium=1000000 : Least deuterium a body needs to be picked as the base of a scan}
                            {--fuel=0 : Deuterium to put on the body with the largest fleet before the run, so it can fly}
                            {--min-value=0 : Least expected value (MSU per Lithium of claims) an offer needs to be started}
                            {--factor-above=0 : Start only offers whose type factor is above this}
                            {--boosters= : Orion booster items to activate for the run (90 days), comma-separated, or "highest" for the highest of every kind}
                            {--simulator= : URL of an external battle simulator for the pre-simulations (POST the battle engine\'s input as JSON, answers each side\'s surviving units); battles run in parallel there}
                            {--seed=0 : Seed for the offer and wave generators, so runs draw the same offers (0: random)}
                            {--compare=0 : Instead of playing, price one fleet, a fleet per wave and reinforcing on this many scanned combat offers (changes nothing)}
                            {--commit : Save the run: the account spends its Lithium and fuel, loses ships and gets the rewards. Without it everything is rolled back after the report}
                            {--dry-run : Roll everything back, also with --commit}
                            {--force : Allow the run on a production server}')]
class OrionRun extends Command
{
    /**
     * Ships that are not taken into combat (they would only be fodder).
     *
     * @var array<string>
     */
    private const array NON_COMBAT_SHIPS = ['small_cargo', 'large_cargo', 'colony_ship', 'recycler', 'espionage_probe', 'solar_satellite', 'crawler'];

    /**
     * Fleet speed: 100% (the dispatch's 1 to 10 steps).
     */
    private const int SPEED = 10;

    /**
     * Combat fleets are this much larger than the smallest share that won the pre-simulation (battles are random).
     */
    private const float COMBAT_MARGIN = 1.25;

    /**
     * Fleet makeups tried besides all warships and each warship type alone.
     *
     * @var array<string, list<string>>
     */
    private const array COMBAT_MIXES = [
        'no fighters' => ['cruiser', 'battle_ship', 'battlecruiser', 'bomber', 'destroyer', 'reaper', 'pathfinder', 'deathstar'],
        'capital ships' => ['battle_ship', 'battlecruiser', 'bomber', 'destroyer', 'reaper', 'deathstar'],
        'battlecruiser and reaper' => ['battlecruiser', 'reaper'],
        'battleship and battlecruiser' => ['battle_ship', 'battlecruiser'],
    ];

    /** @var array<string, string> Short unit names for the compare table. */
    private const array SHORT = [
        'small_cargo' => 'SC', 'large_cargo' => 'LC', 'light_fighter' => 'LF', 'heavy_fighter' => 'HF', 'cruiser' => 'Cr',
        'battle_ship' => 'BS', 'battlecruiser' => 'BC', 'bomber' => 'Bmb', 'destroyer' => 'Dst', 'deathstar' => 'RIP',
        'reaper' => 'Rpr', 'pathfinder' => 'PF', 'recycler' => 'Rec', 'rocket_launcher' => 'RL', 'light_laser' => 'LL',
        'heavy_laser' => 'HL', 'gauss_cannon' => 'Gauss', 'ion_cannon' => 'Ion', 'plasma_turret' => 'Plasma',
    ];

    private int $userId;

    /** External battle simulator for the pre-simulations ('' for the local battle engine). */
    private string $simulatorUrl = '';

    /** @var array<string, array<string, mixed>> Battle engine unit stats per owner and unit type. */
    private array $unitStats = [];

    private int $remoteBattles = 0;

    private int $remoteFailures = 0;

    private int $localBattles = 0;

    /** @var array<string, float> Wall time per part of the run, in seconds. */
    private array $timers = [];
    private int $emptyScans = 0;
    private int $budgetStart = 0;
    private int $spentScans = 0;
    private int $spentClaims = 0;
    private int $scans = 0;
    private bool $stopStarting = false;
    private int $simStart = 0;

    /** @var array<int, array{type: string, pvp: bool, level: int, waves: int, paid: int, mission_id: int|null}> */
    private array $runAnomalies = [];

    /** @var array<int, true> Fleet missions of the run (outbound, returns, deliveries). */
    private array $runMissions = [];

    /** @var array<string, int> */
    private array $sentShips = [];

    /** @var array<string, int> */
    private array $returnedShips = [];

    /** @var array<string, int> */
    private array $rewardShips = [];

    private Resources $rewardResources;
    private int $fuel = 0;

    /**
     * Deuterium the returning fleets brought home besides debris (they leave with none, and fuel is not given
     * back, so this stays 0; counted so the stock check catches it if it ever changes).
     */
    private int $fuelBack = 0;

    /** Debris the holding fleets' Reapers harvested during the waves, brought home. */
    private Resources $reaperHarvest;

    /** Debris the recyclers collected at the anomalies, brought home. */
    private Resources $recycled;

    /** Fuel of the recycler flights (part of $fuel). */
    private int $recyclerFuel = 0;

    private int $recyclerFlights = 0;

    /** @var array<string, float> Debris (MSU) already in a field when the run's anomaly there was started. */
    private array $debrisBefore = [];

    /** @var array<int, true> Recycle missions of the run (outbound). */
    private array $recycleMissions = [];

    /** @var array<string> */
    private array $skips = [];

    /**
     * Per anomaly of the run: claims (Lithium), rewards, losses, fuel and debris, all MSU but claims and fuel.
     *
     * @var array<int, array{claims: int, resources: float, ships: float, losses: float, fuel: int, debris: float}>
     */
    private array $ledger = [];

    /** @var array<int, int> Outbound fleet mission id (encounter or recycle) to its anomaly id. */
    private array $missionAnomaly = [];

    public function handle(): int
    {
        if (app()->environment('production') && !$this->option('force')) {
            $this->error('This plays a real account and locks it for the whole run. Add --force to run it on a production server.');
            return self::FAILURE;
        }

        $user = User::where('username', self::text($this->argument('username')))->first();
        if ($user === null) {
            $this->error('User not found.');
            return self::FAILURE;
        }
        $this->userId = $user->id;
        $this->rewardResources = new Resources(0, 0, 0, 0);
        $this->reaperHarvest = new Resources(0, 0, 0, 0);
        $this->recycled = new Resources(0, 0, 0, 0);
        $save = $this->option('commit') && !$this->option('dry-run');
        $this->simulatorUrl = trim(self::text($this->option('simulator')));
        $range = (int)$this->option('range');
        if (!in_array($range, OrionConstants::SCAN_RANGES, true)) {
            $this->error('The range must be one of ' . implode(', ', OrionConstants::SCAN_RANGES) . '.');
            return self::FAILURE;
        }

        // A seed makes the offers and wave fleets drawn the same from run to run, as long as the runs make the same
        // choices (battles still draw at random).
        $seed = (int)$this->option('seed');
        if ($seed !== 0) {
            app()->instance(AnomalyOfferGenerator::class, new AnomalyOfferGenerator(new Randomizer(new Mt19937($seed))));
            app()->instance(AnomalyWaveFleetGenerator::class, new AnomalyWaveFleetGenerator(new Randomizer(new Mt19937($seed + 1))));
        }

        $boosters = trim(self::text($this->option('boosters')));
        $boosters = match ($boosters) {
            '' => [],
            'highest' => OrionBoosterConstants::HIGHEST,
            default => array_map('trim', explode(',', $boosters)),
        };
        foreach ($boosters as $item) {
            if (!isset(OrionBoosterConstants::items()[$item])) {
                $this->error('Unknown Orion booster: ' . $item . '. Known: ' . implode(', ', array_keys(OrionBoosterConstants::items())) . '.');
                return self::FAILURE;
            }
        }

        // Bring the Lithium up to now once, then play with that stock only.
        resolve(LithiumConversionService::class)->settleAllPlanets($this->player());
        $this->printQueues();

        $this->simStart = (int)Date::now()->timestamp;
        LithiumConversionService::suspendSettling(true);
        DB::beginTransaction();
        $committed = false;
        try {
            // Fuel for the main fleet, on request (it is part of the starting stock below).
            $fuel = (int)$this->option('fuel');
            if ($fuel > 0) {
                $main = $this->mainFleetBody();
                $main->addResources(new Resources(0, 0, $fuel, 0));
                $this->line('Added ' . number_format($fuel) . ' deuterium to ' . $main->getPlanetName() . ' [' . $main->getPlanetCoordinates()->asString() . '].');
            }

            // Boosters for the run (rolled back with it without --commit).
            foreach ($boosters as $item) {
                resolve(OrionBoosterService::class)->activate($this->userId, $item, 90);
                $this->line('Activated Orion booster ' . $item . ' for 90 days.');
            }

            $before = $this->snapshot();
            $maxIds = [
                'messages' => (int)DB::table('messages')->max('id'),
                'battle_reports' => (int)DB::table('battle_reports')->max('id'),
                'fleet_missions' => (int)DB::table('fleet_missions')->max('id'),
                'anomalies' => (int)DB::table('anomalies')->max('id'),
            ];
            $this->budgetStart = $before['lithium'];

            Date::setTestNow(Date::createFromTimestamp($this->simStart));

            if ((int)$this->option('compare') > 0) {
                $this->compare((int)$this->option('compare'), $range);
                Date::setTestNow();
                DB::rollBack();
                $this->info('Compare only: rolled back.');

                return self::SUCCESS;
            }

            $this->play($range);

            $simEnd = (int)Date::now()->timestamp;
            Date::setTestNow();
            $realEnd = (int)Date::now()->timestamp;
            $shift = max(0, $simEnd - $realEnd);
            $this->rebase($shift, $maxIds, $realEnd);

            $after = $this->snapshot();
            $problems = $this->checkInvariants($before, $after);
            $this->report($simEnd - $this->simStart, $before, $after);

            if ($problems !== []) {
                foreach ($problems as $problem) {
                    $this->error('Invariant broken: ' . $problem);
                }
                DB::rollBack();
                $this->error('Rolled back.');
                return self::FAILURE;
            }

            if ($save) {
                DB::commit();
                $committed = true;
                $this->info('Committed.');
            } else {
                DB::rollBack();
                $this->info('Dry run: rolled back. Add --commit to save a run.');
            }
        } catch (Throwable $e) {
            if (!$committed) {
                DB::rollBack();
            }
            Date::setTestNow();
            $this->error('Failed and rolled back: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
            return self::FAILURE;
        } finally {
            LithiumConversionService::suspendSettling(false);
            Date::setTestNow();
        }

        return self::SUCCESS;
    }

    /**
     * The event loop: settle waves, process fleets, claim, free slots, start missions, then jump to the next event.
     */
    private function play(int $range): void
    {
        $maxMissions = (int)$this->option('max-missions');
        for ($tick = 0; $tick < 100000; $tick++) {
            $this->forgetCaches();

            $this->timed('waves', function () {
                foreach (array_keys($this->runAnomalies) as $id) {
                    resolve(AnomalyWaveService::class)->processDueWaves($id);
                }
            });
            $this->timed('fleet events', fn () => $this->processDueMissions());
            $this->timed('claims and clean-up', function () {
                $this->claimPaidWaves();
                $this->removeFinished();
            });
            $this->timed('recyclers', fn () => $this->sendRecyclers());

            if (!$this->stopStarting && ($maxMissions === 0 || count($this->runAnomalies) < $maxMissions)) {
                $this->timed('scans and starts', fn () => $this->startMissions($range, $maxMissions));
            }

            $next = $this->timed('next event', fn () => $this->nextEventTime());
            if ($next === null) {
                return;
            }
            Date::setTestNow(Date::createFromTimestamp($next));
        }

        throw new Exception('The run did not end.');
    }

    /**
     * The next moment something happens: a wave, a fleet event of the run, or a foreign anomaly freeing its slot
     * (only while missions could still be started).
     */
    /**
     * Run $fn and add its wall time to the timer $label (reported at the end).
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function timed(string $label, callable $fn): mixed
    {
        $start = hrtime(true);
        try {
            return $fn();
        } finally {
            $this->timers[$label] = ($this->timers[$label] ?? 0) + (hrtime(true) - $start) / 1e9;
        }
    }

    private function nextEventTime(): int|null
    {
        $now = (int)Date::now()->timestamp;
        $times = [];

        $ids = array_keys($this->runAnomalies);
        if ($ids !== []) {
            $wave = AnomalyWave::whereIn('anomaly_id', $ids)->where('processed', false)->min('arrives_at');
            if ($wave !== null) {
                $times[] = (int)$wave;
            }
        }
        $runMissionIds = array_keys($this->runMissions);
        if ($runMissionIds !== []) {
            $fleet = FleetMission::where(function ($query) use ($runMissionIds) {
                $query->whereIn('id', $runMissionIds)->orWhereIn('parent_id', $runMissionIds);
            })->where('processed', 0)->min('time_arrival');
            if ($fleet !== null) {
                $times[] = (int)$fleet;
            }
        }
        if (!$this->stopStarting && $this->activeSlots() >= $this->slotsMax()) {
            $expiry = Anomaly::where('user_id', $this->userId)->whereNull('removed_at')->where('expires_at', '>', $now)->min('expires_at');
            if ($expiry !== null) {
                $times[] = (int)$expiry;
            }
        }

        if ($times === []) {
            return null;
        }

        return max($now + 1, min($times));
    }

    /**
     * Start missions while a slot is free and the Lithium allows.
     */
    private function startMissions(int $range, int $maxMissions): void
    {
        while (!$this->stopStarting && $this->activeSlots() < $this->slotsMax()
            && ($maxMissions === 0 || count($this->runAnomalies) < $maxMissions)) {
            $choice = $this->pickOffer($range);
            if ($choice === null) {
                return;
            }
            $this->startMission($choice);
            $this->forgetCaches();
        }
    }

    /**
     * The best offer to start now, scanning (and rescanning for PvP) as needed; null when none can be started.
     *
     * @return array{offer: AnomalyOffer, units: UnitCollection, holding_hours: int, value: float, claims: int}|null
     */
    private function pickOffer(int $range): array|null
    {
        $started = count($this->runAnomalies);
        $pvpStarted = count(array_filter($this->runAnomalies, fn (array $run): bool => $run['pvp']));
        $needPvp = $pvpStarted < (float)$this->option('pvp-share') * ($started + 1) - 1e-9;
        $maxRescans = (int)$this->option('max-rescans');
        $scanner = resolve(AnomalyScannerService::class);
        $user = User::findOrFail($this->userId);
        $highest = $scanner->getHighestLevel($this->userId);
        $scanCost = $scanner->getScanCost(resolve(LithiumService::class)->getLithiumPerHourOfAllScanners($this->userId), $highest, $highest);

        for ($attempt = 0; $attempt <= $maxRescans; $attempt++) {
            $best = $this->bestOffer($needPvp);
            if ($best !== null) {
                if ($best['claims'] > $this->available()) {
                    $this->stopStarting = true;
                    $this->skips[] = 'Stopped starting: the best offer needs ' . number_format($best['claims']) . ' Lithium of claims, ' . number_format($this->available()) . ' left after the running missions.';
                    return null;
                }

                return $best;
            }

            // Scan when the Lithium covers the scan and a typical claim (that of the cheapest offer of the last scan).
            $cheapestClaim = (int)(AnomalyOffer::where('user_id', $this->userId)->min('claim_cost') ?? 0);
            if ($scanCost + $cheapestClaim > $this->available()) {
                $this->stopStarting = true;
                $this->skips[] = 'Stopped: ' . number_format($this->available()) . ' Lithium left cannot pay a scan (' . number_format($scanCost) . ') plus a claim.';
                return null;
            }
            $base = $this->pickBase();
            if ($base === null) {
                $this->stopStarting = true;
                $this->skips[] = 'Stopped: no body has ships and ' . number_format((int)$this->option('min-deuterium')) . ' deuterium to fly.';
                return null;
            }
            $scanner->scan($this->player(), $this->planet($base), $highest, $range);
            $this->spentScans += $scanCost;
            $this->scans++;
            $this->forgetCaches();

            // Scans that bring nothing the account can do at all point to a lack of ships or fuel: stop early.
            if ($this->bestOffer(false) === null) {
                $maxEmpty = max(1, (int)$this->option('max-empty-scans'));
                if (++$this->emptyScans >= $maxEmpty) {
                    $this->stopStarting = true;
                    $this->skips[] = 'Stopped: ' . $maxEmpty . ' scans in a row without any offer the account can do.';
                    return null;
                }
            } else {
                $this->emptyScans = 0;
            }
        }

        if ($needPvp) {
            $this->skips[] = 'No usable PvP offer in ' . $maxRescans . ' scans: took the best PvE one.';
            $best = $this->bestOffer(false);
            if ($best !== null && $best['claims'] <= $this->available()) {
                return $best;
            }
        }
        $this->stopStarting = true;
        $this->skips[] = 'Stopped: no usable offer in ' . $maxRescans . ' scans.';

        return null;
    }

    /**
     * The usable offer of the current scan with the best expected value per Lithium of claims.
     *
     * @return array{offer: AnomalyOffer, units: UnitCollection, holding_hours: int, value: float, claims: int}|null
     */
    private function bestOffer(bool $pvpOnly): array|null
    {
        $scanner = resolve(AnomalyScannerService::class);
        $player = $this->player();
        $factorAbove = (float)$this->option('factor-above');
        $candidates = [];
        foreach (AnomalyOffer::where('user_id', $this->userId)->get() as $offer) {
            if ($pvpOnly && !$offer->pvp) {
                continue;
            }
            if ($scanner->getTypeFactor($offer->type) <= $factorAbove) {
                continue;
            }
            $shown = $scanner->getShownRewards($player, new Resources($offer->reward_metal, $offer->reward_crystal, $offer->reward_deuterium, 0), (bool)$offer->pvp);
            $ships = $this->shipRewardValue($offer->wave_fleets ?? [], (float)$offer->ship_share);
            $candidates[] = ['offer' => $offer, 'optimistic' => (self::msu($shown) + $ships) / max(1, $offer->claim_cost)];
        }
        usort($candidates, fn (array $a, array $b): int => $b['optimistic'] <=> $a['optimistic']);

        $best = null;
        $combatTried = 0;
        foreach ($candidates as $candidate) {
            /** @var AnomalyOffer $offer */
            $offer = $candidate['offer'];
            if ($best !== null && $candidate['optimistic'] <= $best['value']) {
                break;
            }
            $combat = OrionConstants::OFFER_TYPES[$offer->type]['combat'];
            if ($combat && ++$combatTried > 3) {
                continue;
            }
            $plan = $this->plan($offer);
            if ($plan !== null && $plan['value'] < (float)$this->option('min-value')) {
                $this->skips[] = $offer->getTypeName() . ': expected value below ' . self::text($this->option('min-value')) . ' MSU per Lithium.';
                continue;
            }
            if ($plan !== null && ($best === null || $plan['value'] > $best['value'])) {
                $best = $plan;
            }
        }

        return $best;
    }

    /**
     * The fleet, holding time and expected value of an offer from the home body, or null when it cannot be done.
     *
     * @return array{offer: AnomalyOffer, units: UnitCollection, holding_hours: int, value: float, claims: int}|null
     */
    private function plan(AnomalyOffer $offer): array|null
    {
        $player = $this->player();
        if ($offer->planet_id === null) {
            return null;
        }
        $home = $this->planet($offer->planet_id);
        $coordinate = $offer->getCoordinate();
        $combat = OrionConstants::OFFER_TYPES[$offer->type]['combat'];
        $offsets = $offer->wave_offsets;
        ksort($offsets);
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $player]);
        $mission = GameMissionFactory::getMissionById(OrionConstants::MISSION_ANOMALY_ENCOUNTER, []);
        $losses = 0.0;

        if ($combat) {
            $units = $this->combatFleet($offer, $home, $player, $losses, $offsets);
            if ($units === null) {
                $this->skips[] = $offer->getTypeName() . ' L' . $offer->level . ': the home fleet cannot win every wave.';
                return null;
            }
        } else {
            $units = $this->deliveryFleet($offer, $home, $player);
            if ($units === null) {
                $this->skips[] = $offer->getTypeName() . ' L' . $offer->level . ': not enough cargo ships at home.';
                return null;
            }
        }

        $duration = $fleetMissionService->calculateFleetMissionDuration($home, $coordinate, $units, $mission, self::SPEED);
        $paidWaves = count(array_filter($offsets, fn (int $offset): bool => $offset >= $duration));
        if ($paidWaves === 0) {
            $this->skips[] = $offer->getTypeName() . ' L' . $offer->level . ': the fleet arrives after the last wave.';
            return null;
        }
        // The fleet holds until the last wave by itself; the hold costs no fuel.
        $holdingHours = 0;
        $fuel = (int)$fleetMissionService->calculateConsumption($home, $units, $coordinate, $holdingHours, self::SPEED);
        if ($fuel > $home->getResources()->deuterium->get()) {
            $this->skips[] = $offer->getTypeName() . ' L' . $offer->level . ': not enough deuterium for the flight.';
            return null;
        }

        $scanner = resolve(AnomalyScannerService::class);
        $shown = $scanner->getShownRewards($player, new Resources($offer->reward_metal, $offer->reward_crystal, $offer->reward_deuterium, 0), (bool)$offer->pvp);
        $ships = $this->shipRewardValue($offer->wave_fleets ?? [], (float)$offer->ship_share);
        $rewards = (self::msu($shown) + $ships) * $paidWaves / $offer->waves;
        $claims = intdiv($offer->claim_cost, $offer->waves) * $paidWaves;
        $value = ($rewards - $fuel * 3 - $losses) / max(1, $claims);

        return ['offer' => $offer, 'units' => $units, 'holding_hours' => $holdingHours, 'value' => $value, 'claims' => $claims];
    }

    /**
     * Large Cargos (then Small Cargos) for the largest convoy of the offer, from the home body.
     */
    private function deliveryFleet(AnomalyOffer $offer, PlanetService $home, PlayerService $player): UnitCollection|null
    {
        $waveService = resolve(AnomalyWaveService::class);
        $generator = resolve(AnomalyOfferGenerator::class);
        $possible = new Resources($offer->reward_metal, $offer->reward_crystal, $offer->reward_deuterium, 0);
        $need = 0;
        for ($wave = 1; $wave <= $offer->waves; $wave++) {
            $share = $waveService->getWaveShare($possible, $offer->waves, $wave);
            $need = max($need, $generator->getConvoyLargeCargos((int)$share->sum()) * AnomalyOfferGenerator::CONVOY_SHIP_CAPACITY);
        }

        $units = new UnitCollection();
        foreach (['large_cargo', 'small_cargo'] as $machineName) {
            $object = ObjectService::getShipObjectByMachineName($machineName);
            $one = new UnitCollection();
            $one->addUnit($object, 1);
            $capacity = $one->getTotalCargoCapacity($player);
            $have = $units->getTotalCargoCapacity($player);
            if ($have >= $need || $capacity <= 0) {
                break;
            }
            $count = min($home->getObjectAmount($machineName), (int)ceil(($need - $have) / $capacity));
            if ($count > 0) {
                $units->addUnit($object, $count);
            }
        }

        return $units->getAmount() > 0 && $units->getTotalCargoCapacity($player) >= $need ? $units : null;
    }

    /**
     * The cheapest fleet from the home body that wins every wave of the offer (losses carried from wave to wave).
     * Tries all warships, a few makeups and each warship type alone; for each it finds the smallest share that
     * wins and adds a safety margin. The cheapest is the one with the lowest expected losses plus fuel (MSU).
     * Null when no makeup wins. $losses gets the expected losses (MSU) of the chosen fleet.
     *
     * @param array<int, int> $offsets Seconds after Investigate at which the waves arrive.
     */
    private function combatFleet(AnomalyOffer $offer, PlanetService $home, PlayerService $player, float &$losses, array $offsets): UnitCollection|null
    {
        // Only ship types that reach the anomaly before the first wave (the fleet flies at its slowest ship).
        $firstWave = $offsets === [] ? 0 : (int)min($offsets);
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $player]);
        $mission = GameMissionFactory::getMissionById(OrionConstants::MISSION_ANOMALY_ENCOUNTER, []);
        $available = [];
        foreach ($home->getShipUnits()->units as $entry) {
            if ($entry->amount <= 0 || in_array($entry->unitObject->machine_name, self::NON_COMBAT_SHIPS, true)) {
                continue;
            }
            $one = new UnitCollection();
            $one->addUnit($entry->unitObject, 1);
            if ($fleetMissionService->calculateFleetMissionDuration($home, $offer->getCoordinate(), $one, $mission, self::SPEED) <= $firstWave) {
                $available[$entry->unitObject->machine_name] = $entry->amount;
            }
        }
        if ($available === []) {
            return null;
        }
        $fleets = $offer->wave_fleets ?? [];
        ksort($fleets);

        $best = null;
        $bestCost = INF;
        foreach ($this->smallestWinningFleets($this->combatMixes($available), $fleets, $player, $offer) as $found) {
            if ($found === null) {
                continue;
            }
            [$units, $lost] = $found;
            $fuel = (float)$fleetMissionService->calculateConsumption($home, $units, $offer->getCoordinate(), 0, self::SPEED);
            $cost = $lost + $fuel * 3;
            if ($cost < $bestCost) {
                $bestCost = $cost;
                $best = $units;
                $losses = $lost;
            }
        }

        return $best;
    }

    /**
     * The fleet makeups to try: all warships, the fixed makeups and each warship type alone, without repeats.
     *
     * @param array<string, int> $available Warships at home by machine name.
     * @return list<array<string, int>>
     */
    private function combatMixes(array $available): array
    {
        $mixes = [$available];
        foreach (self::COMBAT_MIXES as $types) {
            $mixes[] = array_intersect_key($available, array_flip($types));
        }
        foreach ($available as $machineName => $amount) {
            $mixes[] = [$machineName => $amount];
        }

        $unique = [];
        foreach ($mixes as $mix) {
            if ($mix === []) {
                continue;
            }
            $key = implode(',', array_keys($mix));
            $unique[$key] = $mix;
        }

        return array_values($unique);
    }

    /**
     * The smallest share of each fleet makeup that wins every wave, with a safety margin, and its expected losses
     * (MSU, the mean of two battles, less the debris they leave, which the run collects); null when even the whole
     * makeup loses. With a base fleet (ships already holding), the makeup is added to it and the losses are those
     * of both; an empty fleet when the base wins alone. The makeups' searches run side by side, so each step's battles
     * (one per makeup still searching) go out together, in parallel when an external simulator is set.
     *
     * Each search starts from a fleet worth about as much as the strongest wave, not from the whole stock (a
     * battle takes longer the more ships fight): it halves while that wins or doubles while it loses, narrows down
     * between the two in five steps, then checks the size plus the safety margin twice.
     *
     * @param list<array<string, int>> $mixes Ships by machine name, per makeup.
     * @param array<int, array{units: array<string, int>, weapon: int, shield: int, armor: int}> $fleets The offer's wave fleets.
     * @return array<int, array{0: UnitCollection, 1: float}|null> Per makeup, in order.
     */
    private function smallestWinningFleets(array $mixes, array $fleets, PlayerService $player, AnomalyOffer $offer, UnitCollection|null $base = null): array
    {
        $fleetAt = function (array $mix, float $share): UnitCollection {
            $units = new UnitCollection();
            foreach ($mix as $machineName => $amount) {
                $count = min($amount, (int)ceil($amount * $share));
                if ($count > 0) {
                    $units->addUnit(ObjectService::getShipObjectByMachineName($machineName), $count);
                }
            }

            return $units;
        };
        $lossOf = function (UnitCollection $all, UnitCollection $survivors): float {
            // The debris of the losses comes back (Reapers at the anomaly, recyclers afterwards).
            return self::unitsMsu($all) - self::unitsMsu($survivors) - self::debrisMsu($all, $survivors);
        };

        $results = array_fill(0, count($mixes), null);
        if ($base !== null) {
            $survivors = $this->fightMany([$base], $fleets, $player, $offer)[0];
            if ($survivors !== null) {
                // The base wins alone: nothing to add.
                return array_fill(0, count($mixes), [new UnitCollection(), $lossOf($base, $survivors)]);
            }
        }

        $waveMsu = 0.0;
        foreach ($fleets as $fleet) {
            $waveMsu = max($waveMsu, self::waveMsu($fleet['units']));
        }
        $states = [];
        foreach ($mixes as $index => $mix) {
            $mixMsu = self::unitsMsu($fleetAt($mix, 1.0));
            if ($mixMsu <= 0) {
                continue;
            }
            $start = min(1.0, max(1e-9, $waveMsu / $mixMsu));
            $states[$index] = ['phase' => 'start', 'start' => $start, 'low' => 0.0, 'high' => 1.0, 'step' => 0, 'share' => 0.0];
        }

        while ($states !== []) {
            // The share each makeup tests now: one battle chain each, two for the final check.
            $candidates = [];
            foreach ($states as $index => $state) {
                $share = match ($state['phase']) {
                    'start' => $state['start'],
                    'down' => $state['low'],
                    'up' => $state['high'],
                    'bisect' => ($state['low'] + $state['high']) / 2,
                    'verify' => min(1.0, $state['high'] * self::COMBAT_MARGIN),
                    default => 1.0,
                };
                $states[$index]['share'] = $share;
                $units = $fleetAt($mixes[$index], $share);
                $all = $this->union($base, $units);
                $repeats = in_array($state['phase'], ['verify', 'full'], true) ? 2 : 1;
                for ($r = 0; $r < $repeats; $r++) {
                    $candidates[] = ['index' => $index, 'units' => $units, 'all' => $all];
                }
            }
            $outcomes = $this->fightMany(array_column($candidates, 'all'), $fleets, $player, $offer);
            $wins = [];
            foreach ($candidates as $k => $candidate) {
                $survivors = $outcomes[$k];
                $wins[$candidate['index']][] = $survivors === null ? null : $lossOf($candidate['all'], $survivors);
            }

            foreach ($states as $index => $state) {
                $lost = $wins[$index];
                $won = !in_array(null, $lost, true);
                $share = $state['share'];
                switch ($state['phase']) {
                    case 'start':
                        if ($won) {
                            $states[$index] = ['phase' => 'down', 'high' => $share, 'low' => $share / 2, 'step' => 0] + $state;
                        } elseif ($share >= 1.0) {
                            unset($states[$index]);
                        } else {
                            $states[$index] = ['phase' => 'up', 'low' => $share, 'high' => min(1.0, $share * 2)] + $state;
                        }
                        break;
                    case 'down':
                        if ($won && $state['step'] < 30 && $share / 2 > 1e-9) {
                            $states[$index] = ['high' => $share, 'low' => $share / 2, 'step' => $state['step'] + 1] + $state;
                        } else {
                            $states[$index] = ['phase' => 'bisect', 'high' => $won ? $share : $state['high'], 'low' => $won ? 0.0 : $share, 'step' => 0] + $state;
                        }
                        break;
                    case 'up':
                        if ($won) {
                            $states[$index] = ['phase' => 'bisect', 'step' => 0] + $state;
                        } elseif ($share >= 1.0) {
                            unset($states[$index]);
                        } else {
                            $states[$index] = ['low' => $share, 'high' => min(1.0, $share * 2)] + $state;
                        }
                        break;
                    case 'bisect':
                        $next = $won ? ['high' => $share] : ['low' => $share];
                        $states[$index] = $next + ['phase' => $state['step'] + 1 >= 5 ? 'verify' : 'bisect', 'step' => $state['step'] + 1] + $state;
                        break;
                    default:
                        // 'verify' (the size plus the margin) or 'full' (every ship of the makeup), each fought twice.
                        if ($won) {
                            $results[$index] = [$fleetAt($mixes[$index], $share), (float)(array_sum($lost) / count($lost))];
                            unset($states[$index]);
                        } elseif ($state['phase'] === 'verify' && $share < 1.0) {
                            $states[$index] = ['phase' => 'full'] + $state;
                        } else {
                            unset($states[$index]);
                        }
                }
            }
        }

        return $results;
    }

    /**
     * The survivors of a fleet that fights the waves in turn, or null when a wave is not destroyed.
     *
     * @param array<int, array{units: array<string, int>, weapon: int, shield: int, armor: int}> $fleets
     */
    private function fight(UnitCollection $units, array $fleets, PlayerService $player, AnomalyOffer $offer): UnitCollection|null
    {
        return $this->fightMany([$units], $fleets, $player, $offer)[0];
    }

    /**
     * fight() for several fleets: wave by wave, the fleets still standing fight that wave together in one batch.
     *
     * @param list<UnitCollection> $fleetsToTest
     * @param array<int, array{units: array<string, int>, weapon: int, shield: int, armor: int}> $fleets
     * @return array<int, UnitCollection|null>
     */
    private function fightMany(array $fleetsToTest, array $fleets, PlayerService $player, AnomalyOffer $offer): array
    {
        $alive = $fleetsToTest;
        $results = array_fill(0, count($fleetsToTest), null);
        foreach ($fleets as $npcFleet) {
            if ($alive === []) {
                break;
            }
            $outcomes = $this->simulateWave($alive, $npcFleet, $player, $offer);
            foreach ($outcomes as $k => $survivors) {
                if ($survivors === null) {
                    unset($alive[$k]);
                } else {
                    $alive[$k] = $survivors;
                }
            }
        }
        foreach ($alive as $k => $survivors) {
            $results[$k] = $survivors;
        }

        return $results;
    }

    /**
     * One wave against each of the given fleets: the survivors, or null where the wave was not destroyed. With
     * --simulator the battles go to that simulator together (in parallel); a battle it does not answer, and
     * every battle without it, is fought here with the battle engine.
     *
     * @param array<int, UnitCollection> $holders
     * @param array{units: array<string, int>, weapon: int, shield: int, armor: int} $npcFleet
     * @return array<int, UnitCollection|null>
     */
    private function simulateWave(array $holders, array $npcFleet, PlayerService $player, AnomalyOffer $offer): array
    {
        $results = [];
        if ($this->simulatorUrl !== '') {
            $results = $this->timed('pre-simulations on the external simulator', fn () => $this->simulateRemote($holders, $npcFleet, $player));
            $this->remoteBattles += count($results);
        }
        $localStart = hrtime(true);
        $battle = resolve(AnomalyBattleService::class);
        foreach ($holders as $k => $units) {
            if (array_key_exists($k, $results)) {
                continue;
            }
            $result = $battle->simulate($player, $offer->getCoordinate(), $npcFleet, $units);
            $results[$k] = $result->attackerUnitsResult->getAmount() > 0 ? null : clone $result->defenderUnitsResult;
            $this->localBattles++;
        }
        $this->timers['pre-simulations here'] = ($this->timers['pre-simulations here'] ?? 0) + (hrtime(true) - $localStart) / 1e9;

        return $results;
    }

    /**
     * Battles on the external simulator, all requests at once: it takes the battle engine's input (each side's
     * units with their attack, shield, hull and rapid fire) and answers each side's surviving units. Only the
     * battles it answered are returned.
     *
     * @param array<int, UnitCollection> $holders
     * @param array{units: array<string, int>, weapon: int, shield: int, armor: int} $npcFleet
     * @return array<int, UnitCollection|null>
     */
    private function simulateRemote(array $holders, array $npcFleet, PlayerService $player): array
    {
        $npc = new NPCPlayerService('anomaly', (int)$npcFleet['weapon'], (int)$npcFleet['shield'], (int)$npcFleet['armor']);
        $npcUnits = new UnitCollection();
        foreach ($npcFleet['units'] as $machineName => $amount) {
            if ($amount > 0) {
                $npcUnits->addUnit(ObjectService::getUnitObjectByMachineName($machineName), (int)$amount);
            }
        }
        // Owner ids are unsigned in the battle engine's input (the engine maps negative ones to 0, too).
        $attacker = ['fleet_mission_id' => 0, 'owner_id' => max(0, OrionConstants::WAVE_NPC_PLAYER_ID), 'units' => (object)$this->battleUnits($npc, 'npc:' . $npcFleet['weapon'] . ':' . $npcFleet['shield'] . ':' . $npcFleet['armor'], $npcUnits)];

        $multi = curl_multi_init();
        $handles = [];
        foreach ($holders as $k => $units) {
            $body = (string)json_encode([
                'attacker_fleets' => [$attacker],
                'defender_fleets' => [['fleet_mission_id' => 1, 'owner_id' => $player->getId(), 'units' => (object)$this->battleUnits($player, 'player', $units)]],
            ]);
            $handle = curl_init($this->simulatorUrl);
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 120,
            ]);
            curl_multi_add_handle($multi, $handle);
            $handles[$k] = $handle;
        }
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running > 0) {
                curl_multi_select($multi, 1.0);
            }
        } while ($running > 0 && $status === CURLM_OK);

        $results = [];
        foreach ($handles as $k => $handle) {
            $answer = json_decode((string)curl_multi_getcontent($handle), true);
            $code = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            curl_multi_remove_handle($multi, $handle);
            if ($code !== 200 || !is_array($answer) || !isset($answer['attackers'], $answer['defenders'])) {
                $this->remoteFailures++;
                continue;
            }
            if (array_sum(array_map('intval', (array)($answer['attackers'][0] ?? []))) > 0) {
                $results[$k] = null;
                continue;
            }
            $survivors = new UnitCollection();
            foreach ((array)($answer['defenders'][0] ?? []) as $unitId => $amount) {
                if ((int)$amount > 0) {
                    $survivors->addUnit(ObjectService::getUnitObjectById((int)$unitId), (int)$amount);
                }
            }
            $results[$k] = $survivors;
        }
        curl_multi_close($multi);

        return $results;
    }

    /**
     * The battle engine's input for one side's units: per unit type its amount, attack, shield, hull (structural
     * integrity ÷ 10) and rapid fire, as the battle engine computes them for that player.
     *
     * @return array<int, array<string, mixed>>
     */
    private function battleUnits(PlayerService $owner, string $cacheKey, UnitCollection $units): array
    {
        $out = [];
        foreach ($units->units as $entry) {
            $object = $entry->unitObject;
            $key = $cacheKey . ':' . $object->id;
            if (!isset($this->unitStats[$key])) {
                $rapidfire = [];
                foreach ($object->rapidfire as $rapidfireObject) {
                    $rapidfire[(string)ObjectService::getUnitObjectByMachineName($rapidfireObject->object_machine_name)->id] = $rapidfireObject->amount;
                }
                $this->unitStats[$key] = [
                    'shield_points' => $object->properties->shield->calculate($owner)->totalValue,
                    'attack_power' => $object->properties->attack->calculate($owner)->totalValue,
                    'hull_plating' => floor($object->properties->structural_integrity->calculate($owner)->totalValue / 10),
                    'rapidfire' => (object)$rapidfire,
                ];
            }
            $out[$object->id] = ['unit_id' => $object->id, 'amount' => $entry->amount] + $this->unitStats[$key];
        }

        return $out;
    }

    private function union(UnitCollection|null $a, UnitCollection $b): UnitCollection
    {
        $units = new UnitCollection();
        foreach (array_filter([$a, $b]) as $collection) {
            foreach ($collection->units as $entry) {
                $units->addUnit($entry->unitObject, $entry->amount);
            }
        }

        return $units;
    }

    /**
     * Warships at the home body that reach the anomaly within $seconds, less those already taken.
     *
     * @param array<string, int> $taken
     * @return array<string, int>
     */
    private function warshipsWithin(AnomalyOffer $offer, PlanetService $home, PlayerService $player, int $seconds, array $taken): array
    {
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $player]);
        $mission = GameMissionFactory::getMissionById(OrionConstants::MISSION_ANOMALY_ENCOUNTER, []);
        $available = [];
        foreach ($home->getShipUnits()->units as $entry) {
            $machineName = $entry->unitObject->machine_name;
            $left = $entry->amount - ($taken[$machineName] ?? 0);
            if ($left <= 0 || in_array($machineName, self::NON_COMBAT_SHIPS, true)) {
                continue;
            }
            $one = new UnitCollection();
            $one->addUnit($entry->unitObject, 1);
            if ($fleetMissionService->calculateFleetMissionDuration($home, $offer->getCoordinate(), $one, $mission, self::SPEED) <= $seconds) {
                $available[$machineName] = $left;
            }
        }

        return $available;
    }

    /**
     * The cheapest makeup (losses net of debris, plus fuel × 3) that wins the given waves, optionally on top of a
     * base fleet already holding. Fuel is that of the added fleet, holding $holdingHours.
     *
     * @param array<string, int> $available
     * @param array<int, array{units: array<string, int>, weapon: int, shield: int, armor: int}> $fleets
     * @return array{units: UnitCollection, lost: float, fuel: int}|null
     */
    private function cheapestFleet(array $available, array $fleets, AnomalyOffer $offer, PlanetService $home, PlayerService $player, int $holdingHours, UnitCollection|null $base = null): array|null
    {
        if ($available === [] && $base === null) {
            return null;
        }
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $player]);
        $best = null;
        $bestCost = INF;
        foreach ($this->smallestWinningFleets($available === [] ? [[]] : $this->combatMixes($available), $fleets, $player, $offer, $base) as $found) {
            if ($found === null) {
                continue;
            }
            [$units, $lost] = $found;
            $fuel = $units->getAmount() > 0 ? (int)$fleetMissionService->calculateConsumption($home, $units, $offer->getCoordinate(), $holdingHours, self::SPEED) : 0;
            $cost = $lost + $fuel * 3;
            if ($cost < $bestCost) {
                $bestCost = $cost;
                $best = ['units' => $units, 'lost' => $lost, 'fuel' => $fuel];
            }
        }

        return $best;
    }

    /**
     * Price three ways to fight a combat offer, in MSU (losses net of debris, plus fuel × 3); null where one
     * cannot win:
     * - single: one fleet holds through every wave (what the run sends);
     * - swap: a fresh fleet for each wave, timed to arrive after the wave before, recalled after its wave; ships
     *   of earlier waves are not used again (they are still flying);
     * - reinforce: a fleet for the waves before the hardest one (by the swap costs), then a second fleet added
     *   to its survivors for the rest.
     *
     * @return array{single: float|null, swap: float|null, reinforce: float|null, waves: list<string>}
     */
    private function priceStrategies(AnomalyOffer $offer, PlanetService $home, PlayerService $player): array
    {
        $offsets = $offer->wave_offsets;
        ksort($offsets);
        $fleets = $offer->wave_fleets ?? [];
        ksort($fleets);
        $last = (int)max([0, ...$offsets]);
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $player]);
        $mission = GameMissionFactory::getMissionById(OrionConstants::MISSION_ANOMALY_ENCOUNTER, []);
        // Anomaly fleets hold until the last wave (or a recall); the hold costs no fuel.
        $hoursFrom = fn (int $from): int => 0;

        $waves = [];
        foreach ($fleets as $fleet) {
            $waves[] = implode('+', array_map(fn (string $name): string => self::SHORT[$name] ?? $name, array_keys($fleet['units'])));
        }

        // Single fleet.
        $lost = 0.0;
        $single = null;
        $units = $this->combatFleet($offer, $home, $player, $lost, $offsets);
        if ($units !== null) {
            $fuel = (int)$fleetMissionService->calculateConsumption($home, $units, $offer->getCoordinate(), 0, self::SPEED);
            $single = $lost + $fuel * 3;
        }

        // A fresh fleet per wave.
        $swap = 0.0;
        $taken = [];
        $perWave = [];
        foreach ($fleets as $wave => $fleet) {
            $offset = (int)($offsets[$wave] ?? 0);
            $found = $this->cheapestFleet($this->warshipsWithin($offer, $home, $player, $offset, $taken), [$wave => $fleet], $offer, $home, $player, 1);
            if ($found === null) {
                $swap = null;
                break;
            }
            $perWave[$wave] = $found['lost'] + $found['fuel'] * 3;
            $swap += $perWave[$wave];
            foreach ($found['units']->units as $entry) {
                $taken[$entry->unitObject->machine_name] = ($taken[$entry->unitObject->machine_name] ?? 0) + $entry->amount;
            }
        }

        // Reinforce before the hardest wave.
        $reinforce = null;
        if ($perWave !== []) {
            $hardest = (int)array_search(max($perWave), $perWave, true);
            $before = array_filter($fleets, fn (int $wave): bool => $wave < $hardest, ARRAY_FILTER_USE_KEY);
            $after = array_filter($fleets, fn (int $wave): bool => $wave >= $hardest, ARRAY_FILTER_USE_KEY);
            if ($before !== []) {
                $first = (int)min(array_keys($before));
                $base = $this->cheapestFleet($this->warshipsWithin($offer, $home, $player, (int)$offsets[$first], []), $before, $offer, $home, $player, $hoursFrom(0));
                if ($base !== null) {
                    $survivors = $this->fight($base['units'], $before, $player, $offer);
                    $taken = [];
                    foreach ($base['units']->units as $entry) {
                        $taken[$entry->unitObject->machine_name] = $entry->amount;
                    }
                    $added = $survivors === null ? null : $this->cheapestFleet(
                        $this->warshipsWithin($offer, $home, $player, (int)$offsets[$hardest], $taken),
                        $after,
                        $offer,
                        $home,
                        $player,
                        $hoursFrom((int)$offsets[$hardest]),
                        $survivors
                    );
                    if ($added !== null) {
                        $reinforce = $base['lost'] + $base['fuel'] * 3 + $added['lost'] + $added['fuel'] * 3;
                    }
                }
            }
        }

        return ['single' => $single, 'swap' => $swap, 'reinforce' => $reinforce, 'waves' => $waves];
    }

    /**
     * Scan and price the three ways to fight the combat offers found, until $count are priced; changes nothing.
     */
    private function compare(int $count, int $range): void
    {
        $scanner = resolve(AnomalyScannerService::class);
        $highest = $scanner->getHighestLevel($this->userId);
        $factorAbove = (float)$this->option('factor-above');
        $rows = [];
        $wins = ['single' => 0, 'swap' => 0, 'reinforce' => 0];
        $sums = ['single' => 0.0, 'swap' => 0.0, 'reinforce' => 0.0];
        $both = 0;
        for ($scan = 0; $scan < 200 && count($rows) < $count; $scan++) {
            $base = $this->pickBase();
            if ($base === null) {
                break;
            }
            $scanner->scan($this->player(), $this->planet($base), $highest, $range);
            $this->forgetCaches();
            foreach (AnomalyOffer::where('user_id', $this->userId)->get() as $offer) {
                if (count($rows) >= $count || !OrionConstants::OFFER_TYPES[$offer->type]['combat'] || $scanner->getTypeFactor($offer->type) <= $factorAbove || $offer->planet_id === null) {
                    continue;
                }
                $price = $this->priceStrategies($offer, $this->planet($offer->planet_id), $this->player());
                $options = array_filter(['single' => $price['single'], 'swap' => $price['swap'], 'reinforce' => $price['reinforce']], fn ($cost): bool => $cost !== null);
                $best = $options === [] ? '-' : (string)array_search(min($options), $options, true);
                if (isset($wins[$best])) {
                    $wins[$best]++;
                }
                if ($price['single'] !== null && $price['swap'] !== null && $price['reinforce'] !== null) {
                    $both++;
                    foreach ($sums as $key => $sum) {
                        $sums[$key] = $sum + (float)$price[$key];
                    }
                }
                $rows[] = [
                    $offer->getTypeName() . ' L' . $offer->level . ($offer->pvp ? ' PvP' : ' PvE'),
                    $offer->waves,
                    implode(' | ', $price['waves']),
                    $price['single'] === null ? 'loses' : number_format($price['single'] / 1e6, 1) . 'M',
                    $price['swap'] === null ? 'loses' : number_format($price['swap'] / 1e6, 1) . 'M',
                    $price['reinforce'] === null ? '-' : number_format($price['reinforce'] / 1e6, 1) . 'M',
                    $best,
                ];
                $this->line(implode('  ', array_map('strval', $rows[count($rows) - 1])));
            }
        }

        $this->newLine();
        $this->table(['Offer', 'Waves', 'Wave fleets', 'One fleet', 'Fleet per wave', 'Reinforce', 'Cheapest'], $rows);
        $this->line(sprintf('Cheapest: one fleet %d, fleet per wave %d, reinforce %d (of %d offers).', $wins['single'], $wins['swap'], $wins['reinforce'], count($rows)));
        if ($both > 0) {
            $this->line(sprintf(
                'Where all three win (%d offers), total cost: one fleet %sM, fleet per wave %sM, reinforce %sM (MSU: losses net of debris, plus fuel × 3).',
                $both,
                number_format($sums['single'] / 1e6, 1),
                number_format($sums['swap'] / 1e6, 1),
                number_format($sums['reinforce'] / 1e6, 1)
            ));
        }
    }

    /**
     * Investigate the offer from the home body and send its fleet.
     *
     * @param array{offer: AnomalyOffer, units: UnitCollection, holding_hours: int, value: float, claims: int} $choice
     */
    private function startMission(array $choice): void
    {
        $offer = $choice['offer'];
        $player = $this->player();
        $home = $this->planet((int)$offer->planet_id);
        $anomaly = resolve(AnomalyService::class)->investigate($player, $offer->id, $home);

        $mission = resolve(FleetMissionService::class, ['player' => $player])->createNewFromPlanet(
            $home,
            $anomaly->getCoordinate(),
            PlanetType::DeepSpace,
            OrionConstants::MISSION_ANOMALY_ENCOUNTER,
            $choice['units'],
            new Resources(0, 0, 0, 0),
            self::SPEED,
            $choice['holding_hours']
        );
        $this->runMissions[$mission->id] = true;
        $this->fuel += (int)$mission->deuterium_consumption;
        $key = $anomaly->getCoordinate()->asString();
        if (!isset($this->debrisBefore[$key])) {
            $this->debrisBefore[$key] = self::msu($this->debrisAt($anomaly->getCoordinate()));
        }
        foreach ($choice['units']->units as $entry) {
            $this->sentShips[$entry->unitObject->machine_name] = ($this->sentShips[$entry->unitObject->machine_name] ?? 0) + $entry->amount;
        }

        $this->missionAnomaly[$mission->id] = $anomaly->id;
        $this->ledger[$anomaly->id] = ['claims' => 0, 'resources' => 0.0, 'ships' => 0.0, 'losses' => self::unitsMsu($choice['units']), 'fuel' => (int)$mission->deuterium_consumption, 'debris' => 0.0];
        $this->runAnomalies[$anomaly->id] = [
            'type' => $anomaly->getTypeName(),
            'pvp' => (bool)$anomaly->pvp,
            'level' => $anomaly->level,
            'waves' => $anomaly->waves,
            'paid' => 0,
            'mission_id' => $mission->id,
        ];
        $this->line(sprintf(
            '%s  start %s L%d %s, %d waves, %s ships (%s) from %s [%s], %.2f MSU per Lithium expected',
            Date::now()->format('Y-m-d H:i'),
            $anomaly->getTypeName(),
            $anomaly->level,
            $anomaly->pvp ? 'PvP' : 'PvE',
            $anomaly->waves,
            number_format($choice['units']->getAmount()),
            implode(', ', array_map(fn ($entry): string => number_format($entry->amount) . ' ' . $entry->unitObject->title, $choice['units']->units)),
            $home->getPlanetName(),
            $home->getPlanetCoordinates()->asString(),
            $choice['value']
        ));
    }

    /**
     * Process the run's fleet missions that are due (arrivals, returns, deliveries), soonest first.
     */
    private function processDueMissions(): void
    {
        $now = (int)Date::now()->timestamp;
        for ($round = 0; $round < 5; $round++) {
            $runMissionIds = array_keys($this->runMissions);
            if ($runMissionIds === []) {
                return;
            }
            $due = FleetMission::where(function ($query) use ($runMissionIds) {
                $query->whereIn('id', $runMissionIds)->orWhereIn('parent_id', $runMissionIds);
            })->where('processed', 0)->where('time_arrival', '<=', $now)->orderBy('time_arrival')->get();
            if ($due->isEmpty()) {
                return;
            }

            $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->player()]);
            foreach ($due as $mission) {
                $this->runMissions[$mission->id] = true;
                $fleetMissionService->updateMission($mission);
                $mission->refresh();
                if (!$mission->processed) {
                    continue;
                }
                if ($mission->mission_type === OrionConstants::MISSION_ANOMALY_REWARD_DELIVERY) {
                    $delivered = new Resources((float)$mission->metal, (float)$mission->crystal, (float)$mission->deuterium, 0);
                    $this->rewardResources->add($delivered);
                    $shipsValue = 0.0;
                    foreach ($mission->anomaly_reward_ships ?? [] as $machineName => $amount) {
                        $this->rewardShips[$machineName] = ($this->rewardShips[$machineName] ?? 0) + (int)$amount;
                        $shipsValue += (int)$amount * self::msu(ObjectService::getUnitObjectByMachineName($machineName)->price->resources);
                    }
                    if (isset($this->ledger[(int)$mission->anomaly_id])) {
                        $this->ledger[(int)$mission->anomaly_id]['resources'] += self::msu($delivered);
                        $this->ledger[(int)$mission->anomaly_id]['ships'] += $shipsValue;
                    }
                } elseif ($mission->parent_id !== null) {
                    // The run's fleets leave with no cargo: a return brings back only debris (Reapers at the
                    // anomaly, or recyclers), or deuterium if fuel were ever given back.
                    $cargo = new Resources((float)$mission->metal, (float)$mission->crystal, (float)$mission->deuterium, 0);
                    if (isset($this->recycleMissions[$mission->parent_id])) {
                        $this->recycled->add($cargo);
                    } elseif ($mission->mission_type === OrionConstants::MISSION_ANOMALY_ENCOUNTER) {
                        $this->reaperHarvest->add($cargo);
                    } else {
                        $this->fuelBack += (int)$mission->deuterium;
                    }
                    $returned = $fleetMissionService->getFleetUnits($mission);
                    foreach ($returned->units as $entry) {
                        $this->returnedShips[$entry->unitObject->machine_name] = ($this->returnedShips[$entry->unitObject->machine_name] ?? 0) + $entry->amount;
                    }
                    $anomalyId = $this->missionAnomaly[(int)$mission->parent_id] ?? null;
                    if ($anomalyId !== null && isset($this->ledger[$anomalyId])) {
                        $this->ledger[$anomalyId]['debris'] += self::msu($cargo);
                        if (!isset($this->recycleMissions[$mission->parent_id])) {
                            $this->ledger[$anomalyId]['losses'] -= self::unitsMsu($returned);
                        }
                    }
                }
            }
            $this->forgetCaches();
        }
    }

    /**
     * Claim every paid wave on its own as soon as it is paid.
     */
    private function claimPaidWaves(): void
    {
        $rewardService = resolve(AnomalyRewardService::class);
        foreach (array_keys($this->runAnomalies) as $id) {
            $anomaly = Anomaly::find($id);
            if ($anomaly === null || !$anomaly->isActive((int)Date::now()->timestamp)) {
                continue;
            }
            $cost = $anomaly->getClaimCostPerWave();
            foreach ($rewardService->getCollectableWaves($anomaly) as $wave) {
                if ($cost > $this->budgetLeft()) {
                    $this->skips[] = 'Wave ' . $wave->wave . ' of ' . $anomaly->getTypeName() . ' L' . $anomaly->level . ' not claimed: Lithium short.';
                    break;
                }
                $transport = $rewardService->collect($this->player(), $id, 1);
                $this->spentClaims += $cost;
                $this->runAnomalies[$id]['paid']++;
                $this->ledger[$id]['claims'] += $cost;
                $this->runMissions[$transport->id] = true;
                $this->forgetCaches();
            }
        }
    }

    /**
     * Remove the run's anomalies whose waves are over, rewards claimed and fleets back, so their slot frees.
     */
    private function removeFinished(): void
    {
        $now = (int)Date::now()->timestamp;
        foreach (array_keys($this->runAnomalies) as $id) {
            $anomaly = Anomaly::find($id);
            if ($anomaly === null || $anomaly->removed_at !== null || !$anomaly->isActive($now)) {
                continue;
            }
            $open = AnomalyWave::where('anomaly_id', $id)->where('processed', false)->exists();
            $collectable = resolve(AnomalyRewardService::class)->getCollectableWaves($anomaly)->isNotEmpty();
            $holding = FleetMission::where('anomaly_id', $id)->where('mission_type', OrionConstants::MISSION_ANOMALY_ENCOUNTER)
                ->whereNull('parent_id')->where('processed', 0)->exists();
            if (!$open && !$collectable && !$holding) {
                resolve(AnomalyService::class)->remove($this->player(), $id);
            }
        }
    }

    /**
     * Send recyclers to the debris at each anomaly of the run whose waves are all fought, from the body with the
     * most recyclers, as many as the field needs; again while debris is left and none are on the way. A field
     * whose debris is worth less than the flight's fuel is left.
     */
    private function sendRecyclers(): void
    {
        $player = $this->player();
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $player]);
        $recycler = ObjectService::getShipObjectByMachineName('recycler');
        $capacity = (int)$recycler->properties->capacity->calculate($player)->totalValue;
        $done = [];

        foreach (array_keys($this->runAnomalies) as $id) {
            $anomaly = Anomaly::find($id);
            if ($anomaly === null || AnomalyWave::where('anomaly_id', $id)->where('processed', false)->exists()) {
                continue;
            }
            $coordinate = $anomaly->getCoordinate();
            $key = $coordinate->asString();
            if (isset($done[$key])) {
                continue;
            }
            $done[$key] = true;
            $debris = $this->debrisAt($coordinate);
            if ($debris->sum() <= 0 || $capacity <= 0) {
                continue;
            }
            $onTheWay = FleetMission::whereIn('id', array_keys($this->recycleMissions) ?: [0])->where('processed', 0)
                ->where('galaxy_to', $coordinate->galaxy)->where('system_to', $coordinate->system)->where('position_to', $coordinate->position)->exists();
            if ($onTheWay) {
                continue;
            }

            $home = null;
            foreach ($player->planets->all() as $planet) {
                if ($planet->getObjectAmount('recycler') > 0 && ($home === null || $planet->getObjectAmount('recycler') > $home->getObjectAmount('recycler'))) {
                    $home = $planet;
                }
            }
            if ($home === null) {
                $this->skips[] = 'Debris left: no recyclers at home.';
                continue;
            }
            $count = min($home->getObjectAmount('recycler'), (int)ceil($debris->sum() / $capacity));
            $units = new UnitCollection();
            $units->addUnit($recycler, $count);
            $fuel = (int)$fleetMissionService->calculateConsumption($home, $units, $coordinate, 0, self::SPEED);
            $collectable = min((float)$debris->sum(), (float)$count * $capacity) / max(1, $debris->sum()) * self::msu($debris);
            if ($collectable <= $fuel * 3 || $fuel > $home->getResources()->deuterium->get()) {
                $this->skips[] = 'Debris left: not worth the recyclers\' fuel, or not enough deuterium.';
                continue;
            }

            $sent = $fleetMissionService->createNewFromPlanet($home, $coordinate, PlanetType::DebrisField, 8, $units, new Resources(0, 0, 0, 0), self::SPEED);
            $this->runMissions[$sent->id] = true;
            $this->recycleMissions[$sent->id] = true;
            $this->missionAnomaly[$sent->id] = $id;
            $this->ledger[$id]['fuel'] += (int)$sent->deuterium_consumption;
            $this->fuel += (int)$sent->deuterium_consumption;
            $this->recyclerFuel += (int)$sent->deuterium_consumption;
            $this->recyclerFlights++;
            $this->sentShips['recycler'] = ($this->sentShips['recycler'] ?? 0) + $count;
            $this->forgetCaches();
        }
    }

    /**
     * The debris field at a position (nothing when there is none).
     */
    private function debrisAt(Coordinate $coordinate): Resources
    {
        $field = DebrisField::where('galaxy', $coordinate->galaxy)->where('system', $coordinate->system)->where('planet', $coordinate->position)->first();
        if ($field === null) {
            return new Resources(0, 0, 0, 0);
        }

        return new Resources((float)$field->metal, (float)$field->crystal, (float)$field->deuterium, 0);
    }

    /**
     * Debris (MSU) the universe's settings make of the lost part of a fleet.
     */
    private static function debrisMsu(UnitCollection $sent, UnitCollection $survivors): float
    {
        $settings = resolve(SettingsService::class);
        $percentage = $settings->debrisFieldFromShips() / 100;
        $deuteriumOn = $settings->debrisFieldDeuteriumOn();
        $value = 0.0;
        foreach ($sent->units as $entry) {
            $lost = $entry->amount - $survivors->getAmountByMachineName($entry->unitObject->machine_name);
            if ($lost <= 0) {
                continue;
            }
            $price = $entry->unitObject->price->resources;
            $value += $lost * $percentage * ($price->metal->get() + 1.5 * $price->crystal->get() + ($deuteriumOn ? 3 * $price->deuterium->get() : 0));
        }

        return $value;
    }

    /**
     * Lithium not yet spent.
     */
    private function budgetLeft(): int
    {
        return $this->budgetStart - $this->spentScans - $this->spentClaims;
    }

    /**
     * Lithium left after reserving the claims the running missions may still need.
     */
    private function available(): int
    {
        $reserve = 0;
        foreach (array_keys($this->runAnomalies) as $id) {
            $anomaly = Anomaly::find($id);
            if ($anomaly === null || $anomaly->removed_at !== null) {
                continue;
            }
            $open = AnomalyWave::where('anomaly_id', $id)->where(function ($query) {
                $query->where('processed', false)->orWhere(function ($query) {
                    $query->where('paid', true)->where('collected', false);
                });
            })->count();
            $reserve += $anomaly->getClaimCostPerWave() * $open;
        }

        return $this->budgetLeft() - $reserve;
    }

    private function activeSlots(): int
    {
        return resolve(AnomalyService::class)->getActiveAnomalies($this->userId)->count();
    }

    private function slotsMax(): int
    {
        return resolve(AnomalyScannerService::class)->getMissionSlotsMax(User::findOrFail($this->userId));
    }

    /**
     * Value (MSU) of the ships a full collection of the waves brings for this player.
     *
     * @param array<int, array{units: array<string, int>}> $waveFleets
     */
    private function shipRewardValue(array $waveFleets, float $shipShare): float
    {
        return resolve(AnomalyScannerService::class)->getShipRewardMsu($this->userId, $waveFleets, $shipShare);
    }

    /**
     * The body with the most valuable fleet.
     */
    private function mainFleetBody(): PlanetService
    {
        $best = null;
        $bestValue = -1.0;
        foreach ($this->player()->planets->all() as $planet) {
            $value = self::unitsMsu($planet->getShipUnits());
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

    /**
     * The body to scan from: the one best able to fly a mission (cargo capacity plus warship value, in MSU-like
     * units), among those with enough deuterium; null when none can.
     */
    private function pickBase(): int|null
    {
        $player = $this->player();
        $minDeuterium = (int)$this->option('min-deuterium');
        $best = null;
        $bestScore = 0.0;
        foreach ($player->planets->all() as $planet) {
            if ($planet->getResources()->deuterium->get() < $minDeuterium) {
                continue;
            }
            $ships = $planet->getShipUnits();
            $warships = new UnitCollection();
            foreach ($ships->units as $entry) {
                if (!in_array($entry->unitObject->machine_name, self::NON_COMBAT_SHIPS, true)) {
                    $warships->addUnit($entry->unitObject, $entry->amount);
                }
            }
            $score = $ships->getTotalCargoCapacity($player) + self::unitsMsu($warships);
            if ($score > $bestScore) {
                $best = $planet->getPlanetId();
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * Lithium, and per resource and ship type the sums over all bodies.
     *
     * @return array{lithium: int, resources: array<string, float>, ships: array<string, int>}
     */
    private function snapshot(): array
    {
        $resources = ['metal' => 0.0, 'crystal' => 0.0, 'deuterium' => 0.0];
        $ships = [];
        $machineNames = array_map(fn ($ship) => $ship->machine_name, ObjectService::getShipObjects());
        foreach (Planet::where('user_id', $this->userId)->get() as $planet) {
            foreach ($resources as $resource => $sum) {
                $resources[$resource] = $sum + (float)$planet->{$resource};
            }
            foreach ($machineNames as $machineName) {
                $ships[$machineName] = ($ships[$machineName] ?? 0) + (int)$planet->{$machineName};
            }
        }

        return ['lithium' => (int)User::where('id', $this->userId)->value('lithium'), 'resources' => $resources, 'ships' => $ships];
    }

    /**
     * Lithium only paid scans and claims; ships changed only by losses and reward ships; resources only by rewards
     * and fuel; and nothing of the run is dated after now.
     *
     * @param array{lithium: int, resources: array<string, float>, ships: array<string, int>} $before
     * @param array{lithium: int, resources: array<string, float>, ships: array<string, int>} $after
     * @return array<string>
     */
    private function checkInvariants(array $before, array $after): array
    {
        $problems = [];
        if ($after['lithium'] !== $before['lithium'] - $this->spentScans - $this->spentClaims) {
            $problems[] = sprintf('Lithium %d, expected %d.', $after['lithium'], $before['lithium'] - $this->spentScans - $this->spentClaims);
        }
        foreach ($after['ships'] as $machineName => $amount) {
            $expected = $before['ships'][$machineName] - ($this->sentShips[$machineName] ?? 0)
                + ($this->returnedShips[$machineName] ?? 0) + ($this->rewardShips[$machineName] ?? 0);
            if ($amount !== $expected) {
                $problems[] = sprintf('%s: %d, expected %d.', $machineName, $amount, $expected);
            }
        }
        $expected = [
            'metal' => $before['resources']['metal'] + $this->rewardResources->metal->get() + $this->reaperHarvest->metal->get() + $this->recycled->metal->get(),
            'crystal' => $before['resources']['crystal'] + $this->rewardResources->crystal->get() + $this->reaperHarvest->crystal->get() + $this->recycled->crystal->get(),
            'deuterium' => $before['resources']['deuterium'] + $this->rewardResources->deuterium->get() + $this->reaperHarvest->deuterium->get() + $this->recycled->deuterium->get() - $this->fuel + $this->fuelBack,
        ];
        foreach ($expected as $resource => $amount) {
            if (abs($after['resources'][$resource] - $amount) > 1) {
                $problems[] = sprintf('%s: %s, expected %s.', $resource, number_format($after['resources'][$resource]), number_format($amount));
            }
        }
        $runMissionIds = array_keys($this->runMissions);
        if ($runMissionIds !== [] && FleetMission::whereIn('id', $runMissionIds)->where('processed', 0)->exists()) {
            $problems[] = 'A fleet of the run is still under way.';
        }
        $now = (int)Date::now()->timestamp;
        $runAnomalyIds = array_keys($this->runAnomalies);
        if ($runAnomalyIds !== [] && Anomaly::whereIn('id', $runAnomalyIds)->where('last_wave_at', '>', $now)->exists()) {
            $problems[] = 'An anomaly of the run is dated after now.';
        }

        return $problems;
    }

    /**
     * Shift everything the run wrote back by $shift seconds, so it seems to have happened just before now.
     *
     * @param array<string, int> $maxIds Highest ids before the run.
     */
    private function rebase(int $shift, array $maxIds, int $now): void
    {
        if ($shift <= 0) {
            return;
        }
        $anomalyIds = DB::table('anomalies')->where('user_id', $this->userId)->where('id', '>', $maxIds['anomalies'])->pluck('id');
        DB::table('anomalies')->whereIn('id', $anomalyIds)->update([
            'started_at' => DB::raw('started_at - ' . $shift),
            'last_wave_at' => DB::raw('last_wave_at - ' . $shift),
            'expires_at' => DB::raw('expires_at - ' . $shift),
            'removed_at' => DB::raw('CASE WHEN removed_at IS NULL THEN NULL ELSE removed_at - ' . $shift . ' END'),
        ]);
        DB::table('anomaly_waves')->whereIn('anomaly_id', $anomalyIds)->update(['arrives_at' => DB::raw('arrives_at - ' . $shift)]);
        DB::table('fleet_missions')->where('user_id', $this->userId)->where('id', '>', $maxIds['fleet_missions'])->update([
            'time_departure' => DB::raw('time_departure - ' . $shift),
            'time_arrival' => DB::raw('time_arrival - ' . $shift),
        ]);

        $nowDate = Date::createFromTimestamp($now)->format('Y-m-d H:i:s');
        $byId = ['messages' => 'messages', 'battle_reports' => 'battle_reports', 'fleet_missions' => 'fleet_missions', 'anomalies' => 'anomalies'];
        foreach ($byId as $table => $key) {
            DB::table($table)->where('id', '>', $maxIds[$key])->where('created_at', '>', $nowDate)->update([
                'created_at' => DB::raw('DATE_SUB(created_at, INTERVAL ' . $shift . ' SECOND)'),
                'updated_at' => DB::raw('DATE_SUB(updated_at, INTERVAL ' . $shift . ' SECOND)'),
            ]);
        }
        foreach (['anomaly_waves', 'anomaly_offers', 'debris_fields', 'planets', 'users'] as $table) {
            DB::table($table)->where('updated_at', '>', $nowDate)->update([
                'created_at' => DB::raw('LEAST(created_at, ' . DB::getPdo()->quote($nowDate) . ')'),
                'updated_at' => $nowDate,
            ]);
        }
    }

    /**
     * @param array{lithium: int, resources: array<string, float>, ships: array<string, int>} $before
     * @param array{lithium: int, resources: array<string, float>, ships: array<string, int>} $after
     */
    private function report(int $elapsed, array $before, array $after): void
    {
        $this->newLine();
        $this->info('Orion fast-forward report');

        $byType = [];
        foreach ($this->runAnomalies as $run) {
            $key = $run['type'] . ' ' . ($run['pvp'] ? 'PvP' : 'PvE');
            $byType[$key] ??= ['missions' => 0, 'waves' => 0, 'paid' => 0];
            $byType[$key]['missions']++;
            $byType[$key]['waves'] += $run['waves'];
            $byType[$key]['paid'] += $run['paid'];
        }
        ksort($byType);
        $rows = [];
        foreach ($byType as $key => $row) {
            $rows[] = [$key, $row['missions'], $row['paid'] . ' / ' . $row['waves']];
        }
        $pvp = count(array_filter($this->runAnomalies, fn (array $run): bool => $run['pvp']));
        $this->table(['Mission type', 'Missions', 'Waves claimed / waves'], $rows);
        $this->line(sprintf('Missions: %d (%d PvP, %d PvE); scans: %d.', count($this->runAnomalies), $pvp, count($this->runAnomalies) - $pvp, $this->scans));

        $spent = $this->spentScans + $this->spentClaims;
        $this->line(sprintf('Lithium: %s at the start, %s on scans, %s on claims, %s left.', number_format($before['lithium']), number_format($this->spentScans), number_format($this->spentClaims), number_format($after['lithium'])));

        $shipsValue = 0.0;
        $shipLines = [];
        foreach ($this->rewardShips as $machineName => $amount) {
            $object = ObjectService::getUnitObjectByMachineName($machineName);
            $shipsValue += $amount * self::msu($object->price->resources);
            $shipLines[] = $object->title . ' ' . number_format($amount);
        }
        $resourcesValue = self::msu($this->rewardResources);
        $this->line(sprintf(
            'Received: metal %s, crystal %s, deuterium %s (%s MSU); ships: %s (%s MSU).',
            number_format($this->rewardResources->metal->get()),
            number_format($this->rewardResources->crystal->get()),
            number_format($this->rewardResources->deuterium->get()),
            number_format($resourcesValue),
            $shipLines === [] ? 'none' : implode(', ', $shipLines),
            number_format($shipsValue)
        ));
        $total = $resourcesValue + $shipsValue;
        $this->line(sprintf(
            'Total %s MSU (3:2:1): %.2f MSU per Lithium spent (resources %.2f, ships %.2f).',
            number_format($total),
            $spent > 0 ? $total / $spent : 0,
            $spent > 0 ? $resourcesValue / $spent : 0,
            $spent > 0 ? $shipsValue / $spent : 0
        ));

        $lostValue = 0.0;
        $lostLines = [];
        foreach ($this->sentShips as $machineName => $amount) {
            $lost = $amount - ($this->returnedShips[$machineName] ?? 0);
            if ($lost > 0) {
                $object = ObjectService::getShipObjectByMachineName($machineName);
                $lostValue += $lost * self::msu($object->price->resources);
                $lostLines[] = $object->title . ' ' . number_format($lost);
            }
        }
        $this->line(sprintf(
            'Own losses: %s (%s MSU); fuel %s deuterium, %s brought back (net %s MSU). Net %s MSU, %.2f MSU per Lithium.',
            $lostLines === [] ? 'none' : implode(', ', $lostLines),
            number_format($lostValue),
            number_format($this->fuel),
            number_format($this->fuelBack),
            number_format(($this->fuel - $this->fuelBack) * 3),
            number_format($total - $lostValue - ($this->fuel - $this->fuelBack) * 3),
            $spent > 0 ? ($total - $lostValue - ($this->fuel - $this->fuelBack) * 3) / $spent : 0
        ));

        $debrisValue = self::msu($this->reaperHarvest) + self::msu($this->recycled);
        $preexisting = array_sum($this->debrisBefore);
        $this->line(sprintf(
            'Debris brought home: Reapers at the anomalies %s MSU (metal %s, crystal %s, deuterium %s); recyclers %s MSU (metal %s, crystal %s, deuterium %s) in %d flights, fuel %s deuterium (%s MSU, in the fuel above).%s',
            number_format(self::msu($this->reaperHarvest)),
            number_format($this->reaperHarvest->metal->get()),
            number_format($this->reaperHarvest->crystal->get()),
            number_format($this->reaperHarvest->deuterium->get()),
            number_format(self::msu($this->recycled)),
            number_format($this->recycled->metal->get()),
            number_format($this->recycled->crystal->get()),
            number_format($this->recycled->deuterium->get()),
            $this->recyclerFlights,
            number_format($this->recyclerFuel),
            number_format($this->recyclerFuel * 3),
            $preexisting > 0 ? sprintf(' Up to %s MSU of it was in the fields before the run (taken off below).', number_format($preexisting)) : ''
        ));
        $net = $total - $lostValue - ($this->fuel - $this->fuelBack) * 3 + $debrisValue - $preexisting;
        $this->line(sprintf('Net with the debris: %s MSU, %.2f MSU per Lithium.', number_format($net), $spent > 0 ? $net / $spent : 0));

        $hours = $elapsed / 3600;
        $lithiumPerHour = 0.0;
        $conversion = resolve(LithiumConversionService::class);
        foreach ($this->player()->planets->allPlanets() as $planet) {
            // A Lithium Production item included (the run itself spends a stock and makes no Lithium).
            $lithiumPerHour += $conversion->getCreditedLithiumPerHour($planet);
        }
        $this->line(sprintf(
            'Real time: %s (%.1f hours). Lithium the scanners would have made in that time: %s (at %s per hour, current workload).',
            self::duration($elapsed),
            $hours,
            number_format($lithiumPerHour * $hours),
            number_format($lithiumPerHour)
        ));

        $this->line(sprintf(
            'Income per day: %s MSU (%.2f MSU per Lithium net × %s Lithium per day).',
            number_format(($spent > 0 ? $net / $spent : 0) * $lithiumPerHour * 24),
            $spent > 0 ? $net / $spent : 0,
            number_format($lithiumPerHour * 24)
        ));

        $this->line(sprintf(
            'Pre-simulated battles: %s on the external simulator%s, %s here.',
            number_format($this->remoteBattles),
            $this->remoteFailures > 0 ? ' (' . number_format($this->remoteFailures) . ' not answered, fought here)' : '',
            number_format($this->localBattles)
        ));

        arsort($this->timers);
        $this->line('Time spent: ' . implode(', ', array_map(fn (string $label, float $seconds): string => sprintf('%s %.0f s', $label, $seconds), array_keys($this->timers), $this->timers)) . '.');

        $this->missionTable();

        if ($this->skips !== []) {
            $this->line('Skipped:');
            foreach (array_count_values($this->skips) as $skip => $count) {
                $this->line('  - ' . $skip . ($count > 1 ? ' (x' . $count . ')' : ''));
            }
        }
    }

    /**
     * Every mission of the run with what it brought in total over all its waves, best net first. Scans are not
     * split onto missions; debris that was in a field before the run is taken off its mission.
     */
    private function missionTable(): void
    {
        $rows = [];
        foreach ($this->ledger as $id => $entry) {
            $run = $this->runAnomalies[$id];
            $coordinate = Anomaly::find($id)?->getCoordinate()->asString();
            $debris = max(0.0, $entry['debris'] - ($coordinate !== null ? ($this->debrisBefore[$coordinate] ?? 0.0) : 0.0));
            $net = $entry['resources'] + $entry['ships'] + $debris - $entry['losses'] - $entry['fuel'] * 3;
            $rows[] = [
                'net' => $net,
                'row' => [
                    $run['type'] . ' L' . $run['level'] . ' ' . ($run['pvp'] ? 'PvP' : 'PvE'),
                    $run['paid'] . ' / ' . $run['waves'],
                    number_format($entry['claims']),
                    number_format($entry['resources'] / 1e6, 1) . 'M',
                    number_format($entry['ships'] / 1e6, 1) . 'M',
                    number_format($entry['losses'] / 1e6, 1) . 'M',
                    number_format($entry['fuel'] * 3 / 1e6, 1) . 'M',
                    number_format($debris / 1e6, 1) . 'M',
                    number_format($net / 1e6, 1) . 'M',
                    $entry['claims'] > 0 ? number_format($net / $entry['claims'], 2) : '-',
                ],
            ];
        }
        usort($rows, fn (array $a, array $b): int => $b['net'] <=> $a['net']);
        $this->table(
            ['Mission', 'Waves', 'Lithium (claims)', 'Resources', 'Ships', 'Losses', 'Fuel', 'Debris', 'Net', 'MSU per Lithium'],
            array_map(fn (array $row): array => $row['row'], $rows)
        );
    }

    /**
     * Open queues of the account, listed before the run (they are not advanced by it).
     */
    private function printQueues(): void
    {
        $planetIds = Planet::where('user_id', $this->userId)->pluck('id');
        $counts = [];
        foreach (['building_queues' => true, 'research_queues' => true, 'unit_queues' => false] as $table => $cancelable) {
            $query = DB::table($table)->whereIn('planet_id', $planetIds)->where('processed', 0);
            if ($cancelable) {
                $query->where('canceled', 0);
            }
            $counts[] = $table . ' ' . $query->count();
        }
        $this->line('Open queues (left as they are): ' . implode(', ', $counts) . '.');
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
     * Drop the cached player and planet objects, so every step works on the current rows.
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

    /**
     * Value of a wave fleet (ships and defences) in MSU (3:2:1).
     *
     * @param array<string, int> $units
     */
    private static function waveMsu(array $units): float
    {
        $value = 0.0;
        foreach ($units as $machineName => $amount) {
            $value += $amount * self::msu(ObjectService::getUnitObjectByMachineName($machineName)->price->resources);
        }

        return $value;
    }

    private static function unitsMsu(UnitCollection $units): float
    {
        $value = 0.0;
        foreach ($units->units as $entry) {
            if ($entry->unitObject->type === GameObjectType::Ship) {
                $value += $entry->amount * self::msu($entry->unitObject->price->resources);
            }
        }

        return $value;
    }

    private static function duration(int $seconds): string
    {
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return ($days > 0 ? $days . 'd ' : '') . $hours . 'h ' . $minutes . 'm';
    }

    /**
     * An argument or option as text (empty when it is not a single value).
     */
    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string)$value : '';
    }
}
