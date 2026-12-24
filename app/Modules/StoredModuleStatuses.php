<?php

namespace OGame\Modules;

use Illuminate\Container\Container;
use Nwidart\Modules\Activators\FileActivator;
use Nwidart\Modules\Module;

/**
 * Module states changed on this server are kept in the storage folder, which the web server can write to. A module
 * without one has the state of the file in the repository, so pulling a new version neither conflicts nor resets it.
 */
class StoredModuleStatuses extends FileActivator
{
    /**
     * States from the repository's file, by lower-case module name.
     *
     * @var array<string, bool>
     */
    private array $defaults = [];

    public function __construct(Container $app)
    {
        parent::__construct($app);

        $defaultsFile = config('modules.activators.file.defaults-file');
        if (is_string($defaultsFile) && is_file($defaultsFile)) {
            $this->defaults = array_change_key_case(json_decode((string)file_get_contents($defaultsFile), true, 2, JSON_THROW_ON_ERROR));
        }
    }

    public function hasStatus(Module|string $module, bool $status): bool
    {
        $name = strtolower($module instanceof Module ? $module->getName() : $module);
        if (array_key_exists($name, $this->defaults) && !array_key_exists($name, array_change_key_case($this->getStatuses()))) {
            return $this->defaults[$name] === $status;
        }

        return parent::hasStatus($module, $status);
    }
}
