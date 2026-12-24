<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use OGame\Factories\GameMessageFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\AllianceMember;
use OGame\Models\BattleReport;
use OGame\Models\EspionageReport;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\PlanetMove;
use OGame\Models\User;
use OGame\Models\UserTech;
use OGame\Services\AllianceService;
use OGame\Services\BuddyService;
use OGame\Services\MessageService;
use RuntimeException;
use Tests\IsolatedAccountTestCase;

/**
 * Favourites (the star in a report's footer, the Favourites tab) and sharing espionage reports with buddies and
 * alliance members.
 */
class MessageFavouriteShareTest extends IsolatedAccountTestCase
{
    /**
     * The star marks a report as favourite and back: the Favourites tab lists it while it is one.
     */
    public function testFavouriteToggleAndTab(): void
    {
        $message = $this->createReportMessage();

        $list = $this->get('/ajax/messages?tab=fleets&subtab=espionage');
        $list->assertStatus(200);
        $list->assertSee('msgFavouriteBtn icon_not_favorited', false);

        $response = $this->post('/messages', ['messageId' => $message->id, 'action' => 101]);
        $response->assertStatus(200);
        $response->assertJsonPath($message->id . '.result', true);
        $this->assertNotEmpty($response->json('newAjaxToken'));
        $this->assertTrue((bool)$message->refresh()->favourite);

        $favourites = $this->get('/ajax/messages?tab=favorites&subtab=favorites');
        $favourites->assertStatus(200);
        $favourites->assertSee('data-msg-id="' . $message->id . '"', false);
        $favourites->assertSee('msgFavouriteBtn icon_favorited', false);
        $favourites->assertSee('favorited.png', false);

        $this->post('/messages', ['messageId' => $message->id, 'action' => 102])
            ->assertJsonPath($message->id . '.result', true);
        $this->assertFalse((bool)$message->refresh()->favourite);
        $this->get('/ajax/messages?tab=favorites&subtab=favorites')
            ->assertDontSee('data-msg-id="' . $message->id . '"', false);
    }

    /**
     * Without free slots a message cannot become a favourite; the Commander adds 40 slots.
     */
    public function testFavouriteSlots(): void
    {
        $slots = resolve(PlayerServiceFactory::class)->make($this->currentUserId, true)->hasCommander()
            ? MessageService::FAVOURITE_SLOTS + MessageService::FAVOURITE_SLOTS_COMMANDER
            : MessageService::FAVOURITE_SLOTS;

        for ($i = 0; $i < $slots; $i++) {
            $this->createReportMessage(true);
        }

        $message = $this->createReportMessage();
        $response = $this->post('/messages', ['messageId' => $message->id, 'action' => 101]);
        $response->assertJsonPath($message->id . '.result', false);
        $response->assertJsonPath($message->id . '.reason', __('t_ingame.messages.favourites_full'));
        $this->assertFalse((bool)$message->refresh()->favourite);
    }

    /**
     * Another player's message can be neither a favourite nor shared.
     */
    public function testOtherPlayersMessage(): void
    {
        $other = User::factory()->create();
        $message = $this->createReportMessage(false, $other->id);

        $this->post('/messages', ['messageId' => $message->id, 'action' => 101])
            ->assertJsonPath($message->id . '.result', false);
        $this->assertFalse((bool)$message->refresh()->favourite);

        $this->get('/ajax/messages/' . $message->id . '/share')->assertStatus(404);
        $this->post('/messages/share', ['messageId' => $message->id, 'recipients' => ['all']])
            ->assertJsonPath('error', true);
    }

