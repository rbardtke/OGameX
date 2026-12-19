<?php

namespace Modules\Lifeform\GameMessages;

use OGame\GameMessages\Abstracts\GameMessage;

/**
 * The result of a lifeform discovery mission. The key is set per outcome (nothing, artefacts, lifeform, xp, lost).
 */
class LifeformDiscoveryReport extends GameMessage
{
    protected function initialize(): void
    {
        $this->key = 'lifeform_discovery';
        $this->params = ['outcome', 'coordinates', 'artefacts', 'size', 'lifeform', 'xp'];
        $this->tab = 'fleets';
        // Live shows discovery reports with the expedition reports (assumed from players' reports).
        $this->subtab = 'expeditions';
    }

    protected function checkParams(array $params): array
    {
        foreach (['artefacts', 'size', 'lifeform', 'xp'] as $key) {
            $params[$key] ??= '';
        }

        return parent::checkParams($params);
    }

    /**
     * The body depends on the outcome: t_messages.lifeform_discovery.body.<outcome>.
     */
    public function getBody(): string
    {
        $params = $this->checkParams($this->message->params);
        $params = $this->formatReservedParams($params);
        if (($params['size'] ?? '') !== '') {
            $params['size'] = __('t_messages.lifeform_discovery.size.' . $params['size']);
        }
        $body = nl2br(__('t_messages.lifeform_discovery.body.' . $params['outcome'], $params));

        return $this->replacePlaceholders($body);
    }
}
