<?php

namespace Modules\Orion\Tests\Feature;

use Exception;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Services\LithiumService;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * Account-wide Lithium: hourly rate, storage cap, credit and debit.
 */
class LithiumServiceTest extends IsolatedAccountTestCase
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

    private LithiumService $lithiumService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lithiumService = resolve(LithiumService::class);
    }

    /**
     * floor(15.36 × L × 1.1^L × economy speed), live: IAS 27 at speed 10 converts 54,369 per hour.
     */
    public function testLithiumPerHourMatchesLiveValue(): void
    {
        resolve(SettingsService::class)->set('economy_speed', 10);
        $this->assertSame(54369, $this->lithiumService->getLithiumPerHourAtLevel(27));
    }

    /**
     * The same formula at speed 1 and other levels.
     */
    public function testLithiumPerHourAtSpeedOne(): void
    {
        resolve(SettingsService::class)->set('economy_speed', 1);
        $this->assertSame(0, $this->lithiumService->getLithiumPerHourAtLevel(0));
        // 15.36 × 1 × 1.1 = 16.896
        $this->assertSame(16, $this->lithiumService->getLithiumPerHourAtLevel(1));
        // 15.36 × 10 × 1.1^10 = 398.39...
        $this->assertSame(398, $this->lithiumService->getLithiumPerHourAtLevel(10));
        // 15.36 × 27 × 1.1^27 = 5,436.98...
        $this->assertSame(5436, $this->lithiumService->getLithiumPerHourAtLevel(27));
    }

    /**
     * Storage = 168 × Lithium per hour of all scanners at 100% (live: 137,009,880 = 168 × 815,535 with
     * fifteen scanners at level 27, speed 10).
     */
    public function testStorageCapacityMatchesLiveValue(): void
    {
        resolve(SettingsService::class)->set('economy_speed', 10);
        while (count($this->lithiumService->getScannerLevels($this->currentUserId)) < 15) {
            $this->createPlanetAtSafeCoordinate($this->currentUserId, 4, 15);
        }
        Planet::where('user_id', $this->currentUserId)->update([OrionConstants::IAS_MACHINE_NAME => 27]);

        $this->assertSame(815535, $this->lithiumService->getLithiumPerHourOfAllScanners($this->currentUserId));
        $this->assertSame(137009880, $this->lithiumService->getStorageCapacity($this->currentUserId));
    }

    /**
     * Without scanners there is no storage.
     */
    public function testNoScannerMeansNoStorage(): void
    {
        $this->assertSame(0, $this->lithiumService->getStorageCapacity($this->currentUserId));
    }

    /**
     * credit() stops at the storage cap and returns what was credited.
     */
    public function testCreditRespectsStorageCap(): void
    {
        resolve(SettingsService::class)->set('economy_speed', 1);
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 1);
        // Capacity 168 × 16 = 2,688.
        $this->assertSame(2688, $this->lithiumService->getStorageCapacity($this->currentUserId));

        $user = $this->getUser();
        $this->assertSame(2000, $this->lithiumService->credit($user, 2000));
        $this->assertSame(688, $this->lithiumService->credit($user, 1000));
        $this->assertSame(0, $this->lithiumService->credit($user, 1));

        $this->assertSame(2688, $user->lithium);
        $this->assertSame(2688, $this->getUser()->lithium);
    }

    /**
     * creditIgnoringCap() may exceed the storage (rewards, live).
     */
    public function testCreditIgnoringCapExceedsStorage(): void
    {
        $user = $this->getUser();
        $this->lithiumService->creditIgnoringCap($user, 5000);

        $this->assertSame(5000, $this->getUser()->lithium);
        $this->assertSame(0, $this->lithiumService->getStorageCapacity($this->currentUserId));
    }

    /**
     * debit() takes Lithium and refuses more than the balance.
     */
    public function testDebit(): void
    {
        $user = $this->getUser();
        $this->lithiumService->creditIgnoringCap($user, 500);
        $this->lithiumService->debit($user, 200);
        $this->assertSame(300, $this->getUser()->lithium);
        $this->assertTrue($this->lithiumService->canAfford($user, 300));
        $this->assertFalse($this->lithiumService->canAfford($user, 301));

        $this->expectException(Exception::class);
        $this->lithiumService->debit($user, 301);
    }

    /**
     * A later save of a stale user model does not overwrite the balance.
     */
    public function testStaleUserSaveDoesNotOverwriteBalance(): void
    {
        $stale = $this->getUser();
        $this->lithiumService->creditIgnoringCap($this->getUser(), 700);

        $stale->username = $stale->username . 'x';
        $stale->save();

        $this->assertSame(700, $this->getUser()->lithium);
    }

    private function getUser(): User
    {
        $user = User::find($this->currentUserId);
        if ($user === null) {
            $this->fail('User not found.');
        }

        return $user;
    }
}
