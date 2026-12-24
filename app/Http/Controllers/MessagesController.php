<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\Exceptions\PlayerMessage;
use OGame\Factories\GameMessageFactory;
use OGame\Services\MessageService;
use RuntimeException;

class MessagesController extends OGameController
{
    /**
     * The tab ids of the game's message script (data-tabid of the tabs and subtabs): tab and subtab they stand for.
     * Tabs without subtabs use their only subtab.
     */
    private const array TAB_IDS = [
        20 => ['fleets', 'espionage'],
        21 => ['fleets', 'combat_reports'],
        22 => ['fleets', 'expeditions'],
        23 => ['fleets', 'transport'],
        24 => ['fleets', 'other'],
        10 => ['communication', 'messages'],
        14 => ['communication', 'information'],
        12 => ['communication', 'shared_combat'],
        11 => ['communication', 'shared_espionage'],
        3 => ['economy', 'economy'],
        5 => ['universe', 'universe'],
        4 => ['system', 'system'],
        6 => ['favorites', 'favorites'],
    ];

    /**
     * Shows the messages index page.
     *
     * @param Request $request
     * @param MessageService $messageService
     * @return View
     */
    public function index(Request $request, MessageService $messageService): View
    {
        $this->setBodyId('messages');

        // Get unread message count for each tab.
        // TODO: optimize this to get all unread messages count for all tabs in one query.
        $unread_messages_count = [
            'fleets' => $messageService->getUnreadMessagesCountForTab('fleets'),
            'communication' => $messageService->getUnreadMessagesCountForTab('communication'),
            'economy' => $messageService->getUnreadMessagesCountForTab('economy'),
            'universe' => $messageService->getUnreadMessagesCountForTab('universe'),
            'system' => $messageService->getUnreadMessagesCountForTab('system'),
            'favorites' => $messageService->getUnreadMessagesCountForTab('favorites'),
        ];

        // By default open the "Fleets/Espionage" tab.
        $tabKey = $request->input('tab', 'fleets');
        $subtabKey = $request->input('subtab', 'espionage');
        $page = (int) $request->input('pagination', 1);

        $tabContent = $this->tabContent($messageService, $tabKey, $subtabKey, $page);

        return view('ingame.messages.index')->with([
            'unread_messages_count' => $unread_messages_count,
            'tab_content' => $tabContent,
        ]);
    }

    /**
     * Return tab content based on tab.
     *
     * @param MessageService $messageService
     * @param string $tab
     * @param string $subtab
     * @param int $page
     * @return View
     */
    protected function tabContent(MessageService $messageService, string $tab, string $subtab = '', int $page = 1): View
    {
        $subtab_content = $this->subTabContent($messageService, $tab, $subtab, $page);

        switch ($tab) {
            case 'fleets':
                // TODO: optimize this to get all unread messages count for all tabs in one query.
                $unread_messages_count = [
                    'espionage' => $messageService->getUnreadMessagesCountForSubTab('fleets', 'espionage'),
                    'combat_reports' => $messageService->getUnreadMessagesCountForSubTab('fleets', 'combat_reports'),
                    'expeditions' => $messageService->getUnreadMessagesCountForSubTab('fleets', 'expeditions'),
                    'transport' => $messageService->getUnreadMessagesCountForSubTab('fleets', 'transport'),
                    'other' => $messageService->getUnreadMessagesCountForSubTab('fleets', 'other'),
                ];

                return view('ingame.messages.tabs.fleets.tab')->with([
                    'unread_messages_count' => $unread_messages_count,
                ]);
            case 'communication':
                $unread_messages_count = [
                    'messages' => $messageService->getUnreadMessagesCountForSubTab('communication', 'messages'),
                    'information' => $messageService->getUnreadMessagesCountForSubTab('communication', 'information'),
                    'shared_combat' => $messageService->getUnreadMessagesCountForSubTab('communication', 'shared_combat'),
                    'shared_espionage' => $messageService->getUnreadMessagesCountForSubTab('communication', 'shared_espionage'),
                ];

                return view('ingame.messages.tabs.communication.tab')->with([
                    'unread_messages_count' => $unread_messages_count,
                ]);
            case 'economy':
            case 'universe':
            case 'system':
            case 'favorites':
                return view('ingame.messages.tabs.default.tab')->with([
                    'subtab_content' => $subtab_content,
                ]);
            default:
                return view('ingame.messages.tabs.fleets.tab')->with([
                    'subtab_content' => $subtab_content,
                ]);
        }
    }

    /**
     * Return subtab content based on tab.
     *
     * @param MessageService $messageService
     * @param string $tab
     * @param string $subtab
     * @param int $page
     * @return View
     */
    protected function subTabContent(MessageService $messageService, string $tab, string $subtab = '', int $page = 1): View
    {
        $result = $messageService->getMessagesForTab($tab, $subtab, $page);

        // "Delete all in tab ..." and "Mark all as read" above the list; no delete in the Favourites tab.
        $bulk = [
            'tabName' => $this->bulkTabName($tab, $subtab),
            'canDelete' => $tab !== 'favorites',
        ];

        // Return the correct subtab view based on tab.
        switch ($tab) {
            case 'fleets':
                return view('ingame.messages.tabs.fleets.subtab')->with([
                    'messages' => $result['messages'],
                    'pagination' => $result['pagination'],
                    'bulk' => $bulk,
                ]);
            default:
                return view('ingame.messages.tabs.default.subtab')->with([
                    'messages' => $result['messages'],
                    'pagination' => $result['pagination'],
                    'bulk' => $bulk,
                ]);
        }
    }

