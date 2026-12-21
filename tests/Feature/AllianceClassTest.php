<?php

namespace Tests\Feature;

use Exception;
use OGame\Enums\AllianceClass;
use OGame\Enums\CharacterClass;
use OGame\Enums\Officer;
use OGame\Factories\GameMissionFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Alliance;
use OGame\Models\AllianceMember;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\ProductionIndex;
use OGame\Models\User;
use OGame\Services\AllianceClassService;
use OGame\Services\AllianceService;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Alliance classes: selection (first free, then 500,000 Dark Matter, 5 minute cooldown) and the members' bonuses.
 * Traders' production and energy are checked against a live resource settings page (+5% of the same base as
 * Geologist and Commanding Staff: 6,067 energy from 11,900 solar + 10,952 fusion + 98,496 satellites).
 */
class AllianceClassTest extends IsolatedAccountTestCase
{
    private function player(): PlayerService
    {
        return resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
    }

    private function createAlliance(): Alliance
    {
        return resolve(AllianceService::class)->createAlliance($this->currentUserId, 'T' . substr(uniqid(), -6), 'Class test ' . uniqid());
    }

    private function selectClass(Alliance $alliance, AllianceClass $class): void
    {
        resolve(AllianceClassService::class)->selectClass($alliance->id, $this->currentUserId, $class);
    }

    private function setDarkMatter(int $amount): void
    {
        User::where('id', $this->currentUserId)->update(['dark_matter' => $amount]);
    }

    private function darkMatter(): int
    {
        return (int)User::where('id', $this->currentUserId)->value('dark_matter');
    }

    public function testFirstSelectionIsFreeThenChangesCostDarkMatterAfterCooldown(): void
    {
        $alliance = $this->createAlliance();
        $this->setDarkMatter(600000);

        $this->selectClass($alliance, AllianceClass::TRADER);
        $this->assertSame(600000, $this->darkMatter());
        $this->assertSame(AllianceClass::TRADER, resolve(AllianceClassService::class)->getAllianceClass($this->player()->getUser()));

        // Within 5 minutes: no change.
        try {
            $this->selectClass($alliance, AllianceClass::WARRIOR);
            $this->fail('Class change inside the cooldown was accepted.');
        } catch (Exception $e) {
            $this->assertSame(__('t_ingame.alliance.class_change_cooldown'), $e->getMessage());
        }

        $this->travel(301)->seconds();
        $this->selectClass($alliance, AllianceClass::WARRIOR);
        $this->assertSame(100000, $this->darkMatter());
        $this->assertSame(AllianceClass::WARRIOR, resolve(AllianceClassService::class)->getAllianceClass($this->player()->getUser()));

        // Not enough Dark Matter for the next change.
        $this->travel(301)->seconds();
        try {
            $this->selectClass($alliance, AllianceClass::RESEARCHER);
            $this->fail('Class change without enough Dark Matter was accepted.');
        } catch (Exception $e) {
            $this->assertSame(__('t_ingame.alliance.no_dark_matter'), $e->getMessage());
        }

        // Deactivating is free; selecting again costs Dark Matter.
        resolve(AllianceClassService::class)->deactivateClass($alliance->id, $this->currentUserId);
        $this->assertNull(resolve(AllianceClassService::class)->getAllianceClass($this->player()->getUser()));
        $this->assertSame(500000, resolve(AllianceClassService::class)->getChangeCost($alliance->refresh()));
    }

    public function testMemberWithoutRightCannotChangeClass(): void
    {
        $alliance = $this->createAlliance();
        $otherId = (int) $this->createForeignPlanet()->getPlayer()?->getId();
        User::where('id', $otherId)->update(['alliance_id' => $alliance->id]);
        AllianceMember::create(['alliance_id' => $alliance->id, 'user_id' => $otherId, 'rank_id' => null, 'joined_at' => now()]);

        $this->expectExceptionMessage(__('t_ingame.alliance.class_no_permission'));
        resolve(AllianceClassService::class)->selectClass($alliance->id, $otherId, AllianceClass::TRADER);
    }

    public function testSelectClassEndpoint(): void
    {
        $this->createAlliance();

        $response = $this->post(route('alliance.class.select'), ['class_id' => AllianceClass::RESEARCHER->value]);
        $response->assertStatus(200);
        $response->assertJson(['status' => 'success']);
        $this->assertSame(AllianceClass::RESEARCHER, resolve(AllianceClassService::class)->getAllianceClass($this->player()->getUser()));

        $page = $this->get(route('alliance.ajax.classes'));
        $page->assertStatus(200);
    }

