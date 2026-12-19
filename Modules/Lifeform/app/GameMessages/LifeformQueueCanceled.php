<?php

namespace Modules\Lifeform\GameMessages;

use OGame\GameMessages\Abstracts\GameMessage;

/**
 * A lifeform building or research in the queue could not be started and was removed from the queue.
 */
class LifeformQueueCanceled extends GameMessage
{
    protected function initialize(): void
    {
        $this->key = 'lifeform_queue_canceled';
        $this->params = ['object', 'level', 'planet', 'reason'];
        $this->tab = 'economy';
        $this->subtab = 'economy';
    }
}
