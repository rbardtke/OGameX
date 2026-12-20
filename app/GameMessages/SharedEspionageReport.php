<?php

namespace OGame\GameMessages;

use OGame\GameMessages\Traits\SharedReport;

/**
 * An espionage report another player shared (their report's footer "share message"): the same report, under
 * Communication, "Shared Espionage Reports", from the player who shared it and with their comment.
 */
class SharedEspionageReport extends EspionageReport
{
    use SharedReport;

    protected function initialize(): void
    {
        $this->key = 'shared_espionage_report';
        $this->params = [];
        $this->tab = 'communication';
        $this->subtab = 'shared_espionage';
    }
}
