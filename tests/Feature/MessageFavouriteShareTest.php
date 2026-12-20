<?php

namespace Tests\Feature;

use OGame\Factories\GameMessageFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\EspionageReport;
use OGame\Models\Message;
use OGame\Models\User;
use OGame\Services\AllianceService;
use OGame\Services\BuddyService;
use OGame\Services\MessageService;
use Tests\AccountTestCase;

/**
 * Favourites (the star in a report's footer, the Favourites tab) and sharing espionage reports with buddies and
 * alliance members.
 */
class MessageFavouriteShareTest extends AccountTestCase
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
        $this->post('/messages/share', ['messageId' => $message->id, 'recipients' => ['alliance']])
            ->assertJsonPath('error', true);
    }

    /**
     * A shared report goes to the chosen buddies and alliance members only, with the sharer as sender and their
     * comment escaped, under Communication, "Shared Espionage Reports".
     */
    public function testShareWithBuddiesAndAlliance(): void
    {
        $buddy = User::factory()->create();
        $member = User::factory()->create();
        $stranger = User::factory()->create();

        $buddyService = resolve(BuddyService::class);
        $request = $buddyService->sendRequest($buddy->id, $this->currentUserId);
        $buddyService->acceptRequest($request->id, $this->currentUserId);

        $allianceService = resolve(AllianceService::class);
        $alliance = $allianceService->createAlliance($this->currentUserId, 'S' . random_int(10000, 99999), 'Sharers ' . random_int(100000, 999999));
        $application = $allianceService->applyToAlliance($member->id, $alliance->id);
        $allianceService->acceptApplication($application->id, $this->currentUserId);
        resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);

        $message = $this->createReportMessage();

        $dialog = $this->get('/ajax/messages/' . $message->id . '/share');
        $dialog->assertStatus(200);
        $dialog->assertSee($buddy->username);
        $dialog->assertSee($member->username);
        $dialog->assertDontSee($stranger->username);

        // Without a recipient nothing is sent.
        $this->post('/messages/share', ['messageId' => $message->id, 'recipients' => []])
            ->assertJsonPath('error', true);

        $response = $this->post('/messages/share', [
            'messageId' => $message->id,
            'recipients' => [(string)$buddy->id, (string)$stranger->id, 'alliance'],
            'text' => '<b>farm</b>',
        ]);
        $response->assertJsonPath('error', false);

        $this->assertSame(0, Message::where('user_id', $stranger->id)->count());
        foreach ([$buddy->id, $member->id] as $userId) {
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
        }
    }

    /**
     * Without buddies or alliance the dialog says there is nobody to share with.
     */
    public function testShareDialogWithoutRecipients(): void
    {
        $message = $this->createReportMessage();

        $dialog = $this->get('/ajax/messages/' . $message->id . '/share');
        $dialog->assertStatus(200);
        $dialog->assertSee(__('t_ingame.messages.share_nobody'));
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
}
