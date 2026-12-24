<?php

namespace Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OGame\Factories\PlanetServiceFactory;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use PHPUnit\Framework\Attributes\TestWith;
use Route;
use Tests\IsolatedAccountTestCase;

/**
 * Feature tests for missile attack functionality.
 *
 * NOTE: These tests are simplified due to test infrastructure limitations.
 * Full integration testing should be done manually or with additional test helpers.
 */
class MissileAttackFeatureTest extends IsolatedAccountTestCase
{
    public function testMissileAttackRouteExists(): void
    {
        // Verify the route is registered
        $this->assertTrue(Route::has('galaxy.missile-attack'));
    }

    public function testMissileAttackOverlayRouteExists(): void
    {
        // Verify the overlay route is registered
        $this->assertTrue(Route::has('galaxy.missile-attack.overlay'));
    }

    public function testDestroyRocketsRouteExists(): void
    {
        // Verify the destroy rockets route is registered
        $this->assertTrue(Route::has('facilities.destroy-rockets'));
    }

    public function testValidationNoMissiles(): void
    {
        // Try to launch without missiles
        $response = $this->post(route('galaxy.missile-attack'), [
            'galaxy' => 1,
            'system' => 102,
            'position' => 5,
            'type' => 1,
            'missile_count' => 5,
            'target_priority' => 0,
        ]);

        $response->assertStatus(400);
        $response->assertJson(['success' => false]);
    }

    /**
     * Another launch from the same planet takes missiles after this request counted them: the missiles are paid for as
     * they are when the launch happens.
     *
     * @param int $left Missiles the other launch leaves behind.
     */
    private function launchWhileOthersAreFired(int $missiles, int $left, int $launch): TestResponse
    {
        $this->playerSetResearchLevel('impulse_drive', 5);
        $this->planetAddUnit('interplanetary_missile', $missiles);
        $target = $this->createForeignPlanet()->getPlanetCoordinates();

        // The request looks the target up itself; that is the moment the other launch happens.
        resolve(PlanetServiceFactory::class)->flush();
        $fired = false;
        DB::listen(function (QueryExecuted $query) use (&$fired, $left, $target): void {
            $isTargetLookup = str_starts_with($query->sql, 'select * from `planets` where `galaxy` = ?')
                && array_slice(array_map(intval(...), $query->bindings), 0, 3) === [$target->galaxy, $target->system, $target->position];
            if (!$fired && $isTargetLookup) {
                $fired = true;
                Planet::where('id', $this->planetService->getPlanetId())->update(['interplanetary_missile' => $left]);
            }
        });

        $response = $this->post(route('galaxy.missile-attack'), [
            'galaxy' => $target->galaxy,
            'system' => $target->system,
            'position' => $target->position,
            'type' => 1,
            'missile_count' => $launch,
            'target_priority' => 0,
        ]);
        $this->assertTrue($fired, 'The other launch did not happen.');

        return $response;
    }

    public function testMissilesFiredMeanwhileCannotBeLaunchedAgain(): void
    {
        $response = $this->launchWhileOthersAreFired(5, 0, 5);

        $response->assertStatus(400)->assertJson(['success' => false, 'error' => __('t_ingame.galaxy.not_enough_missiles')]);
        $this->assertSame(0, FleetMission::where('user_id', $this->currentUserId)->count(), 'missiles were launched for free');
        $this->assertSame(0, (int)Planet::findOrFail($this->planetService->getPlanetId())->interplanetary_missile);
    }

    public function testMissilesFiredMeanwhileDoNotComeBack(): void
    {
        $response = $this->launchWhileOthersAreFired(5, 2, 2);

        $response->assertStatus(200)->assertJson(['success' => true]);
        $this->assertSame(2, (int)FleetMission::where('user_id', $this->currentUserId)->sole()->interplanetary_missile);
        $this->assertSame(0, (int)Planet::findOrFail($this->planetService->getPlanetId())->interplanetary_missile);
    }

    /**
     * Nobody attacks a player in vacation mode, and nobody attacks from it.
     */
    #[TestWith([true, 'This player is in vacation mode!'])]
    #[TestWith([false, 'You cannot send missions while in vacation mode!'])]
    public function testNoMissilesToOrFromVacationMode(bool $targetOnVacation, string $error): void
    {
        $this->playerSetResearchLevel('impulse_drive', 5);
        $this->planetAddUnit('interplanetary_missile', 5);
        $foreignPlanet = $this->createForeignPlanet();
        $player = ($targetOnVacation ? $foreignPlanet : $this->planetService)->getPlayer();
        $this->assertNotNull($player);
        $player->activateVacationMode();
        $target = $foreignPlanet->getPlanetCoordinates();

        $response = $this->post(route('galaxy.missile-attack'), [
            'galaxy' => $target->galaxy,
            'system' => $target->system,
            'position' => $target->position,
            'type' => 1,
            'missile_count' => 5,
            'target_priority' => 0,
        ]);

        $response->assertStatus(403)->assertJson(['success' => false, 'error' => __($error)]);
        $this->assertSame(0, FleetMission::where('user_id', $this->currentUserId)->count(), 'missiles were launched');
        $this->assertSame(5, (int)Planet::findOrFail($this->planetService->getPlanetId())->interplanetary_missile);
    }
}
