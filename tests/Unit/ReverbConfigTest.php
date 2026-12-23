<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Test which origins the chat server (Reverb) accepts.
 */
class ReverbConfigTest extends TestCase
{
    /**
     * Load config/reverb.php with the given environment and return the allowed origins.
     *
     * @param array<string, string|null> $environment
     * @return array<int, string>
     */
    private function allowedOrigins(array $environment): array
    {
        $before = [];
        foreach ($environment as $name => $value) {
            $before[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)];
            $this->setEnvironment($name, $value, $value, $value ?? false);
        }

        try {
            return (require base_path('config/reverb.php'))['apps']['apps'][0]['allowed_origins'];
        } finally {
            foreach ($before as $name => [$env, $server, $process]) {
                $this->setEnvironment($name, $env, $server, $process);
            }
        }
    }

    /**
     * Set or remove an environment variable everywhere env() reads it.
     */
    private function setEnvironment(string $name, mixed $env, mixed $server, string|false $process): void
    {
        unset($_ENV[$name], $_SERVER[$name]);
        if ($env !== null) {
            $_ENV[$name] = $env;
        }
        if ($server !== null) {
            $_SERVER[$name] = $server;
        }
        putenv($process === false ? $name : $name . '=' . $process);
    }

    /**
     * @param array<int, string> $expected
     */
    #[DataProvider('allowedOriginsProvider')]
    public function testAllowedOrigins(string|null $setting, array $expected): void
    {
        $this->assertSame($expected, $this->allowedOrigins([
            'APP_URL' => 'https://game.example.com:8443/path',
            'REVERB_HOST' => 'ws.example.com',
            'REVERB_ALLOWED_ORIGINS' => $setting,
        ]));
    }

    /**
     * @return array<string, array{string|null, array<int, string>}>
     */
    public static function allowedOriginsProvider(): array
    {
        $default = ['game.example.com', '*.game.example.com', 'ws.example.com'];

        return [
            'not set' => [null, $default],
            'empty' => ['', $default],
            'one host' => ['play.example.org', ['play.example.org']],
            'list with spaces' => ['play.example.org, *.example.net ,', ['play.example.org', '*.example.net']],
        ];
    }
}
