<?php

namespace OGame\Enums;

/**
 * Lifeform species as live OGame numbers them (lifeform 1 to 4). None means the planet has no lifeform yet.
 *
 * Object ids follow the live numbering: species S has buildings (10 + S) * 1000 + 101 ... + 112 and research
 * (10 + S) * 1000 + 201 ... + 218, e.g. Rock'tal buildings 12101-12112 and research 12201-12218.
 */
enum LifeformSpecies: int
{
    case None = 0;
    case Humans = 1;
    case Rocktal = 2;
    case Mechas = 3;
    case Kaelesh = 4;

    /**
     * Number of lifeform buildings per species.
     */
    public const BUILDING_COUNT = 12;

    /**
     * Number of lifeform research slots per planet (three tiers of six).
     */
    public const RESEARCH_SLOT_COUNT = 18;

    /**
     * The four playable species (without None).
     *
     * @return array<LifeformSpecies>
     */
    public static function playable(): array
    {
        return [self::Humans, self::Rocktal, self::Mechas, self::Kaelesh];
    }

    /**
     * Translated display name.
     */
    public function getName(): string
    {
        return __('t_lifeforms.species.' . $this->getMachineName());
    }

    /**
     * Machine name, used for translation keys and CSS classes.
     */
    public function getMachineName(): string
    {
        return match ($this) {
            self::None => 'none',
            self::Humans => 'humans',
            self::Rocktal => 'rocktal',
            self::Mechas => 'mechas',
            self::Kaelesh => 'kaelesh',
        };
    }

    /**
     * Object id of building number $index (1-12) of this species.
     */
    public function buildingId(int $index): int
    {
        return (10 + $this->value) * 1000 + 100 + $index;
    }

    /**
     * Object id of the research of this species that sits in research slot $slot (1-18).
     */
    public function researchId(int $slot): int
    {
        return (10 + $this->value) * 1000 + 200 + $slot;
    }

    /**
     * Species an object id belongs to (None if the id is not a lifeform object).
     */
    public static function fromObjectId(int $objectId): self
    {
        if ($objectId < 11101 || $objectId > 14218) {
            return self::None;
        }

        return self::tryFrom(intdiv($objectId, 1000) - 10) ?? self::None;
    }

    /**
     * Research slot (1-18) a lifeform research id belongs to.
     */
    public static function slotOfResearchId(int $objectId): int
    {
        return $objectId % 100;
    }

    /**
     * Research tier (1-3) of a slot: slots 1-6 are tier 1, 7-12 tier 2, 13-18 tier 3.
     */
    public static function tierOfSlot(int $slot): int
    {
        return intdiv($slot - 1, 6) + 1;
    }
}
