<?php

namespace OGame\GameMessages;

use OGame\GameMessages\Traits\SharedReport;

/**
 * A combat report another player shared (their report's footer "share message"): the same report, under
 * Communication, "Shared Combat Reports", from the player who shared it and with their comment.
 */
class SharedBattleReport extends BattleReport
{
    use SharedReport;

    protected function initialize(): void
    {
        $this->key = 'shared_battle_report';
        $this->params = [];
        $this->tab = 'communication';
        $this->subtab = 'shared_combat';
    }
}
