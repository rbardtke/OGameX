<?php

namespace Modules\Lifeform\Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Lifeform\GameConstants\ArtefactShopConstants;
use Modules\Lifeform\GameConstants\DiscoveryConstants;
use Modules\Lifeform\GameMessages\LifeformDiscoveryReport;
use Modules\Lifeform\GameMissions\LifeformDiscoveryMission;
use Modules\Lifeform\Services\ArtefactShopService;
use Modules\Lifeform\Services\DiscoveryService;
use Modules\Lifeform\Services\LifeformService;
use OGame\Enums\LifeformSpecies;
use OGame\Factories\GameMissionFactory;
use OGame\Models\FleetMission;
use OGame\Models\Message;
use OGame\Models\Planet\Coordinate;
use OGame\Models\PlanetLifeformLevel;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Models\UserDirectiveTask;
use OGame\Models\UserLifeformXp;
use OGame\Services\FleetMissionService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use ReflectionMethod;
use RuntimeException;
use Tests\IsolatedAccountTestCase;

/**
 * Lifeform discovery missions: sending from the galaxy view, limits, outcomes and lifeform experience.
 */
class LifeformDiscoveryTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Date::create(2030, 1, 15, 12, 0, 0, 'UTC'));
    }

    protected function tearDown(): void
    {
        $this->travelTo(null);
        parent::tearDown();
    }

    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        return $player;
    }

    private function unlock(): void
    {
        PlanetLifeformLevel::query()->create(['planet_id' => $this->planetService->getPlanetId(), 'object_id' => DiscoveryConstants::ENVOYS_ID, 'level' => 1]);
        $this->playerSetResearchLevel('computer_technology', 60);
        $this->planetAddResources(new Resources(10_000_000, 10_000_000, 10_000_000, 0));
        $this->planetService->reloadPlanet();
    }

    private function target(int $system, int $position = 8): Coordinate
    {
        return new Coordinate($this->planetService->getPlanetCoordinates()->galaxy, $system, $position);
    }

    /**
     * Without Intergalactic Envoys nothing can be sent.
     */
    public function testLockedWithoutEnvoys(): void
    {
        $status = resolve(DiscoveryService::class)->status($this->player(), $this->planetService, $this->target(10));
        $this->assertSame(__('t_ingame.galaxy.discovery_locked'), $status);
    }

    /**
     * Sending costs 5,000 / 1,000 / 500, counts one mission and blocks the same position; flight time follows the
     * fleet formula.
     */
    public function testSendCostsAndBlocksThePosition(): void
    {
        $this->unlock();
        $discovery = resolve(DiscoveryService::class);
        $metal = $this->planetService->metal()->get();
        $mission = $discovery->send($this->player(), $this->planetService, $this->target(10));

        $this->planetService->reloadPlanet();
        $this->assertEqualsWithDelta($metal - 5000, $this->planetService->metal()->get(), 1);
        $this->assertSame(DiscoveryConstants::MISSION_TYPE, $mission->mission_type);
        $this->assertGreaterThan($mission->time_departure, $mission->time_arrival);
        $this->assertSame(1, (int)User::query()->findOrFail($this->currentUserId)->discovery_missions_sent);
        $this->assertSame(__('t_ingame.galaxy.discovery_underway'), $discovery->status($this->player(), $this->planetService, $this->target(10)));

        // The flight shows in the event list and fleet movement (it carries no ships).
        $this->get('/ajax/fleet/eventlist/fetch')->assertStatus(200)->assertSee('Lifeform Discovery');
        $this->get('/ajax/fleet/eventbox/fetch')->assertStatus(200);
        $this->get('/fleet/movement')->assertStatus(200);
        $this->get('/overview')->assertStatus(200);

        $this->expectException(RuntimeException::class);
        $discovery->send($this->player(), $this->planetService, $this->target(10));
    }

    /**
     * Many missions: lost ships never come back, the others do; reported artefacts add up to the player's artefacts;
     * every lifeform find is counted for the highscore. Afterwards the positions are on a week's cooldown.
     */
    public function testOutcomesAreConsistent(): void
    {
        $this->unlock();
        $discovery = resolve(DiscoveryService::class);
        $missions = [];
        for ($i = 0; $i < 40; $i++) {
            $missions[] = $discovery->send($this->player(), $this->planetService, $this->target(20 + $i % 10, 1 + intdiv($i, 10)));
        }
        $this->travel(2)->days();
        $service = resolve(FleetMissionService::class, ['player' => $this->player()]);
        foreach ($missions as $mission) {
            $service->updateMission($mission);
        }

        $messages = Message::query()->where('user_id', $this->currentUserId)->where('key', 'lifeform_discovery')->get();
        $this->assertCount(40, $messages);

        // The reports are listed under Fleets -> Expeditions.
        $this->get('/ajax/messages?tab=fleets&subtab=expeditions')->assertStatus(200)->assertSee(__('t_messages.lifeform_discovery.subject'));
        $artefacts = 0;
        $lifeforms = 0;
        $lost = 0;
        foreach ($messages as $message) {
            $outcome = $message->params['outcome'];
            $this->assertContains($outcome, ['nothing', 'artefacts', 'artefacts_full', 'lifeform', 'xp', 'lost']);
            // Experience is reported as experience, a new species without it.
            $this->assertSame($outcome === 'xp', ($message->params['xp'] ?? '') !== '', 'outcome ' . $outcome);
            $artefacts += $outcome === 'artefacts' ? (int)$message->params['artefacts'] : 0;
            $lifeforms += in_array($outcome, ['lifeform', 'xp'], true) ? 1 : 0;
            $lost += $outcome === 'lost' ? 1 : 0;
        }
        $user = User::query()->findOrFail($this->currentUserId);
        $this->assertSame($artefacts, (int)$user->artefacts);
        $this->assertSame($lifeforms, (int)$user->lifeform_discoveries);
        $returns = FleetMission::query()->whereIn('parent_id', array_map(fn ($m) => $m->id, $missions))->count();
        $this->assertSame(40 - $lost, $returns);
        $this->assertSame(__('t_ingame.galaxy.discovery_cooldown'), $discovery->status($this->player(), $this->planetService, $this->target(20, 1)));
    }

    /**
     * During an Artefact Shop event bonus missions (100 a day) are used first, also when the regular allowance is used
     * up; with the bonus artefact chance at 100% every bonus mission arriving during the event finds artefacts.
     */
    public function testEventBonusMissions(): void
    {
        $this->unlock();
        $now = (int)Date::now()->timestamp;
        $shop = resolve(ArtefactShopService::class);
        $shop->saveConfig(['start' => $now - 3600, 'end' => $now + 5 * 86400, 'cap' => 1_000_000, 'tiers' => ArtefactShopConstants::DEFAULT_TIERS, 'bonus_per_day' => 100, 'bonus_artefact_chance' => 100]);
        $user = User::query()->findOrFail($this->currentUserId);
        $user->discovery_missions_sent = 10_000_000;
        $user->save();
        $this->assertSame(100, $shop->bonusMissionsLeft($user));

        $discovery = resolve(DiscoveryService::class);
        $missions = [];
        for ($i = 0; $i < 10; $i++) {
            $missions[] = $discovery->send($this->player(), $this->planetService, $this->target(40 + $i));
        }
        $user->refresh();
        $this->assertSame(10_000_000, (int)$user->discovery_missions_sent);
        $this->assertSame(90, $shop->bonusMissionsLeft($user));
        $this->assertTrue($missions[0]->discovery_bonus);

        $this->travel(1)->days();
        $service = resolve(FleetMissionService::class, ['player' => $this->player()]);
        foreach ($missions as $mission) {
            $service->updateMission($mission);
        }
        $outcomes = Message::query()->where('user_id', $this->currentUserId)->where('key', 'lifeform_discovery')->get()->map(fn (Message $m): string => $m->params['outcome'])->all();
        $this->assertSame(array_fill(0, 10, 'artefacts'), $outcomes);
        $this->assertSame(190, $shop->bonusMissionsLeft($user->fresh() ?? $user));

        // After the event: no bonus missions, and the regular allowance is used up.
        $this->travel(5)->days();
        $this->assertSame(0, $shop->bonusMissionsLeft($user->fresh() ?? $user));
        $this->player()->getUser()->refresh();
        $this->assertSame(__('t_ingame.galaxy.discovery_none_left'), $discovery->status($this->player(), $this->planetService, $this->target(60)));
    }

    /**
     * Every outcome has a report body with its values filled in.
     */
    public function testReportBodies(): void
    {
        $params = ['coordinates' => '[coordinates]1:2:3[/coordinates]', 'artefacts' => '42', 'size' => 'medium', 'lifeform' => 'Kaelesh', 'xp' => '4,869'];
        $expect = ['nothing' => '1:2:3', 'artefacts' => '42', 'artefacts_full' => 'full', 'lifeform' => 'Kaelesh', 'xp' => '4,869', 'lost' => 'ambush'];
        foreach ($expect as $outcome => $text) {
            $message = new Message();
            $message->key = 'lifeform_discovery';
            $message->params = ['outcome' => $outcome] + $params;
            $report = resolve(LifeformDiscoveryReport::class, ['message' => $message]);
            $this->assertStringContainsString($text, $report->getBody(), $outcome);
            $this->assertStringNotContainsString('t_messages', $report->getBody(), $outcome);
            $this->assertNotEmpty($report->getSubject());
        }
    }

    /**
     * Experience: level L to L+1 needs 900 × (L+1).
     */
    public function testExperienceLevels(): void
    {
        $lifeforms = resolve(LifeformService::class);
        $this->assertSame(1, $lifeforms->addXp($this->player(), LifeformSpecies::Kaelesh, 900));
        $this->assertSame(0, $lifeforms->addXp($this->player(), LifeformSpecies::Kaelesh, 1799));
        $this->assertSame(1, $lifeforms->addXp($this->player(), LifeformSpecies::Kaelesh, 1));
        $row = UserLifeformXp::query()->where('user_id', $this->currentUserId)->where('species', LifeformSpecies::Kaelesh->value)->firstOrFail();
        $this->assertSame(2, (int)$row->level);
        $this->assertSame(0, (int)$row->xp);
        $this->assertSame(2, $this->player()->getLifeformXpLevel(LifeformSpecies::Kaelesh));
    }

    /**
     * The galaxy view offers the mission per position and the endpoint sends it.
     */
    public function testGalaxyEndpoints(): void
    {
        $this->unlock();
        $coordinates = $this->planetService->getPlanetCoordinates();
        $response = $this->post('/ajax/galaxy', ['galaxy' => $coordinates->galaxy, 'system' => 30]);
        $response->assertStatus(200);
        /** @var array<int, array<string, mixed>> $rows */
        $rows = (array)$response->json('system.galaxyContent');
        $row = array_values(array_filter($rows, fn (array $r): bool => $r['position'] === 8))[0];
        /** @var array<int, array<string, mixed>> $missions */
        $missions = $row['availableMissions'];
        $mission = array_values(array_filter($missions, fn (array $m): bool => $m['missionType'] === DiscoveryConstants::MISSION_TYPE))[0];
        $this->assertTrue($mission['canSend']);

        $this->post('/ajax/galaxy/discover', ['galaxy' => $coordinates->galaxy, 'system' => 30, 'position' => 8])
            ->assertStatus(200)->assertJsonPath('response.success', true)->assertJsonPath('response.coordinates.position', 8);
        $this->post('/ajax/galaxy/discover-system', ['galaxy' => $coordinates->galaxy, 'system' => 31])
            ->assertStatus(200)->assertJsonPath('response.success', true)->assertJsonPath('response.shipsSent', 15);
        $this->get('/galaxy')->assertStatus(200)->assertSee('Discoveries: 16/');
    }

    /**
     * Positions outside the universe cannot be explored.
     */
    public function testCoordinatesOutsideTheUniverseAreRefused(): void
    {
        $this->unlock();
        $settings = resolve(SettingsService::class);
        $galaxy = $this->planetService->getPlanetCoordinates()->galaxy;
        $outside = [
            [$galaxy + $settings->numberOfGalaxies(), 1],
            [$settings->numberOfGalaxies() + 1, 1],
            [0, 1],
            [-1, 1],
            [$galaxy, 0],
            [$galaxy, $settings->numberOfSystems() + 1],
        ];

        foreach ($outside as [$g, $s]) {
            $this->post('/ajax/galaxy/discover', ['galaxy' => $g, 'system' => $s, 'position' => 8])
                ->assertStatus(200)->assertJsonPath('response.success', false)
                ->assertJsonPath('response.message', __('t_ingame.galaxy.discovery_unavailable'));
            $this->post('/ajax/galaxy/discover-system', ['galaxy' => $g, 'system' => $s])
                ->assertStatus(200)->assertJsonPath('response.success', false)->assertJsonPath('response.shipsSent', 0);
        }

        $this->assertSame(0, FleetMission::query()->where('user_id', $this->currentUserId)->count());
        $this->assertSame(0, (int)User::query()->findOrFail($this->currentUserId)->discovery_missions_sent);

        // The last galaxy and system still belong to it.
        $this->assertTrue(resolve(DiscoveryService::class)->status($this->player(), $this->planetService, new Coordinate($settings->numberOfGalaxies(), $settings->numberOfSystems(), 15)));
    }

    /**
     * Sending a discovery mission does the directive task that asks for it.
     */
    public function testSendingDoesTheDirectiveTask(): void
    {
        resolve(SettingsService::class)->set('directives_enabled', 1);
        $this->unlock();
        $done = fn (): array => UserDirectiveTask::query()->where('user_id', $this->currentUserId)->where('task_id', 5058)->first()->done_actions ?? [];
        $this->assertSame([], $done());

        resolve(DiscoveryService::class)->send($this->player(), $this->planetService, $this->target(1));
        $this->assertSame([0], $done());
    }

    /**
     * The planet that pays is locked before the player, as in every other request.
     */
    public function testPlanetIsLockedBeforeThePlayer(): void
    {
        $this->unlock();
        DB::flushQueryLog();
        DB::enableQueryLog();
        resolve(DiscoveryService::class)->send($this->player(), $this->planetService, $this->target(1));
        $locks = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $query): bool => str_contains($query, 'for update')));
        DB::disableQueryLog();

        $this->assertStringContainsString('from `planets`', $locks[0]);
        $this->assertStringContainsString('from `users`', $locks[1]);
    }

    /**
     * A species another request found after this one loaded the player stays discovered.
     */
    public function testFindKeepsSpeciesFoundInTheMeantime(): void
    {
        $player = $this->player();
        $player->getUser()->lifeforms_discovered = [];
        $player->getUser()->save();
        $found = [LifeformSpecies::Humans->value, LifeformSpecies::Rocktal->value, LifeformSpecies::Mechas->value];
        $row = User::query()->findOrFail($this->currentUserId);
        $row->lifeforms_discovered = $found;
        $row->save();

        $mission = GameMissionFactory::getMissionById(DiscoveryConstants::MISSION_TYPE, []);
        $this->assertInstanceOf(LifeformDiscoveryMission::class, $mission);
        new ReflectionMethod($mission, 'findLifeform')->invoke($mission, $player);

        $this->assertSame([], array_diff($found, (array)$row->refresh()->lifeforms_discovered));
    }

    /**
     * Experience is read after the player is locked, and as it is now (not as the transaction first saw it).
     */
    public function testExperienceIsReadUnderTheLock(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        resolve(LifeformService::class)->addXp($this->player(), LifeformSpecies::Kaelesh, 100);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $this->assertMatchesRegularExpression('/from `users` .* for update$/', $queries[0]);
        $this->assertMatchesRegularExpression('/from `user_lifeform_xp` .* for update$/', $queries[1]);
    }

    /**
     * The position and the fleet slots are checked with the player locked: a mission another request sent in the
     * meantime counts, and nothing is paid.
     */
    public function testLimitsAreCheckedWithThePlayerLocked(): void
    {
        $this->unlock();
        $discovery = resolve(DiscoveryService::class);
        $first = $discovery->send($this->player(), $this->planetService, $this->target(1));
        $metal = $this->planetService->metal()->get();

        $sent = false;
        DB::listen(function (QueryExecuted $query) use (&$sent, $first): void {
            if (!$sent && str_contains($query->sql, 'from `users`') && str_contains($query->sql, 'for update')) {
                $sent = true;
                $other = $first->replicate();
                $other->system_to = 2;
                $other->save();
            }
        });
        try {
            $discovery->send($this->player(), $this->planetService, $this->target(2));
            $this->fail('The position was explored twice.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('t_ingame.galaxy.discovery_underway'), $e->getMessage());
        }
        $this->planetService->reloadPlanet();
        $this->assertEqualsWithDelta($metal, $this->planetService->metal()->get(), 1);
    }

    /**
     * Nothing is sent in vacation mode.
     */
    public function testNoMissionInVacationMode(): void
    {
        $this->unlock();
        $this->player()->getUser()->vacation_mode = true;
        $this->player()->getUser()->save();

        $this->assertSame(__('You cannot send missions while in vacation mode!'), resolve(DiscoveryService::class)->status($this->player(), $this->planetService, $this->target(1)));
        $this->expectException(RuntimeException::class);
        resolve(DiscoveryService::class)->send($this->player(), $this->planetService, $this->target(1));
    }
}
