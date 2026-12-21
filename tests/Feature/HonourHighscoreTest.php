<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use OGame\Facades\AppUtil;
use OGame\Models\AllianceHighscore;
use OGame\Models\Highscore;
use OGame\Models\User;
use OGame\Services\AllianceService;
use Tests\IsolatedAccountTestCase;

/**
 * Honour points (highscore type 7) in the highscore and on the overview page.
 */
class HonourHighscoreTest extends IsolatedAccountTestCase
{
    /**
     * Honour is ranked like the other highscore types: more honour is a better rank, Bandits last.
     */
    public function testHonourRanking(): void
    {
        $top = User::factory()->create();
        $bandit = User::factory()->create();

        Highscore::updateOrCreate(['player_id' => $top->id], ['honour' => 900000000]);
        Highscore::updateOrCreate(['player_id' => $this->currentUserId], ['honour' => 1234]);
        Highscore::updateOrCreate(['player_id' => $bandit->id], ['honour' => -900000000]);

        Artisan::call('ogamex:scheduler:generate-highscore-ranks');

        $topRank = (int)Highscore::where('player_id', $top->id)->value('honour_rank');
        $ownRank = (int)Highscore::where('player_id', $this->currentUserId)->value('honour_rank');
        $banditRank = (int)Highscore::where('player_id', $bandit->id)->value('honour_rank');

        $this->assertGreaterThan(0, $topRank);
        $this->assertLessThan($ownRank, $topRank);
        $this->assertLessThan($banditRank, $ownRank);

        Highscore::whereIn('player_id', [$top->id, $bandit->id])->delete();
    }

    /**
     * The honour tab of the player highscore lists players by honour and shows each player's honour.
     */
    public function testHonourHighscorePage(): void
    {
        Highscore::updateOrCreate(['player_id' => $this->currentUserId], ['honour' => 4321]);
        Artisan::call('ogamex:scheduler:generate-highscore-ranks');
        $ownRank = (int)Highscore::where('player_id', $this->currentUserId)->value('honour_rank');
        Cache::flush();

        $response = $this->post('/ajax/highscore', [
            'category' => 1,
            'type' => 7,
            'page' => (int)floor(($ownRank - 1) / 100) + 1,
            '_token' => csrf_token(),
        ]);
        $response->assertStatus(200);
        $response->assertSee('var currentType = 7;', false);
        $response->assertSee(AppUtil::formatNumber(4321));

        // The alliance highscore has the honour tab too.
        $this->post('/ajax/highscore', ['category' => 2, 'type' => 7, '_token' => csrf_token()])->assertStatus(200);
    }

    /**
     * An alliance's honour is the sum of its members' honour.
     */
    public function testAllianceHonourIsTheSumOfItsMembers(): void
    {
        $allianceService = resolve(AllianceService::class);
        $tag = 'HON' . substr(md5(uniqid((string)mt_rand(), true)), 0, 5);

        $founder = User::factory()->create();
        $alliance = $allianceService->createAlliance($founder->id, $tag, 'Honour Alliance ' . $tag);
        $member = User::factory()->create();
        $application = $allianceService->applyToAlliance($member->id, $alliance->id);
        $allianceService->acceptApplication($application->id, $founder->id);

        Highscore::updateOrCreate(['player_id' => $founder->id], ['honour' => 120]);
        Highscore::updateOrCreate(['player_id' => $member->id], ['honour' => -30]);

        Artisan::call('ogamex:scheduler:generate-alliance-highscores');

        $allianceHighscore = AllianceHighscore::where('alliance_id', $alliance->id)->first();
        $this->assertNotNull($allianceHighscore);
        $this->assertSame(90, (int)$allianceHighscore->honour);
    }

    /**
     * The overview page shows the player's honour points.
     */
    public function testOverviewShowsHonourPoints(): void
    {
        User::whereKey($this->currentUserId)->update(['honour_points' => 2468]);

        $response = $this->get('/overview');
        $response->assertStatus(200);
        $response->assertSee('textContent[9] = "' . AppUtil::formatNumber(2468) . '";', false);
    }
}