    /**
     * As live: "all players" is every alliance member (buddies only when named), and any player can be added by
     * name. Recipients get the report with the sharer as sender and the comment escaped (BBCode applied), under
     * Communication, "Shared Espionage Reports". Players who ignore the sharer get nothing.
     */
    public function testShareWithAllianceAndPlayersByName(): void
    {
        $buddy = User::factory()->create();
        $member = User::factory()->create();
        $stranger = User::factory()->create();
        $ignoring = User::factory()->create();

        $buddyService = resolve(BuddyService::class);
        $request = $buddyService->sendRequest($buddy->id, $this->currentUserId);
        $buddyService->acceptRequest($request->id, $this->currentUserId);
        $buddyService->ignorePlayer($ignoring->id, $this->currentUserId);

        $message = $this->createReportMessage();

        // Alone in an alliance, "all players" reaches nobody.
        $allianceService = resolve(AllianceService::class);
        $alliance = $allianceService->createAlliance($this->currentUserId, 'S' . random_int(10000, 99999), 'Sharers ' . random_int(100000, 999999));
        resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
        $this->post('/messages/share', ['messageId' => $message->id, 'recipients' => ['all']])
            ->assertJsonPath('error', true)
            ->assertJsonPath('message', __('t_ingame.messages.share_alliance_empty'));

        $application = $allianceService->applyToAlliance($member->id, $alliance->id);
        $allianceService->acceptApplication($application->id, $this->currentUserId);

        $dialog = $this->get('/ajax/messages/' . $message->id . '/share');
        $dialog->assertStatus(200);
        $dialog->assertSee(__('t_ingame.messages.share_preview'));
        $dialog->assertSee('<option value="all" selected>', false);

        // Without a recipient, or with an unknown name, nothing is sent.
        $this->post('/messages/share', ['messageId' => $message->id, 'recipients' => []])
            ->assertJsonPath('error', true);
        $this->post('/messages/share', ['messageId' => $message->id, 'recipients' => [$stranger->username, 'No Such Player 7f3a']])
            ->assertJsonPath('error', true);
        $this->assertSame(0, Message::where('user_id', $stranger->id)->count());

        // "all players": the alliance member only, also when the words are typed in as a tag.
        foreach (['all', 'All Players'] as $allPlayers) {
            $this->post('/messages/share', ['messageId' => $message->id, 'recipients' => [$allPlayers], 'text' => 'one'])
                ->assertJsonPath('error', false);
            $this->assertSame(1, Message::where('user_id', $member->id)->where('key', 'shared_espionage_report')->count());
            $this->assertSame(0, Message::where('user_id', $buddy->id)->where('key', 'shared_espionage_report')->count());
            Message::where('user_id', $member->id)->delete();
        }

        // Any player by name, the sharer's own name skipped, a player who ignores the sharer skipped.
        $response = $this->post('/messages/share', [
            'messageId' => $message->id,
            'recipients' => [$stranger->username, ' ' . $buddy->username . ' ', $this->currentUsername, $ignoring->username],
            'text' => '<b>farm</b> [b]now[/b] [url=javascript:alert(1)]x[/url]',
        ]);
        $response->assertJsonPath('error', false);

        $this->assertSame(0, Message::where('user_id', $ignoring->id)->count());
        $this->assertSame(0, Message::where('user_id', $this->currentUserId)->where('key', 'shared_espionage_report')->count());
        foreach ([$stranger->id, $buddy->id] as $userId) {
            $shared = Message::where('user_id', $userId)->where('key', 'shared_espionage_report')->first();
            $this->assertNotNull($shared);
            $this->assertSame($this->currentUserId, $shared->sender_user_id);
            $this->assertSame($message->espionage_report_id, $shared->espionage_report_id);

            $gameMessage = GameMessageFactory::createGameMessage($shared);
            $this->assertSame('communication', $gameMessage->getTab());
            $this->assertSame('shared_espionage', $gameMessage->getSubtab());
            $this->assertSame($this->currentUsername, $gameMessage->getFrom());
            $body = $gameMessage->getBody();
            $this->assertStringContainsString('&lt;b&gt;farm&lt;/b&gt;', $body);
            $this->assertStringNotContainsString('<b>farm</b>', $body);
            $this->assertStringContainsString('<strong style="font-weight:bold">now</strong>', $body);
            $this->assertStringNotContainsString('href="javascript', $body);
        }
    }

