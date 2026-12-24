<?php

namespace Tests\Feature;

use OGame\Models\Planet;
use Tests\IsolatedAccountTestCase;

class PlanetAbandonTest extends IsolatedAccountTestCase
{
    /**
     * Check that abandoning a second planet works as expected.
     */
    public function testSecondPlanetAbandon(): void
    {
        // Check that the user has at least two planets.
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player is null.');
        }
        $startPlanetCount = $player->planets->planetCount();
        $this->assertGreaterThanOrEqual(2, $startPlanetCount);
        $this->assertNotNull($this->secondPlanetService);
        $abandonedPlanetId = $this->secondPlanetService->getPlanetId();

        // Switch to second planet then abandon it.
        $this->get('/overview?cp=' . $abandonedPlanetId);
        $response = $this->post('/ajax/planet-abandon/abandon', [
            '_token' => csrf_token(),
            'password' => 'password',
        ]);
        $response->assertStatus(200);
        $this->assertStringContainsString('Planet has been abandoned successfully!', (string)$response->getContent());

        // Soft-delete: row remains with destroyed flag.
        $abandonedRow = Planet::find($abandonedPlanetId);
        $this->assertNotNull($abandonedRow);
        $this->assertGreaterThan(0, (int) $abandonedRow->destroyed);

        // Reload player to get updated planet count.
        $player->load($player->getId());
        // Check that the user now has one less planet.
        $this->assertEquals($startPlanetCount - 1, $player->planets->planetCount());
    }

    /**
     * The whole way through the abandon window, password and confirmation included, abandons the selected planet and
     * leaves the homeworld alone.
     */
    public function testConfirmedAbandonTakesTheSelectedPlanet(): void
    {
        $this->assertNotNull($this->secondPlanetService);
        $colony = $this->secondPlanetService;
        $this->get('/overview?cp=' . $colony->getPlanetId());

        $window = (string)$this->get('/overlay/planet-abandon')->assertStatus(200)->getContent();
        $this->assertStringContainsString('name="planetId" value="' . $colony->getPlanetId() . '"', $window);

        $form = ['_token' => csrf_token(), 'password' => 'password', 'planetId' => $colony->getPlanetId()];
        $this->post('/ajax/planet-abandon/abandon-confirm', $form)->assertStatus(200)
            ->assertSee('[' . $colony->getPlanetCoordinates()->asString() . ']');
        // Without the planet from the window: the password check must not change the selected planet.
        unset($form['planetId']);
        $this->post('/ajax/planet-abandon/abandon', $form)->assertStatus(200)->assertSee('Planet has been abandoned successfully!');

        $this->assertGreaterThan(0, (int)Planet::findOrFail($colony->getPlanetId())->destroyed);
        $this->assertSame(0, (int)Planet::findOrFail($this->planetService->getPlanetId())->destroyed);
    }

    /**
     * Switching to another planet while the window is open does not change what is abandoned, and a planet of
     * somebody else is refused.
     */
    public function testAbandonsThePlanetTheWindowWasOpenedFor(): void
    {
        $this->assertNotNull($this->secondPlanetService);
        $colonyId = $this->secondPlanetService->getPlanetId();
        $this->get('/overview?cp=' . $this->planetService->getPlanetId());

        $form = ['_token' => csrf_token(), 'password' => 'password'];
        $foreign = Planet::where('user_id', '!=', $this->currentUserId)->value('id') ?? 0;
        $this->post('/ajax/planet-abandon/abandon', $form + ['planetId' => $foreign])->assertStatus(404);

        $this->post('/ajax/planet-abandon/abandon', $form + ['planetId' => $colonyId])->assertStatus(200);
        $this->assertGreaterThan(0, (int)Planet::findOrFail($colonyId)->destroyed);
        $this->assertSame(0, (int)Planet::findOrFail($this->planetService->getPlanetId())->destroyed);
    }

    /**
     * Check that abandoning the only remaining planet fails.
     */
    public function testFirstPlanetAbandonFail(): void
    {
        // Check that the user has at least two planets.
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player is null.');
        }
        $startPlanetCount = $player->planets->planetCount();
        if ($startPlanetCount >= 2) {
            // Abandon all planets except the first one.
            foreach ($player->planets->all() as $planet) {
                if ($planet->getPlanetId() !== $this->planetService->getPlanetId()) {
                    $response = $this->post('/ajax/planet-abandon/abandon', [
                        '_token' => csrf_token(),
                        'password' => 'password',
                    ]);
                    $response->assertStatus(200);
                    $this->assertStringContainsString('Planet has been abandoned successfully!', (string)$response->getContent());
                }
            }
        }

        // Reload player to get updated planet count.
        $player->load($player->getId());
        // Check that the user now has only one planet.
        $this->assertEquals(1, $player->planets->planetCount());

        // Attempt to abandon the only remaining planet.
        $response = $this->post('/ajax/planet-abandon/abandon', [
            '_token' => csrf_token(),
            'password' => 'password',
        ]);

        // Assert that response is HTTP 200 but contains error message.
        $response->assertStatus(200);
        $this->assertStringContainsString('Cannot abandon only remaining planet', (string)$response->getContent());
    }
}
