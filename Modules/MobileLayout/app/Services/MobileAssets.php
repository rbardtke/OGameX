<?php

namespace Modules\MobileLayout\Services;

/**
 * The module's styles and scripts are plain files, one per area of the game (frame, pages, touch, dialogs, ...),
 * joined in file-name order into one stylesheet and one script per layout. No build step is needed.
 *
 *   ingame:  resources/css/*.css and resources/js/*.js
 *   outgame: resources/outgame/*.css and resources/outgame/*.js
 */
class MobileAssets
{
    /**
     * @return list<string>
     */
    public static function files(string $area, string $type): array
    {
        $dir = $area === 'outgame'
            ? module_path('MobileLayout', 'resources/outgame')
            : module_path('MobileLayout', 'resources/' . $type);
        $files = glob($dir . '/*.' . $type) ?: [];
        sort($files);

        return $files;
    }

    public static function contents(string $area, string $type): string
    {
        $out = '';
        foreach (self::files($area, $type) as $file) {
            $out .= '/* ' . basename($file) . " */\n" . file_get_contents($file) . "\n";
        }

        return $out;
    }

    /**
     * Changes whenever a file changes, so browsers fetch the new version.
     */
    public static function version(string $area, string $type): string
    {
        $parts = [];
        foreach (self::files($area, $type) as $file) {
            $parts[] = basename($file) . ':' . filemtime($file) . ':' . filesize($file);
        }

        return substr(md5(implode('|', $parts)), 0, 12);
    }

    public static function url(string $area, string $type): string
    {
        return route('mobilelayout.asset', ['area' => $area, 'type' => $type, 'v' => self::version($area, $type)]);
    }
}
