<?php

namespace Tests\Feature\Lifeform;

use OGame\Enums\LifeformSpecies;
use OGame\Facades\AppUtil;
use OGame\Factories\PlayerServiceFactory;
use OGame\Services\LifeformService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * All Lifeform Player Bonuses page: opened from the resource settings page, with the XP bonuses, the global tech
 * bonuses and their per-planet breakdown, ship bonuses and cost/time reductions. Percentages are truncated to two
 * decimals as live shows them (XP 92: 9.19%).
 */
class LifeformBonusesPageTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        resolve(SettingsService::class)->set('lifeforms_enabled', 1);

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
    }

    public function testPercentagesAreTruncatedAsLive(): void
    {
        // XP levels 46, 92, 93, 95 and 96 at 0.1% per level (live: 4.59%, 9.19%, 9.3%, 9.5%, 9.6%).
        $this->assertSame('4.59%', AppUtil::formatPercentTruncated(46 * 0.001));
        $this->assertSame('9.19%', AppUtil::formatPercentTruncated(92 * 0.001));
        $this->assertSame('9.3%', AppUtil::formatPercentTruncated(93 * 0.001));
        $this->assertSame('9.5%', AppUtil::formatPercentTruncated(95 * 0.001));
        $this->assertSame('9.6%', AppUtil::formatPercentTruncated(96 * 0.001));
        $this->assertSame('0%', AppUtil::formatPercentTruncated(0.0));
    }

    public function testPageShowsBonusesAndBreakdown(): void
    {
        $player = resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
        resolve(LifeformService::class)->setXpLevel($player, LifeformSpecies::Kaelesh, 92);

        $this->planetService->setLifeformSpecies(LifeformSpecies::Kaelesh);
        // Gravitation Sensors (slot 15) 6: 0.1% * 6 * 1.092 = 0.6552% -> 0.65%.
        $this->planetService->setLifeformLevel(14215, 6);

        $this->get(route('resources.settings'))->assertStatus(200)->assertSee(route('resources.lifeformbonuses'));

        $response = $this->get(route('resources.lifeformbonuses'));
        $response->assertStatus(200)
            ->assertSee('All Lifeform Player Bonuses')
            ->assertSee('Bonus: 9.19%')
            ->assertSeeInOrder(['Dark Matter Discovery Bonus', '0.65%', 'Slot 15', 'Level 6', 'Gravitation Sensors', '0.65%'])
            ->assertSeeInOrder(['Ship bonuses', 'Light Fighter', 'Espionage Probe', 'Defensive bonuses', 'Cost and time reduction', 'Plasma Technology', 'Lifeform Development', 'Character class bonuses', 'Misc.']);
    }

    public function testPageIsHiddenWithoutLifeforms(): void
    {
        resolve(SettingsService::class)->set('lifeforms_enabled', 0);

        $this->get(route('resources.lifeformbonuses'))->assertStatus(404);
        $this->get(route('resources.settings'))->assertStatus(200)->assertDontSee(route('resources.lifeformbonuses'));
    }
}
