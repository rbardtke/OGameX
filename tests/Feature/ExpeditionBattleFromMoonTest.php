<?php

namespace Tests\Feature;

use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameMissions\BattleEngine\Models\AttackerFleet;
use OGame\GameMissions\BattleEngine\Models\DefenderFleet;
use OGame\GameMissions\BattleEngine\PhpBattleEngine;
use OGame\GameMissions\BattleEngine\RustBattleEngine;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Resources;
use OGame\Services\NPCPlanetService;
use OGame\Services\NPCPlayerService;
use OGame\Services\ObjectService;
use OGame\Services\SettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\IsolatedAccountTestCase;

/**
 * An expedition fight from a moon: the NPC side wraps the sending moon, and its losses make no wreck field
 * (they used to look up the moon's planet among the NPC's planets and fail).
 */
class ExpeditionBattleFromMoonTest extends IsolatedAccountTestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function engineProvider(): array
    {
        return ['php' => ['php'], 'rust' => ['rust']];
    }

    #[DataProvider('engineProvider')]
    public function testNpcLossesFromAMoonFightMakeNoWreckField(string $engine): void
    {
        $settings = resolve(SettingsService::class);
        $moon = resolve(PlanetServiceFactory::class)->createMoonForPlanet($this->planetService, 2000000, 20);
        $player = $moon->getPlayer() ?? $this->fail('Moon has no owner.');

        $npcFleet = new UnitCollection();
        $npcFleet->addUnit(ObjectService::getShipObjectByMachineName('light_fighter'), 200);
        $npcPlanet = new NPCPlanetService(resolve(PlayerServiceFactory::class), $settings, new NPCPlayerService('pirate', 0, 0, 0), $npcFleet, $moon->getPlanetId());

        $attacker = new AttackerFleet();
        $attacker->units = new UnitCollection();
        $attacker->units->addUnit(ObjectService::getShipObjectByMachineName('battle_ship'), 100);
        $attacker->player = $player;
        $attacker->fleetMissionId = 1;
        $attacker->ownerId = $player->getId();
        $attacker->cargoResources = new Resources(0, 0, 0, 0);
        $attacker->isInitiator = true;
        $attacker->fleetMission = null;

        $defenders = [DefenderFleet::fromPlanet($npcPlanet)];
        $battle = $engine === 'php'
            ? new PhpBattleEngine([$attacker], $npcPlanet, $defenders, $settings)
            : new RustBattleEngine([$attacker], $npcPlanet, $defenders, $settings);
        $result = $battle->simulateBattle();

        $this->assertGreaterThan(0, $result->defenderUnitsLost->getAmount());
        $this->assertFalse($result->wreckField['formed']);
    }
}
