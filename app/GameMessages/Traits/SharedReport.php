<?php

namespace OGame\GameMessages\Traits;

use OGame\Services\BbCodeParserService;
use Throwable;

/**
 * A report another player shared (the report footer's "share message"): from the player who shared it, with their
 * comment above the report. For game messages that extend a report message.
 */
trait SharedReport
{
    /**
     * @inheritdoc
     */
    public function hasHtmlSubject(): bool
    {
        // The report's subject, with its planet link.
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

        return __('t_messages.' . $this->key . '.from', ['sender_name' => $senderName]);
    }

    /**
     * @inheritdoc
     */
    public function getBody(): string
    {
        return $this->sharedComment() . parent::getBody();
    }

    /**
     * @inheritdoc
     */
    public function getBodyFull(): string
    {
        return $this->sharedComment() . parent::getBodyFull();
    }

    /**
     * The sharer's comment: BBCode from the share dialog's editor, the text escaped first (players write it).
     *
     * @return string
     */
    private function sharedComment(): string
    {
        $text = trim((string)($this->message->params['text'] ?? ''));
        if ($text === '') {
            return '';
        }

        return '<div class="msg_shared_comment" style="margin-bottom: 8px;">' . resolve(BbCodeParserService::class)->parse($text) . '</div>';
    }
}
