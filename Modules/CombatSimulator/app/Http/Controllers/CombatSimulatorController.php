<?php

namespace Modules\CombatSimulator\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Modules\CombatSimulator\Services\SimulatorDataService;
use OGame\Factories\GameMissionFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Planet\Coordinate;
use OGame\Services\CharacterClassService;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\ReportApiKeyService;
use OGame\Services\SettingsService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * The combat simulator page, the report data behind an API key, and the flight time and fuel of a simulated attack.
 * The fight itself runs in the browser (WebAssembly build of the game's battle engine).
 */
class CombatSimulatorController extends Controller
{
    /**
     * Files the page loads, with their content types.
     */
    private const array ASSETS = [
        'simulator.js' => 'text/javascript',
        'simulator-worker.js' => 'text/javascript',
        'battle_engine.wasm' => 'application/wasm',
    ];

    public function index(Request $request, PlayerService $player, SimulatorDataService $data): View
    {
        $planet = $player->planets->current();

        return view('combatsimulator::index', [
            'simulatorData' => [
                'units' => $data->units($player),
                'own' => $data->ownSide($player, $planet),
                'settings' => $data->battleSettings() + [
                    'default_simulations' => (int)config('combatsimulator.default_simulations', 50),
                    'max_simulations' => (int)config('combatsimulator.max_simulations', 1000),
                ],
                'reports' => $data->ownReports($player, (int)config('combatsimulator.report_picker_limit', 50)),
                'waves' => $data->anomalyWaves($player),
                'urls' => [
                    'report' => route('combatsimulator.report', ['key' => '__KEY__']),
                    'flight' => route('combatsimulator.flight'),
                    'worker' => $this->assetUrl('simulator-worker.js'),
                    'wasm' => $this->assetUrl('battle_engine.wasm'),
                ],
                'initial_key' => (string)$request->query('key', ''),
            ],
            'scriptUrl' => $this->assetUrl('simulator.js'),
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
     * One-way flight time (seconds) and deuterium of an attack from the current planet, computed by the same
     * service as the fleet page.
     */
    public function flight(Request $request, PlayerService $player, SettingsService $settings): JsonResponse
    {
        $validated = $request->validate([
            'galaxy' => ['required', 'integer', 'min:1', 'max:' . $settings->numberOfGalaxies()],
            'system' => ['required', 'integer', 'min:1', 'max:' . $settings->numberOfSystems()],
            'position' => ['required', 'integer', 'min:1', 'max:16'],
            'speed' => ['required', 'numeric', 'min:0.5', 'max:10'],
            'ships' => ['array'],
            'ships.*' => ['integer', 'min:0', 'max:1000000000'],
        ]);

        // Speed in tenths (10 = 100%): 10% steps, 5% steps for the General (as the fleet page allows).
        $speed = (float)$validated['speed'];
        $step = app(CharacterClassService::class)->hasDetailedFleetSpeedSettings($player->getUser()) ? 0.5 : 1.0;
        if (fmod($speed, $step) !== 0.0) {
            return response()->json(['error' => __('combatsimulator::t_combatsimulator.error_speed')], 422);
        }

        $units = new UnitCollection();
        foreach ($validated['ships'] ?? [] as $machineName => $amount) {
            if ($amount <= 0) {
                continue;
            }
            try {
                $ship = ObjectService::getShipObjectByMachineName((string)$machineName);
            } catch (Throwable) {
                return response()->json(['error' => __('combatsimulator::t_combatsimulator.error_unknown_ship')], 422);
            }
            // Ships without a drive (Solar Satellite, Crawler) cannot fly.
            if ($ship->properties->speed->rawValue <= 0) {
                return response()->json(['error' => __('combatsimulator::t_combatsimulator.error_unknown_ship')], 422);
            }
            $units->addUnit($ship, (int)$amount);
        }

        if ($units->getAmount() === 0) {
            return response()->json(['duration' => 0, 'consumption' => 0]);
        }

        $planet = $player->planets->current();
        $target = new Coordinate((int)$validated['galaxy'], (int)$validated['system'], (int)$validated['position']);
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $player]);

        return response()->json([
            'duration' => $fleetMissionService->calculateFleetMissionDuration($planet, $target, $units, GameMissionFactory::getMissionById(1, []), $speed),
            'consumption' => (int)$fleetMissionService->calculateConsumption($planet, $units, $target, 0, $speed),
        ]);
    }

    /**
     * The page's scripts and the WebAssembly battle engine.
     */
    public function asset(string $file): BinaryFileResponse
    {
        abort_unless(isset(self::ASSETS[$file]), 404);

        return response()->file(module_path('CombatSimulator', 'resources/assets/' . $file), [
            'Content-Type' => self::ASSETS[$file],
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    /**
     * Asset URL with the file's modification time, so a rebuilt file is never served from a stale cache.
     */
    private function assetUrl(string $file): string
    {
        $mtime = (int)@filemtime(module_path('CombatSimulator', 'resources/assets/' . $file));

        return route('combatsimulator.asset', ['file' => $file, 'v' => $mtime]);
    }
}
