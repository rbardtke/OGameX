<?php

namespace OGame\Services;

use Closure;
use Illuminate\Support\Facades\Date;

/**
 * The timed events of the universe: core's own and those the enabled modules add from their service provider:
 *
 *   resolve(EventRegistry::class)->add('artefact_shop', $title, $isActive, $url);
 *
 * Titles, states and links are closures, so nothing is read before it is needed. An event of a disabled module is
 * simply not registered.
 */
class EventRegistry
{
    /**
     * @var array<string, array{title: Closure(): string, active: Closure(int): bool, url: Closure(): string}>
     */
    private array $events = [];

    /**
     * @param string $key
     * @param Closure(): string $title
     * @param Closure(int): bool $isActive Whether the event runs at a time (Unix timestamp).
     * @param Closure(): string $url The event's page.
     */
    public function add(string $key, Closure $title, Closure $isActive, Closure $url): void
    {
        $this->events[$key] = ['title' => $title, 'active' => $isActive, 'url' => $url];
    }

    /**
     * @return array<int, string>
     */
    public function keys(): array
    {
        return array_keys($this->events);
    }

    public function has(string $key): bool
    {
        return isset($this->events[$key]);
    }

    public function title(string $key): string
    {
        return isset($this->events[$key]) ? ($this->events[$key]['title'])() : $key;
    }

    public function isActive(string $key, int|null $time = null): bool
    {
        return isset($this->events[$key]) && ($this->events[$key]['active'])($time ?? (int)Date::now()->timestamp);
    }

    public function url(string $key): string|null
    {
        return isset($this->events[$key]) ? ($this->events[$key]['url'])() : null;
    }
}
