<?php

namespace Tests;

use Illuminate\Foundation\Application;
use PHPUnit\Framework\Attributes\After;

/**
 * Boots every test of the class with some modules switched on or off, whatever tests/modules_statuses.json says.
 * The class lists them in moduleStatuses(); the application reads a copy of the fixture with those entries changed
 * (through MODULES_STATUSES_FILE, like the module tests that enable their own module).
 *
 * For core tests that need a module's feature (e.g. lifeform bonuses, which need the Lifeform module) and for module
 * tests of the module's disabled state.
 */
trait OverridesModuleStatuses
{
    private string|null $moduleStatusesFile = null;

    /**
     * Module name => enabled, applied on top of tests/modules_statuses.json.
     *
     * @return array<string, bool>
     */
    abstract protected function moduleStatuses(): array;

    public function createApplication(): Application
    {
        $statuses = json_decode((string)file_get_contents(__DIR__ . '/modules_statuses.json'), true);
        $statuses = array_merge(is_array($statuses) ? $statuses : [], $this->moduleStatuses());

        $this->moduleStatusesFile = sys_get_temp_dir() . '/modules_statuses_' . uniqid('', true) . '.json';
        file_put_contents($this->moduleStatusesFile, json_encode($statuses, JSON_PRETTY_PRINT));
        putenv('MODULES_STATUSES_FILE=' . $this->moduleStatusesFile);
        $_ENV['MODULES_STATUSES_FILE'] = $_SERVER['MODULES_STATUSES_FILE'] = $this->moduleStatusesFile;

        return parent::createApplication();
    }

    #[After]
    protected function restoreModuleStatuses(): void
    {
        if ($this->moduleStatusesFile !== null && is_file($this->moduleStatusesFile)) {
            unlink($this->moduleStatusesFile);
        }
        $this->moduleStatusesFile = null;
        putenv('MODULES_STATUSES_FILE=tests/modules_statuses.json');
        $_ENV['MODULES_STATUSES_FILE'] = $_SERVER['MODULES_STATUSES_FILE'] = 'tests/modules_statuses.json';
    }
}
