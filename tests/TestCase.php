<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\Queue;
use OGame\Factories\GameMessageFactory;
use OGame\Factories\GameMissionFactory;
use OGame\Models\Planet\Coordinate;
use OGame\Services\ItemService;
use OGame\Services\ModuleSlotService;
use OGame\Services\ObjectService;
use OGame\Services\SettingsService;

abstract class TestCase extends BaseTestCase
{
    /**
     * Close this test's database connections when its application is torn down. An old application stays in
     * memory until PHP's cycle collector runs, and with it its open connection; collection can come late, so
     * without this a parallel run can exceed the database's connection limit. Registered after the traits' own
     * callbacks (e.g. a transaction rollback), so it runs after them.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->beforeApplicationDestroyed(function () {
            foreach (array_keys(DB::getConnections()) as $name) {
                DB::disconnect($name);
            }
        });
    }

    /**
     * Creates the application.
     *
     * @return Application
     */
    public function createApplication(): Application
    {
        // Module registrations live in static registries that outlive an application. Every test boots a new one,
        // whose enabled modules register again: start from core only, so nothing piles up across the tests of a
        // process and a test booted with a module disabled does not see what an earlier one registered.
        ModuleSlotService::resetSlots();
        GameMissionFactory::resetRegistered();
        GameMessageFactory::resetRegistered();
        ObjectService::resetRegisteredObjects();
        ItemService::resetRegisteredItems();

        $app = require __DIR__ . '/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        self::useParallelProcessDatabase();

        return $app;
    }

    /**
     * Whether this parallel test process has already rebuilt its database.
     */
    private static bool $processDatabaseReady = false;

    /**
     * In a parallel run (php artisan test --parallel) every process uses its own database, <database>_test_<token>,
     * for every test (Laravel only switches tests that use a database trait). The first test of each process
     * creates it and rebuilds it with migrate:fresh, so every parallel run starts from a clean database and never
     * touches the configured one. Sequential runs are unchanged.
     */
    private static function useParallelProcessDatabase(): void
    {
        $token = ParallelTesting::token();
        if ($token === false || $token === null || $token === '') {
            return;
        }

        $connection = (string)config('database.default');
        $baseDatabase = (string)config("database.connections.{$connection}.database");
        $database = str_ends_with($baseDatabase, '_test_' . $token) ? $baseDatabase : $baseDatabase . '_test_' . $token;

        if (!self::$processDatabaseReady) {
            DB::connection($connection)->statement('CREATE DATABASE IF NOT EXISTS `' . $database . '`');
        }

        config(["database.connections.{$connection}.database" => $database]);
        DB::purge($connection);
        DB::reconnect($connection);

        if (!self::$processDatabaseReady) {
            Artisan::call('migrate:fresh', ['--force' => true]);
            // The migrations used the queue, which keeps the connection it started with. Using it after the test's
            // own connection is open would replace that one and drop the test's transaction.
            app()->forgetInstance('queue');
            app()->forgetInstance('queue.connection');
            Queue::clearResolvedInstance('queue');
            self::$processDatabaseReady = true;
        }
    }

    /**
     * Find an empty coordinate near the given anchor using the shared collision-safe test logic.
     */
    protected function getSafeEmptyCoordinate(
        Coordinate $anchor,
        int $minPosition = 4,
        int $maxPosition = 12,
        int $minSystemDistance = 0
    ): Coordinate {
        $settingsService = resolve(SettingsService::class);
        $maxGalaxies = $settingsService->numberOfGalaxies();

        $galaxy = $anchor->galaxy <= $maxGalaxies ? $anchor->galaxy : 1;
        $coordinate = new Coordinate($galaxy, 0, 0);
        $tryCount = 0;

        while ($tryCount < 100) {
            $tryCount++;

            do {
                $offset = rand(-10, 10);
            } while ($minSystemDistance > 0 && abs($offset) < $minSystemDistance);

            $coordinate->system = max(1, min(499, $anchor->system + $offset));
            $coordinate->position = rand($minPosition, $maxPosition);

            $planetCount = DB::table('planets')
                ->where('galaxy', $coordinate->galaxy)
                ->where('system', $coordinate->system)
                ->where('planet', $coordinate->position)
                ->count();

            if ($planetCount === 0) {
                return $coordinate;
            }
        }

        $this->fail('Failed to find an empty coordinate for testing.');
    }
}
