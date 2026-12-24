<?php

namespace Tests\Feature;

use Illuminate\Foundation\Application;
use Nwidart\Modules\Facades\Module;
use OGame\Modules\StoredModuleStatuses;
use Tests\IsolatedAccountTestCase;

class AdminModulesPageTest extends IsolatedAccountTestCase
{
    private string $statusesFile;

    /**
     * Point the module activator at a throwaway statuses file (never the tracked
     * `modules_statuses.json`) so toggling a module cannot leave the repository
     * dirty, and so toggled state does not leak between tests.
     */
    public function createApplication(): Application
    {
        if (!isset($this->statusesFile)) {
            $trackedFile = dirname(__DIR__, 2) . '/tests/modules_statuses.json';
            $this->statusesFile = sys_get_temp_dir() . '/modules_statuses_' . uniqid('', true) . '.json';
            copy($trackedFile, $this->statusesFile);
        }

        putenv('MODULES_STATUSES_FILE=' . $this->statusesFile);
        $_ENV['MODULES_STATUSES_FILE'] = $_SERVER['MODULES_STATUSES_FILE'] = $this->statusesFile;

        return parent::createApplication();
    }

    protected function tearDown(): void
    {
        if (isset($this->statusesFile) && is_file($this->statusesFile)) {
            unlink($this->statusesFile);
        }
        // Back to the tests' fixture (phpunit.xml), not unset (see ModuleHostTest).
        putenv('MODULES_STATUSES_FILE=tests/modules_statuses.json');
        $_ENV['MODULES_STATUSES_FILE'] = $_SERVER['MODULES_STATUSES_FILE'] = 'tests/modules_statuses.json';

        parent::tearDown();
    }

    public function test_admin_can_list_installed_modules(): void
    {
        $this->artisan('ogamex:admin:assign-role', ['username' => $this->currentUsername]);

        $response = $this->get('/admin/modules');

        $response->assertOk();
        $response->assertSee('Installed Modules');
        $response->assertSee('HelloWorld');
    }

    public function test_non_admin_is_redirected_away_from_the_modules_page(): void
    {
        $response = $this->get('/admin/modules');

        $response->assertRedirect('/overview');
    }

    public function test_admin_can_enable_a_module(): void
    {
        $this->artisan('ogamex:admin:assign-role', ['username' => $this->currentUsername]);

        $this->assertTrue(Module::findOrFail('HelloWorld')->isDisabled());

        $response = $this->post('/admin/modules/toggle', ['module' => 'HelloWorld']);

        $response->assertRedirect('/admin/modules');
        $response->assertSessionHas('success', 'Module enabled.');
        $this->assertTrue(Module::findOrFail('HelloWorld')->isEnabled());
    }

    public function test_admin_can_disable_a_module(): void
    {
        $this->artisan('ogamex:admin:assign-role', ['username' => $this->currentUsername]);

        Module::findOrFail('HelloWorld')->enable();
        $this->assertTrue(Module::findOrFail('HelloWorld')->isEnabled());

        $response = $this->post('/admin/modules/toggle', ['module' => 'HelloWorld']);

        $response->assertRedirect('/admin/modules');
        $response->assertSessionHas('success', 'Module disabled.');
        $this->assertTrue(Module::findOrFail('HelloWorld')->isDisabled());
    }

    public function test_toggle_rejects_an_invalid_module_name(): void
    {
        $this->artisan('ogamex:admin:assign-role', ['username' => $this->currentUsername]);

        $response = $this->post('/admin/modules/toggle', ['module' => 'DoesNotExist']);

        $response->assertRedirect();
        $response->assertSessionHas('error', 'Invalid module name.');
    }

    public function test_non_admin_cannot_toggle_a_module(): void
    {
        $response = $this->post('/admin/modules/toggle', ['module' => 'HelloWorld']);

        $response->assertRedirect('/overview');
    }

    /**
     * Cached routes and settings belong to the modules that were on when they were cached.
     */
    public function test_switching_a_module_clears_cached_routes_and_settings(): void
    {
        $this->artisan('ogamex:admin:assign-role', ['username' => $this->currentUsername]);
        $files = [];
        foreach (['APP_ROUTES_CACHE', 'APP_CONFIG_CACHE'] as $name) {
            $files[$name] = sys_get_temp_dir() . '/' . strtolower($name) . '_' . uniqid('', true) . '.php';
            file_put_contents($files[$name], '<?php return [];');
            $_ENV[$name] = $_SERVER[$name] = $files[$name];
        }

        try {
            $this->post('/admin/modules/toggle', ['module' => 'HelloWorld'])->assertSessionHas('success', 'Module enabled.');

            foreach ($files as $file) {
                $this->assertFileDoesNotExist($file);
            }
        } finally {
            foreach ($files as $name => $file) {
                unset($_ENV[$name], $_SERVER[$name]);
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    /**
     * Without a state of its own a module has the state of the repository's file, which switching never writes to.
     */
    public function test_module_states_fall_back_to_the_repository_file(): void
    {
        $defaults = sys_get_temp_dir() . '/modules_defaults_' . uniqid('', true) . '.json';
        $live = sys_get_temp_dir() . '/modules_live_' . uniqid('', true) . '.json';
        file_put_contents($defaults, '{"HelloWorld": true, "Empire": false}');
        config(['modules.activators.file.defaults-file' => $defaults, 'modules.activators.file.statuses-file' => $live]);

        try {
            $statuses = new StoredModuleStatuses($this->app);
            $this->assertTrue($statuses->hasStatus('HelloWorld', true));
            $this->assertTrue($statuses->hasStatus('Empire', false));
            $this->assertTrue($statuses->hasStatus('Unknown', false));

            $statuses->setActiveByName('HelloWorld', false);
            $this->assertTrue($statuses->hasStatus('HelloWorld', false));
            $this->assertTrue((new StoredModuleStatuses($this->app))->hasStatus('HelloWorld', false));
            $this->assertSame('{"HelloWorld": true, "Empire": false}', file_get_contents($defaults));
        } finally {
            foreach ([$defaults, $live] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}
