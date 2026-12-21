<?php

namespace Tests\Feature;

use OGame\Enums\CharacterClass;
use Tests\IsolatedAccountTestCase;

/**
 * Interplanetary missiles use the General's +2 weapon levels and the defender's +2 armour levels
 * (live OGame, confidence: sim).
 */
class MissileGeneralCombatLevelsTest extends IsolatedAccountTestCase
{
    /**
     * Fire one IPM at 100 Rocket Launchers of a fresh foreign planet and return how many survive.
     */
    private function fireOneMissile(CharacterClass|null $attackerClass, CharacterClass|null $defenderClass): int
    {
        $this->playerSetResearchLevel('impulse_drive', 5);
        $this->playerSetResearchLevel('weapon_technology', 0);
        $this->planetAddUnit('interplanetary_missile', 1);

        $user = $this->planetService->getPlayer()?->getUser();
        $this->assertNotNull($user);
        $user->character_class = $attackerClass?->value;
        $user->save();

        $target = $this->createForeignPlanet();
        $target->addUnit('rocket_launcher', 100);
        $target->save();
        $defender = $target->getPlayer();
        $this->assertNotNull($defender);
        $defender->setResearchLevel('armor_technology', 0, true);
        $defenderUser = $defender->getUser();
        $defenderUser->character_class = $defenderClass?->value;
        $defenderUser->save();

        $coordinates = $target->getPlanetCoordinates();
        $response = $this->post(route('galaxy.missile-attack'), [
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
            'position' => $coordinates->position,
            'type' => 1,
            'missile_count' => 1,
            'target_priority' => 2,
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        // Let the missile arrive and process the mission.
        $this->travel(1)->hours();
        $this->get('/overview')->assertStatus(200);

        $target->reloadPlanet();

        return $target->getObjectAmount('rocket_launcher');
    }

    public function testMissileWithoutClassBonus(): void
    {
        // 12,000 damage / (2,000 / 10) armour = 60 Rocket Launchers destroyed.
        $this->assertEquals(40, $this->fireOneMissile(null, null));
    }

    public function testGeneralMissileUsesTwoExtraWeaponLevels(): void
    {
        // 12,000 · 1.2 = 14,400 damage / 200 armour = 72 destroyed.
        $this->assertEquals(28, $this->fireOneMissile(CharacterClass::GENERAL, null));
    }

    public function testGeneralDefenderUsesTwoExtraArmourLevels(): void
    {
        // 12,000 damage / (2,000 · 1.2 / 10) = 50 destroyed.
        $this->assertEquals(50, $this->fireOneMissile(null, CharacterClass::GENERAL));
    }
}