    /**
     * Combat reports: the footer (list and full report) has favourite and share, attack and espionage on a foreign
     * location, no live leftovers; shared, the copy goes under Communication, "Shared Combat Reports".
     */
    public function testShareCombatReport(): void
    {
        $recipient = User::factory()->create();
        $message = $this->createBattleReportMessage();

        $list = $this->get('/ajax/messages?tab=fleets&subtab=combat_reports');
        $list->assertStatus(200);
        $list->assertSeeInOrder(['msgFavouriteBtn icon_not_favorited', 'msgShareBtn', 'msgAttackBtn', 'msgEspionageBtn'], false);
        $list->assertSee('/ajax/messages/' . $message->id . '/share', false);

        $full = $this->get('/ajax/messages/' . $message->id);
        $full->assertStatus(200);
        $full->assertSee('/ajax/messages/' . $message->id . '/share', false);
        $full->assertDontSee('gameforge', false);
        $full->assertDontSee('8196210', false);
        $full->assertDontSee('cr-en-255', false);

        $this->get('/ajax/messages/' . $message->id . '/share')->assertStatus(200);
        $this->post('/messages/share', ['messageId' => $message->id, 'recipients' => [$recipient->username], 'text' => 'look'])
            ->assertJsonPath('error', false);

        $shared = Message::where('user_id', $recipient->id)->first();
        $this->assertNotNull($shared);
        $this->assertSame('shared_battle_report', $shared->key);
        $this->assertSame($message->battle_report_id, $shared->battle_report_id);
        $this->assertNull($shared->espionage_report_id);

        $gameMessage = GameMessageFactory::createGameMessage($shared);
        $this->assertSame('communication', $gameMessage->getTab());
        $this->assertSame('shared_combat', $gameMessage->getSubtab());
        $this->assertSame($this->currentUsername, $gameMessage->getFrom());
        $this->assertStringContainsString('look', $gameMessage->getBody());
    }

    /**
     * "Delete all in tab ...": the open subtab only, favourites kept; nothing in the Favourites tab.
     */
    public function testDeleteAllInTab(): void
    {
        $plain = $this->createReportMessage();
        $favourite = $this->createReportMessage(true);
        $combat = $this->createBattleReportMessage();

        $list = $this->get('/ajax/messages?tab=fleets&subtab=espionage');
        $list->assertSee('js_actionKillAll', false);
        $list->assertSee(__('t_ingame.messages.delete_all_in_tab') . ' <span class="js_active_tab">' . __('t_ingame.messages.subtab_espionage') . '</span>', false);
        $this->get('/ajax/messages?tab=favorites&subtab=favorites')
            ->assertDontSee('js_actionKillAll', false)
            ->assertSee('js_actionReadAll', false);

        // Favourites tab (6): nothing is deleted.
        $this->post('/messages', ['messageId' => -1, 'tabid' => 6, 'action' => 103])->assertJsonPath('result', true);
        $this->assertDatabaseHas('messages', ['id' => $favourite->id]);

        // An unknown tab: nothing.
        $this->post('/messages', ['messageId' => -1, 'tabid' => 99, 'action' => 103])->assertJsonPath('result', false);
        $this->assertDatabaseHas('messages', ['id' => $plain->id]);

        // Espionage (20).
        $this->post('/messages', ['messageId' => -1, 'tabid' => 20, 'action' => 103])->assertJsonPath('result', true);
        $this->assertDatabaseMissing('messages', ['id' => $plain->id]);
        $this->assertDatabaseHas('messages', ['id' => $favourite->id]);
        $this->assertDatabaseHas('messages', ['id' => $combat->id]);
    }

    /**
     * "Mark all as read": every message of the player, in all tabs; nobody else's.
     */
    public function testMarkAllAsRead(): void
    {
        $other = User::factory()->create();
        $mine = $this->createReportMessage();
        $combat = $this->createBattleReportMessage();
        $theirs = $this->createReportMessage(false, $other->id);
        Message::whereIn('id', [$mine->id, $combat->id, $theirs->id])->update(['viewed' => 0]);

        $this->post('/messages/read-all')->assertJsonPath('result', true);

        $this->assertSame(0, Message::where('user_id', $this->currentUserId)->where('viewed', 0)->count());
        $this->assertSame(0, (int)Message::find($theirs->id)?->viewed);
    }

    /**
     * "all players" is the field's default chip; without an alliance it reaches nobody and the player is told why.
     */
    public function testShareWithoutAlliance(): void
    {
        $message = $this->createReportMessage();

        $dialog = $this->get('/ajax/messages/' . $message->id . '/share');
        $dialog->assertStatus(200);
        $dialog->assertSee('<option value="all" selected>', false);

        $this->post('/messages/share', ['messageId' => $message->id, 'recipients' => ['all']])
            ->assertJsonPath('error', true)
            ->assertJsonPath('message', __('t_ingame.messages.share_no_alliance'));
    }

