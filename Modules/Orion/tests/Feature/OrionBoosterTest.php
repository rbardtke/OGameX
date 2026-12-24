<?php

namespace Modules\Orion\Tests\Feature;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Services\AnomalyOfferGenerator;
use Modules\Orion\Services\AnomalyScannerService;
use Modules\Orion\Services\AnomalyWaveService;
use Modules\Orion\Services\OrionBoosterService;
use OGame\Models\Resources;
use OGame\Services\ItemActivationService;
use OGame\Services\ItemService;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * Orion booster items: Anomaly Computer, Lithium Production, Orion Resource and Ship Boosters.
 */
class OrionBoosterTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    /**
     * The Orion module's tests run with the module enabled (it is off by default).
     *
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['Orion' => true];
    }

    private const int START = 1_800_000_000;

    private const string ORION_RESOURCE_40_1W = '41400eec82b57cc49093beb73c06d52f3d50fd5e';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Date::createFromTimestamp(self::START));
    }

    protected function tearDown(): void
    {
        $this->travelTo(null);
        parent::tearDown();
    }

    /**
     * A booster lasts its days; the same item extends it, another item of the same kind is refused.
     */
    public function testActivateExtendAndExpire(): void
    {
        $service = resolve(OrionBoosterService::class);
        $booster = $service->activate($this->currentUserId, 'orion_resource_booster_40', 7);
        $this->assertSame(self::START + 7 * 86400, $booster->expires_at);
        $this->assertEqualsWithDelta(1.4, $service->getResourceRewardFactor($this->currentUserId), 1e-9);

        $service->activate($this->currentUserId, 'orion_resource_booster_40', 30);
        $this->assertSame(self::START + 37 * 86400, $booster->fresh()?->expires_at);

        try {
            $service->activate($this->currentUserId, 'orion_resource_booster_10', 7);
            $this->fail('Another booster of the same kind must be refused.');
        } catch (RuntimeException) {
        }

        $this->travelTo(Date::createFromTimestamp(self::START + 37 * 86400));
        $this->assertSame(1.0, $service->getResourceRewardFactor($this->currentUserId));

        $this->expectException(InvalidArgumentException::class);
        $service->activate($this->currentUserId, 'orion_resource_booster_40', 14);
    }

    /**
     * Anomaly Computer Gold: offer levels are rolled within 100% – 140% of the scan level instead of ±20%.
     */
    public function testAnomalyComputerRaisesTheLevelRange(): void
    {
        $service = resolve(OrionBoosterService::class);
        $generator = new AnomalyOfferGenerator(new Randomizer(new Mt19937(7)));

        $plain = $service->getLevelRange($this->currentUserId);
        $levels = array_map(fn (): int => $generator->pickLevel(500, $plain), range(1, 400));
        $this->assertGreaterThanOrEqual(400, min($levels));
        $this->assertLessThanOrEqual(600, max($levels));

        $service->activate($this->currentUserId, 'anomaly_computer_gold', 30);
        $boosted = $service->getLevelRange($this->currentUserId);
        $this->assertSame([1.0, 1.4], $boosted);
        $levels = array_map(fn (): int => $generator->pickLevel(500, $boosted), range(1, 400));
        $this->assertGreaterThanOrEqual(500, min($levels));
        $this->assertLessThanOrEqual(700, max($levels));
        $this->assertGreaterThan(680, max($levels));
    }

    /**
     * Live: a reward booster adds its percent to the Control Centre bonus instead of multiplying it.
     */
    public function testRewardBoostersAddToTheControlCentreBonus(): void
    {
        $this->assertEqualsWithDelta(2.04, OrionBoosterService::combine(1.64, 1.4), 1e-12);
        $this->assertEqualsWithDelta(1.52, OrionBoosterService::combine(1.12, 1.4), 1e-12);
        $this->assertEqualsWithDelta(1.64, OrionBoosterService::combine(1.64, 1.0), 1e-12);
    }

    /**
     * Orion Resource Booster +40% (no Control Centre here, so the bonus is the full 40%): a wave pays 40% more metal, crystal and deuterium, and the listed rewards show it.
     */
    public function testResourceBoosterRaisesWhatAWavePays(): void
    {
        $waves = resolve(AnomalyWaveService::class);
        $share = new Resources(1_000_000, 500_000, 200_000, 0);
        $plain = $waves->getWavePayout($share, $this->currentUserId);

        resolve(OrionBoosterService::class)->activate($this->currentUserId, 'orion_resource_booster_40', 90);
        $boosted = $waves->getWavePayout($share, $this->currentUserId);

        $this->assertEqualsWithDelta($plain->metal->get() * 1.4, $boosted->metal->get(), 1);
        $this->assertEqualsWithDelta($plain->crystal->get() * 1.4, $boosted->crystal->get(), 1);
        $this->assertEqualsWithDelta($plain->deuterium->get() * 1.4, $boosted->deuterium->get(), 1);
    }

    /**
     * Orion Ship Booster +40%: a wave pays 40% more ships; the wave fleets themselves are sized as before.
     */
    public function testShipBoosterRaisesTheShipsAWavePays(): void
    {
        $scanner = resolve(AnomalyScannerService::class);
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $plainShare = $scanner->getShipRewardShare($this->currentUserId);
        $plainValue = $scanner->getShipValue($player, 1_000_000, 4, 'fighter_patrol', true);

        resolve(OrionBoosterService::class)->activate($this->currentUserId, 'orion_ship_booster_40', 30);

        $this->assertEqualsWithDelta($plainShare * 1.4, $scanner->getShipRewardShare($this->currentUserId), 1e-12);
        $this->assertSame($plainValue, $scanner->getShipValue($player, 1_000_000, 4, 'fighter_patrol', true));
        $this->assertSame(['light_fighter' => (int)floor(10_000 * OrionConstants::SHIP_REWARD_SHARE * 1.4 * $plainShare / OrionConstants::SHIP_REWARD_SHARE)], $scanner->getWaveShipRewards(['light_fighter' => 10_000], $scanner->getShipRewardShare($this->currentUserId)));
    }

    /**
     * Two items activated at the same moment add up: the player is locked before the running booster is read, and the
     * booster is read as it is now (not as the transaction first saw it).
     */
    public function testRunningBoosterIsReadUnderTheLock(): void
    {
        $service = resolve(OrionBoosterService::class);
        $activate = [
            'booster' => fn () => $service->activate($this->currentUserId, 'orion_resource_booster_40', 7),
            'item' => function (): void {
                resolve(ItemService::class)->add($this->currentUserId, self::ORION_RESOURCE_40_1W);
                DB::flushQueryLog();
                $player = $this->planetService->getPlayer();
                $this->assertNotNull($player);
                resolve(ItemActivationService::class)->activate($player, $this->planetService, self::ORION_RESOURCE_40_1W);
            },
        ];
        foreach ($activate as $way => $action) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $action();
            $queries = array_column(DB::getQueryLog(), 'query');
            DB::disableQueryLog();

            $find = fn (string $table): int|null => array_find_key($queries, fn (string $query): bool => str_contains($query, "from `{$table}`") && str_contains($query, 'for update'));
            $user = $find('users');
            $booster = $find('orion_boosters');
            $this->assertNotNull($user, "{$way}: the player is not locked.");
            $this->assertNotNull($booster, "{$way}: the running booster is not locked.");
            $this->assertLessThan($booster, $user, $way);
            if ($way === 'item') {
                // The player comes before the item rows, as when an item is bought and activated.
                $this->assertLessThan($find('user_items'), $user);
            }
        }
        $this->assertSame(self::START + 14 * 86400, $service->activeBooster($this->currentUserId, 'resource')?->expires_at);
    }
}
