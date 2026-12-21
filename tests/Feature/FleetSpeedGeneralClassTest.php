<?php

namespace Tests\Feature;

use OGame\Enums\CharacterClass;
use Tests\IsolatedAccountTestCase;

class FleetSpeedGeneralClassTest extends IsolatedAccountTestCase
{
    /**
     * Test that General class can use 5% fleet speed.
     */
    public function testGeneralClassCanUse5PercentFleetSpeed(): void
    {
        // Set user character class to General
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player not found.');
        }
        $user = $player->getUser();
        $user->character_class = CharacterClass::GENERAL->value;
        $user->save();

        // Add a ship to the planet
        $this->planetAddUnit('light_fighter', 1);

        // Test data for fleet dispatch with 5% speed
        $fleetData = [
            'galaxy' => 1,
            'system' => 2,
            'position' => 1,
            'type' => 1,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            'mission' => 3, // Transport mission
            'speed' => 0.5, // 5% speed
            'holdingtime' => 0,
            'token' => csrf_token(),
            'am202' => ['light_fighter' => 1],
        ];

        // This should not throw a validation error for General class
        $response = $this->postJson('/ajax/fleet/dispatch/send-fleet', $fleetData);

        // Should not return validation error for speed
        $response->assertStatus(200);
        $response->assertJsonMissing(['errors' => [['message' => 'Fleet speed must be between 5% and 100% in 5% increments.', 'error' => 140020]]]);
    }

    /**
     * Test that non-General class cannot use 5% fleet speed.
     */
    public function testNonGeneralClassCannotUse5PercentFleetSpeed(): void
    {
        // Ensure user is not General class (default is no class)
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player not found.');
        }
        $user = $player->getUser();
        $user->character_class = null;
        $user->save();

        // Add a ship to the planet
        $this->planetAddUnit('light_fighter', 1);

        // Test data for fleet dispatch with 5% speed
        $fleetData = [
            'galaxy' => 1,
            'system' => 2,
            'position' => 1,
            'type' => 1,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            'mission' => 3, // Transport mission
            'speed' => 0.5, // 5% speed
            'holdingtime' => 0,
            'token' => csrf_token(),
            'am202' => ['light_fighter' => 1],
        ];

        // This should throw a validation error for non-General class
        $response = $this->postJson('/ajax/fleet/dispatch/send-fleet', $fleetData);

        // Should return validation error for speed
        $response->assertStatus(200);
        $response->assertJsonFragment(['errors' => [['message' => 'Fleet speed must be between 10% and 100% in 10% increments.', 'error' => 140020]]]);
    }

    /**
     * Test that Collector class cannot use 5% fleet speed.
     */
    public function testCollectorClassCannotUse5PercentFleetSpeed(): void
    {
        // Set user character class to Collector
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player not found.');
        }
        $user = $player->getUser();
        $user->character_class = CharacterClass::COLLECTOR->value;
        $user->save();

        // Add a ship to the planet
        $this->planetAddUnit('light_fighter', 1);

        // Test data for fleet dispatch with 5% speed
        $fleetData = [
            'galaxy' => 1,
            'system' => 2,
            'position' => 1,
            'type' => 1,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            'mission' => 3, // Transport mission
            'speed' => 0.5, // 5% speed
            'holdingtime' => 0,
            'token' => csrf_token(),
            'am202' => ['light_fighter' => 1],
        ];

        // This should throw a validation error for Collector class
        $response = $this->postJson('/ajax/fleet/dispatch/send-fleet', $fleetData);

        // Should return validation error for speed
        $response->assertStatus(200);
        $response->assertJsonFragment(['errors' => [['message' => 'Fleet speed must be between 10% and 100% in 10% increments.', 'error' => 140020]]]);
    }

    /**
     * Test that Discoverer class cannot use 5% fleet speed.
     */
    public function testDiscovererClassCannotUse5PercentFleetSpeed(): void
    {
        // Set user character class to Discoverer
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player not found.');
        }
        $user = $player->getUser();
        $user->character_class = CharacterClass::DISCOVERER->value;
        $user->save();

        // Add a ship to the planet
        $this->planetAddUnit('light_fighter', 1);

        // Test data for fleet dispatch with 5% speed
        $fleetData = [
            'galaxy' => 1,
            'system' => 2,
            'position' => 1,
            'type' => 1,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            'mission' => 3, // Transport mission
            'speed' => 0.5, // 5% speed
            'holdingtime' => 0,
            'token' => csrf_token(),
            'am202' => ['light_fighter' => 1],
        ];

        // This should throw a validation error for Discoverer class
        $response = $this->postJson('/ajax/fleet/dispatch/send-fleet', $fleetData);

        // Should return validation error for speed
        $response->assertStatus(200);
        $response->assertJsonFragment(['errors' => [['message' => 'Fleet speed must be between 10% and 100% in 10% increments.', 'error' => 140020]]]);
    }

    /**
     * Speeds a player may send at, as sent by the fleet page (1 = 10%, 10 = 100%).
     *
     * @param array<int, float> $speeds
     * @return array<int, float>
     */
    private function dispatchSpeeds(CharacterClass|null $class, array $speeds): array
    {
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player not found.');
        }
        $user = $player->getUser();
        $user->character_class = $class?->value;
        $user->save();

        $this->planetAddUnit('light_fighter', count($speeds));
        $this->playerSetResearchLevel('computer_technology', 20);

        $accepted = [];
        foreach ($speeds as $speed) {
            $response = $this->postJson('/ajax/fleet/dispatch/send-fleet', [
                'galaxy' => 1,
                'system' => 2,
                'position' => 1,
                'type' => 1,
                'metal' => 0,
                'crystal' => 0,
                'deuterium' => 0,
                'mission' => 3,
                'speed' => $speed,
                'holdingtime' => 0,
                'token' => csrf_token(),
                'am204' => 1,
            ]);
            $response->assertStatus(200);
            $errors = $response->json('errors') ?? [];
            $speedRejected = false;
            foreach ($errors as $error) {
                if (str_starts_with((string)($error['message'] ?? ''), 'Fleet speed must be')) {
                    $speedRejected = true;
                }
            }
            if (!$speedRejected) {
                $accepted[] = $speed;
            }
        }

        return $accepted;
    }

    /**
     * Non-Generals fly in 10% steps only (live OGame, confidence: sim).
     */
    public function testNonGeneralClassUsesTenPercentSteps(): void
    {
        $accepted = $this->dispatchSpeeds(CharacterClass::COLLECTOR, [0.5, 1.0, 1.5, 2.0, 5.5, 9.5, 10.0]);
        $this->assertSame([1.0, 2.0, 10.0], $accepted);
    }

    /**
     * Generals fly in 5% steps from 5% (live OGame, confidence: sim).
     */
    public function testGeneralClassUsesFivePercentSteps(): void
    {
        $accepted = $this->dispatchSpeeds(CharacterClass::GENERAL, [0.5, 1.0, 1.5, 5.5, 9.5, 10.0, 1.3]);
        $this->assertSame([0.5, 1.0, 1.5, 5.5, 9.5, 10.0], $accepted);
    }

    /**
     * Test that General class can still use normal speed ranges.
     */
    public function testGeneralClassCanUseNormalSpeedRanges(): void
    {
        // Set user character class to General
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player not found.');
        }
        $user = $player->getUser();
        $user->character_class = CharacterClass::GENERAL->value;
        $user->save();

        // Add a ship to the planet
        $this->planetAddUnit('light_fighter', 1);

        // Test data for fleet dispatch with 10% speed (minimum normal speed)
        $fleetData = [
            'galaxy' => 1,
            'system' => 2,
            'position' => 1,
            'type' => 1,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            'mission' => 3, // Transport mission
            'speed' => 1.0, // 10% speed
            'holdingtime' => 0,
            'token' => csrf_token(),
            'am202' => ['light_fighter' => 1],
        ];

        // This should work fine for General class
        $response = $this->postJson('/ajax/fleet/dispatch/send-fleet', $fleetData);

        // Should not return validation error for speed
        $response->assertStatus(200);
        $response->assertJsonMissing(['errors' => [['message' => 'Fleet speed must be between 5% and 100% in 5% increments.', 'error' => 140020]]]);
    }
}