    public function testTraderProductionEnergyAndStorage(): void
    {
        $player = $this->player();
        $user = $player->getUser();
        $user->character_class = CharacterClass::DISCOVERER->value;
        $user->save();
        foreach (Officer::cases() as $officer) {
            $player->setOfficerUntil($officer, now()->addDays(7));
        }

        Planet::where('id', $this->planetService->getPlanetId())->update(['temp_max' => 57, 'temp_min' => 17]);
        $this->planetSetObjectLevel('metal_mine', 30);
        $this->planetSetObjectLevel('crystal_mine', 25);
        $this->planetSetObjectLevel('deuterium_synthesizer', 25);
        $this->planetSetObjectLevel('solar_plant', 31);
        $this->planetSetObjectLevel('fusion_plant', 15);
        $this->planetSetObjectLevel('metal_store', 10);
        $this->planetAddUnit('solar_satellite', 3078);
        $this->playerSetResearchLevel('energy_technology', 23);
        $this->planetService->setBuildingPercent(12, 6);

        $planet = $this->player()->planets->current();
        $planet->update();
        $storageBefore = $planet->metalStorage()->get();

        $this->selectClass($this->createAlliance(), AllianceClass::TRADER);

        $response = $this->get(route('resources.settings'));
        $response->assertStatus(200);

        /** @var ProductionIndex $total */
        $total = $response->viewData('production_total');
        $mines = array_map(fn (array $row) => $row['production'], $response->viewData('building_resource_rows'));

        // +5% of each mine's base (the mine row) and of the energy sources.
        $this->assertSame(floor($mines[0]->metal->get() * 0.05), floor($total->alliance_class->metal->get()));
        $this->assertSame(floor($mines[1]->crystal->get() * 0.05), floor($total->alliance_class->crystal->get()));
        $this->assertSame(floor($mines[2]->deuterium->get() * 0.05), floor($total->alliance_class->deuterium->get()));
        $this->assertSame(6067.0, floor($total->alliance_class->energy->get()));
        $this->assertSame(floor($total->geologist->metal->get() / 2), floor($total->alliance_class->metal->get()));
        $response->assertSee('Traders (Alliance)', false);

        // +10% storage.
        $planet = $this->player()->planets->current();
        $planet->update();
        $this->assertSame(floor($storageBefore * 1.1), $planet->metalStorage()->get());
    }

    public function testTraderTransporterSpeed(): void
    {
        $smallCargo = ObjectService::getUnitObjectByMachineName('small_cargo');
        $lightFighter = ObjectService::getUnitObjectByMachineName('light_fighter');
        $cargoBefore = $smallCargo->properties->speed->calculate($this->player())->totalValue;
        $fighterBefore = $lightFighter->properties->speed->calculate($this->player())->totalValue;

        $this->selectClass($this->createAlliance(), AllianceClass::TRADER);

        // +10% of the base speed (5,000, or 10,000 with Impulse Drive 5) for transporters only.
        $cargoAfter = $smallCargo->properties->speed->calculate($this->player());
        $this->assertSame($cargoBefore + (int)round($cargoAfter->rawValue * 0.1), $cargoAfter->totalValue);
        $this->assertSame($fighterBefore, $lightFighter->properties->speed->calculate($this->player())->totalValue);
    }

    public function testWarriorCombatAndEspionageLevels(): void
    {
        $lightFighter = ObjectService::getUnitObjectByMachineName('light_fighter');
        $this->playerSetResearchLevel('weapon_technology', 0);
        $this->playerSetResearchLevel('espionage_technology', 4);
        $attackBefore = $lightFighter->properties->attack->calculate($this->player())->totalValue;

        $this->selectClass($this->createAlliance(), AllianceClass::WARRIOR);

        // One more weapons level: +10% of 50.
        $this->assertSame($attackBefore + 5, $lightFighter->properties->attack->calculate($this->player())->totalValue);
        $this->assertSame(5, resolve(AllianceClassService::class)->getEffectiveEspionageLevel($this->player()));
    }

    public function testWarriorFliesFasterToAllianceMembers(): void
    {
        $alliance = $this->createAlliance();
        $otherId = (int) $this->createForeignPlanet()->getPlayer()?->getId();
        User::where('id', $otherId)->update(['alliance_id' => $alliance->id]);
        AllianceMember::create(['alliance_id' => $alliance->id, 'user_id' => $otherId, 'rank_id' => null, 'joined_at' => now()]);
        $target = Planet::where('user_id', $otherId)->firstOrFail();
        $targetCoordinate = new Coordinate($target->galaxy, $target->system, $target->planet);

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
        $transport = GameMissionFactory::getMissionById(3, []);

        $service = resolve(FleetMissionService::class, ['player' => $this->player()]);
        $before = $service->calculateFleetMissionDuration($this->planetService, $targetCoordinate, $units, $transport);

        $this->selectClass($alliance, AllianceClass::WARRIOR);
        $this->assertSame(0.1, resolve(AllianceClassService::class)->getMemberFlightSpeedBonus($this->player()->getUser(), $otherId));
        $this->assertSame(0.0, resolve(AllianceClassService::class)->getMemberFlightSpeedBonus($this->player()->getUser(), $this->currentUserId));

        $after = $service->calculateFleetMissionDuration($this->player()->planets->current(), $targetCoordinate, $units, $transport);
        $this->assertLessThan($before, $after);
    }

    public function testResearcherExpeditionSpeedAndPlanetSize(): void
    {
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 1);
        $expedition = GameMissionFactory::getMissionById(15, []);
        $coordinate = $this->planetService->getPlanetCoordinates();
        $target = new Coordinate($coordinate->galaxy, $coordinate->system, 16);

        $service = resolve(FleetMissionService::class, ['player' => $this->player()]);
        $before = $service->calculateFleetMissionDuration($this->planetService, $target, $units, $expedition);

        $this->selectClass($this->createAlliance(), AllianceClass::RESEARCHER);

        $after = $service->calculateFleetMissionDuration($this->player()->planets->current(), $target, $units, $expedition);
        $this->assertLessThan($before, $after);

        $this->assertSame(0.05, resolve(AllianceClassService::class)->getPlanetSizeBonus($this->player()->getUser()));
        $this->assertSame(0.0, resolve(AllianceClassService::class)->getMemberFlightSpeedBonus($this->player()->getUser(), null));
    }
}
