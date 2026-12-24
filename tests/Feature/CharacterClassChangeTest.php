<?php

namespace Tests\Feature;

use Exception;
use Illuminate\Support\Facades\DB;
use OGame\Enums\CharacterClass;
use OGame\Models\User;
use OGame\Services\CharacterClassService;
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
}
