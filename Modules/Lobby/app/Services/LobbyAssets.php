<?php

namespace Modules\Lobby\Services;

/**
 * The start page's stylesheet and scripts: plain files in resources/assets, served with a version from their
 * modification time so browsers can cache them for good.
 */
class LobbyAssets
{
    public const FILES = ['lobby.css', 'lobby.js', 'space.js', 'sky.webp'];

    public static function path(string $file): string
    {
        return module_path('Lobby', 'resources/assets/' . $file);
    }

    public static function version(string $file): string
    {
        $path = self::path($file);

        return substr(md5($file . ':' . filemtime($path) . ':' . filesize($path)), 0, 12);
    }

    public static function url(string $file): string
    {
        return route('lobby.asset', ['file' => $file, 'v' => self::version($file)]);
    }
}