    /**
     * An espionage report message about one of the current player's own planets.
     */
    private function createReportMessage(bool $favourite = false, int|null $userId = null): Message
    {
        $coordinates = $this->planetService->getPlanetCoordinates();
        $report = new EspionageReport();
        $report->planet_galaxy = $coordinates->galaxy;
        $report->planet_system = $coordinates->system;
        $report->planet_position = $coordinates->position;
        $report->planet_type = 1;
        $report->planet_user_id = $this->currentUserId;
        $report->player_info = ['player_id' => (string)$this->currentUserId, 'player_name' => $this->currentUsername];
        $report->resources = ['metal' => 0, 'crystal' => 0, 'deuterium' => 0, 'energy' => 0];
        $report->save();

        $message = new Message();
        $message->user_id = $userId ?? $this->currentUserId;
        $message->key = 'espionage_report';
        $message->espionage_report_id = $report->id;
        $message->favourite = $favourite;
        $message->save();

        return $message;
    }

    /**
     * A combat report message of the current player (as attacker) about a foreign planet.
     */
    private function createBattleReportMessage(): Message
    {
        $foreignPlanet = $this->createForeignPlanet();
        $coordinates = $foreignPlanet->getPlanetCoordinates();

        $report = new BattleReport();
        $report->planet_galaxy = $coordinates->galaxy;
        $report->planet_system = $coordinates->system;
        $report->planet_position = $coordinates->position;
        $report->planet_user_id = $foreignPlanet->getPlayer()?->getId();
        $report->attacker = ['player_id' => $this->currentUserId, 'resource_loss' => 0, 'units' => [], 'weapon_technology' => 0, 'shielding_technology' => 0, 'armor_technology' => 0];
        $report->defender = ['player_id' => $report->planet_user_id, 'resource_loss' => 0, 'units' => [], 'weapon_technology' => 0, 'shielding_technology' => 0, 'armor_technology' => 0];
        $report->rounds = [];
        $report->loot = ['percentage' => 50, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0];
        $report->debris = ['metal' => 0, 'crystal' => 0];
        $report->repaired_defenses = [];
        $report->save();

        $message = new Message();
        $message->user_id = $this->currentUserId;
        $message->key = 'battle_report';
        $message->battle_report_id = $report->id;
        $message->save();

        return $message;
    }

    /**
     * The slots are counted while the player is locked, so two stars at the same time cannot take the last one twice.
     */
    public function testFavouriteSlotsAreCountedUnderALock(): void
    {
        $message = $this->createReportMessage();
        $service = resolve(MessageService::class, ['player' => resolve(PlayerServiceFactory::class)->make($this->currentUserId, true)]);

        DB::enableQueryLog();
        $this->assertTrue($service->setFavourite($message->id, true)['result']);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $this->assertStringContainsString('from `users`', $queries[0]);
        $this->assertStringContainsString('for update', $queries[0]);
        $this->assertTrue((bool)$message->refresh()->favourite);
    }

    /**
     * At most 20 players can be named at once; "all players" reaches every alliance member, also in a larger alliance.
     */
    public function testNumberOfRecipients(): void
    {
        $message = $this->createReportMessage();
        $players = User::factory()->count(MessageService::SHARE_MAX_NAMED_PLAYERS + 1)->create();
        $names = $players->pluck('username')->all();

        $this->post('/messages/share', ['messageId' => $message->id, 'recipients' => $names])
            ->assertJsonPath('error', true)
            ->assertJsonPath('message', __('t_ingame.messages.share_too_many_players', ['max' => MessageService::SHARE_MAX_NAMED_PLAYERS]));
        $this->assertSame(0, Message::where('sender_user_id', $this->currentUserId)->count());

        $alliance = resolve(AllianceService::class)->createAlliance($this->currentUserId, 'S' . random_int(10000, 99999), 'Sharers ' . random_int(100000, 999999));
        foreach ($players as $player) {
            AllianceMember::create(['alliance_id' => $alliance->id, 'user_id' => $player->id, 'joined_at' => now()]);
        }
        resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);