    /**
     * The name of the tab or subtab in "Delete all in tab ...", as its tab caption.
     *
     * @param string $tab
     * @param string $subtab
     * @return string
     */
    private function bulkTabName(string $tab, string $subtab): string
    {
        $key = match (true) {
            $tab === 'favorites' => 'tab_favourites',
            in_array($tab, ['economy', 'universe', 'system'], true) => 'tab_' . $tab,
            $subtab === 'combat_reports' => 'subtab_combat',
            $subtab === '' => $tab === 'communication' ? 'subtab_messages' : 'subtab_espionage',
            default => 'subtab_' . $subtab,
        };

        return __('t_ingame.messages.' . $key);
    }

    /**
     * Get messages for specific tab and subtab via AJAX.
     *
     * @param Request $request
     * @param MessageService $messageService
     * @return View
     */
    public function ajaxGetTabContents(Request $request, MessageService $messageService): View
    {
        $tabKey = $request->input('tab', 'fleets');
        $subtabKey = $request->input('subtab', '');
        $page = (int) $request->input('pagination', 1);

        // If no subtab is provided, we load the tab template.
        if (empty($subtabKey)) {
            return $this->tabContent($messageService, $tabKey, '', $page);
        }

        // Otherwise we load the subtab template.
        return $this->subTabContent($messageService, $tabKey, $subtabKey, $page);
    }

    /**
     * Returns an individual message for a full screen view with pagination context.
     *
     * @param int $messageId
     * @param Request $request
     * @param MessageService $messageService
     * @return View
     */
    public function ajaxGetMessage(int $messageId, Request $request, MessageService $messageService): View
    {
        // Get tab and subtab from request for pagination context
        $tab = $request->input('tab');
        $subtab = $request->input('subtab');

        // Get full message with pagination context
        $paginationData = $messageService->getMessagePaginationContext($messageId, $tab, $subtab);

        return view('ingame.messages.message')->with([
            'messageId' => $messageId,
            'messageBody' => $paginationData['message']->getBodyFull(),
            'pagination' => $paginationData['pagination'],
        ]);
    }

    /**
     * Handle POST requests for messages which are used for deleting messages and other things.
     *
     * @param Request $request
     * @param MessageService $messageService
     * @return JsonResponse
     */
    public function post(Request $request, MessageService $messageService): JsonResponse
    {
        $messageId = $request->input('messageId');
        $action = (int)$request->input('action');

        // 101: mark as favourite, 102: remove from favourites (the game's message script reads the result per message
        // and the new token).
        if ($action === 101 || $action === 102) {
            return response()->json([
                $messageId => $messageService->setFavourite((int)$messageId, $action === 101),
                'newAjaxToken' => csrf_token(),
            ]);
        }

        // 103 with message id -1: "Delete all in tab ...", the open (sub)tab, favourites kept.
        if ($action === 103 && (int)$messageId === -1) {
            $tab = self::TAB_IDS[(int)$request->input('tabid')] ?? null;
            if ($tab !== null) {
                $messageService->deleteAllMessagesInTab($tab[0], $tab[1]);
            }

            return response()->json(['result' => $tab !== null, 'newAjaxToken' => csrf_token()]);
        }

        // If action is 103, we delete the message.
        if ($action === 103) {
            $messageService->deleteMessage($messageId);
        }

        // Return JSON response with message ID as key and success as value.
        return response()->json([
            $messageId => true,
        ]);
    }

    /**
     * The "share message" dialog of a report, as live: a preview of the report, the recipients ("all players" for the
     * alliance, or any player by name) and a comment in the BBCode editor.
     *
     * @param int $messageId
     * @param MessageService $messageService
     * @return View
     */
    public function shareOverlay(int $messageId, MessageService $messageService): View
    {
        $message = $messageService->getShareableMessage($messageId);
        abort_if($message === null, 404);

        return view('ingame.messages.share')->with([
            'messageId' => $messageId,
            'preview' => GameMessageFactory::createGameMessage($message),
            'maxLength' => MessageService::SHARE_TEXT_MAX_LENGTH,
        ]);
    }

    /**
     * Shares a report with the alliance ("all players") and the players named.
     *
     * @param Request $request
     * @param MessageService $messageService
     * @return JsonResponse
     */
    public function share(Request $request, MessageService $messageService): JsonResponse
    {
        $recipients = $request->input('recipients', []);

        try {
            $messageService->shareMessage(
                (int)$request->input('messageId'),
                is_array($recipients) ? array_values($recipients) : [],
                (string)$request->input('text', '')
            );
        } catch (RuntimeException $e) {
            return response()->json(['error' => true, 'message' => PlayerMessage::from($e)]);
        }

        return response()->json(['error' => false, 'message' => __('t_ingame.messages.share_sent')]);
    }

    /**
     * "Mark all as read": every message of the player, in all tabs.
     *
     * @param MessageService $messageService
     * @return JsonResponse
     */
    public function markAllAsRead(MessageService $messageService): JsonResponse
    {
        $messageService->markAllMessagesAsRead();

        return response()->json(['result' => true]);
    }
}
