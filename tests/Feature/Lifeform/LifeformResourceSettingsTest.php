<?php

namespace Tests\Feature\Lifeform;

use Illuminate\Support\Facades\Date;
use OGame\Enums\CharacterClass;
use OGame\Enums\LifeformSpecies;
use OGame\Enums\Officer;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Planet;
use OGame\Models\ProductionIndex;
use OGame\Models\Resources;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Resource settings page of a Rock'tal planet, as live OGame shows it: each building row with its own production
 * only, consumption after the Disruption Chamber's cut, one row per lifeform building, a Lifeform Tech Bonus row
 * and the energy total as "net/production". Energy values are a live planet's (Metal 46, Crystal 37, Deuterium 41,
 * Solar 31, Fusion 15 at 60% with Energy Technology 23, 3,078 satellites at 57 °C, 1,100 crawlers, all officers).
 */
class LifeformResourceSettingsTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        resolve(SettingsService::class)->set('lifeforms_enabled', 1);

        resolve(SettingsService::class)->set('lifeform_population_required', 0);

        $player = resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
        $user = $player->getUser();
        $user->character_class = CharacterClass::DISCOVERER->value;
        $user->save();
        foreach (Officer::cases() as $officer) {
            $player->setOfficerUntil($officer, Date::now()->addDays(7));
        }

        Planet::where('id', $this->planetService->getPlanetId())->update(['temp_max' => 57, 'temp_min' => 17]);

        $this->planetSetObjectLevel('metal_mine', 46);
        $this->planetSetObjectLevel('crystal_mine', 37);
        $this->planetSetObjectLevel('deuterium_synthesizer', 41);
        $this->planetSetObjectLevel('solar_plant', 31);
        $this->planetSetObjectLevel('fusion_plant', 15);
        $this->planetSetObjectLevel('metal_store', 20);
        $this->planetSetObjectLevel('crystal_store', 20);
        $this->planetSetObjectLevel('deuterium_store', 20);
        $this->planetAddUnit('solar_satellite', 3078);
        $this->planetAddUnit('crawler', 1100);
        $this->playerSetResearchLevel('energy_technology', 23);
        $this->playerSetResearchLevel('plasma_technology', 20);

        $this->planetService->setBuildingPercent(12, 6);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        // Rune Technologium, Oriktorium and Mineral Research Centre are left out so that energy stays positive
        // without the alliance class (production factor 100%).
        foreach ([12104 => 16, 12106 => 20, 12107 => 29, 12108 => 11, 12109 => 11, 12110 => 13] as $id => $level) {
            $this->planetService->setLifeformLevel($id, $level);
        }
    }

    public function testRowsMatchLive(): void
    {
        $response = $this->get(route('resources.settings'));
        $response->assertStatus(200);

        /** @var array<int, array{title: string, production: Resources}> $resourceRows */
        $resourceRows = $response->viewData('building_resource_rows');
        [$metalMine, $crystalMine, $deuteriumMine] = array_map(fn (array $row) => $row['production'], $resourceRows);

        // Consumption after the Disruption Chamber's 14.5% cut.
        $this->assertSame(-31534.0, $metalMine->energy->get());
        $this->assertSame(-10756.0, $crystalMine->energy->get());
        $this->assertSame(-34903.0, $deuteriumMine->energy->get());

        // Energy sources without officer bonuses (those have their own rows).
        $energy = [];
        foreach (array_merge($response->viewData('building_energy_rows'), $response->viewData('unit_energy_rows')) as $row) {
            $energy[$row['title']] = $row['production']->energy->get();
        }
        $this->assertSame(['Solar Plant' => 11900.0, 'Fusion Reactor' => 10952.0, 'Solar Satellite' => 98496.0], $energy);

        /** @var ProductionIndex $total */
        $total = $response->viewData('production_total');
        $this->assertSame(12134, (int)floor($total->engineer->energy->get()));
        $this->assertSame(2426, (int)floor($total->commanding_staff->energy->get()));
        $this->assertSame(-42408.0, $total->crawler->energy->get());

        // A mine row is its base only: plasma has its own row (20% of the metal base).
        $this->assertSame(floor($metalMine->metal->get() * 0.2), floor($total->plasma_technology->metal->get()));

        $lifeform = [];
        foreach ($response->viewData('lifeform_rows') as $row) {
            $lifeform[$row['title']] = [$row['level'], $row['production']->metal->get(), $row['production']->crystal->get(), $row['production']->deuterium->get(), $row['production']->energy->get()];
        }
        $this->assertSame([
            'Rune Technologium' => [0, 0.0, 0.0, 0.0, 0.0],
            'Rune Forge' => [16, 0.0, 0.0, 0.0, -33300.0],
            'Oriktorium' => [0, 0.0, 0.0, 0.0, 0.0],
            'Magma Forge' => [20, floor($metalMine->metal->get() * 0.4), 0.0, 0.0, -4600.0],
            'Disruption Chamber' => [29, 0.0, 0.0, 0.0, 52786.0],
            'Megalith' => [11, 0.0, 0.0, 0.0, -13484.0],
            'Crystal Refinery' => [11, 0.0, floor($crystalMine->crystal->get() * 0.22), 0.0, -2414.0],
            'Deuterium Synthesiser' => [13, 0.0, 0.0, floor($deuteriumMine->deuterium->get() * 0.26), -3453.0],
            'Mineral Research Centre' => [0, 0.0, 0.0, 0.0, 0.0],
            'Advanced Recycling Plant' => [0, 0.0, 0.0, 0.0, 0.0],
        ], $lifeform);

        // Production 121,348 * (1 + 10% + 2% + 43.5%) = 188,696; the net total is shown before it.
        $this->assertSame(188696.0, (float)$response->viewData('energy_production_total'));
        $net = (int)$total->total->energy->get();
        $response->assertSee(number_format($net) . '/188,696', false);

        // Live row order.
        $response->assertSeeInOrder([
            'Basic Income', 'Metal Mine', 'Crystal Mine', 'Deuterium Synthesizer', 'Solar Plant', 'Fusion Reactor',
            'Rune Technologium', 'Rune Forge', 'Oriktorium', 'Magma Forge', 'Disruption Chamber', 'Megalith',
            'Crystal Refinery', 'Deuterium Synthesiser', 'Mineral Research Centre', 'Advanced Recycling Plant',
            'Solar Satellite', 'Crawler', 'Plasma Technology', 'Items', 'Engineer', 'Geologist', 'Commanding Staff',
            'Discoverer', 'Alliance Class', 'Lifeform Tech Bonus', 'Storage capacity', 'Total per hour',
        ], false);
        $response->assertSee('Crawler (Number: 992/992)', false);
        $response->assertSee('Solar Satellite', false);
        $response->assertSee('3,078', false);
        $response->assertSee('Lifeform Tech Bonus', false);
        $response->assertSee('Discoverer', false);
    }

    public function testNoLifeformRowsWhenLifeformsAreOff(): void
    {
        resolve(SettingsService::class)->set('lifeforms_enabled', 0);

        $response = $this->get(route('resources.settings'));
        $response->assertStatus(200);
        $this->assertSame([], $response->viewData('lifeform_rows'));
        $response->assertDontSee('Lifeform Tech Bonus', false);
    }
}