        // Naming 20 of them as well sends nobody two copies.
        $this->post('/messages/share', ['messageId' => $message->id, 'recipients' => ['all', ...array_slice($names, 1)]])
            ->assertJsonPath('error', false);
        $this->assertSame(count($names), Message::where('sender_user_id', $this->currentUserId)->count());
    }

    /**
     * Sharing is limited to 20 times a minute, as chat messages are, and does not use up the chat's limit.
     */
    public function testSharingIsRateLimited(): void
    {
        $recipient = User::factory()->create();
        $payload = ['messageId' => $this->createReportMessage()->id, 'recipients' => [$recipient->username]];

        for ($i = 1; $i <= 20; $i++) {
            $this->post('/messages/share', $payload)->assertStatus(200)->assertJsonPath('error', false);
        }
        $this->post('/messages/share', $payload)->assertStatus(429);
        $this->assertSame(20, Message::where('user_id', $recipient->id)->count());
        $this->post('/chat/send', ['mode' => 1, 'playerId' => $recipient->id, 'text' => 'Hello'])->assertStatus(200);
    }

    /**
     * A report stays with the players it was shared with when the one who shared it is deleted.
     */
    public function testSharedReportOfADeletedPlayer(): void
    {
        $sharer = $this->createForeignPlanet()->getPlayer();
        $this->assertNotNull($sharer);
        $message = $this->createReportMessage();
        $message->key = 'shared_espionage_report';
        $message->sender_user_id = $sharer->getId();
        $message->save();

        $sharer->delete();

        $this->assertNull(User::find($sharer->getId()));
        $this->assertNull($message->refresh()->sender_user_id);
        $this->get('/ajax/messages?tab=communication&subtab=shared_espionage')
            ->assertStatus(200)
            ->assertSeeHtml('data-msg-id="' . $message->id . '"');
    }

    /**
     * A deletion that fails leaves the player as they were.
     */
    public function testDeletingAPlayerWithARelocation(): void
    {
        $planet = $this->createForeignPlanet();
        $player = $planet->getPlayer();
        $this->assertNotNull($player);
        $move = new PlanetMove();
        $move->planet_id = $planet->getPlanetId();
        $move->target_galaxy = 1;
        $move->target_system = 1;
        $move->target_position = 1;
        $move->time_start = 1;
        $move->time_arrive = 2;
        $move->canceled = true;
        $move->save();

        $player->delete();

        $this->assertNull(User::find($player->getId()));
    }

    public function testFailedDeletionKeepsThePlayer(): void
    {
        $player = $this->createForeignPlanet()->getPlayer();
        $this->assertNotNull($player);
        $planets = Planet::where('user_id', $player->getId())->count();
        $this->assertGreaterThan(0, $planets);
        User::deleting(fn () => throw new RuntimeException('Not deleted.'));

        try {
            $player->delete();
            $this->fail('The deletion should have failed.');
        } catch (RuntimeException $e) {
            $this->assertSame('Not deleted.', $e->getMessage());
        }

        $this->assertSame($planets, Planet::where('user_id', $player->getId())->count());
        $this->assertTrue(UserTech::where('user_id', $player->getId())->exists());
    }

    /**
     * The spied player was deleted and someone else lives at the position: the report shows the name it recorded.
     */
    public function testEspionageReportOfADeletedPlayer(): void
    {
        $message = $this->createReportMessage();
        $report = EspionageReport::findOrFail($message->espionage_report_id);
        $report->player_info = ['player_id' => '0', 'player_name' => 'Gone <b>Player</b>'];
        $report->save();
        EspionageReport::whereKey($report->id)->update(['planet_user_id' => null]);

        $this->get('/ajax/messages?tab=fleets&subtab=espionage')->assertStatus(200)->assertSeeHtml('Gone &lt;b&gt;Player');
        $this->get('/ajax/messages/' . $message->id)->assertStatus(200)->assertSeeHtml('Gone &lt;b&gt;Player');

        // An old report without a recorded name.
        $report->player_info = [];
        $report->save();
        $this->get('/ajax/messages?tab=fleets&subtab=espionage')->assertStatus(200)->assertSee(__('Unknown'));
    }
}
