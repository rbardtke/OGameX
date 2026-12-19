<?php

namespace Modules\Orion\GameMessages;

use OGame\GameMessages\Abstracts\GameMessage;

class AnomalyDissipating extends GameMessage
{
    protected function initialize(): void
    {
        $this->key = 'anomaly_dissipating';
        $this->params = ['coordinates', 'time'];
        $this->tab = 'fleets';
        $this->subtab = 'other';
    }
}
