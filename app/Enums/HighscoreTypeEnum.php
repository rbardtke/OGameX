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
    case honour = 7;

    /** All lifeform points: lifeform buildings and research of every species, at full cost (live type 8). */
    case lifeform = 8;

    /** Lifeform building points (type 9). */
    case lifeform_economy = 9;

    /** Lifeform research points (type 10). */
    case lifeform_technology = 10;

    /** Lifeform discovery points (type 11). Always 0: discovery missions are not implemented. */
    case lifeform_discovery = 11;
}
