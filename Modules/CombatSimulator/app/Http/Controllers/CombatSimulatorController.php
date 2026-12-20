<?php

namespace Modules\CombatSimulator\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Modules\CombatSimulator\Services\SimulatorDataService;
use OGame\Services\PlayerService;
use OGame\Services\ReportApiKeyService;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The combat simulator page (a standalone page, opened in a new tab), the report data behind an API key, and the
 * page's built files. The fights run in the browser with the WebAssembly build of the game's battle engine.
 */
class CombatSimulatorController extends Controller
{
    /**
     * Content types of the page's built files.
     */
    private const array CONTENT_TYPES = [
        'js' => 'text/javascript',
        'css' => 'text/css',
    ];

    public function index(Request $request, PlayerService $player, SimulatorDataService $data): View
    {
        $planet = $player->planets->current();
        $entry = $this->manifestEntry();

        return view('combatsimulator::index', [
            'simulatorData' => [
                'units' => $data->units($player),
                'missiles' => $data->missiles(),
                'own' => $data->ownSide($player, $planet),
                'server' => $data->serverSettings(),
                'waves' => $data->anomalyWaves($player),
                'urls' => [
                    'report' => route('combatsimulator.report', ['key' => '__KEY__']),
                    'wasm' => route('combatsimulator.engine', ['v' => (int)@filemtime(module_path('CombatSimulator', 'resources/assets/battle_engine.wasm'))]),
                    'game' => route('overview.index'),
                    'home' => route('combatsimulator.index'),
                ],
                'initial_key' => (string)$request->query('key', ''),
                'i18n' => __('combatsimulator::t_combatsimulator_app'),
                'locale' => app()->getLocale(),
            ],
            'scriptUrl' => route('combatsimulator.app', ['file' => $entry['file']]),
            'styleUrls' => array_map(static fn (string $file): string => route('combatsimulator.app', ['file' => $file]), $entry['css'] ?? []),
        ]);
    }

    /**
     * The data of the report behind an API key. Anyone logged in who has the key may read it (as on live OGame).
     */
    public function report(string $key, ReportApiKeyService $apiKeys, SimulatorDataService $data): JsonResponse
    {
        $report = $apiKeys->findEspionageReport($key);
        if ($report === null) {
            return response()->json(['error' => __('combatsimulator::t_combatsimulator.error_unknown_key')], 404);
        }

        return response()->json($data->reportData($report));
    }

    /**
     * A built file of the page (ui/, built into resources/assets/app). The names carry a content hash.
     */
    public function app(string $file): BinaryFileResponse
    {
        $path = module_path('CombatSimulator', 'resources/assets/app/' . $file);
        $extension = pathinfo($file, PATHINFO_EXTENSION);
        abort_unless(isset(self::CONTENT_TYPES[$extension]) && is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => self::CONTENT_TYPES[$extension],
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    /**
     * The WebAssembly battle engine.
     */
    public function engine(): BinaryFileResponse
    {
        return response()->file(module_path('CombatSimulator', 'resources/assets/battle_engine.wasm'), [
            'Content-Type' => 'application/wasm',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    /**
     * The page's entry in the build manifest: its script and stylesheets.
     *
     * @return array{file: string, css?: list<string>}
     */
    private function manifestEntry(): array
    {
        $manifest = json_decode((string)@file_get_contents(module_path('CombatSimulator', 'resources/assets/app/.vite/manifest.json')), true);
        $entry = is_array($manifest) ? ($manifest['src/main.ts'] ?? null) : null;
        if (!is_array($entry) || !isset($entry['file'])) {
            throw new RuntimeException('The combat simulator page is not built (Modules/CombatSimulator/ui: npm run build).');
        }

        return $entry;
    }
}
