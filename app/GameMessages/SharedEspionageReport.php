<?php

namespace OGame\GameMessages;

use OGame\Services\BbCodeParserService;
use Throwable;

/**
 * An espionage report another player shared (their report's footer "share message"): the same report, under
 * Communication, "Shared Espionage Reports", from the player who shared it and with their comment.
 */
class SharedEspionageReport extends EspionageReport
{
    protected function initialize(): void
    {
        $this->key = 'shared_espionage_report';
        $this->params = [];
        $this->tab = 'communication';
        $this->subtab = 'shared_espionage';
    }

    /**
     * @inheritdoc
     */
    public function hasHtmlSubject(): bool
    {
        // The espionage report's subject, with its planet link.
        return true;
    }

    /**
     * @inheritdoc
     */
    public function getFrom(): string
    {
        $senderName = '';
        if ($this->message->sender_user_id !== null) {
            try {
                $senderName = $this->playerServiceFactory->make($this->message->sender_user_id)->getUsername();
            } catch (Throwable) {
                // The sender no longer exists.
            }
        }

        return __('t_messages.shared_espionage_report.from', ['sender_name' => $senderName]);
    }

    /**
     * @inheritdoc
     */
    public function getBody(): string
    {
        return $this->comment() . parent::getBody();
    }

    /**
     * @inheritdoc
     */
    public function getBodyFull(): string
    {
        return $this->comment() . parent::getBodyFull();
    }

    /**
     * The sharer's comment: BBCode from the share dialog's editor, the text escaped first (players write it).
     *
     * @return string
     */
    private function comment(): string
    {
        $text = trim((string)($this->message->params['text'] ?? ''));
        if ($text === '') {
            return '';
        }

        return '<div class="msg_shared_comment" style="margin-bottom: 8px;">' . resolve(BbCodeParserService::class)->parse($text) . '</div>';
    }
}
