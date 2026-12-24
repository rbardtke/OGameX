<?php

namespace OGame\Services;

use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use OGame\Factories\GameMessageFactory;
use OGame\GameMessages\Abstracts\GameMessage;
use OGame\GameMessages\BattleReport;
use OGame\GameMessages\EspionageReport;
use OGame\GameMessages\FleetLostContact;
use OGame\GameMessages\WelcomeMessage;
use OGame\Models\Message;
use OGame\Models\User;
use RuntimeException;

/**
 * Class MessageService.
 *
 * Message Service.
 *
 * @package OGame\Services
 */
class MessageService
{
    /**
     * Favourite slots of every player. Not verified against live OGame: only the Commander's "+40 favourites" is.
     */
    public const int FAVOURITE_SLOTS = 10;

    /**
     * Extra favourite slots with an active Commander (live's Commander tooltip: "+40 favourites").
     */
    public const int FAVOURITE_SLOTS_COMMANDER = 40;

    /**
     * Longest comment that can go with a shared report (as alliance broadcasts).
     */
    public const int SHARE_TEXT_MAX_LENGTH = 2000;

    /**
     * How many players a report can be shared with by name at once ("all players" is not limited).
     */
    public const int SHARE_MAX_NAMED_PLAYERS = 20;

    /**
     * Messages that can be shared (reports, also ones shared with the player), by key: the report column they point
     * to and the key of the copy the recipients get.
     */
    private const array SHAREABLE = [
        'espionage_report' => ['column' => 'espionage_report_id', 'shared_key' => 'shared_espionage_report'],
        'shared_espionage_report' => ['column' => 'espionage_report_id', 'shared_key' => 'shared_espionage_report'],
        'battle_report' => ['column' => 'battle_report_id', 'shared_key' => 'shared_battle_report'],
        'shared_battle_report' => ['column' => 'battle_report_id', 'shared_key' => 'shared_battle_report'],
    ];

    /**
     * Define tab and subtab structure.
     *
     * @var array<string, array<string>> $tabs
     */
    private array $tabs = [
        'fleets' => [
            'espionage',
            'combat_reports',
            'expeditions',
            'transport',
            'other',
        ],
        'communication' => [
            'messages',
            'information',
            'shared_combat',
            'shared_espionage',
        ],
        'economy' => [
            'economy',
        ],
        'universe' => [
            'universe',
        ],
        'system' => [
            'system',
        ],
        'favorites' => [
            'favorites',
        ],
    ];

    /**
     * MessageService constructor.
     */
    public function __construct(
        /**
         * The PlayerService object.
         */
        private PlayerService $player
    ) {
    }

