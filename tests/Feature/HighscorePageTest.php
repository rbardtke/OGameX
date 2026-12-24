<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use OGame\Models\AllianceHighscore;
use OGame\Models\Highscore;
use OGame\Services\AllianceService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\IsolatedAccountTestCase;

/**
 * The highscore opens on the page (of 100 rows) that lists the player or the alliance.
 */
class HighscorePageTest extends IsolatedAccountTestCase
{
    /**
     * @return array<string, array{int|null, int}>
     */
    public static function ranks(): array
    {
        return [
            'no rank yet' => [null, 1],
            'rank 0' => [0, 1],
            'first' => [1, 1],
            'last of page 1' => [100, 1],
            'first of page 2' => [101, 2],
            'last of page 2' => [200, 2],
        ];
    }

    #[DataProvider('ranks')]
    public function testPlayerPage(int|null $rank, int $page): void
    {
        Highscore::updateOrCreate(['player_id' => $this->currentUserId], ['general_rank' => $rank]);

        foreach (['category=1&type=0', 'category=1&type=0&searchRelId=' . $this->currentUserId] as $query) {
            $this->get('/highscore?' . $query)->assertStatus(200)->assertSeeHtml('var site = ' . $page . ';')->assertSeeHtml('<option value="' . $page . '">' . __('t_ingame.highscore.own_position') . '</option>');
        }
    }

    #[DataProvider('ranks')]
    public function testAlliancePage(int|null $rank, int $page): void
    {
        $alliance = resolve(AllianceService::class)->createAlliance($this->currentUserId, 'P' . random_int(10000, 99999), 'Pages ' . random_int(100000, 999999));
        AllianceHighscore::updateOrCreate(['alliance_id' => $alliance->id], ['general_rank' => $rank]);

        foreach (['category=2&type=0', 'category=2&type=0&searchRelId=' . $alliance->id] as $query) {
            $this->get('/highscore?' . $query)->assertStatus(200)->assertSeeHtml('var site = ' . $page . ';')->assertSeeHtml('<option value="' . $page . '">' . __('t_ingame.highscore.own_position') . '</option>');
        }
    }

    /**
     * The last page button goes to the last page with players: page 2 with 200 of them, page 3 with 250.
     */
    public function testLastPageButton(): void
    {
        foreach ([[200, 1, 2], [250, 2, 3]] as [$players, $page, $last]) {
            foreach (['0', '1'] as $adminVisible) {
                Cache::put('highscore-player-count-' . $adminVisible, $players);
            }

            $content = (string)$this->get('/highscore?category=1&type=0&page=' . $page)->assertStatus(200)->getContent();
            $this->assertSame(2, preg_match_all('/page=(\d+)[^>]*>»/u', $content, $matches));
            $this->assertSame([(string)$last, (string)$last], $matches[1]);
        }
    }
}
