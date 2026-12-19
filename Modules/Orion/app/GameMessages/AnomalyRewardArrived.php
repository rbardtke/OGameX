<?php

namespace Modules\Orion\GameMessages;

use OGame\GameMessages\Abstracts\GameMessage;

class AnomalyRewardArrived extends GameMessage
{
    protected function initialize(): void
    {
        $this->key = 'anomaly_reward_arrived';
        $this->params = ['anomaly', 'planet', 'metal', 'crystal', 'deuterium', 'ships'];
        $this->tab = 'fleets';
        $this->subtab = 'other';
    }

    /**
     * Reward ships (combat anomalies) are one "Ship: amount" line each after the resources; messages sent
     * before ships could be rewarded have none.
     *
     * @param array<string, string> $params
     * @return array<string, string>
     */
    protected function checkParams(array $params): array
    {
        $params['ships'] ??= '';

        return parent::checkParams($params);
    }
}