    /**
     * Sends a system message to a player by using a template and passing params.
     *
     * @param PlayerService $player
     * @param class-string<GameMessage> $gameMessageClass
     * @param array<string,mixed> $params
     * @return void
     */
    public function sendSystemMessageToPlayer(PlayerService $player, string $gameMessageClass, array $params): void
    {
        // Ensure the provided class is a subclass of GameMessage
        if (!is_subclass_of($gameMessageClass, GameMessage::class)) {
            throw new InvalidArgumentException('Invalid game message class: ' . $gameMessageClass);
        }

        try {
            /** @var GameMessage $gameMessage */
            $gameMessage = resolve($gameMessageClass);

            $message = new Message();
            $message->user_id = $player->getId();
            $message->key = $gameMessage->getKey();
            $message->params = $params;
            $message->save();
        } catch (Exception $e) {
            throw new RuntimeException('Could not create GameMessage instance while trying to send message. ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Sends an espionage report message to a player with a specific espionage report.
     *
     * @param PlayerService $player
     * @param int $espionageReportId
     * @return Message The created message.
     */
    public function sendEspionageReportMessageToPlayer(PlayerService $player, int $espionageReportId): Message
    {
        try {
            $gameMessage = resolve(EspionageReport::class);
        } catch (Exception $e) {
            throw new RuntimeException('Could not create espionage report message. ' . $e->getMessage(), 0, $e);
        }

        $message = new Message();
        $message->user_id = $player->getId();
        $message->key = $gameMessage->getKey();
        $message->espionage_report_id = $espionageReportId;
        $message->save();

        return $message;
    }

    /**
     * Sends a battle report message to a player with a specific battle report.
     *
     * @param PlayerService $player
     * @param int $battleReportId
     * @return Message The created message.
     */
    public function sendBattleReportMessageToPlayer(PlayerService $player, int $battleReportId): Message
    {
        try {
            $gameMessage = resolve(BattleReport::class);
        } catch (Exception $e) {
            throw new RuntimeException('Could not create battle report message. ' . $e->getMessage(), 0, $e);
        }

        $message = new Message();
        $message->user_id = $player->getId();
        $message->key = $gameMessage->getKey();
        $message->battle_report_id = $battleReportId;
        $message->save();

        return $message;
    }

    /**
     * Sends a fleet lost contact message to a player.
     *
     * @param PlayerService $player
     * @param string $coordinates
     * @return Message The created message.
     */
    public function sendFleetLostContactMessageToPlayer(PlayerService $player, string $coordinates): Message
    {
        try {
            $gameMessage = resolve(FleetLostContact::class);
        } catch (Exception $e) {
            throw new RuntimeException('Could not create fleet lost contact message. ' . $e->getMessage(), 0, $e);
        }

        $message = new Message();
        $message->user_id = $player->getId();
        $message->key = $gameMessage->getKey();
        $message->params = ['coordinates' => $coordinates];
        $message->save();

        return $message;
    }

    /**
     * Sends a welcome message to the current player.
     *
     * @return void
     */
    public function sendWelcomeMessage(): void
    {
        $this->sendSystemMessageToPlayer($this->player, WelcomeMessage::class, ['player' => '[player]' . $this->player->getId() . '[/player]']);
    }

    /**
     * Load messages for a specific tab/subtab with pagination.
     *
     * @param string $tab
     * @param string $subtab
     * @param int $page
     * @return array{messages: GameMessage[], pagination: array{currentPage: int, totalPages: int, totalCount: int, perPage: int}}
     */
    public function getMessagesForTab(string $tab, string $subtab, int $page = 1): array
    {
        // If subtab is empty, we use the first subtab of the tab.
        if (empty($subtab)) {
            $subtab = $this->tabs[$tab][0];
        }

        // Use Laravel's paginate() method for automatic pagination handling
        $paginator = $this->messagesInTab($tab, $subtab)->latest()
            ->paginate(10, ['*'], 'page', $page);

        // Convert messages to GameMessage objects.
        $gameMessages = [];
        foreach ($paginator->items() as $message) {
            $gameMessages[] = GameMessageFactory::createGameMessage($message);
        }

        // When the messages are loaded, mark them as viewed.
        foreach ($paginator->items() as $message) {
            $message->viewed = 1;
            $message->save();
        }

        return [
            'messages' => $gameMessages,
            'pagination' => [
                'currentPage' => $paginator->currentPage(),
                'totalPages' => $paginator->lastPage(),
                'totalCount' => $paginator->total(),
                'perPage' => $paginator->perPage(),
            ],
        ];
    }

    /**
     * Get an individual message for the current player to be shown in a full screen overlay view.
     *
     * @param int $messageId
     * @return GameMessage
     */
    public function getFullMessage(int $messageId): GameMessage
    {
        $message = Message::where('id', $messageId)
            ->where('user_id', $this->player->getId())
            ->first();

        if ($message === null) {
            throw new RuntimeException('Message not found.');
        }

        return GameMessageFactory::createGameMessage($message);
    }

    /**
     * Get total unread message count for current player.
     *
     * @return int
     */
    public function getUnreadMessagesCount(): int
    {
        return Message::where('user_id', $this->player->getId())
            ->where('viewed', 0)
            ->count();
    }

    /**
     * Get total unread message count for a specific tab.
     *
     * @param string $tab
     * @return int
     */
    public function getUnreadMessagesCountForTab(string $tab): int
    {
        return $this->messagesInTab($tab)
            ->where('viewed', 0)
            ->count();
    }

    /**
     * Get total unread message count for a specific tab/subtab.
     *
     * @param string $tab
     * @param string $subtab
     * @return int
     */
    public function getUnreadMessagesCountForSubTab(string $tab, string $subtab): int
    {
        return $this->messagesInTab($tab, $subtab)
            ->where('viewed', 0)
            ->count();
    }

    /**
     * Deletes all of the current player's messages in a tab (and subtab), except favourites: they stay until the
     * player deletes them one by one (as with the old-message cleanup).
     *
     * @param string $tab
     * @param string $subtab
     * @return int How many messages were deleted.
     */
    public function deleteAllMessagesInTab(string $tab, string $subtab): int
    {
        if ($tab === 'favorites' || !isset($this->tabs[$tab]) || !in_array($subtab, $this->tabs[$tab], true)) {
            return 0;
        }

        return $this->messagesInTab($tab, $subtab)
            ->where('favourite', false)
            ->delete();
    }

    /**
     * Marks all of the current player's messages as read, in every tab.
     *
     * @return int How many messages were unread.
     */
    public function markAllMessagesAsRead(): int
    {
        return Message::where('user_id', $this->player->getId())
            ->where('viewed', 0)
            ->update(['viewed' => 1]);
    }

    /**
     * Deletes a message for the current player.
     *
     * @param int $messageId
     * @return void
     */
    public function deleteMessage(int $messageId): void
    {
        Message::where('id', $messageId)
            ->where('user_id', $this->player->getId())
            ->delete();
    }

    /**
     * Get an individual message with pagination context for navigation in full screen overlay.
     *
     * @param int $messageId
     * @param string|null $tab
     * @param string|null $subtab
     * @return array{message: GameMessage, pagination: array{currentIndex: int, totalCount: int, firstId: int|null, prevId: int|null, nextId: int|null, lastId: int|null, tab: string, subtab: string}}
     */
    public function getMessagePaginationContext(int $messageId, string|null $tab = null, string|null $subtab = null): array
    {
        // Get the current message first
        $currentMessage = Message::where('id', $messageId)
            ->where('user_id', $this->player->getId())
            ->first();

        if ($currentMessage === null) {
            throw new RuntimeException('Message not found.');
        }

        // If tab/subtab not provided, determine from the message key
        $gameMessage = GameMessageFactory::createGameMessage($currentMessage);
        if ($tab === null) {
            $tab = $gameMessage->getTab();
        }
        if ($subtab === null) {
            $subtab = $gameMessage->getSubtab();
        }

        // Get all message IDs for this subtab, ordered by created_at DESC then id DESC (newest first, consistent ordering)
        $allMessageIds = $this->messagesInTab($tab, $subtab)->latest()
            ->pluck('id')
            ->toArray();

        $totalCount = count($allMessageIds);
        $currentIndexRaw = array_search($messageId, $allMessageIds, true);

        // If message not found in the list (shouldn't happen), default to first position
        if ($currentIndexRaw === false) {
            $currentIndexRaw = 0;
        }

        $currentIndex = (int) $currentIndexRaw;

        // Calculate navigation IDs (1-based index for display)
        $firstId = $totalCount > 0 ? $allMessageIds[0] : null;
        $lastId = $totalCount > 0 ? $allMessageIds[$totalCount - 1] : null;
        $prevId = $currentIndex > 0 ? $allMessageIds[$currentIndex - 1] : null;
        $nextId = ($currentIndex < ($totalCount - 1)) ? $allMessageIds[$currentIndex + 1] : null;

        // Mark the current message as viewed
        $currentMessage->viewed = 1;
        $currentMessage->save();

        return [
            'message' => $gameMessage,
            'pagination' => [
                'currentIndex' => $currentIndex + 1, // 1-based for display
                'totalCount' => $totalCount,
                'firstId' => $firstId,
                'prevId' => $prevId,
                'nextId' => $nextId,
                'lastId' => $lastId,
                'tab' => $tab,
                'subtab' => $subtab,
            ],
        ];
    }

    /**
     * The current player's messages in a tab (and subtab). The Favourites tab holds every message marked as favourite.
     *
     * @param string $tab
     * @param string|null $subtab
     * @return Builder<Message>
     */
    private function messagesInTab(string $tab, string|null $subtab = null): Builder
    {
        $query = Message::where('user_id', $this->player->getId());
        if ($tab === 'favorites') {
            return $query->where('favourite', true);
        }

        return $query->whereIn('key', GameMessageFactory::GetGameMessageKeysByTab($tab, $subtab));
    }

    /**
     * How many messages the current player can keep as favourites.
     *
     * @return int
     */
    public function getFavouriteSlots(): int
    {
        return self::FAVOURITE_SLOTS + ($this->player->hasCommander() ? self::FAVOURITE_SLOTS_COMMANDER : 0);
    }

    /**
     * Marks one of the current player's messages as favourite or removes it from the favourites.
     *
     * @param int $messageId
     * @param bool $favourite
     * @return array{result: bool, reason?: string}
     */
    public function setFavourite(int $messageId, bool $favourite): array
    {
        return DB::transaction(function () use ($messageId, $favourite): array {
            // One change at a time per player: the free slots are counted before one is taken.
            User::whereKey($this->player->getId())->lockForUpdate()->first();

            $message = Message::where('id', $messageId)
                ->where('user_id', $this->player->getId())
                ->first();
            if ($message === null) {
                return ['result' => false, 'reason' => __('t_ingame.messages.error_occurred')];
            }

            if ($message->favourite === $favourite) {
                return ['result' => true];
            }

            if ($favourite && $this->messagesInTab('favorites')->count() >= $this->getFavouriteSlots()) {
                return ['result' => false, 'reason' => __('t_ingame.messages.favourites_full')];
            }

            $message->favourite = $favourite;
            $message->save();

            return ['result' => true];
        });
    }

    /**
     * One of the current player's messages that can be shared, or null.
     *
     * @param int $messageId
     * @return Message|null
     */
    public function getShareableMessage(int $messageId): Message|null
    {
        $message = Message::where('id', $messageId)
            ->where('user_id', $this->player->getId())
            ->whereIn('key', array_keys(self::SHAREABLE))
            ->first();
        if ($message === null || $message->{self::SHAREABLE[$message->key]['column']} === null) {
            return null;
        }

        return $message;
    }

    /**
     * The current player's alliance members (without the player), by user id: whom "all players" covers when a
     * report is shared, as in alliance broadcasts.
     *
     * @return array<int, string>
     */
    public function getAllianceMembersToShareWith(): array
    {
        $allianceId = $this->player->getUser()->alliance_id;
        if ($allianceId === null) {
            return [];
        }

        $members = [];
        foreach (resolve(AllianceService::class)->getAllianceMembers($allianceId) as $member) {
            if ($member->user_id !== $this->player->getId() && $member->user !== null) {
                $members[$member->user_id] = $member->user->username;
            }
        }

        return $members;
    }

    /**
     * Shares one of the current player's espionage or combat reports, as live: with "all players" (every alliance
     * member) and any player named. Each recipient gets it under Communication, "Shared Espionage Reports" or "Shared
     * Combat Reports", with the sharer's comment.
     *
     * @param int $messageId
     * @param array<int, mixed> $recipients 'all' ("all players": every alliance member) or player names.
     * @param string $text
     * @return int How many players it was sent to.
     * @throws RuntimeException With a message for the player when nothing was sent.
     */
    public function shareMessage(int $messageId, array $recipients, string $text): int
    {
        $message = $this->getShareableMessage($messageId);
        if ($message === null) {
            throw new RuntimeException(__('t_ingame.messages.error_occurred'));
        }

        if (mb_strlen($text) > self::SHARE_TEXT_MAX_LENGTH) {
            throw new RuntimeException(__('t_ingame.messages.share_text_too_long', ['max' => self::SHARE_TEXT_MAX_LENGTH]));
        }

        $names = [];
        $allPlayers = false;
        foreach ($recipients as $recipient) {
            if (!is_string($recipient) || trim($recipient) === '') {
                continue;
            }

            // "all players": the field's default chip ('all'), or the words typed in as a tag.
            if ($recipient === 'all' || mb_strtolower(trim($recipient)) === mb_strtolower(__('t_ingame.messages.all_players'))) {
                $allPlayers = true;
                continue;
            }

            $names[mb_strtolower(trim($recipient))] = trim($recipient);
        }

        if (count($names) > self::SHARE_MAX_NAMED_PLAYERS) {
            throw new RuntimeException(__('t_ingame.messages.share_too_many_players', ['max' => self::SHARE_MAX_NAMED_PLAYERS]));
        }

        $userIds = $allPlayers ? array_fill_keys(array_keys($this->getAllianceMembersToShareWith()), true) : [];
        foreach ($names as $name) {
            $userId = User::where('username', $name)->value('id');
            if ($userId === null) {
                // The page shows the message as HTML.
                throw new RuntimeException(__('t_ingame.messages.share_unknown_player', ['name' => e($name)]));
            }

            $userIds[(int)$userId] = true;
        }

        // Not to the sharer.
        unset($userIds[$this->player->getId()]);

        if ($userIds === []) {
            // "all players" alone, without anyone else in the alliance: say why it reaches nobody.
            if ($allPlayers) {
                throw new RuntimeException(__($this->player->getUser()->alliance_id === null ? 't_ingame.messages.share_no_alliance' : 't_ingame.messages.share_alliance_empty'));
            }

            throw new RuntimeException(__('t_ingame.messages.share_no_recipient'));
        }

        $buddyService = resolve(BuddyService::class);
        $shareable = self::SHAREABLE[$message->key];
        $sent = 0;
        foreach (array_keys($userIds) as $userId) {
            // Not to players who ignore the sharer.
            if ($buddyService->isPlayerIgnored($userId, $this->player->getId())) {
                continue;
            }

            $shared = new Message();
            $shared->user_id = $userId;
            $shared->key = $shareable['shared_key'];
            $shared->sender_user_id = $this->player->getId();
            $shared->{$shareable['column']} = $message->{$shareable['column']};
            $shared->params = ['text' => $text];
            $shared->save();
            $sent++;
        }

        return $sent;
    }
}
