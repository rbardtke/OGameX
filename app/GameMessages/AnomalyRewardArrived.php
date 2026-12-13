<?php

namespace OGame\GameMessages;

use OGame\GameMessages\Abstracts\GameMessage;

class AnomalyRewardArrived extends GameMessage
{
    protected function initialize(): void
    {
        $this->key = 'anomaly_reward_arrived';
        $this->params = ['anomaly', 'planet', 'metal', 'crystal', 'deuterium'];
        $this->tab = 'fleets';
        $this->subtab = 'other';
    }
}
