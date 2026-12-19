<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OGame\Models\ExpeditionFleetTemplate;
use OGame\Services\CharacterClassService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;

/**
 * Expedition fleet templates (Admiral): the template component of the "Expedition Fleet" button (galaxy deep space
 * row, fleet page) and the save / delete actions of the game's script (fleetTemplateUrl).
 */
class ExpeditionFleetTemplateController extends OGameController
{
    /**
     * Templates a player can keep.
     */
    public const int MAX_TEMPLATES = 21;

    /**
     * Ships that cannot go on expeditions.
     */
    private const array EXCLUDED_SHIPS = ['solar_satellite', 'crawler'];

    /**
     * Data of the template component (ingame.galaxy.expedition-templates): the slot list and the edit dialog.
     *
     * @param PlayerService $player
     * @return array{hasAdmiral: bool, templates: list<array{id: int, name: string, ships: array<int|string, int>, fleetSpeed: int, expeditionTime: int}>, ships: list<array{id: int, title: string, image: string}>, speeds: list<int>, maxExpeditionTime: int, maxTemplates: int}
     */
    public function componentData(PlayerService $player): array
    {
        return [
            'hasAdmiral' => $player->hasAdmiral(),
            'templates' => $this->templates($player),
            'ships' => $this->ships(),
            'speeds' => $this->allowedSpeeds($player),
            'maxExpeditionTime' => $this->maxExpeditionTime($player),
            'maxTemplates' => self::MAX_TEMPLATES,
        ];
    }

    /**
     * Save (action=saveExpeditionTemplate) or delete (action=deleteExpeditionTemplate) a template.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return JsonResponse
     */
    public function update(Request $request, PlayerService $player): JsonResponse
    {
        if (!$player->hasAdmiral()) {
            return $this->failure((string)__('t_ingame.galaxy.admiral_needed'));
        }

        if ($request->input('action') === 'deleteExpeditionTemplate') {
            ExpeditionFleetTemplate::where('user_id', $player->getId())->whereKey((int)$request->input('expeditionFleetTemplateId'))->delete();

            return $this->success($player, (string)__('t_ingame.galaxy.expedition_template_deleted'));
        }

        $ships = [];
        $allowed = array_column($this->ships(), 'id');
        foreach ((array)$request->input('ship', []) as $shipId => $amount) {
            $amount = (int)$amount;
            if ($amount > 0 && in_array((int)$shipId, $allowed, true)) {
                $ships[(string)(int)$shipId] = $amount;
            }
        }
        if ($ships === []) {
            return $this->failure((string)__('t_ingame.galaxy.expedition_template_no_ships'));
        }

        $speed = (int)$request->input('speed', 100);
        if (!in_array($speed, $this->allowedSpeeds($player), true)) {
            return $this->failure((string)__('t_ingame.galaxy.expedition_template_invalid_speed'));
        }
        $expeditionTime = (int)$request->input('expeditionTime', 1);
        if ($expeditionTime < 1 || $expeditionTime > $this->maxExpeditionTime($player)) {
            return $this->failure((string)__('t_ingame.galaxy.expedition_template_invalid_time'));
        }

        $name = trim((string)$request->input('name', ''));
        $template = ExpeditionFleetTemplate::where('user_id', $player->getId())->whereKey((int)$request->input('expeditionFleetTemplateId'))->first();
        if ($template === null) {
            if (ExpeditionFleetTemplate::where('user_id', $player->getId())->count() >= self::MAX_TEMPLATES) {
                return $this->failure((string)__('t_ingame.galaxy.expedition_template_limit', ['max' => self::MAX_TEMPLATES]));
            }
            $template = new ExpeditionFleetTemplate(['user_id' => $player->getId()]);
        }
        $template->name = mb_substr($name !== '' ? $name : (string)__('t_ingame.galaxy.expedition_fleet'), 0, 30);
        $template->ships = $ships;
        $template->speed = $speed;
        $template->expedition_time = $expeditionTime;
        $template->save();

        return $this->success($player, (string)__('t_ingame.galaxy.expedition_template_saved'));
    }

    /**
     * The game script's component reload after a save or delete (reloadComponent('expeditionfleettemplate')): the
     * component with the new slot list.
     *
     * @param PlayerService $player
     * @return JsonResponse
     */
    public function component(PlayerService $player): JsonResponse
    {
        return response()->json([
            'id' => 'expeditionfleettemplatecomponent',
            'html' => view('ingame.galaxy.expedition-templates', $this->componentData($player))->render(),
            'newAjaxToken' => csrf_token(),
        ]);
    }

    /**
     * The player's templates for the galaxy page's script.
     *
     * @param PlayerService $player
     * @return list<array{id: int, name: string, ships: array<int|string, int>, fleetSpeed: int, expeditionTime: int}>
     */
    public function templates(PlayerService $player): array
    {
        return array_values(ExpeditionFleetTemplate::where('user_id', $player->getId())->orderBy('id')->get()
            ->map(fn (ExpeditionFleetTemplate $template): array => $template->toScript())->all());
    }

    /**
     * Fleet speeds a template can use, in percent (5% steps for the General, like the fleet page).
     *
     * @param PlayerService $player
     * @return list<int>
     */
    public function allowedSpeeds(PlayerService $player): array
    {
        $step = resolve(CharacterClassService::class)->hasDetailedFleetSpeedSettings($player->getUser()) ? 5 : 10;

        return range($step, 100, $step);
    }

    /**
     * Longest expedition time in hours (the fleet page's rule: the Astrophysics level).
     *
     * @param PlayerService $player
     * @return int
     */
    public function maxExpeditionTime(PlayerService $player): int
    {
        return max(1, $player->getResearchLevel('astrophysics'));
    }

    /**
     * Ships a template can hold.
     *
     * @return list<array{id: int, title: string, image: string}>
     */
    private function ships(): array
    {
        // Live's order: the combat ships with the Pathfinder after the Reaper, then the civil ships.
        $combat = array_fill_keys(array_map(fn ($ship) => $ship->machine_name, ObjectService::getMilitaryShipObjects()), true) + ['pathfinder' => true];
        $objects = ObjectService::getShipObjects();
        usort($objects, fn ($a, $b): int => (isset($combat[$a->machine_name]) ? 0 : 1) <=> (isset($combat[$b->machine_name]) ? 0 : 1));
        $ships = [];
        foreach ($objects as $ship) {
            if (!in_array($ship->machine_name, self::EXCLUDED_SHIPS, true)) {
                $ships[] = ['id' => $ship->id, 'title' => $ship->title, 'image' => $ship->assets->imgSmall];
            }
        }

        return $ships;
    }

    private function success(PlayerService $player, string $message): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => $message,
            'expeditionFleetTemplates' => $this->templates($player),
            'newAjaxToken' => csrf_token(),
        ]);
    }

    private function failure(string $message): JsonResponse
    {
        return response()->json([
            'status' => 'failure',
            'errors' => [['message' => $message]],
            'newAjaxToken' => csrf_token(),
        ]);
    }
}
