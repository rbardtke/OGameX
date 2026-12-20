<?php

namespace OGame\GameMessages;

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
     * The sharer's comment, escaped (players write it).
     *
     * @return string
     */
    private function comment(): string
    {
        $text = trim((string)($this->message->params['text'] ?? ''));
        if ($text === '') {
            return '';
        }

        return '<div class="msg_shared_comment" style="margin-bottom: 8px;">' . nl2br(e($text)) . '</div>';
    }
}
