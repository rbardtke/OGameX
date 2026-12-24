<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Nwidart\Modules\Facades\Module;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\OverridesModuleStatuses;
use Tests\TestCase;

/**
 * "ogamex:module:uninstall --drop-data": what it can delete, and in which order.
 */
class UninstallModuleCommandTest extends TestCase
{
    use OverridesModuleStatuses;

    private const string MIGRATION = '2026_01_01_000001_throwaway_module_data';

    private string $modules = '';

    /**
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['Throwaway' => true];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->modules = sys_get_temp_dir() . '/modules_' . uniqid('', true);
        File::makeDirectory($this->modules . '/Throwaway/database/migrations', 0755, true);
        File::put($this->modules . '/Throwaway/module.json', '{"name": "Throwaway", "alias": "throwaway", "providers": []}');
        File::put($this->modules . '/Throwaway/composer.json', '{}');
        Module::addLocation($this->modules);
    }

    protected function tearDown(): void
    {
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        File::deleteDirectory($this->modules);
        parent::tearDown();
    }

    private function dryRun(string $module): string
    {
        Artisan::call('ogamex:module:uninstall', ['module' => $module, '--drop-data' => true, '--dry-run' => true]);

        return Artisan::output();
    }

    /**
     * The tables of the game's own modules come with the game; an empty migrations folder holds nothing either.
     */
    public function testSaysThatAModuleWithoutMigrationsKeepsItsData(): void
    {
        foreach (['HelloWorld', 'Throwaway'] as $module) {
            $output = $this->dryRun($module);
            $this->assertStringContainsString('ships no migrations of its own', $output);
            $this->assertStringContainsString('--drop-data has nothing to delete', $output);
            $this->assertStringNotContainsString('Roll back', $output);
        }
    }

    /**
     * A rollback that fails must not leave the module running with half of its tables.
     */
    public function testModuleIsOffWhenTheRollbackFails(): void
    {
        File::put($this->modules . '/Throwaway/database/migrations/' . self::MIGRATION . '.php', <<<'PHP'
            <?php

            return new class () extends \Illuminate\Database\Migrations\Migration {
                public function down(): void
                {
                    throw new RuntimeException('Rollback failed.');
                }
            };
            PHP);
        DB::table('migrations')->insert(['migration' => self::MIGRATION, 'batch' => 1]);
        $this->assertStringNotContainsString('keeps its data', $this->dryRun('Throwaway'));
        $this->assertTrue(Module::findOrFail('Throwaway')->isEnabled());

        // Its own output: switching a module off runs further commands, and Artisan::output() has the last one's.
        $output = new BufferedOutput();
        $this->assertSame(1, Artisan::call('ogamex:module:uninstall', ['module' => 'Throwaway', '--drop-data' => true, '--force' => true], $output));
        $this->assertStringContainsString('Rollback failed.', $output->fetch());

        $this->assertTrue(Module::findOrFail('Throwaway')->isDisabled());
    }
}
