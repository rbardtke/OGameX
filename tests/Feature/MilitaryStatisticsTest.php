<?php

namespace Tests\Feature;

use OGame\Models\User;
use OGame\Services\MilitaryStatisticsService;
use Tests\IsolatedAccountTestCase;

/**
 * The military points a player lost and destroyed, as fights, expeditions and the scrap merchant add them.
 */
class MilitaryStatisticsTest extends IsolatedAccountTestCase
{
    /**
     * Two missions of one player that end at the same time both count: the points are added to what the database has,
     * not to what the mission loaded.
     */
    public function testPointsAreAddedToTheStoredTotals(): void
    {
        $statistics = resolve(MilitaryStatisticsService::class);
        $loaded = User::findOrFail($this->currentUserId);
        User::whereKey($this->currentUserId)->update(['military_units_lost_points' => 100, 'military_units_destroyed_points' => 1000]);

        $statistics->addLostPoints($loaded, 50);
        $statistics->addDestroyedPoints($loaded, 70);
        $statistics->addLostPoints($loaded, 0);
        $statistics->addDestroyedPoints($loaded, 0);

        $stored = User::findOrFail($this->currentUserId);
        $this->assertSame(150, (int)$stored->military_units_lost_points);
        $this->assertSame(1070, (int)$stored->military_units_destroyed_points);
    }
}
