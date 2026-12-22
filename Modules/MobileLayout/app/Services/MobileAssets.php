<?php

namespace Modules\MobileLayout\Services;

use Nwidart\Modules\Facades\Module;

/**
 * The module's styles and scripts are plain files, one per area of the game (frame, pages, touch, dialogs, ...),
 * joined in file-name order into one stylesheet and one script per layout. No build step is needed.
 *
 *   ingame:  resources/css/*.css and resources/js/*.js
 *   outgame: resources/outgame/*.css and resources/outgame/*.js
 *
 * Other modules keep the phone styles of their own pages themselves, in resources/mobile/*.css and *.js. Those of
 * enabled modules are added after the files above (in module name order), so a switched-off module's styles are
 * not loaded. Their rules follow the same contract: inside @media (max-width: 899px), JS only while
 * OGXMobile.isMobile().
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

        if ($area === 'ingame') {
            $files = array_merge($files, self::moduleFiles($type));
        }

        return $files;
    }

    /**
     * Phone styles or scripts that enabled modules ship for their own pages (resources/mobile/*.css or *.js).
     *
     * @return list<string>
     */
    private static function moduleFiles(string $type): array
    {
        $modules = Module::allEnabled();
        ksort($modules);

        $files = [];
        foreach ($modules as $module) {
            if ($module->getName() === 'MobileLayout') {
                continue;
            }
            $own = glob($module->getPath() . '/resources/mobile/*.' . $type) ?: [];
            sort($own);
            array_push($files, ...$own);
        }

        return $files;
    }

    /**
     * Label of a file in the joined output: the file name, with the owning module for files of other modules.
     */
    private static function label(string $file): string
    {
        if (preg_match('~/Modules/([^/]+)/resources/mobile/([^/]+)$~', $file, $m) === 1) {
            return $m[1] . '/' . $m[2];
        }

        return basename($file);
    }

    public static function contents(string $area, string $type): string
    {
        $out = '';
        foreach (self::files($area, $type) as $file) {
            $out .= '/* ' . self::label($file) . " */\n" . file_get_contents($file) . "\n";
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
            $parts[] = self::label($file) . ':' . filemtime($file) . ':' . filesize($file);
        }

        return substr(md5(implode('|', $parts)), 0, 12);
    }

    public static function url(string $area, string $type): string
    {
        return route('mobilelayout.asset', ['area' => $area, 'type' => $type, 'v' => self::version($area, $type)]);
    }
}
