<?php

namespace Modules\Orion\Services;

use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

/**
 * The defending side of a battle at an anomaly: a position in space with no planet. The battle engines
 * take a defender planet for its owner (techs, class), the loot, the moon chance and the wreck field; at an
 * anomaly the holding player is the owner, there is nothing to loot, no moon can form (assumed) and there
 * is no Space Dock. The defending units are the holding fleets, passed to the engine as defender fleets.
 */
class AnomalySitePlanetService extends PlanetService
{
    public function __construct(
        PlayerServiceFactory $playerServiceFactory,
        SettingsService $settingsService,
        private PlayerService $holder,
        private Coordinate $coordinate
    ) {
        parent::__construct($playerServiceFactory, $settingsService, $holder, null, null);
    }

    public function getPlayer(): PlayerService
    {
        return $this->holder;
    }

    public function getPlanetId(): int
    {
        return 0;
    }

    public function getPlanetName(): string
    {
        return 'Deep space';
    }

    public function getPlanetCoordinates(): Coordinate
    {
        return $this->coordinate;
    }

    public function getPlanetType(): PlanetType
    {
        return PlanetType::DeepSpace;
    }

    public function isMoon(): bool
    {
        return false;
    }

    /**
     * No moon can form at an anomaly (assumed): reporting one as existing skips the moon roll.
     */
    public function hasMoon(): bool
    {
        return true;
    }

    public function getResources(): Resources
    {
        return new Resources(0, 0, 0, 0);
    }

    public function deductResources(Resources $resources, bool $save_planet = true): void
    {
        // Nothing to take.
    }

    public function getObjectLevel(string $machine_name): int
    {
        return 0;
    }

    public function getObjectAmount(string $machine_name): int
    {
        return 0;
    }

    public function getShipUnits(): UnitCollection
    {
        return new UnitCollection();
    }

    public function getDefenseUnits(): UnitCollection
    {
        return new UnitCollection();
    }
}
