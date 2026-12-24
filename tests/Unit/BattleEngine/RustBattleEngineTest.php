<?php

namespace Tests\Unit\BattleEngine;

use OGame\GameMissions\BattleEngine\BattleEngine;
use OGame\GameMissions\BattleEngine\Models\AttackerFleet;
use OGame\GameMissions\BattleEngine\Models\DefenderFleet;
use OGame\GameMissions\BattleEngine\RustBattleEngine;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Services\ObjectService;
use RuntimeException;

class RustBattleEngineTest extends BattleEngineTestAbstract
{
    /**
     * Create a new BattleEngine instance. This allows the test class itself to change the BattleEngine
     * that is used for the actual tests defined in the abstract test class.
     *
     * @inheritdoc
     */
    protected function createBattleEngineForAttackers(array $attackers): BattleEngine
    {
        // Create defenders array with planet's stationary forces
        $defenders = [DefenderFleet::fromPlanet($this->planetService)];

        return new RustBattleEngine(
            $attackers,
            $this->planetService,
            $defenders,
            $this->settingsService
        );
    }

    /**
     * Set up common test components.
     */
    protected function setUp(): void
    {
        parent::setUp();

        // Initialize the planet and user tech models with empty data to avoid errors.
        $this->createAndSetPlanetModel([]);
        $this->createAndSetUserTechModel([]);
    }

    /**
     * The Rust library reads amounts as unsigned 32-bit integers: a larger fleet is refused with an exception instead
     * of ending the PHP process.
     */
    public function testRefusesAmountsTheLibraryCannotRead(): void
    {
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 4_294_967_296);

        $attacker = new AttackerFleet();
        $attacker->units = $units;
        $attacker->player = $this->playerService;
        $attacker->fleetMissionId = 1;
        $attacker->ownerId = 1;
        $attacker->isInitiator = true;

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('4294967295');
        $this->createBattleEngineForAttackers([$attacker])->simulateBattle();
    }

    /**
     * A battle larger than the server's memory is refused before the library allocates it.
     */
    public function testRefusesABattleThatDoesNotFitInMemory(): void
    {
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('light_fighter'), 1000);

        $attacker = new AttackerFleet();
        $attacker->units = $units;
        $attacker->player = $this->playerService;
        $attacker->fleetMissionId = 1;
        $attacker->ownerId = 1;
        $attacker->isInitiator = true;

        $engine = new class ([$attacker], $this->planetService, [DefenderFleet::fromPlanet($this->planetService)], $this->settingsService) extends RustBattleEngine {
            protected function availableMemory(): int
            {
                return 1000 * 12 - 1;
            }
        };
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Not enough memory');
        $engine->simulateBattle();
    }
}
