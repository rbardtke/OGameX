<?php

namespace OGame\Enums;

/**
 * Enum that represents the types of highscores. Values follow live OGame's highscore type numbering; the case name
 * is the column name in highscores and alliance_highscores.
 */
enum HighscoreTypeEnum: int
{
    case general = 0;
    case economy = 1;
    case research = 2;
    case military = 3;

    /** Military points lost: the value of the player's units destroyed in battles (type 4). */
    case military_lost = 4;

    /** Military points built: current military points plus those lost (type 5). */
    case military_built = 5;

    /** Military points destroyed: the value of enemy units the player destroyed (type 6). */
    case military_destroyed = 6;
    case honour = 7;

    /** All lifeform points: lifeform buildings and research of every species, at full cost (live type 8). */
    case lifeform = 8;

    /** Lifeform building points (type 9). */
    case lifeform_economy = 9;

    /** Lifeform research points (type 10). */
    case lifeform_technology = 10;

    /** Lifeform discovery points (type 11). Always 0: discovery missions are not implemented. */
    case lifeform_discovery = 11;

    /**
     * Column in alliance_highscores: alliances have no military built, destroyed or lost ranking, those show the
     * military points.
     */
    public function allianceColumn(): string
    {
        return match ($this) {
            self::military_lost, self::military_built, self::military_destroyed => 'military',
            self::general => 'general',
            self::economy => 'economy',
            self::research => 'research',
            self::military => 'military',
            self::honour => 'honour',
            self::lifeform => 'lifeform',
            self::lifeform_economy => 'lifeform_economy',
            self::lifeform_technology => 'lifeform_technology',
            self::lifeform_discovery => 'lifeform_discovery',
        };
    }
}
