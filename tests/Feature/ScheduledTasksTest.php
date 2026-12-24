<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\OverridesModuleStatuses;
use Tests\TestCase;

/**
 * The scheduled tasks of the game and the Orion module.
 */
class ScheduledTasksTest extends TestCase
{
    use OverridesModuleStatuses;

    /**
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['Orion' => true];
    }

    /**
     * A killed scheduler keeps its locks, so a lock ends by itself before it can cost more than one or a few runs. The
     * scheduler starts a new round every minute, so every frequent task needs a lock.
     */
    public function testFrequentTasksHaveShortLocks(): void
    {
        $longest = ['* * * * *' => 5, '*/5 * * * *' => 30, '0 * * * *' => 55, '0 3 * * *' => 55];
        $found = [];
        foreach (resolve(Schedule::class)->events() as $event) {
            if (!isset($longest[$event->expression])) {
                continue;
            }
            $this->assertTrue($event->withoutOverlapping, (string)$event->command);
            $this->assertLessThanOrEqual($longest[$event->expression], $event->expiresAt, (string)$event->command);
            $found[] = (string)$event->command;
        }

        foreach (['process-auctions', 'anomalies', 'generate-highscores'] as $command) {
            $this->assertStringContainsString($command, implode("\n", $found));
        }
    }
}
