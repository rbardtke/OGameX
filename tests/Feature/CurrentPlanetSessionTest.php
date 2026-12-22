<?php

namespace Tests\Feature;

use OGame\Models\User;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * The selected planet belongs to the login session, not the account: a new login starts on the
 * homeworld and two sessions of one player do not change each other's planet.
 */
class CurrentPlanetSessionTest extends IsolatedAccountTestCase
{
    private function assertPageOnPlanet(int $planetId): void
    {
        $response = $this->get('/overview');
        $response->assertStatus(200);
        $response->assertSee('<meta name="ogame-planet-id" content="' . $planetId . '"/>', false);
    }

    public function testSwitchingPlanetsKeepsTheSelectionForTheSession(): void
    {
        $this->assertNotNull($this->secondPlanetService);
        $secondPlanetId = $this->secondPlanetService->getPlanetId();

        $this->get('/overview?cp=' . $secondPlanetId)->assertStatus(200);

        $this->assertPageOnPlanet($secondPlanetId);
        $this->assertSame(
            ['user' => $this->currentUserId, 'planet' => $secondPlanetId],
            session(PlayerService::CURRENT_PLANET_SESSION_KEY)
        );
    }

    public function testNewLoginStartsOnTheHomeworld(): void
    {
        $this->assertNotNull($this->secondPlanetService);
        $this->get('/overview?cp=' . $this->secondPlanetService->getPlanetId())->assertStatus(200);

        $user = User::findOrFail($this->currentUserId);
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();

        $this->assertPageOnPlanet($this->planetService->getPlanetId());
    }

    public function testLoginDropsASelectionLeftInTheSession(): void
    {
        $this->assertNotNull($this->secondPlanetService);
        $this->get('/overview?cp=' . $this->secondPlanetService->getPlanetId())->assertStatus(200);

        // Logging in again without logging out first still starts on the homeworld.
        $user = User::findOrFail($this->currentUserId);
        $this->post('/logout');
        session()->put(PlayerService::CURRENT_PLANET_SESSION_KEY, [
            'user' => $this->currentUserId,
            'planet' => $this->secondPlanetService->getPlanetId(),
        ]);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();

        $this->assertNull(session(PlayerService::CURRENT_PLANET_SESSION_KEY));
        $this->assertPageOnPlanet($this->planetService->getPlanetId());
    }

    public function testAnotherSessionKeepsItsOwnPlanet(): void
    {
        $this->assertNotNull($this->secondPlanetService);
        $storedBefore = User::findOrFail($this->currentUserId)->planet_current;
        $this->get('/overview?cp=' . $this->secondPlanetService->getPlanetId())->assertStatus(200);

        // The account itself is not changed by switching planets.
        $this->assertSame($storedBefore, User::findOrFail($this->currentUserId)->planet_current);

        // A second device: the same player, a session of its own.
        session()->flush();
        $this->actingAs(User::findOrFail($this->currentUserId));

        $this->assertPageOnPlanet($this->planetService->getPlanetId());
    }

    public function testASelectionOfAnotherPlayerIsIgnored(): void
    {
        $this->assertNotNull($this->secondPlanetService);
        session()->put(PlayerService::CURRENT_PLANET_SESSION_KEY, [
            'user' => $this->currentUserId + 100000,
            'planet' => $this->secondPlanetService->getPlanetId(),
        ]);

        $this->assertPageOnPlanet($this->planetService->getPlanetId());
    }
}
