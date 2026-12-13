<?php

namespace Tests\Feature\Orion;

use Exception;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Models\DarkMatterTransaction;
use OGame\Models\User;
use OGame\Services\LithiumService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Buying Lithium with Dark Matter (about 546 Lithium per Dark Matter, players).
 */
class LithiumPurchaseTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        resolve(SettingsService::class)->set('orion_enabled', 1);
        User::where('id', $this->currentUserId)->update(['dark_matter' => 1000, 'lithium' => 0]);
    }

    /**
     * 10 Dark Matter buy 5,460 Lithium at the default rate, even with no storage at all.
     */
    public function testBuyAtDefaultRate(): void
    {
        $this->assertSame(546, resolve(SettingsService::class)->orionLithiumPerDarkMatter());

        $user = User::findOrFail($this->currentUserId);
        $bought = resolve(LithiumService::class)->buyWithDarkMatter($user, 10);

        $this->assertSame(5460, $bought);
        $fresh = User::findOrFail($this->currentUserId);
        $this->assertSame(5460, $fresh->lithium);
        $this->assertSame(990, $fresh->dark_matter);
        $this->assertSame(990, $user->dark_matter);
        $this->assertTrue(DarkMatterTransaction::where('user_id', $this->currentUserId)
            ->where('type', DarkMatterTransactionType::LITHIUM_PURCHASE->value)
            ->where('amount', -10)
            ->exists());
    }

    /**
     * The rate is a setting.
     */
    public function testRateIsASetting(): void
    {
        resolve(SettingsService::class)->set('orion_lithium_per_dark_matter', 500);

        $bought = resolve(LithiumService::class)->buyWithDarkMatter(User::findOrFail($this->currentUserId), 3);

        $this->assertSame(1500, $bought);
        $this->assertSame(1500, User::findOrFail($this->currentUserId)->lithium);
    }

    /**
     * Not enough Dark Matter: nothing changes.
     */
    public function testInsufficientDarkMatter(): void
    {
        try {
            resolve(LithiumService::class)->buyWithDarkMatter(User::findOrFail($this->currentUserId), 1001);
            $this->fail('Expected an exception.');
        } catch (Exception) {
        }

        $fresh = User::findOrFail($this->currentUserId);
        $this->assertSame(0, $fresh->lithium);
        $this->assertSame(1000, $fresh->dark_matter);
    }

    /**
     * Without Orion nothing can be bought.
     */
    public function testNotAvailableWithoutOrion(): void
    {
        resolve(SettingsService::class)->set('orion_enabled', 0);

        $this->expectException(Exception::class);
        resolve(LithiumService::class)->buyWithDarkMatter(User::findOrFail($this->currentUserId), 1);
    }
}
