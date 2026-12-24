<?php

namespace Tests\Feature;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Enums\CharacterClass;
use OGame\Models\BuildingQueue;
use OGame\Models\User;
use OGame\Services\CharacterClassService;
use OGame\Services\ItemPurchaseService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use Tests\IsolatedAccountTestCase;

/**
 * Changing the character class for Dark Matter.
 */
class CharacterClassChangeTest extends IsolatedAccountTestCase
{
    /**
     * Two changes to the same class at the same moment: the second one sees the first and pays nothing.
     */
    public function testSameClassIsPaidOnce(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $user->character_class = CharacterClass::COLLECTOR->value;
        $user->character_class_free_used = true;
        $user->dark_matter = 1_200_000;
        $user->save();
        DB::table('planets')->where('id', $this->currentPlanetId)->update(['crawler_percent' => 15]);
        $service = resolve(CharacterClassService::class);
        [$first, $second, $third] = [User::findOrFail($user->id), User::findOrFail($user->id), User::findOrFail($user->id)];

        $service->selectClass($first, CharacterClass::GENERAL);
        $this->assertSame(CharacterClass::GENERAL->value, $first->character_class);
        $this->assertSame(700_000, (int)$user->refresh()->dark_matter);
        $this->assertSame(10, (int)DB::table('planets')->where('id', $this->currentPlanetId)->value('crawler_percent'));

        try {
            $service->selectClass($second, CharacterClass::GENERAL);
            $this->fail('The class is already selected.');
        } catch (Exception $e) {
            $this->assertSame('This class is already selected', $e->getMessage());
        }
        $this->assertSame(700_000, (int)$user->refresh()->dark_matter);
        $this->assertSame(700_000, (int)$first->dark_matter);

        // The free first change is given once as well.
        $user->character_class_free_used = false;
        $user->save();
        $third->refresh();
        $service->selectClass($user, CharacterClass::COLLECTOR);
        $service->selectClass($third, CharacterClass::DISCOVERER);
        $this->assertSame(200_000, (int)$user->refresh()->dark_matter);
        $this->assertSame(CharacterClass::DISCOVERER->value, $user->character_class);
    }

    private const string GENERAL_ITEM = '77eff880829027daf23b755e14820a60c4c6fd93';

    /**
     * The second planet with a Metal Mine 20, updated as of now with the production of the player's class.
     */
    private function colony(CharacterClass $class): PlanetService
    {
        $colony = $this->secondPlanetService;
        $this->assertNotNull($colony);
        $user = $colony->getPlayer()?->getUser();
        $this->assertNotNull($user);
        $user->character_class = $class->value;
        $user->character_class_free_used = true;
        $user->dark_matter = 2_000_000;
        $user->save();
        DB::table('planets')->where('id', $colony->getPlanetId())->update(['metal' => 0, 'metal_mine' => 20, 'solar_plant' => 30, 'metal_store' => 15]);
        $colony->reloadPlanet();
        $colony->update();

        return $colony;
    }

    /**
     * What the colony has produced until the change is paid with the old class, and from then on it produces with the
     * new one, although nobody opened it. A building that ended there before the change counts from its end on.
     */
    public function testOtherPlanetsProduceWithTheNewClass(): void
    {
        $service = resolve(CharacterClassService::class);
        $colony = $this->colony(CharacterClass::COLLECTOR);
        $metal = $colony->metal()->get();
        $collector = $colony->getMetalProductionPerHour();
        $mine = ObjectService::getObjectByMachineName('metal_mine')->id;
        $colony->setObjectLevel($mine, 21, false);
        $colony->updateResourceProductionStats(false);
        $collectorNext = $colony->getMetalProductionPerHour();
        $colony->reloadPlanet();

        $start = (int)Date::now()->timestamp;
        $order = new BuildingQueue();
        $order->planet_id = $colony->getPlanetId();
        $order->object_id = $mine;
        $order->object_level_target = 21;
        $order->is_downgrade = false;
        $order->building = 1;
        $order->time_start = $start;
        $order->time_duration = 3600;
        $order->time_end = $start + 3600;
        $order->save();

        $this->travel(3)->hours();
        $service->selectClass(User::findOrFail($this->currentUserId), CharacterClass::GENERAL);
        $colony->reloadPlanet();
        $this->assertSame(21, $colony->getObjectLevel('metal_mine'));
        $this->assertEqualsWithDelta($metal + $collector + 2 * $collectorNext, $colony->metal()->get(), 0.01);
        $general = $colony->getMetalProductionPerHour();
        $this->assertLessThan($collectorNext, $general);

        $service->selectClass(User::findOrFail($this->currentUserId), CharacterClass::COLLECTOR);
        $colony->reloadPlanet();
        $this->assertEqualsWithDelta($collectorNext, $colony->getMetalProductionPerHour(), 0.01);

        $service->deselectClass(User::findOrFail($this->currentUserId));
        $colony->reloadPlanet();
        $this->assertEqualsWithDelta($general, $colony->getMetalProductionPerHour(), 0.01);
    }

    /**
     * A class item does the same, and the planets are locked before the player.
     */
    public function testClassItemRefreshesOtherPlanets(): void
    {
        $colony = $this->colony(CharacterClass::COLLECTOR);
        $metal = $colony->metal()->get();
        $collector = $colony->getMetalProductionPerHour();
        $player = $colony->getPlayer();
        $this->assertNotNull($player);

        $this->travel(2)->hours();
        DB::flushQueryLog();
        DB::enableQueryLog();
        resolve(ItemPurchaseService::class)->buyAndActivate($player, $this->planetService, self::GENERAL_ITEM);
        $locks = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $query): bool => str_contains($query, 'for update')));
        DB::disableQueryLog();

        $this->assertSame(CharacterClass::GENERAL->value, User::findOrFail($this->currentUserId)->character_class);
        $colony->reloadPlanet();
        $this->assertEqualsWithDelta($metal + 2 * $collector, $colony->metal()->get(), 0.01);
        $this->assertLessThan($collector, $colony->getMetalProductionPerHour());
        // All planets at once, in the order of their ids.
        $this->assertStringContainsString('from `planets` where `user_id` = ? order by `id` asc for update', $locks[0]);
    }
}
