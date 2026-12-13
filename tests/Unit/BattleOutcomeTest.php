<?php

namespace Tests\Unit;

use OGame\GameMessages\BattleReport;
use PHPUnit\Framework\TestCase;

/**
 * Battle outcome as shown in the battle report.
 */
class BattleOutcomeTest extends TestCase
{
    public function testAttackerWinsWhenOnlyAttackerUnitsAreLeft(): void
    {
        $this->assertEquals('attacker', BattleReport::determineWinner(3, 10, 0));
    }

    public function testDefenderWinsWhenOnlyDefenderUnitsAreLeft(): void
    {
        $this->assertEquals('defender', BattleReport::determineWinner(3, 0, 10));
    }

    public function testBothSidesLeftIsADraw(): void
    {
        $this->assertEquals('draw', BattleReport::determineWinner(6, 5, 5));
    }

    /**
     * Mutual destruction is a draw (live OGame, confidence: sim).
     */
    public function testMutualDestructionIsADraw(): void
    {
        $this->assertEquals('draw', BattleReport::determineWinner(2, 0, 0));
    }

    public function testNoRoundsIsAnAttackerWin(): void
    {
        $this->assertEquals('attacker', BattleReport::determineWinner(0, 0, 0));
    }
}
