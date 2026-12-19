<?php

// Orion's messages.
// Merged into the core file of the same name while the Orion module is enabled.
return [
    // Orion: "Anomaly dissipating" (Fleet Command) is the live subject; the body has not been captured.
    'anomaly_dissipating' => [
        'from' => 'Fleet Command',
        'subject' => 'Anomaly dissipating',
        // TODO: verify against original OGame text
        'body' => 'The anomaly at :coordinates is dissipating. Your fleets there are returning. Rewards not collected by :time will be lost.',
    ],

    // Orion: "Anomaly reward arrived" (Fleet Command), one message per collection. The first sentence and
    // "Reward Received" are live (one message); the resource lines are a plain functional layout.
    'anomaly_reward_arrived' => [
        'from' => 'Fleet Command',
        'subject' => 'Anomaly reward arrived',
        // TODO: verify against original OGame text (punctuation and the resource lines)
        'body' => 'Your reward from the :anomaly anomaly mission has arrived at :planet

Reward Received
Metal: :metal
Crystal: :crystal
Deuterium: :deuterium:ships',
    ],
];
