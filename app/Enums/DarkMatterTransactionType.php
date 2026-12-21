<?php

namespace OGame\Enums;

enum DarkMatterTransactionType: string
{
    case INITIAL_BONUS = 'initial_bonus';
    case REGENERATION = 'regeneration';
    case EXPEDITION = 'expedition';
    case COMMANDING_STAFF = 'commanding_staff';
    case OFFICER = 'officer';
    case PLAYER_CLASS = 'player_class';
    case MERCHANT = 'merchant';
    case PLANET_RELOCATION = 'planet_relocation';
    case SPEEDUP = 'speedup';
    case ADMIN_ADJUSTMENT = 'admin_adjustment';
    case HALVING = 'halving';
    case LITHIUM_PURCHASE = 'lithium_purchase';
    case ALLIANCE_CLASS = 'alliance_class';
    case ITEM_PURCHASE = 'item_purchase';
    case LIFEFORM_RESET = 'lifeform_reset';
    case UNIVERSE_REWARDS = 'universe_rewards';
    case DIRECTIVES = 'directives';
}
