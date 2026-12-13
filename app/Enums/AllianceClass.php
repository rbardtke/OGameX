<?php

namespace OGame\Enums;

/**
 * Alliance classes, with the ids live OGame uses (1 Warriors, 2 Traders, 3 Researchers).
 */
enum AllianceClass: int
{
    case WARRIOR = 1;
    case TRADER = 2;
    case RESEARCHER = 3;

    /**
     * Display name, e.g. "Traders (Alliance)".
     */
    public function getName(): string
    {
        return match ($this) {
            self::WARRIOR => __('t_ingame.alliance.class_warriors'),
            self::TRADER => __('t_ingame.alliance.class_traders'),
            self::RESEARCHER => __('t_ingame.alliance.class_researchers'),
        };
    }

    /**
     * CSS name of the class icon (sprite allianceclass / alliance_class).
     */
    public function getMachineName(): string
    {
        return match ($this) {
            self::WARRIOR => 'warrior',
            self::TRADER => 'trader',
            self::RESEARCHER => 'explorer',
        };
    }
}
