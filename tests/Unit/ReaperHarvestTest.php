<?php

namespace Tests\Unit;

use OGame\GameMissions\AttackMission;
use OGame\Models\Resources;
use PHPUnit\Framework\TestCase;

class ReaperHarvestTest extends TestCase
{
    /**
     * Each side takes the limit's share of every resource of the whole field, floored.
     */
    public function testShareOfWholeField(): void
    {
        $debris = new Resources(100001, 50001, 10001, 0);

        $harvest = AttackMission::reaperHarvest($debris, 0.25, 1000000);
        $this->assertEquals([25000, 12500, 2500], [$harvest->metal->get(), $harvest->crystal->get(), $harvest->deuterium->get()]);

        // The defender's share is also taken from the whole field, not from what the attacker left.
        $harvest = AttackMission::reaperHarvest($debris, 0.4, 1000000);
        $this->assertEquals([40000, 20000, 4000], [$harvest->metal->get(), $harvest->crystal->get(), $harvest->deuterium->get()]);
    }

    /**
     * The harvest is fitted into the surviving Reapers' cargo.
     */
    public function testLimitedByReaperCargo(): void
    {
        $harvest = AttackMission::reaperHarvest(new Resources(400000, 200000, 0, 0), 0.25, 30000);

        $this->assertEquals(30000, $harvest->sum());
        $this->assertEquals(0, AttackMission::reaperHarvest(new Resources(400000, 0, 0, 0), 0.25, 0)->sum());
        $this->assertEquals(0, AttackMission::reaperHarvest(new Resources(400000, 0, 0, 0), 0.0, 30000)->sum());
    }
}
