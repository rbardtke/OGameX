<?php

namespace Modules\MultiUniverse\Console;

use Illuminate\Console\Command;
use Modules\MultiUniverse\Models\LobbyUniverse;
use Modules\MultiUniverse\Providers\MultiUniverseServiceProvider;
use Modules\MultiUniverse\Services\UniverseContext;
use Symfony\Component\Process\Process;

/**
 * Runs an artisan command in every universe (or the ones named), each in its own process.
 * Example: php artisan ogamex:universe:run -- migrate --force
 */
class RunInUniversesCommand extends Command
{
    protected $signature = 'ogamex:universe:run
        {artisan* : The artisan command and its arguments}
        {--universe=* : Only these universes (by id such as s2)}';

    protected $description = 'Run an artisan command in every universe';

    public function handle(UniverseContext $context): int
    {
        if (!$context->isReady()) {
            $this->error('Run php artisan ogamex:universe:install first.');
            return self::FAILURE;
        }

        /** @var array<int, string> $only */
        $only = (array)$this->option('universe');
        /** @var array<int, string> $arguments */
        $arguments = (array)$this->argument('artisan');

        $failed = false;
        foreach ($context->universes() as $universe) {
            /** @var LobbyUniverse $universe */
            if ($only !== [] && !in_array($universe->slug, $only, true)) {
                continue;
            }
            $this->line('<info>[' . $universe->slug . ']</info> php artisan ' . implode(' ', $arguments));
            $process = new Process(array_merge([PHP_BINARY, base_path('artisan')], $arguments), base_path(), [MultiUniverseServiceProvider::UNIVERSE_ENV => $universe->slug]);
            $process->setTimeout(null);
            $process->run(function (string $type, string $output): void {
                $this->getOutput()->write($output);
            });
            $failed = $failed || !$process->isSuccessful();
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
